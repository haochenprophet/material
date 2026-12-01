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
$check('日语正文已本地化且无简体中文', preg_match('/[\x{3040}-\x{30ff}]/u', $ja) === 1 && preg_match('/[问订单结报价购库发质检规项审对账买卖户权统页]/u', $ja) !== 1);
$check('非英语 UI 键已本地化', I18n::t('nav.home') !== 'nav.home' && I18n::t('nav.home') !== 'Home');
$check('日文 UI 不被中文短语表误替换', PhraseTranslator::filter('<p>需要センター</p>') === '<p>需要センター</p>');
$jaBlock = PhraseTranslator::filter('<aside class="app-sidebar"><span>全課題一覧</span></aside><p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>');
$check('日文导航区块整体跳过替换', str_starts_with($jaBlock, '<aside class="app-sidebar"><span>全課題一覧</span></aside><p>') && preg_match('/[\x{3040}-\x{30ff}]/u', $jaBlock) === 1);
I18n::reset('en-US');
$check('搜索范围审计标签', PhraseTranslator::filter('<a>审计</a>') === '<a>Audit</a>');
$check('搜索页副标题完整翻译', PhraseTranslator::filter('<p>一次检索物料、需求、供应商、企业、项目、文件与问题；按范围可继续精确筛选。</p>') === '<p>Search materials, demands, suppliers, enterprises, projects, files and issues in one place; use scopes to narrow down.</p>');
$check('卖家页中文标签完整翻译', PhraseTranslator::filter('<p>今天先做 · 需要跟进 · 最近提报</p>') === '<p>Start with these today · Needs follow-up · Recent submissions</p>');
$check('卖家页未绑定店铺翻译', PhraseTranslator::filter('<p>管理员视角 / 未绑定店铺</p>') === '<p>Admin view / No store linked</p>');
$check('反馈入口标题按语言生成', IssuePrefill::title('订单详情') === 'Page issue feedback: Order details');
$check('反馈入口默认标题无冗余', IssuePrefill::title('页面反馈') === 'Page issue feedback');
$check('反馈入口描述按语言生成', IssuePrefill::description('/search/all') === 'Feedback reported from page /search/all.');
$check('旧链接中文标题可还原', IssuePrefill::localizeTitle('页面问题反馈：页面反馈') === 'Page issue feedback');
$check('旧链接中文描述可还原', IssuePrefill::localizeDescription('来自页面 /search/all 的问题反馈。') === 'Feedback reported from page /search/all.');
$check('常见反馈预填标题可还原', IssuePrefill::localizeTitle('质检 #18 问题') === 'QC #18 issue');
$check('未知预填标题保持原样', IssuePrefill::localizeTitle('自定义标题：设备异响') === '自定义标题：设备异响');
$check('表单字段整句翻译', PhraseTranslator::filter('<span>问题描述</span><b>进入分诊必填</b>') === '<span>Issue description</span><b>Required for triage</b>');

I18n::reset('zh-TW');
$tw = PhraseTranslator::filter('<p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>');
$check('繁中正文已本地化且无简体字', $tw !== '<p>分享链接仅所有者可创建，默认 24 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</p>' && preg_match('/[问订单结报价购库发质检规项审对账买卖户权统页]/u', $tw) !== 1);
$check('繁中 UI 键已本地化', I18n::t('nav.home') !== 'Home' && I18n::t('nav.home') !== 'nav.home' && preg_match('/[\x{4e00}-\x{9fff}]/u', I18n::t('nav.home')) === 1);

I18n::reset('zh-CN');
$check('中文站反馈预填保持中文', IssuePrefill::localizeTitle('页面问题反馈：订单详情') === '页面问题反馈：订单详情');

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
