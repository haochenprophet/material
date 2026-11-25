<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$roles = ['buyer' => 10000, 'seller' => 10000, 'enterprise' => 10000, 'merchant' => 10000];
$scenarios = [
    'conservative' => ['online_ratio' => 0.10, 'msg_per_user_min' => 0.2, 'poll_seconds' => 30, 'business_qps_per_1k' => 2],
    'target' => ['online_ratio' => 0.25, 'msg_per_user_min' => 0.5, 'poll_seconds' => 10, 'business_qps_per_1k' => 5],
    'peak' => ['online_ratio' => 0.50, 'msg_per_user_min' => 1.0, 'poll_seconds' => 3, 'business_qps_per_1k' => 8],
];
$totalUsers = array_sum($roles);
$out = ['generated_at' => date('c'), 'users' => $roles, 'total_users' => $totalUsers, 'scenarios' => []];
foreach ($scenarios as $name => $s) {
    $online = (int) round($totalUsers * $s['online_ratio']);
    $msgPerSec = round($online * $s['msg_per_user_min'] / 60, 1);
    $pollConnPerSec = round($online / $s['poll_seconds'], 1);
    $businessQps = round($online / 1000 * $s['business_qps_per_1k'], 1);
    $dbQps = round($pollConnPerSec + $msgPerSec * 3 + $businessQps, 1);
    $wsNodes = (int) ceil($online / 5000);
    $wsNodes = max(2, $wsNodes * 2); // HA
    $out['scenarios'][$name] = [
        'online' => $online,
        'messages_per_sec' => $msgPerSec,
        'poll_requests_per_sec' => $pollConnPerSec,
        'business_qps' => $businessQps,
        'estimated_db_qps' => $dbQps,
        'websocket_nodes_5k_ha' => $wsNodes,
        'redis_shards' => max(2, (int) ceil($msgPerSec / 50000)),
        'mq_partitions' => max(4, (int) ceil($msgPerSec / 5000)),
        'recommendation' => $name === 'peak' ? '需要独立消息网关 + 读写分离 + 分片' : '单集群 + 读写分离可承载，需压测验证',
    ];
}
$out['assumptions'] = ['不是压测结果', '消息/轮询/业务 QPS 为模型假设', '1万/角色是注册用户，不是同时在线', '峰值需以真实压测校准'];
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
