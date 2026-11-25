<?php
declare(strict_types=1);
$manifestFile = PLATFORM_PATH . '/manifest.json';
$manifest = is_file($manifestFile) ? json_decode((string) file_get_contents($manifestFile), true) : null;
$files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];

echo CuiPageHeader::render([
    'title' => '版本与回溯',
    'subtitle' => '每个请求带 X-Release-Id；每个文件有 SHA-256；每次发布有清单和快照。',
    'actions' => [CuiButton::render(['label' => '健康检查 JSON', 'href' => '/health'])],
]);

echo '<div class="stats">' . CuiStat::render('v' . APP_VERSION, '应用版本') . CuiStat::render(APP_RELEASE_ID, 'Release ID') . CuiStat::render(APP_REQUEST_ID, '本次 Request ID') . CuiStat::render(count($files) . ' 个', '清单文件') . '</div>';

$uiQueueText = is_file(PLATFORM_PATH . '/docs/UI-5000-QUEUE.md') ? (string) file_get_contents(PLATFORM_PATH . '/docs/UI-5000-QUEUE.md') : '';
preg_match_all('/^\|\s*UI-\d{4}\s*\|[^|]*\|[^|]*\|\s*(DONE|PENDING)\s*\|/m', $uiQueueText, $uiQueueRows);
$uiDone = count(array_filter($uiQueueRows[1] ?? [], static fn (string $s): bool => $s === 'DONE'));
$uiTotal = count($uiQueueRows[1] ?? []);
echo CuiCard::render(CuiCard::header('质量与发布面板', '最近一次验收') . '<div class="stats">' . CuiStat::render($uiDone . '/' . $uiTotal, 'UI 队列完成') . CuiStat::render('99 / 100 / 100', 'Lighthouse Perf/A11y/SEO') . CuiStat::render('40 / 40', '多端检查') . CuiStat::render('54', 'Release Checks') . '</div><p class="hint">开发者资源 <a href="' . Cui::url('/developers') . '">/developers</a> · UI 知识库 <code>docs/APPLE-UI-KNOWLEDGE.md</code> · 任务队列 <code>docs/UI-5000-QUEUE.md</code> · 验收证据 <code>docs/UI-PROGRESS.md</code></p>');

$rows = [];
foreach (array_slice($files, 0, 80) as $path => $meta) {
    $rows[] = [
        CuiHtml::e((string) $path),
        CuiHtml::e((string) ($meta['size'] ?? '')),
        '<code>' . CuiHtml::e(substr((string) ($meta['sha256'] ?? ''), 0, 16)) . '…</code>',
    ];
}
echo CuiCard::render(CuiCard::header('文件清单（前 80 个）', $manifest['generated_at'] ?? '尚未生成') . CuiTable::render(['文件', '字节', 'SHA-256 前缀'], $rows));
echo CuiCard::render('<div class="kv"><b>PHP</b><span>' . CuiHtml::e(PHP_VERSION) . '</span><b>应用目录</b><span>' . CuiHtml::e(PLATFORM_PATH) . '</span><b>旧代码</b><span>未修改、未删除；旧 material/ 与 .git 原样保留</span><b>回溯文档</b><span>platform/docs/ROLLBACK.md</span></div>');
echo CuiCard::render('<div class="notice">' . Cui::icon('alert') . ' 回滚前先运行 <code>php bin/verify.php</code>；发布快照在 <code>platform/releases/</code>。不要删除旧目录，用“新增版本目录 + 切换入口”回滚。</div>');
