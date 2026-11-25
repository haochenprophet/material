<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$material = dirname(PLATFORM_PATH);
$run = static function (string $cmd) use ($material): string {
    $out = []; $code = 0;
    exec('git -C ' . escapeshellarg($material) . ' ' . $cmd . ' 2>&1', $out, $code);
    return trim(implode(PHP_EOL, $out));
};
$branch = $run('rev-parse --abbrev-ref HEAD');
$head = $run('rev-parse --short HEAD');
$tags = array_values(array_filter(explode(PHP_EOL, $run('tag --sort=-creatordate')), static fn(string $t): bool => $t !== ''));
$currentTag = $run('describe --tags --abbrev=0');
$previous = '';
foreach ($tags as $i => $tag) {
    if ($tag === $currentTag && isset($tags[$i + 1])) { $previous = $tags[$i + 1]; break; }
}
if ($previous === '' && count($tags) > 1) { $previous = $tags[1]; }
$plan = [
    'generated_at' => date('c'),
    'branch' => $branch,
    'head' => $head,
    'current_tag' => $currentTag,
    'previous_tag' => $previous,
    'version' => APP_VERSION,
    'rollback_steps' => [
        '1. 确认故障与影响范围，停止新流量/发布',
        '2. 选择 previous_tag 或已知稳定 commit',
        '3. 核对 backup-create 最新备份与 SHA-256',
        '4. 在隔离实例验证回滚版本',
        '5. 人工确认后切换发布目录/容器镜像',
        '6. 运行 verify.php + release-check.php',
        '7. 观察错误率/延迟/业务指标，决定继续或回退',
    ],
    'commands_preview' => [
        'git switch --detach ' . ($previous !== '' ? $previous : '<stable-tag>'),
        'php platform/bin/verify.php',
        'php platform/bin/release-check.php',
    ],
    'executed' => false,
    'requires_human_confirmation' => true,
    'notes' => '只生成计划，不执行切换/删除；生产回滚需人工确认与备份。',
];
echo json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
