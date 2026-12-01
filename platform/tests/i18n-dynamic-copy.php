<?php
declare(strict_types=1);

/**
 * 多语言动态文案门禁。
 *
 * 约束（对应 docs/I18N-VIEWS-PLAN.md 的 P1）：
 *   - views/framework 中不允许再出现「双引号 + $ 插值 + 中文」的字面量：
 *     这类模板既无法被短语层命中，也会在其它语种语序下拼出错误句子；
 *   - 动态文案必须走 t()/te() 的 {占位符}，源语言（zh-CN）取值保持原中文；
 *   - 非英语语种缺键时按设计回退英文（不出现裸键名、不出现中文）。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
};

echo '多语言动态文案门禁 · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// ---------------------------------------------------------------- 1. 动态字面量扫描
$roots = [VIEW_PATH, FRAMEWORK_PATH];
$skip = ['I18n.php', 'i18n-helpers.php', 'PhraseTranslator.php', 'GeoIp.php'];
$dynamic = [];
foreach ($roots as $root) {
    if (!is_dir($root)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php' || in_array($file->getFilename(), $skip, true)) {
            continue;
        }
        $code = (string) file_get_contents($file->getPathname());
        $buffer = '';
        $inString = false;
        $dynamicHit = false;
        foreach (token_get_all($code) as $tok) {
            if (is_string($tok)) {
                if ($tok !== '"') {
                    continue;
                }
                if ($inString) {
                    if ($dynamicHit && preg_match('/[\x{4e00}-\x{9fff}]/u', $buffer) === 1) {
                        $dynamic[] = basename($file->getPathname()) . ' :: ' . mb_substr(trim($buffer), 0, 80);
                    }
                    $buffer = '';
                    $inString = false;
                    $dynamicHit = false;
                } else {
                    $buffer = '';
                    $inString = true;
                    $dynamicHit = false;
                }
                continue;
            }
            [$id, $val] = $tok;
            if (!$inString || $id === T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }
            if ($id === T_ENCAPSED_AND_WHITESPACE) {
                $buffer .= $val;
            } elseif (in_array($id, [T_VARIABLE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                $dynamicHit = true;
            } elseif (in_array($id, [T_STRING, T_NUM_STRING, T_STRING_VARNAME], true)) {
                $buffer .= $val;
            }
        }
    }
}
$check('无「双引号+变量+中文」动态字面量', $dynamic === [], implode('; ', array_slice($dynamic, 0, 5)));

// ---------------------------------------------------------------- 2. 词条可解析（缺键回退英文）
$sourceKeys = array_keys(I18n::uiDict((string) I18n::config()['default']));
$broken = [];
$cjkLeak = [];
foreach (I18n::codes() as $code) {
    $dict = I18n::uiDict($code);
    foreach ($sourceKeys as $key) {
        $value = $dict[$key] ?? null;
        if ($value === null || $value === '' || $value === $key) {
            // 缺键允许回退 en-US，但回退后不能是键名本身
            $en = I18n::uiDict('en-US')[$key] ?? null;
            if ($en === null || $en === '' || $en === $key) {
                $broken[$code . ':' . $key] = true;
            }
        }
    }
    // 日/韩/繁中 UI 使用汉字/汉谚，不做中文残留判定；只检查拉丁/西里尔/阿拉伯/天城文语种。
    if (!in_array($code, ['zh-CN', 'zh-TW', 'ja-JP', 'ko-KR'], true)) {
        foreach ($dict as $key => $value) {
            if (preg_match('/[\x{4e00}-\x{9fff}]/u', (string) $value) === 1) {
                $cjkLeak[$code . ':' . $key] = mb_substr((string) $value, 0, 20);
            }
        }
    }
}
$check('所有语种 UI 键均可解析（缺键回退英文）', $broken === [], implode(', ', array_slice(array_keys($broken), 0, 8)));
$check('非中文语种 UI 词条不含中文', $cjkLeak === [], implode(', ', array_slice($cjkLeak, 0, 5)));

// ---------------------------------------------------------------- 3. 动态文案取值与占位符
I18n::reset('zh-CN');
$check(
    'zh-CN 动态文案与原中文一致',
    I18n::t('issue.trace.row', ['n' => 3]) === '第 3 行'
    && I18n::t('comment.like_aria', ['n' => 5]) === '点赞此评论，当前 5 次'
);
I18n::reset('en-US');
$check(
    'en-US 动态文案占位符生效',
    I18n::t('issue.trace.row', ['n' => 3]) === 'row 3'
    && I18n::t('comment.like_aria', ['n' => 5]) === 'Like this comment; 5 likes'
);
$check('en-US 长句占位符不留中文', preg_match('/[\x{4e00}-\x{9fff}]/u', I18n::t('issue.trace.open_issue', ['no' => 'ISS-1'])) !== 1);
I18n::reset('fr-FR');
$check('fr-FR 缺键回退英文且不出现中文', preg_match('/[\x{4e00}-\x{9fff}]/u', I18n::t('issue.select', ['no' => 'ISS-1'])) !== 1 && !str_contains(I18n::t('issue.select', ['no' => 'ISS-1']), 'issue.select'));
I18n::reset('zh-CN');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
