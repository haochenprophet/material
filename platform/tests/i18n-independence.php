<?php
declare(strict_types=1);

/**
 * material 语言功能独立性验收：
 * - 语言资产、运行时、切换器、hreflang、RTL 全部由 material/platform 自己提供；
 * - 运行时代码不得引用 E:\patent-sys\website 下的代码或数据库；
 * - 语言层不得依赖 material 业务数据库（文件/缓存驱动）。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$codes = I18n::codes();
$check('独立语言数量 = 13', count($codes) === 13, implode(',', $codes));
$check('默认语种为 zh-CN', I18n::config()['default'] === 'zh-CN');
$check('缺词回退为 en-US', I18n::config()['fallback'] === 'en-US');

$enUi = I18n::uiDict('en-US');
foreach ($codes as $code) {
    $localeFile = PLATFORM_PATH . '/i18n/locales/' . $code . '.php';
    $check($code . ' 语种登记与文件存在', I18n::isSupported($code) && is_file($localeFile), $localeFile);
    $missing = array_diff(array_keys($enUi), array_keys(I18n::uiDict($code)));
    $check($code . ' UI 词典完整', $missing === [], count($missing) . ' missing');
    $check($code . ' 语种元数据完整', I18n::nativeName($code) !== '' && I18n::englishName($code) !== '');
}
$check('阿拉伯语 RTL', I18n::reset('ar-SA') === null && I18n::dir() === 'rtl' && I18n::isRtl(), I18n::locale() . '/' . I18n::dir());
I18n::reset('en-US');
$check('英语 LTR', I18n::dir() === 'ltr' && !I18n::isRtl());
$payload = I18n::jsPayload(['layout.language']);
$check('前端语言载荷可用', str_contains($payload, '"locale"') && str_contains($payload, '"dir"') && str_contains($payload, 'layout.language'));

$switcher = I18n::switcher();
$check('语言切换器覆盖全部语种', substr_count($switcher, 'hreflang="') >= count($codes) && str_contains($switcher, 'lang-switch'));
$headers = I18n::headLinks();
$check('hreflang 互指 + x-default', substr_count($headers, 'rel="alternate"') === count($codes) + 1 && str_contains($headers, 'hreflang="x-default"'));
$check('语言切换链接保留当前路径', str_contains(I18n::urlFor('en-US'), 'lang=en-US') && !str_contains(I18n::urlFor('en-US'), '//'));

// 运行时代码不得引用 website 代码 / 数据库。
$roots = [APP_PATH, PLATFORM_PATH . '/framework', PLATFORM_PATH . '/views', PLATFORM_PATH . '/config', PLATFORM_PATH . '/bin', PLATFORM_PATH . '/public'];
$hits = [];
$pattern = '~patent-sys[\\\\/]+website|\.\.[\\\\/]+website|website[\\\\/]+language|code\.(?:string|lang)\b|dbname\s*=\s*["\']?website|DB_NAME\s*=\s*["\']?website~i';
foreach ($roots as $root) {
    if (!is_dir($root)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || !in_array($file->getExtension(), ['php', 'js', 'mjs', 'css'], true)) { continue; }
        $text = (string) file_get_contents($file->getPathname());
        if (preg_match($pattern, $text) === 1) {
            $hits[] = str_replace(PLATFORM_PATH . '/', '', $file->getPathname());
        }
    }
}
$check('运行时代码无 website 路径/数据库引用', $hits === [], implode(',', array_slice($hits, 0, 5)));

$dbConfig = (string) file_get_contents(PLATFORM_PATH . '/config/database.php');
$check('数据库配置默认指向 material 自有库', str_contains($dbConfig, 'mats_platform_') && !preg_match('/website|materiel\s*$/i', $dbConfig));

$sqlHits = [];
$sqlPattern = '~CREATE\s+DATABASE[^;]*website|USE\s+`?website|website\s*\.~i';
foreach ([PLATFORM_PATH . '/database', dirname(PLATFORM_PATH) . '/database'] as $sqlRoot) {
    if (!is_dir($sqlRoot)) { continue; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sqlRoot, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'sql') { continue; }
        if (preg_match($sqlPattern, (string) file_get_contents($file->getPathname())) === 1) {
            $sqlHits[] = str_replace(dirname(PLATFORM_PATH) . '/', '', $file->getPathname());
        }
    }
}
$check('SQL 迁移不引用 website 数据库', $sqlHits === [], implode(',', array_slice($sqlHits, 0, 5)));

$i18nSource = (string) file_get_contents(PLATFORM_PATH . '/framework/I18n.php');
$phraseSource = (string) file_get_contents(PLATFORM_PATH . '/framework/PhraseTranslator.php');
$check('语言运行时不依赖 PDO/Database', !preg_match('/\b(PDO|Database::|mysqli)\b/', $i18nSource . $phraseSource));

$localeFiles = glob(PLATFORM_PATH . '/i18n/locales/*.php') ?: [];
$outside = [];
foreach ($localeFiles as $file) {
    if (basename($file) === 'patterns.en-US.php') { continue; }
    if (!str_starts_with(realpath($file) ?: '', realpath(PLATFORM_PATH) ?: '')) { $outside[] = $file; }
}
$check('全部语言资产位于 material 目录', $outside === [], implode(',', $outside));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
