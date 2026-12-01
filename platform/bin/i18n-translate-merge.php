<?php
declare(strict_types=1);

/**
 * 全站多语种机器翻译 · 合并入库。
 *
 * 把 storage/i18n/translate/out/<locale>/ 里的译文合并为：
 *   - i18n/phrases/<locale>.php         （正文短语：中文原文 => 译文）
 *   - i18n/locales/extra/<locale>.php   （缺失的 UI 键，追加到增量词典）
 * 合并前校验键集合与占位符；校验不通过的语言不会写入。
 *
 * 用法：
 *   php bin/i18n-translate-merge.php --locale=ja-JP
 *   php bin/i18n-translate-merge.php --all
 *   php bin/i18n-translate-merge.php --all --dry-run
 *
 * 合并后请执行：php bin/i18n-build.php
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); echo 'CLI only'; exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$argv = $_SERVER['argv'];
$all = in_array('--all', $argv, true);
$dry = in_array('--dry-run', $argv, true);
$only = '';
foreach ($argv as $i => $arg) {
    if ($arg === '--locale' && isset($argv[$i + 1])) { $only = (string) $argv[$i + 1]; }
    elseif (str_starts_with($arg, '--locale=')) { $only = substr($arg, 9); }
}

$root = STORAGE_PATH . '/i18n/translate';
$manifestFile = $root . '/manifest.json';
if (!is_file($manifestFile)) {
    fwrite(STDERR, "缺少任务包：先运行 php bin/i18n-translate-prepare.php\n");
    exit(2);
}
$manifest = json_decode((string) file_get_contents($manifestFile), true);
$chunks = (array) ($manifest['body_chunks'] ?? []);

/** @return array<string,string> */
function load_source_body(): array
{
    global $root, $chunks;
    $map = [];
    foreach ($chunks as $chunk) {
        $file = $root . '/source/' . (string) $chunk['file'];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $row = json_decode($line, true);
            if (is_array($row) && isset($row['k'])) { $map[(string) $row['k']] = (string) ($row['en'] ?? ''); }
        }
    }
    return $map;
}

/** @return array{rows:array<string,string>,problems:list<string>} */
function load_output_body(string $locale): array
{
    global $root, $chunks;
    $map = [];
    $problems = [];
    foreach ($chunks as $chunk) {
        $name = (string) $chunk['file'];
        $file = $root . '/out/' . $locale . '/body-' . substr($name, 5);
        if (!is_file($file)) {
            $problems[] = '缺少文件 body-' . substr($name, 5);
            continue;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $no => $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            $row = json_decode($line, true);
            if (!is_array($row) || !isset($row['k'], $row['t'])) {
                $problems[] = 'body-' . substr($name, 5) . ':' . ($no + 1) . ' JSON 无效';
                continue;
            }
            $k = (string) $row['k'];
            if (isset($map[$k])) { $problems[] = '重复键：' . $k; continue; }
            $map[$k] = (string) $row['t'];
        }
    }
    return ['rows' => $map, 'problems' => $problems];
}

/** @return array<string,int> */
function placeholders(string $text): array
{
    preg_match_all('/\{[A-Za-z_][A-Za-z0-9_]*\}/', $text, $m);
    $set = [];
    foreach ($m[0] as $ph) { $set[$ph] = ($set[$ph] ?? 0) + 1; }
    ksort($set);
    return $set;
}

/** @param array<string,string> $map */
function write_phrase_file(string $locale, array $map): string
{
    $native = I18n::nativeName($locale);
    $body = "<?php\ndeclare(strict_types=1);\n\n"
        . "/**\n * {$native} — 机器翻译正文短语（bin/i18n-translate-merge.php 生成）。\n"
        . " * 源词条：en-US；缺词仍回退 en-US，见 i18n/README.md。\n */\nreturn "
        . var_export($map, true) . ";\n";
    $file = PLATFORM_PATH . '/i18n/phrases/' . $locale . '.php';
    file_put_contents($file, $body);
    return $file;
}

/**
 * 把新键追加到 locales/extra/<locale>.php（保留原文件注释与既有条目）。
 * @param array<string,string> $newKeys
 */
