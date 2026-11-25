<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$out = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-QUEUE-10000.md';
$tables = ['sc_project','sc_project_event','sc_demand','sc_inventory_lot','sc_inventory_txn','sc_inspection','sc_production_order','sc_material_issue','sc_quote','sc_quote_line','sc_alternative','sc_shortage','sc_allocation','sc_forecast','sc_contract','sc_bom','sc_bom_line','sc_customer','sc_contact','sc_opportunity','sc_supplier','sc_supplier_qualification','sc_material','sales_order','payment','stock_txn','legacy_part','material','listing','user','quote','project'];

$domains = [
    ['结构/数据类型审计', 1000, [
        ['字段类型/精度', '检查字段类型、长度、精度、NULL/默认值；输出变更建议'],
        ['主键/自增', '检查主键、自增容量、热点写入、UUID 随机写'],
        ['约束完整性', '检查 NOT NULL/CHECK/FK/唯一约束缺口'],
        ['字符集/排序', '检查 utf8mb4/排序规则一致性与索引长度'],
        ['冷热字段', '识别大字段/低频字段，评估垂直拆分'],
    ], 'AUDIT'],
    ['索引/统计审计', 1000, [
        ['联合索引', '按查询模式复核最左前缀、选择性、覆盖'],
        ['冗余索引', '识别前缀重复、低选择性、未使用索引'],
        ['索引统计', '检查 cardinality/统计信息/直方图'],
        ['覆盖索引', '评估只读高频查询的覆盖索引'],
        ['索引维护', '检查页分裂/碎片/在线重建窗口'],
    ], 'AUDIT'],
    ['查询/执行计划审计', 1000, [
        ['EXPLAIN', '检查 type/key/rows/filtered/Extra'],
        ['深分页', '审计 LIMIT OFFSET 与延迟关联/游标分页'],
        ['JOIN/子查询', '检查驱动表、索引、相关子查询'],
        ['排序/临时表', '检查 filesort/temporary/磁盘临时表'],
        ['聚合/窗口', '检查聚合下推/CTE/窗口函数计划'],
    ], 'AUDIT'],
    ['事务/锁/一致性审计', 1000, [
        ['隔离级别', '核对 RC/RR 与业务异常场景'],
        ['事务边界', '扫描长事务/事务内远程调用'],
        ['行锁/间隙锁', '检查热点行、范围锁、死锁日志'],
        ['幂等/唯一约束', '检查重复请求与幂等键'],
        ['库存/余额守恒', '校验 reserved<=quantity、对账规则'],
    ], 'AUDIT'],
    ['InnoDB/缓冲/IO审计', 1000, [
        ['Buffer Pool', '命中率/脏页/实例数/预热'],
        ['Redo/Undo', '容量/长事务/undo 膨胀'],
        ['Doublewrite/Flush', '双写/刷盘/IO 能力'],
        ['表空间/行格式', '独立表空间/压缩/LOB 页外存储'],
        ['临时表/排序', 'tmp_table_size/磁盘临时表'],
    ], 'AUDIT'],
    ['连接/并发审计', 1000, [
        ['连接水位', 'max_connections/Threads_connected/Aborted'],
        ['连接池', '评估 ProxySQL/应用连接池复用'],
        ['热点行', '识别热点更新与锁等待'],
        ['限流/熔断', '评估应用/代理层限流降级'],
        ['锁等待', 'performance_schema/sys 锁分析'],
    ], 'AUDIT'],
    ['安全/权限审计', 1000, [
        ['最小权限', '检查 SUPER/GRANT/DROP/FILE'],
        ['账号分离', '应用/只读/迁移账号边界'],
        ['TLS/认证', 'TLS、caching_sha2、来源网段'],
        ['SQL 注入', '参数化查询/ORM 审计'],
        ['敏感数据', '脱敏/加密/备份加密'],
    ], 'AUDIT'],
    ['视图/事件/汇总审计', 1000, [
        ['视图', '检查视图下推/索引使用/权限'],
        ['事件', '检查 event_scheduler/刷新/失败重试'],
        ['汇总表', '检查汇总与明细一致性/延迟'],
        ['KPI 快照', '检查保留策略/查询性能'],
        ['物化替代', '评估汇总表+事件替代物化视图'],
    ], 'AUDIT'],
    ['备份/监控/容量审计', 1000, [
        ['备份', '全量/增量/binlog/PITR 覆盖'],
        ['恢复', '恢复演练/校验/计时'],
        ['慢查询', 'slow log/Top SQL/扫描行数'],
        ['容量', '磁盘/连接/CPU/内存水位'],
        ['压测', 'mysqlslap/真实数据分布基线'],
    ], 'AUDIT'],
    ['50M/分片/读写分离方案', 1000, [
        ['时间分区', '按 created_at 设计分区与裁剪'],
        ['Hash 分片', '分片键/倾斜/跨片查询'],
        ['归档', '冷热分层/归档表/只读库'],
        ['读写分离', '只读副本/延迟/写后读'],
        ['容量模型', '50M 行磁盘/索引/备份空间估算'],
    ], 'PLAN'],
];

$id = 0; $rows = []; $domainCounts = [];
foreach ($domains as [$domain, $count, $subs, $mode]) {
    for ($i = 0; $i < $count; $i++) {
        $id++;
        $sub = $subs[$i % count($subs)];
        $table = $tables[($i + $id) % count($tables)];
        $priority = ['P0','P0','P1','P1','P2'][$i % 5];
        $rows[] = sprintf('| DB1-%05d | %s | %s | %s | %s | %s | %s；验收：形成可复核结论/方案 | PENDING |',
            $id, $domain, $sub[0], $priority, $mode, $table, $sub[1]);
        $domainCounts[$domain] = ($domainCounts[$domain] ?? 0) + 1;
    }
}
$lines = [];
$lines[] = '# 数据库优化 10,000 任务队列（审计/方案层）';
$lines[] = '';
$lines[] = '> 范围：10 个知识域 × 1,000 = 10,000 条。AUDIT 为只读核查，PLAN 为容量/分片/副本方案；不含未授权的基础设施安装或不可逆变更。';
$lines[] = '> 目标仍为 1M 在线 / 50M 行 / 200k QPS；本队列只关闭可审计/可方案化部分，不把单机数字冒充目标容量。';
$lines[] = '> 状态：DONE 0 / PENDING 10,000。执行工具：`bin/db1-runner.php`；状态：`bin/db1-queue-status.php`。';
$lines[] = '';
$lines[] = '## 分类统计';
$lines[] = '';
$lines[] = '| 知识域 | 任务数 | 执行方式 |';
$lines[] = '|---|---:|---|';
foreach ($domainCounts as $d => $n) {
    $mode = '';
    foreach ($domains as [$dn, $dc, $ds, $dm]) { if ($dn === $d) { $mode = $dm; } }
    $lines[] = '| ' . $d . ' | ' . number_format($n) . ' | ' . $mode . ' |';
}
$lines[] = '| **合计** | **10,000** | |';
$lines[] = '';
$lines[] = '## 任务明细';
$lines[] = '';
$lines[] = '| ID | 知识域 | 子域 | 优先级 | 执行方式 | 目标对象 | 动作/验收 | 状态 |';
$lines[] = '|---|---|---|---|---|---|---|---|';
$lines = array_merge($lines, $rows);
file_put_contents($out, implode(PHP_EOL, $lines) . PHP_EOL);
echo 'generated=' . $out . ' rows=' . $id . ' bytes=' . filesize($out) . PHP_EOL;
