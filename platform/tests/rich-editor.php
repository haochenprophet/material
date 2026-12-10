<?php
declare(strict_types=1);

/** 富文本资源编辑器：安全渲染、字段资源、问题追踪页契约。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$html = '<p style="color:#ff0000;font-family:Arial">现场 <b>红色</b></p><script>alert(1)</script><a href="https://example.com" onclick="x()">报告</a>';
$safe = RichText::sanitize($html);
$check('富文本颜色/字体保留', str_contains($safe, 'color: #ff0000') && str_contains($safe, 'font-family: Arial'));
$check('脚本和事件属性移除', !str_contains($safe, '<script') && !str_contains($safe, 'onclick'));
$check('外部链接补安全属性', str_contains($safe, 'rel="nofollow ugc noopener noreferrer"') && str_contains($safe, 'target="_blank"'));
$check('图片/音频资源保留', str_contains(RichText::sanitize('<img src="/issues/media/12" onerror="x"><audio controls src="/issues/media/13"></audio>'), '<img') && str_contains(RichText::sanitize('<img src="/issues/media/12"><audio controls src="/issues/media/13"></audio>'), '<audio'));
$check('非白名单媒体域名拒绝', !str_contains(RichText::sanitize('<img src="https://evil.example/x.png">'), '<img'));
$check('任务/消息内联资源白名单', str_contains(RichText::sanitize('<img src="/uploads/tasks/2026/12/a.png">'), '<img') && str_contains(RichText::sanitize('<audio controls src="/uploads/messages/2026/12/a.mp3"></audio>'), '<audio') && !str_contains(RichText::sanitize('<img src="/uploads/other/a.png">'), '<img'));
$check('危险链接/图片协议拒绝', !str_contains(RichText::sanitize('<a href="javascript:alert(1)">x</a>'), 'javascript:') && !str_contains(RichText::sanitize('<img src="data:image/png;base64,AAAA">'), '<img') && !str_contains(RichText::sanitize('<a href="//evil.example/x">x</a>'), 'evil.example'));
$check('内联媒体路径穿越拒绝', !str_contains(RichText::sanitize('<img src="/uploads/tasks/../secret.png">'), '<img') && !str_contains(RichText::sanitize('<video poster="/uploads/messages/../../secret.png" src="/issues/media/1"></video>'), 'poster='));
$check('超大 HTML 截断纯文本', mb_strlen(RichText::plainText(RichText::sanitize('<p>' . str_repeat('字', 300000) . '</p>')), 'UTF-8') <= 8000);
$check('纯文本回退', str_contains(RichText::html('普通问题说明'), '普通问题说明'));
$check('脚本纯文本转义', str_contains(RichText::html('<script>alert(1)</script>'), '&lt;script&gt;'));
$check('空富文本无内容', RichText::sanitize('<p><br></p>') === '');
$check('纯媒体不算空内容', RichText::sanitize('<p><img src="/issues/media/12" alt="证据"></p>') !== '');
$check('文本长度上限', mb_strlen(RichText::plainText(RichText::sanitize('<p>' . str_repeat('字', 9000) . '</p>')), 'UTF-8') <= 8000);

$w = Issue5W2H::normalize(['what_issue' => '<p style="color:#ff0000">红色说明</p>', 'verify_result' => 'pending']);
$check('5W2H 富文本保存', str_contains((string) $w['what_issue'], 'color: #ff0000') && Issue5W2H::isFilled($w, 'what'));
$empty = Issue5W2H::normalize(['what_issue' => '<p><br></p>']);
$check('空富文本不算已填', !Issue5W2H::isFilled($empty, 'what'));

$track = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-track.php');
$component = (string) file_get_contents(PLATFORM_PATH . '/views/components/rich-editor.php');
$js = (string) file_get_contents(PLATFORM_PATH . '/public/assets/js/rich-editor.js');
$router = (string) file_get_contents(PLATFORM_PATH . '/app/Router.php');
$check('追踪页接入富文本', str_contains($track, '$renderTrackRich') && substr_count($track, '$renderTrackRich(') >= 8 && !preg_match('/<textarea class="input" name="(?:what_issue|why_reason|root_cause|verify_note|closure_note)"/', $track));
$check('追踪页单行描述字段也富文本', substr_count($track, ', 1, true)') >= 1 && !preg_match('/<input class="input" name="(?:who_reporter|who_owner|where_scene|where_object_type|where_object_id|how_much_scope)"/', $track));
$detail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-detail.php');
$check('问题回复接入富文本资源', str_contains($detail, "\$richFieldKey = 'note_body'") && str_contains($detail, 'rich-editor.php') && str_contains($detail, 'rich-editor.js') && str_contains($router, "'note_body'"));
$traceTable = (string) file_get_contents(PLATFORM_PATH . '/views/components/issue-trace-table.php');
$repo = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoIssueRepository.php');
$check('Trace Why/How/Remark 富文本化', str_contains($traceTable, 'renderTraceRich') && str_contains($traceTable, "'trace_why_do'") && str_contains($traceTable, 'rich-editor.js') && str_contains($router, "'trace_why_do'"));
$check('Trace 保存服务端清洗', str_contains($repo, 'RichText::sanitize') && str_contains($repo, "'why_do'") && str_contains($repo, "'how_do'"));
$taskDetail = (string) file_get_contents(PLATFORM_PATH . '/views/pages/task-center-detail.php');
$taskService = (string) file_get_contents(PLATFORM_PATH . '/app/Domain/TaskCenterService.php');
$check('任务 Trace 富文本接入', str_contains($taskDetail, 'richNoUpload') && str_contains($taskDetail, 'rich-editor.php') && str_contains($taskDetail, 'RichText::html') && str_contains($taskService, 'RichText::sanitize'));
$check('任务 Trace 内联资源上传', str_contains($taskDetail, "'/task-center/media/upload'") && str_contains($taskDetail, 'richTaskKey') && str_contains($router, "'/task-center/media/upload'") && str_contains($js, "getAttribute('data-task-key')"));
$messages = (string) file_get_contents(PLATFORM_PATH . '/views/pages/messages.php');
$check('消息正文富文本资源', str_contains($messages, 'richOwnerType') && str_contains($messages, "'/messages/media/upload'") && str_contains($messages, 'RichText::html') && str_contains($router, "'/messages/media/upload'"));
$issueNew = (string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-new.php');
$check('提报问题页 5W2H/描述富文本', substr_count($issueNew, '$renderNewRich(') >= 7 && !str_contains($issueNew, '<textarea') && str_contains($issueNew, 'rich-editor.js'));
$check('问题描述富文本保存/渲染', str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoIssueRepository.php'), 'RichText::sanitize($description') && str_contains((string) file_get_contents(PLATFORM_PATH . '/views/pages/issue-detail.php'), 'RichText::html((string) $issue'));
$rndPages = ['rnd-requirements.php' => 'acceptance_criteria', 'rnd-iterations.php' => 'goal', 'rnd-releases.php' => 'notes', 'rnd-excellence.php' => 'reason'];
$rndOk = true;
foreach ($rndPages as $file => $field) {
    $src = (string) file_get_contents(PLATFORM_PATH . '/views/pages/' . $file);
    if (!str_contains($src, 'rich-editor.php') || preg_match('/<textarea[^>]*name="' . preg_quote($field, '/') . '"/', $src) === 1) { $rndOk = false; }
}
$check('R&D 低风险长文本富文本', $rndOk && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndRepository.php'), 'RichText::sanitize') && str_contains((string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndExcellenceRepository.php'), 'RichText::sanitize'));
$tradePages = ['buyer-orders.php', 'buyer-contracts.php', 'buyer-payments.php'];
$tradeOk = true;
foreach ($tradePages as $file) {
    $src = (string) file_get_contents(PLATFORM_PATH . '/views/pages/' . $file);
    if (!str_contains($src, 'rich-editor.php') || preg_match('/<textarea[^>]*name="note"/', $src) === 1) { $tradeOk = false; }
}
$tradeRepos = ['PdoOrderLifecycleRepository.php', 'PdoContractRepository.php', 'PdoPaymentIntentRepository.php'];
$tradeRepoOk = true;
foreach ($tradeRepos as $file) {
    $src = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/' . $file);
    if (!str_contains($src, 'RichText::sanitize') || !str_contains($src, "RichText::plainText((string) (\$row['note']")) { $tradeRepoOk = false; }
}
$check('交易备注富文本降级', $tradeOk && $tradeRepoOk);
$afterSales = (string) file_get_contents(PLATFORM_PATH . '/views/pages/buyer-after-sales.php');
$afterSalesRepo = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoAfterSalesCaseRepository.php');
$check('售后原因富文本', str_contains($afterSales, 'rich-editor.php') && !preg_match('/<textarea[^>]*name="reason"/', $afterSales) && str_contains($afterSalesRepo, 'RichText::sanitize') && str_contains((string) file_get_contents(PLATFORM_PATH . '/database/152_after_sales_reason_rich.sql'), 'reason_plain'));
$demandView = (string) file_get_contents(PLATFORM_PATH . '/views/pages/demand-center.php');
$demandRepo = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoDemandCenterRepository.php');
$demandTpl = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoDemandTemplateRepository.php');
$check('需求规格富文本', str_contains($demandView, "richName='spec'") && str_contains($demandView, "richName='quality_requirements'") && !preg_match('/<textarea[^>]*name="(spec|quality_requirements)"/', $demandView) && str_contains($demandRepo, 'RichText::sanitize') && str_contains($demandView, 'RichText::html') && str_contains($demandTpl, 'RichText::sanitize'));
$exportRow = Issue5W2H::exportRow(['issue_no' => 'ISS-1'], ['what_issue' => '<p style="color:#f00">红色</p><script>alert(1)</script>'], []);
$check('问题 CSV 富文本转纯文本', isset($exportRow[18]) && str_contains((string) $exportRow[18], '红色') && !str_contains((string) $exportRow[18], '<p'));
$check('任务 Trace 时间线剥离 HTML', !str_contains((string) (TimelineEvent::fromTaskTrace(['entry_type' => 'note', 'body' => '<p>进展</p>', 'created_at' => ''])['description'] ?? ''), '<p>'));
$check('Trace 时间线剥离 HTML', !str_contains((string) (TimelineEvent::fromIssueTrace(['what_item' => 'x', 'why_do' => '<p>原因</p>', 'item_type' => 'action', 'status' => 'doing'])['description'] ?? ''), '<p>'));
$check('编辑器工具栏/资源上传/链接', str_contains($component, 'data-rich-cmd="bold"') && str_contains($component, 'data-rich-color') && str_contains($component, 'data-rich-upload') && str_contains($component, 'data-rich-link'));
$check('编辑器脚本含颜色/字体/资源', str_contains($js, "execCommand('foreColor'") && str_contains($js, "execCommand('fontName'") && str_contains($js, 'insertResource'));
$check('资源上传鉴权路由', str_contains($router, "'/issues/media/upload'") && str_contains($router, "'field', \$fieldKey"));
$check('字段资源迁移 additive', str_contains((string) file_get_contents(PLATFORM_PATH . '/database/148_issue_rich_editor.sql'), 'ADD COLUMN scope') && !preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', (string) file_get_contents(PLATFORM_PATH . '/database/148_issue_rich_editor.sql')));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
