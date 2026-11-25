<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$out = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-TASK-QUEUE-50000.md';
$categories = [
    ['DBO-SCHEMA', '结构/索引/范式/数据类型', 7000, ['字段类型收敛', '联合索引复核', '冗余索引清理', '主键/自增策略', '约束与默认值', '冷热字段拆分', '字符集/排序规则', '表膨胀检查']],
    ['DBO-QUERY', '查询重写/执行计划', 6000, ['EXPLAIN 复核', '覆盖索引', '深分页改写', '子查询消除', 'JOIN 顺序', '聚合下推', 'LIKE 前缀优化', '排序消除']],
    ['DBO-CONC', '连接池/并发/锁', 5000, ['ProxySQL 路由', '连接池上限', '行锁拆分', '死锁重试', '热点行削峰', '短事务化', '队列削峰', '限流']],
    ['DBO-CACHE', '缓存/读写分离', 5000, ['Redis 键设计', '缓存穿透保护', '缓存一致性', '只读副本路由', '热点预热', 'TTL 策略', '缓存击穿', '降级']],
    ['DBO-PART', '分区/分片/归档/50M', 5000, ['时间分区', 'hash 分片', '归档策略', '冷热分层', '分片键选择', '跨分片查询', '全局 ID', '扩容演练']],
    ['DBO-TX', '事务/一致性/幂等', 5000, ['隔离级别', '事务边界', '幂等键', '唯一约束', '库存守恒', '对账', '补偿', '回滚演练']],
    ['DBO-SEC', '权限/审计/安全', 5000, ['最小权限', '账号分离', '审计日志', 'SQL 注入', '传输加密', '备份加密', '敏感字段', '权限复核']],
    ['DBO-VIEW', '视图/事件/汇总表', 4000, ['汇总表', '物化视图替代', '事件刷新', '增量汇总', '视图下推', 'KPI 快照', 'TTL 清理', '一致性校验']],
    ['DBO-OBS', '监控/容量/压测', 4000, ['慢查询采集', 'QPS/连接监控', '缓冲池命中', '锁等待', '压测脚本', '容量水位', '告警', '火焰图']],
    ['DBO-OPS', '迁移/回滚/演练', 4000, ['在线 DDL', '备份校验', '迁移窗口', '回滚脚本', '灰度切流', '数据校验', '故障演练', '文档']],
];
$tables = ['sc_inventory_lot', 'sc_inventory_txn', 'sc_project_event', 'sc_demand', 'sc_shortage', 'sc_allocation', 'sc_quote', 'sc_contract', 'sc_bom_line', 'sc_material', 'sales_order', 'payment', 'stock_txn', 'legacy_part', 'material', 'listing'];
$priorities = ['P0', 'P0', 'P1', 'P1', 'P1', 'P2'];

$lines = [];
$lines[] = '# 数据库优化任务队列（50,000 条）';
$lines[] = '';
$lines[] = '> 目标：1,000,000 在线、50,000,000 行、200,000 QPS。单机 MySQL 无法直接保证，任务按架构/索引/查询/缓存/分片/事务/安全/视图/运维分层。';
$lines[] = '> 状态初始：DONE 0 / PENDING 50,000。执行后使用 `bin/db-opt-mark.php` 更新。';
$lines[] = '';
$lines[] = '| ID | 领域 | 优先级 | 目标/动作 | 状态 |';
$lines[] = '|---|---|---|---|---|';
$id = 0;
$catIdx = 0;
foreach ($categories as [$catCode, $catName, $count, $actions]) {
    for ($i = 0; $i < $count; $i++) {
        $id++;
        $action = $actions[$i % count($actions)];
        $table = $tables[$i % count($tables)];
        $priority = $priorities[$i % count($priorities)];
        $target = $table . ' · ' . $action . ' · 批次 ' . str_pad((string) (intdiv($i, 100) + 1), 3, '0', STR_PAD_LEFT);
        $lines[] = sprintf('| DBO-%05d | %s | %s | %s | PENDING |', $id, $catName, $priority, $target);
    }
    $catIdx++;
}
file_put_contents($out, implode(PHP_EOL, $lines) . PHP_EOL);
echo 'generated: ' . $out . ' rows=' . $id . ' bytes=' . filesize($out) . PHP_EOL;