function append_extra_locale(string $locale, array $newKeys): ?string
{
    if ($newKeys === []) { return null; }
    $file = PLATFORM_PATH . '/i18n/locales/extra/' . $locale . '.php';
    $native = I18n::nativeName($locale);
    $block = '';
    foreach ($newKeys as $key => $value) {
        $block .= '    ' . var_export((string) $key, true) . ' => ' . var_export((string) $value, true) . ",\n";
    }
    if (is_file($file)) {
        $text = (string) file_get_contents($file);
        $pos = strrpos($text, '];');
        if ($pos === false) { throw new RuntimeException('extra 词典格式异常：' . $file); }
        $text = substr($text, 0, $pos) . $block . substr($text, $pos);
        file_put_contents($file, $text);
        return $file;
    }
    $dir = dirname($file);
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) { throw new RuntimeException('cannot mkdir ' . $dir); }
    $body = "<?php\ndeclare(strict_types=1);\n\n/** {$native} — 增量补词（bin/i18n-translate-merge.php 生成）。 */\nreturn [\n"
        . $block . "];\n";
    file_put_contents($file, $body);
    return $file;
}

/** @return array<string,string> */
function load_ui_source(string $locale): array
{
    global $root;
    $file = $root . '/source/ui-' . $locale . '.jsonl';
    $map = [];
    if (!is_file($file)) { return $map; }
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        $row = json_decode($line, true);
        if (is_array($row) && isset($row['key'])) { $map[(string) $row['key']] = (string) ($row['en'] ?? ''); }
    }
    return $map;
}

/** @return array<string,string> */
function load_ui_output(string $locale): array
{
    global $root;
    $file = $root . '/out/' . $locale . '/ui.jsonl';
    $map = [];
    if (!is_file($file)) { return $map; }
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        $row = json_decode($line, true);
        if (is_array($row) && isset($row['key'], $row['t'])) { $map[(string) $row['key']] = (string) $row['t']; }
    }
    return $map;
}

/** 中文连词在英文里靠 GLUE 规则（ASCII 邻接）处理，其它语种的字母/假名会让规则失效，
 *  所以这里给每个语种补 4 个连词词条，避免出现「Négociation和Échéance」这类混排。 */
function connectors(string $locale): array
{
    return match ($locale) {
        'zh-TW' => ['和' => '與', '与' => '與', '及' => '及', '或' => '或'],
        'ja-JP' => ['和' => 'と', '与' => 'と', '及' => 'および', '或' => 'または'],
        'ko-KR' => ['和' => ' 및 ', '与' => ' 및 ', '及' => ' 및 ', '或' => ' 또는 '],
        'de-DE' => ['和' => ' und ', '与' => ' und ', '及' => ' und ', '或' => ' oder '],
        'fr-FR' => ['和' => ' et ', '与' => ' et ', '及' => ' et ', '或' => ' ou '],
        'es-ES' => ['和' => ' y ', '与' => ' y ', '及' => ' y ', '或' => ' o '],
        'pt-BR' => ['和' => ' e ', '与' => ' e ', '及' => ' e ', '或' => ' ou '],
        'ru-RU' => ['和' => ' и ', '与' => ' и ', '及' => ' и ', '或' => ' или '],
        'ar-SA' => ['和' => ' و ', '与' => ' و ', '及' => ' و ', '或' => ' أو '],
        'it-IT' => ['和' => ' e ', '与' => ' e ', '及' => ' e ', '或' => ' o '],
        'hi-IN' => ['和' => ' और ', '与' => ' और ', '及' => ' और ', '或' => ' या '],
        default => [],
    };
}

/** 数量/单位碎片：英文侧由 patterns.en-US.php 处理，其它语种没有 patterns 文件时会回退英文，
 *  所以把「小时 / 页 / 折 …」这些碎片也作为词典键补进目标语种，按词序直接拼接。 */
