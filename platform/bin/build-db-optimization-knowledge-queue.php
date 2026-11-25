<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$out = PLATFORM_PATH . '/docs/DB-OPTIMIZATION-KNOWLEDGE-QUEUE-50000.md';

$tables = [
    'sc_project', 'sc_project_event', 'sc_demand', 'sc_inventory_lot', 'sc_inventory_txn',
    'sc_inspection', 'sc_production_order', 'sc_material_issue', 'sc_quote', 'sc_quote_line',
    'sc_alternative', 'sc_shortage', 'sc_allocation', 'sc_forecast', 'sc_contract',
    'sc_bom', 'sc_bom_line', 'sc_customer', 'sc_contact', 'sc_opportunity',
    'sc_supplier', 'sc_supplier_qualification', 'sc_material',
    'sales_order', 'payment', 'stock_txn', 'legacy_part', 'material', 'listing', 'user', 'quote', 'project',
];

$domains = [
    ['schema', '结构设计与数据类型', 4000, [
        ['数据类型收敛', '审计字段类型/长度/精度，输出变更方案', '通过 information_schema 校验，不直接改生产', 'AUDIT'],
        ['范式/反范式', '识别宽表与重复字段，评估拆分/冗余读模型', '输出依赖关系与回滚方案', 'AUDIT'],
        ['主键与自增', '检查自增溢出、热点主键、UUID 随机写', '输出主键策略建议', 'AUDIT'],
        ['约束与默认值', '检查 NOT NULL/CHECK/FK/默认值完整性', '约束缺口清单', 'AUDIT'],
        ['字符集/排序规则', '检查 utf8mb4/排序规则不一致', '统一方案', 'AUDIT'],
        ['冷热字段拆分', '识别大字段/低频字段，设计垂直拆分', '拆分方案与收益估算', 'CONTROLLED'],
    ]],
    ['index', '索引工程与统计信息', 4000, [
        ['联合索引复核', '按查询模式复核最左前缀/选择性/覆盖', 'EXPLAIN 使用目标索引', 'AUDIT'],
        ['覆盖索引', '为高频只读查询设计覆盖索引', 'EXPLAIN Extra 含 Using index', 'INDEX_DDL'],
        ['冗余/重复索引', '识别前缀重复与低选择性索引', '保留/删除清单与回滚', 'AUDIT'],
        ['索引统计', '检查 cardinality/直方图/过期统计', 'ANALYZE/直方图方案', 'AUDIT'],
        ['函数/前缀索引', '评估函数索引、前缀索引、降序索引', '索引方案与测试', 'INDEX_DDL'],
        ['索引维护', '检查碎片、页分裂、在线重建', '维护窗口与脚本', 'CONTROLLED'],
    ]],
    ['query', '查询重写与执行计划', 4000, [
        ['EXPLAIN 复核', '检查 type/key/rows/filtered/Extra', '执行计划符合预期', 'AUDIT'],
        ['深分页改写', '延迟关联/游标分页替代 LIMIT OFFSET', 'P95 延迟改善', 'CONTROLLED'],
        ['子查询/派生表', '消除相关子查询，改为 JOIN/临时汇总', '计划无 DEPENDENT SUBQUERY', 'CONTROLLED'],
        ['JOIN 顺序', '检查驱动表、被驱动表索引与 BKA', '被驱动表命中索引', 'AUDIT'],
        ['聚合下推', '把聚合下推到索引/汇总表', '扫描行数下降', 'CONTROLLED'],
        ['LIKE/排序优化', '前缀 LIKE、排序消除、索引排序', '避免 filesort/temporary', 'AUDIT'],
    ]],
    ['tx', '事务、锁与一致性', 3500, [
        ['隔离级别', '核对 RC/RR 与业务一致性要求', '隔离级别与异常场景清单', 'AUDIT'],
        ['事务边界', '缩短事务、避免事务内远程调用', '事务时长/锁等待基线', 'AUDIT'],
        ['行锁/间隙锁', '检查热点行、范围锁、死锁日志', '死锁率/锁等待下降', 'AUDIT'],
        ['幂等键', '检查唯一幂等键与重复请求处理', '重复写入为 0', 'AUDIT'],
        ['库存/余额守恒', '检查 reserved<=quantity、对账规则', '不变量校验通过', 'AUDIT'],
        ['唯一约束/外键', '检查业务唯一性与 FK 缺口', '约束清单', 'AUDIT'],
    ]],
    ['innodb', 'InnoDB 存储与缓冲', 3000, [
        ['Buffer Pool', '检查命中率、脏页、实例数、预热', '命中率目标与配置方案', 'AUDIT'],
        ['Redo/Undo', '检查 redo 容量、undo 膨胀、长事务', '容量/清理方案', 'AUDIT'],
        ['Doublewrite/Flush', '检查双写、flush 方法、IO 能力', '耐久性与 IO 方案', 'AUDIT'],
        ['表空间/页', '检查独立表空间、压缩、页大小', '存储布局方案', 'AUDIT'],
        ['行格式/大字段', '检查 DYNAMIC/COMPRESSED/LOB 页外存储', '行格式建议', 'AUDIT'],
        ['临时表/排序', '检查磁盘临时表、sort/join buffer', '临时表落盘率下降', 'AUDIT'],
    ]],
    ['conn', '连接、并发与连接池', 3000, [
        ['连接池', 'ProxySQL/应用池/长连接复用', '连接复用率/池上限', 'INFRA'],
        ['max_connections', '按内存/线程/池评估上限', '连接水位与告警', 'INFRA'],
        ['线程池/线程缓存', '线程创建、thread_cache、并发模型', '线程创建速率下降', 'INFRA'],
        ['热点行削峰', '队列/批量/分段更新', '热点行等待下降', 'CONTROLLED'],
        ['锁等待/超时', 'innodb_lock_wait_timeout、重试', '锁等待 P99 达标', 'AUDIT'],
        ['限流/熔断', '应用与代理层限流、降级', '过载保护演练', 'INFRA'],
    ]],
    ['repl', '复制、高可用与读写分离', 2500, [
        ['主从/MGR', '部署 MGR 或异步复制，评估切换', 'RPO/RTO 达标', 'INFRA'],
        ['GTID/binlog', 'GTID、ROW 格式、binlog 过期', '复制一致性通过', 'INFRA'],
        ['复制延迟', '监控 Seconds_Behind_Source，限流大事务', '延迟 P95 达标', 'INFRA'],
        ['读写分离', '只读副本路由与一致性读', '读副本流量比例', 'INFRA'],
        ['故障切换', '主库故障、VIP/DNS、应用重连', '切换演练通过', 'INFRA'],
        ['副本一致性', 'pt-table-checksum/校验和', '差异为 0', 'INFRA'],
    ]],
    ['cache', '缓存与热点数据', 2500, [
        ['Redis 键设计', '物料/项目/库存摘要键与 TTL', '命中率 ≥90%', 'INFRA'],
        ['缓存穿透', '空值缓存/布隆过滤器', '穿透请求下降', 'INFRA'],
        ['缓存一致性', '更新顺序、失效、版本号', '不一致窗口可控', 'CONTROLLED'],
        ['热点预热', '大促/启动预热、热点探测', '冷启动 P95 达标', 'INFRA'],
        ['缓存击穿/雪崩', '互斥重建、TTL 抖动、降级', '故障演练通过', 'INFRA'],
        ['本地缓存', 'APCu/进程缓存与一致性', '命中率/失效方案', 'APP_CODE'],
    ]],
    ['part', '分区、分片、归档与 50M', 3000, [
        ['时间分区', '按 created_at 月/年分区', '分区裁剪生效', 'CONTROLLED'],
        ['Hash 分片', '按 project/buyer/material hash 分片', '跨片查询可控', 'INFRA'],
        ['分片键', '选择高基数、均匀、业务局部键', '倾斜率 <10%', 'AUDIT'],
        ['全局 ID', '雪花/段号/ULID 方案', '唯一且有序', 'CONTROLLED'],
        ['历史归档', '冷热分层、归档表/只读库', '主表行数下降', 'CONTROLLED'],
        ['扩容演练', '分片扩容、双写、迁移校验', '扩容演练通过', 'INFRA'],
    ]],
    ['sec', '安全、权限与合规', 3000, [
        ['最小权限', '应用/只读/迁移账号分离', '无 SUPER/GRANT/FILE', 'CONTROLLED'],
        ['账号安全', 'caching_sha2、TLS、来源网段', 'TLS 强制', 'CONTROLLED'],
        ['审计日志', 'audit_log/慢查询/错误日志集中', '审计可追溯', 'INFRA'],
        ['SQL 注入', '参数化查询/ORM 审计', '注入扫描通过', 'AUDIT'],
        ['敏感字段', '手机/邮箱/金额脱敏与加密', '脱敏规则覆盖', 'CONTROLLED'],
        ['备份加密', '备份加密、密钥分离', '恢复演练通过', 'INFRA'],
    ]],
    ['backup', '备份与容灾', 2000, [
        ['全量备份', 'XtraBackup/mysqldump 策略', 'RPO/RTO 达标', 'INFRA'],
        ['增量/binlog', 'binlog 归档与 PITR', 'PITR 演练通过', 'INFRA'],
        ['恢复演练', '异机恢复、校验、计时', '恢复成功率 100%', 'INFRA'],
        ['备份校验', 'checksum/表数/关键行数', '校验通过', 'AUDIT'],
        ['异地容灾', '异地副本/对象存储', '灾难切换演练', 'INFRA'],
        ['保留策略', '保留周期、销毁、合规', '策略文档', 'AUDIT'],
    ]],
    ['obs', '监控、容量与压测', 3000, [
        ['慢查询', 'slow log、pt-query-digest、Top SQL', '慢查询清单', 'AUDIT'],
        ['QPS/连接', 'QPS/TPS/连接/线程/错误率', '监控面板', 'AUDIT'],
        ['缓冲池/IO', '命中率、脏页、IOPS、延迟', '水位告警', 'AUDIT'],
        ['锁等待', 'performance_schema/sys 锁分析', '锁等待 Top', 'AUDIT'],
        ['压测', 'mysqlslap/sysbench/真实数据分布', 'P95/P99 报告', 'AUDIT'],
        ['容量水位', '磁盘/连接/CPU/内存预测', '扩容阈值', 'AUDIT'],
    ]],
    ['ddl', '在线 DDL、迁移与回滚', 2500, [
        ['在线 DDL', 'ALGORITHM=INPLACE/INSTANT、锁级别', 'DDL 不阻塞写入', 'CONTROLLED'],
        ['gh-ost/pt-osc', '大表变更工具与限流', '变更窗口通过', 'CONTROLLED'],
        ['迁移窗口', '灰度/双写/切读/回滚', '回滚演练通过', 'CONTROLLED'],
        ['数据校验', '行数/校验和/抽样比对', '差异为 0', 'AUDIT'],
        ['回滚脚本', '备份/反向 DDL/切回', '回滚可用', 'CONTROLLED'],
        ['发布门禁', 'schema 变更审批与 manifest', '门禁通过', 'AUDIT'],
    ]],
    ['view', '视图、事件与汇总表', 2000, [
        ['汇总表', '库存/项目/KPI 汇总与增量刷新', '刷新延迟可控', 'CONTROLLED'],
        ['物化视图替代', '汇总表 + 事件/定时任务', '查询命中汇总表', 'CONTROLLED'],
        ['事件刷新', '每 5 分钟刷新、失败重试', '事件 ENABLED', 'AUDIT'],
        ['视图下推', '视图查询下推与索引使用', 'EXPLAIN 命中索引', 'AUDIT'],
        ['KPI 快照', '日报/小时报、保留策略', '快照可追溯', 'CONTROLLED'],
        ['一致性校验', '汇总与明细对账', '差异为 0', 'AUDIT'],
    ]],
    ['app', '应用访问与数据一致性', 2500, [
        ['N+1 查询', 'ORM 预加载/批量查询', 'SQL 次数下降', 'APP_CODE'],
        ['批处理', '批量插入/更新、分片提交', '批大小与锁时长', 'APP_CODE'],
        ['事务边界', '应用事务、重试、幂等', '重复请求幂等', 'APP_CODE'],
        ['连接生命周期', '请求级连接、超时、重连', '连接泄漏为 0', 'APP_CODE'],
        ['预编译语句', 'prepared statement/参数化', '注入风险下降', 'APP_CODE'],
        ['读写分离一致性', '写后读、会话粘滞', '一致性窗口可控', 'APP_CODE'],
    ]],
    ['mysql8', 'MySQL 8.0 特性与优化器', 2000, [
        ['不可见索引', '灰度验证索引、INVISIBLE 切换', '索引验证通过', 'CONTROLLED'],
        ['直方图', '列统计直方图与选择性', '计划稳定', 'AUDIT'],
        ['降序/函数索引', '排序与表达式查询优化', '计划命中', 'INDEX_DDL'],
        ['CTE/窗口函数', '复杂报表改写', '临时表/扫描下降', 'CONTROLLED'],
        ['资源组', '按业务限制 CPU', '资源隔离验证', 'INFRA'],
        ['原子 DDL/Clone', 'DDL 原子性、Clone 插件', '迁移演练', 'INFRA'],
    ]],
    ['tenant', '多租户与数据分布', 1750, [
        ['租户隔离', '按 tenant_id 过滤与索引', '无跨租户泄漏', 'CONTROLLED'],
        ['租户分片', '大租户独立库/表', '隔离与成本平衡', 'INFRA'],
        ['数据分布', '读多写少/写热点/冷热', '分片键倾斜 <10%', 'AUDIT'],
        ['跨租户查询', '汇总/报表隔离', '权限与性能达标', 'AUDIT'],
        ['配额/限流', '租户级 QPS/连接/存储配额', '超限保护', 'INFRA'],
    ]],
    ['ops', '运维、容量与成本', 1750, [
        ['容量规划', 'CPU/内存/磁盘/连接/IOPS', '12 个月容量模型', 'AUDIT'],
        ['成本优化', '实例规格/存储/备份成本', '单位 QPS 成本', 'AUDIT'],
        ['变更管理', '窗口/审批/回滚/演练', '变更成功率', 'AUDIT'],
        ['故障演练', '主库/副本/磁盘/网络故障', 'RTO 达标', 'INFRA'],
        ['SLO', '可用性/延迟/错误率目标', 'SLO 报表', 'AUDIT'],
        ['文档与交接', 'Runbook/拓扑/账号', '可交接', 'AUDIT'],
    ]],
];

