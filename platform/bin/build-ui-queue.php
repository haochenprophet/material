<?php
declare(strict_types=1);

/**
 * 生成 5000 条 Apple 风格 UI 完善任务队列。
 * 输出：docs/UI-5000-QUEUE.md
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$areas = [
    ['设计系统', 300, 'tokens/排版/间距/组件/动效/多端令牌'],
    ['技术与资源', 400, '品类、技术资源、API、文档、搜索'],
    ['商业角色', 500, '买家、卖家、企业、商家、入驻'],
    ['后台与数据', 500, '订单、审核、信用、KYC、支付、佣金、运维'],
    ['品类页面', 1050, '21 品类 × 50 条页面完善'],
    ['BOM 与交易', 500, '上传、匹配、报价、订单、结算'],
    ['多端体验', 1000, '电脑、平板、手机、车机、家电/大屏 × 200'],
    ['服务与支持', 300, '帮助、工单、售后、商家服务'],
    ['可访问性与性能', 250, '键盘、对比度、LCP、CLS、CSS 预算'],
    ['QA 与发布', 200, '回归、截图、文档、发布、回滚'],
];
$sum = array_sum(array_column($areas, 1));
if ($sum !== 5000) { fwrite(STDERR, "面积总数错误：{$sum}\n"); exit(1); }

$actions = [
    '审计现状与截图归档', '定义视觉令牌与组件边界', '重排信息层级', '统一间距与圆角',
    '优化空状态与加载态', '补充键盘焦点与 aria', '移动端断点适配', '车机横屏可读性',
    '家电大屏远距可读性', '深色/浅色对比度检查', '删减重复 CTA', '统一图标与文案',
    '压缩 CSS/图片资源', '补充回归断言', '记录截图与验收证据', '更新文档与任务状态',
];
$device = ['电脑 1440', '平板 1024', '手机 390', '车机 1280×480', '家电/大屏 1920'];

$rows = [];
$n = 0;
$catNames = [];
foreach (MaterialCategory::all() as $c) { $catNames[] = (string) $c['name']; }
$catNames = array_values(array_unique($catNames));

foreach ($areas as [$area, $count, $focus]) {
    for ($i = 1; $i <= $count; $i++) {
        $n++;
        if ($area === '品类页面') {
            $cat = $catNames[($i - 1) % count($catNames)];
            $round = intdiv($i - 1, count($catNames)) + 1;
            $title = $cat . '：' . $actions[($round - 1) % count($actions)] . '（批次 ' . $round . '）';
        } elseif ($area === '多端体验') {
            $d = $device[($i - 1) % count($device)];
            $round = intdiv($i - 1, count($device)) + 1;
            $title = $d . '：' . $actions[($round - 1) % count($actions)] . '（视口 ' . $round . '）';
        } elseif ($area === '设计系统') {
            $title = $actions[($i - 1) % count($actions)] . '：设计系统第 ' . $i . ' 项';
        } elseif ($area === '后台与数据') {
            $title = $actions[($i - 1) % count($actions)] . '：后台/数据第 ' . $i . ' 项';
        } elseif ($area === '商业角色') {
            $title = $actions[($i - 1) % count($actions)] . '：角色/交易第 ' . $i . ' 项';
        } elseif ($area === 'BOM 与交易') {
            $title = $actions[($i - 1) % count($actions)] . '：BOM/交易第 ' . $i . ' 项';
        } elseif ($area === '服务与支持') {
            $title = $actions[($i - 1) % count($actions)] . '：服务第 ' . $i . ' 项';
        } elseif ($area === '可访问性与性能') {
            $title = $actions[($i - 1) % count($actions)] . '：A11y/性能第 ' . $i . ' 项';
        } elseif ($area === 'QA 与发布') {
            $title = $actions[($i - 1) % count($actions)] . '：QA/发布第 ' . $i . ' 项';
        } else {
            $title = $actions[($i - 1) % count($actions)] . '：' . $focus . '第 ' . $i . ' 项';
        }
        $status = $n <= 4 ? 'DONE' : 'PENDING';
        $rows[] = [$n, $area, $title, $status, $focus];
    }
}

$done = count(array_filter($rows, static fn (array $r): bool => $r[3] === 'DONE'));
$md = "# UI 5000 条任务队列\n\n";
$md .= "> 基于 `docs/APPLE-UI-KNOWLEDGE.md`；Apple 仅作设计规律参考，不使用其商标/素材。\n";
$md .= "> 生成时间：2026-11-25；总任务：5000；DONE：{$done}；PENDING：" . (5000 - $done) . "。\n";
$md .= "> 执行方式：按批次推进，每批记录截图/测试/commit；不删除旧代码，不复制 release。\n\n";
$md .= "| ID | 领域 | 任务 | 状态 | 备注 |\n|---|---|---|---|---|\n";
foreach ($rows as $r) {
    $md .= '| UI-' . str_pad((string) $r[0], 4, '0', STR_PAD_LEFT) . ' | ' . $r[1] . ' | ' . str_replace('|', '／', $r[2]) . ' | ' . $r[3] . ' | ' . $r[4] . " |\n";
}
file_put_contents(PLATFORM_PATH . '/docs/UI-5000-QUEUE.md', $md);
echo "总任务：5000 / DONE：{$done} / PENDING：" . (5000 - $done) . PHP_EOL;
echo "输出：" . PLATFORM_PATH . '/docs/UI-5000-QUEUE.md' . PHP_EOL;
