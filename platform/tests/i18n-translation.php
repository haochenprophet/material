<?php
declare(strict_types=1);

/**
 * 多语言正文翻译回归。
 *
 * 关键约束：
 * - 完整词条必须优先于“数字 + 量词”动态规则；
 * - HTML 实体（≤、— 等）不能阻止完整词条命中；
 * - 内联标签不能把整句拆散；
 * - 动态数量模板仍要能翻译。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok) use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
};

I18n::reset('en-US');
$check('完整词条优先于量词规则', PhraseTranslator::filter('<p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>') === '<p>Only the owner can create share links; they are valid for 24 hours by default and can be revoked at any time; sharing does not make "Private" files public.</p>');
$check('HTML 实体完整词条可命中', PhraseTranslator::filter('<label><span>需求文档（&#8804;8MB/份；CSV / XLSX / DOCX / PDF / TXT，可多选）</span></label>') === '<label><span>Demand document (≤8MB each; CSV / XLSX / DOCX / PDF / TXT; multiple allowed)</span></label>');
$check('内联标签不拆散整句', str_contains(PhraseTranslator::filter('<p><b>自动化失败</b></p>'), 'Automation failed'));
$check('动态数量模板仍生效', PhraseTranslator::filter('<li>共 12 条需求</li>') === '<li>Total 12 requirements</li>');
$check('英文请求不再残留中文', preg_match('/[\x{4e00}-\x{9fff}]/u', PhraseTranslator::filter('<p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>')) !== 1);
$check('UI 词典提供搜索键', I18n::t('nav.global_search') === 'Search');
I18n::reset('ja-JP');
$ja = PhraseTranslator::filter('<p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>');
$check('非英语正文回退英文且无中文', str_contains($ja, 'Only the owner can create share links') && preg_match('/[\x{4e00}-\x{9fff}]/u', $ja) !== 1);
$check('非英语 UI 键已本地化', I18n::t('nav.home') !== 'nav.home' && I18n::t('nav.home') !== 'Home');
$check('日文 UI 不被中文短语表误替换', PhraseTranslator::filter('<p>需要センター</p>') === '<p>需要センター</p>');
$check('日文导航区块整体跳过替换', PhraseTranslator::filter('<aside class="app-sidebar"><span>全課題一覧</span></aside><p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>') === '<aside class="app-sidebar"><span>全課題一覧</span></aside><p>Only the owner can create share links; they are valid for 24 hours by default and can be revoked at any time; sharing does not make "Private" files public.</p>');
$check('搜索范围审计标签', PhraseTranslator::filter('<a>审计</a>') === '<a>Audit</a>');
$check('搜索页副标题完整翻译', PhraseTranslator::filter('<p>一次检索物料、需求、供应商、企业、项目、文件与问题；按范围可继续精确筛选。</p>') === '<p>Search materials, demands, suppliers, enterprises, projects, files and issues in one place; use scopes to narrow down.</p>');
$check('卖家页中文标签完整翻译', PhraseTranslator::filter('<p>今天先做 · 需要跟进 · 最近提报</p>') === '<p>Start with these today · Needs follow-up · Recent submissions</p>');
$check('卖家页未绑定店铺翻译', PhraseTranslator::filter('<p>管理员视角 / 未绑定店铺</p>') === '<p>Admin view / No store linked</p>');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