$id = 0;
$rows = [];
$domainCounts = [];
$modeCounts = [];
foreach ($domains as [$code, $name, $count, $subs]) {
    for ($i = 0; $i < $count; $i++) {
        $id++;
        $sub = $subs[$i % count($subs)];
        $table = $tables[($id + $i) % count($tables)];
        $priority = ['P0', 'P0', 'P1', 'P1', 'P2'][$i % 5];
        $task = $sub[0] . '：' . $sub[1] . '；目标 ' . $table;
        $accept = $sub[2];
        $mode = $sub[3];
        $domainCounts[$name] = ($domainCounts[$name] ?? 0) + 1;
        $modeCounts[$mode] = ($modeCounts[$mode] ?? 0) + 1;
        $rows[] = sprintf('| DBX-%05d | %s | %s | %s | %s | %s | %s | PENDING |', $id, $name, $sub[0], $priority, $mode, $table, $task . '；验收：' . $accept);
    }
}
$lines = [];
$lines[] = '# 数据库全面优化知识任务队列 V2（50,000 条）';
$lines[] = '';
$lines[] = '> 目标：1,000,000 在线、50,000,000 行、200,000 QPS。任务按 18 个知识域/执行方式分层；本条队列是**规划与执行队列**，状态 PENDING 不代表已实施。';
$lines[] = '> 执行方式：AUDIT=只读审计；INDEX_DDL=可回滚索引/DDL；CONTROLLED=受控变更；INFRA=需外部基础设施；APP_CODE=应用层改造。';
$lines[] = '> 状态初始：DONE 0 / PENDING 50,000。队列与 `DB-OPTIMIZATION-KNOWLEDGE-MATRIX.md` 配套使用。';
$lines[] = '';
$lines[] = '## 分类统计';
$lines[] = '';
$lines[] = '| 知识域 | 任务数 |';
$lines[] = '|---|---:|';
foreach ($domainCounts as $name => $n) { $lines[] = '| ' . $name . ' | ' . number_format($n) . ' |'; }
$lines[] = '| **合计** | **' . number_format($id) . '** |';
$lines[] = '';
$lines[] = '## 执行方式统计';
$lines[] = '';
$lines[] = '| 方式 | 任务数 |';
$lines[] = '|---|---:|';
foreach ($modeCounts as $mode => $n) { $lines[] = '| ' . $mode . ' | ' . number_format($n) . ' |'; }
$lines[] = '';
$lines[] = '## 任务明细';
$lines[] = '';
$lines[] = '| ID | 知识域 | 子域 | 优先级 | 执行方式 | 目标对象 | 动作/验收 | 状态 |';
$lines[] = '|---|---|---|---|---|---|---|---|';
$lines = array_merge($lines, $rows);
file_put_contents($out, implode(PHP_EOL, $lines) . PHP_EOL);
echo 'generated=' . $out . PHP_EOL;
echo 'rows=' . $id . ' bytes=' . filesize($out) . PHP_EOL;
echo 'domains=' . count($domainCounts) . ' modes=' . json_encode($modeCounts, JSON_UNESCAPED_UNICODE) . PHP_EOL;