function units(string $locale): array
{
    // 顺序：小时, 分钟, 条待复核, 条待审核, 个供应商, 家供应商, 家商户, 个月, 单完成, 单待付, 次报价, 笔订单, 页, 张, 份, 台, 笔, 折
    $map = [
        'zh-TW' => ['小時', '分鐘', '條待覆核', '條待審核', '個供應商', '家供應商', '家商戶', '個月', '單完成', '單待付', '次報價', '筆訂單', '頁', '張', '份', '台', '筆', '折'],
        'ja-JP' => ['時間', '分', '件の要確認', '件の承認待ち', '社のサプライヤー', '社のサプライヤー', '社の加盟店', 'か月', '件完了', '件支払い待ち', '件の見積', '件の注文', 'ページ', '枚', '部', '台', '件', '割'],
        'ko-KR' => ['시간', '분', '건 확인 대기', '건 승인 대기', '개 공급업체', '개 공급업체', '개 판매자', '개월', '건 완료', '건 결제 대기', '건 견적', '건 주문', '페이지', '장', '부', '대', '건', '정가의 %'],
        'de-DE' => ['Stunden', 'Minuten', 'zu prüfen', 'ausstehend', 'Lieferanten', 'Lieferanten', 'Händler', 'Monate', 'abgeschlossen', 'zahlungspflichtig', 'Angebote', 'Bestellungen', 'Seite', 'Stück', 'Exemplare', 'Geräte', 'Transaktionen', '% des Listenpreises'],
        'fr-FR' => ['heures', 'minutes', 'à vérifier', 'en attente', 'fournisseurs', 'fournisseurs', 'commerçants', 'mois', 'terminées', 'à payer', 'devis', 'commandes', 'page', 'pièce', 'exemplaires', 'unités', 'transactions', '% du prix catalogue'],
        'es-ES' => ['horas', 'minutos', 'por revisar', 'pendientes', 'proveedores', 'proveedores', 'comerciantes', 'meses', 'completados', 'por pagar', 'ofertas', 'pedidos', 'página', 'pieza', 'ejemplares', 'unidades', 'transacciones', '% del precio de lista'],
        'pt-BR' => ['horas', 'minutos', 'para revisar', 'pendentes', 'fornecedores', 'fornecedores', 'comerciantes', 'meses', 'concluídos', 'a pagar', 'cotações', 'pedidos', 'página', 'peça', 'exemplares', 'unidades', 'transações', '% do preço de tabela'],
        'ru-RU' => ['часов', 'минут', 'на проверку', 'в ожидании', 'поставщиков', 'поставщиков', 'продавцов', 'месяцев', 'завершено', 'к оплате', 'предложений', 'заказов', 'страница', 'штук', 'экземпляров', 'устройств', 'транзакций', '% от прайс-листа'],
        'ar-SA' => ['ساعات', 'دقائق', 'للمراجعة', 'قيد الانتظار', 'موردين', 'موردين', 'تجار', 'أشهر', 'مكتملة', 'بانتظار الدفع', 'عروض', 'طلبات', 'صفحة', 'قطعة', 'نسخ', 'أجهزة', 'معاملات', '% من سعر القائمة'],
        'it-IT' => ['ore', 'minuti', 'da rivedere', 'in attesa', 'fornitori', 'fornitori', 'commercianti', 'mesi', 'completati', 'da pagare', 'offerte', 'ordini', 'pagina', 'pezzo', 'copie', 'unità', 'transazioni', '% del prezzo di listino'],
        'hi-IN' => ['घंटे', 'मिनट', 'समीक्षा हेतु', 'लंबित', 'आपूर्तिकर्ता', 'आपूर्तिकर्ता', 'व्यापारी', 'महीने', 'पूर्ण', 'भुगतान हेतु', 'कोटेशन', 'ऑर्डर', 'पृष्ठ', 'इकाई', 'प्रतियाँ', 'इकाइयाँ', 'लेन-देन', 'सूची मूल्य का %'],
    ][$locale] ?? [];
    $keys = ['小时', '分钟', '条待复核', '条待审核', '个供应商', '家供应商', '家商户', '个月', '单完成', '单待付', '次报价', '笔订单', '页', '张', '份', '台', '笔', '折'];
    $out = [];
    foreach ($keys as $i => $zh) {
        if (isset($map[$i])) { $out[$zh] = $map[$i]; }
    }
    return $out;
}

/**
 * UI 词典里的品牌名统一为拉丁写法：动态文案门禁要求非中文语种的 UI 值不含中文；
 * 正文短语（页脚等）里的品牌保留中文，由验收白名单处理。
 */
function normalize_ui_brand(string $locale): void
{
    if ($locale === 'zh-CN' || $locale === 'zh-TW') { return; }
    foreach ([PLATFORM_PATH . '/i18n/locales/' . $locale . '.php', PLATFORM_PATH . '/i18n/locales/extra/' . $locale . '.php'] as $file) {
        if (!is_file($file)) { continue; }
        $text = (string) file_get_contents($file);
        if (!str_contains($text, '格物致知')) { continue; }
        file_put_contents($file, str_replace('格物致知', 'Gewu Zhizhi', $text));
    }
}

$sourceBody = load_source_body();
$sourceBodyCount = count($sourceBody);
$targets = [];
foreach (I18n::codes() as $code) {
    if ($code === 'zh-CN' || $code === 'en-US') { continue; }
    if ($only !== '' && $code !== $only) { continue; }
    $targets[] = $code;
}
if ($only !== '' && $targets === []) {
    fwrite(STDERR, "不支持的语言：{$only}\n");
    exit(2);
}
if (!$all && $only === '') {
    fwrite(STDERR, "请指定 --locale=<code> 或 --all\n");
    exit(2);
}

foreach ($targets as $locale) {
    $body = load_output_body($locale);
    $problems = $body['problems'];
    $map = $body['rows'];
    $missing = array_diff(array_keys($sourceBody), array_keys($map));
    $extra = array_diff(array_keys($map), array_keys($sourceBody));
    if ($missing !== []) { $problems[] = '缺 ' . count($missing) . ' 条，例如：' . implode(' / ', array_slice(array_keys($missing), 0, 3)); }
    if ($extra !== []) { $problems[] = '多 ' . count($extra) . ' 条，例如：' . implode(' / ', array_slice(array_keys($extra), 0, 3)); }
    $badPh = 0;
    $sameEn = 0;
    $cjk = 0;
    foreach ($sourceBody as $zh => $en) {
        if (!isset($map[$zh])) { continue; }
        if (placeholders($en) !== placeholders($map[$zh])) { $badPh++; }
        if ($map[$zh] === $en) { $sameEn++; }
        if (!in_array($locale, ['ja-JP', 'ko-KR', 'zh-TW'], true) && preg_match('/[\x{4e00}-\x{9fff}]/u', $map[$zh]) === 1) {
            $cjk++;
        }
    }
    if ($badPh > 0) { $problems[] = "占位符不一致 {$badPh} 条"; }

    // UI
    $uiSrc = load_ui_source($locale);
    $uiOut = load_ui_output($locale);
    $uiNew = [];
    $uiProblems = [];
    if ($uiSrc !== []) {
        $uiMissing = array_diff(array_keys($uiSrc), array_keys($uiOut));
        if ($uiMissing !== []) { $uiProblems[] = 'UI 缺 ' . count($uiMissing) . ' 条，例如：' . implode(', ', array_slice(array_keys($uiMissing), 0, 3)); }
        $uiPhBad = 0;
        foreach ($uiSrc as $key => $en) {
            if (!isset($uiOut[$key])) { continue; }
            if (placeholders($en) !== placeholders($uiOut[$key])) { $uiPhBad++; }
        }
        if ($uiPhBad > 0) { $uiProblems[] = "UI 占位符不一致 {$uiPhBad} 条"; }
        if ($uiProblems === []) {
            $current = I18n::uiDict($locale);
            foreach ($uiSrc as $key => $en) {
                if (isset($current[$key])) { continue; }
                $uiNew[$key] = $uiOut[$key] ?? '';
            }
        }
    }

    printf("== %s ==\n  body: %d/%d 条；UI 新增 %d 条；同英文 %d 条；非日韩中文残留 %d 条\n",
        $locale, count($map), $sourceBodyCount, count($uiNew), $sameEn, $cjk);
    if ($problems !== [] || $uiProblems !== []) {
        foreach (array_merge($problems, $uiProblems) as $p) { echo '  FAIL ' . $p . "\n"; }
        echo "  跳过 {$locale}（未写入）\n";
        continue;
    }
    if ($dry) { echo "  (dry-run) 未写入\n"; continue; }
    foreach (connectors($locale) as $zh => $target) {
        if (!isset($map[$zh])) { $map[$zh] = $target; }
    }
    foreach (units($locale) as $zh => $target) {
        if (!isset($map[$zh])) { $map[$zh] = $target; }
    }
    $phraseFile = write_phrase_file($locale, $map);
    $uiFile = append_extra_locale($locale, $uiNew);
    normalize_ui_brand($locale);
    echo '  写入 ' . str_replace(PLATFORM_PATH . '/', '', $phraseFile);
    if ($uiFile !== null) { echo ' + ' . str_replace(PLATFORM_PATH . '/', '', $uiFile); }
    echo "\n";
}

echo "完成。下一步：php bin/i18n-build.php 重建缓存。\n";
