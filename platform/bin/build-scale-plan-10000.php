<?php
declare(strict_types=1);

/**
 * 生成"10 万买家/卖家/商家/企业 + 1000 万物料"的 10,000 条迭代任务队列。
 *
 * 结构：10 个模块 × 10 个功能 × 10 类动作 × 10 个批次 = 10,000 条。
 * 产出：
 *   docs/SCALE-TASK-QUEUE-10000.md      （人读队列 + 汇总）
 *   storage/scale-plan-10000.csv        （机器可读，供 scale-plan-status/mark 使用）
 *
 * 幂等：重复执行会覆盖生成物（生成物为计划文件，不含业务数据）。
 * 用法：php platform/bin/build-scale-plan-10000.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

const SCALE_TOTAL = 10000;
const SCALE_WAVE_SIZE = 250;

/** 动作维度：类型/优先级前缀/验收模板 */
$actions = [
    ['A01', '设计', '设计', '产出设计说明与边界：数据流、表/字段、索引、失败与降级；评审记录入 docs'],
    ['A02', 'DDL', '数据', '迁移文件 additive 可重复执行；php -l/干跑通过；无 DROP/无数据删除'],
    ['A03', '仓储', '后端', '仓储方法有幂等与游标分页；单测覆盖命中/未命中/非法参数'],
    ['A04', '服务', '后端', '领域服务无 SQL 泄漏到页面；错误返回结构化；单测通过'],
    ['A05', 'API', '后端', '接口契约（方法/路径/参数/错误码）落文档；鉴权与限流生效'],
    ['A06', '页面', '前端', '页面可访问（200）、语义结构正确、空态/错态/加载态齐备'],
    ['A07', '交互', '前端', '关键路径可键盘操作；移动 390px 可用；无布局抖动'],
    ['A08', '测试', '测试', '新增测试 ≥ 10 条 PASS；CI 可重复执行；无外部依赖'],
    ['A09', '可观测', '运维', '指标/日志/告警三件套；阈值与处置手册入 docs'],
    ['A10', '文档', '文档', '文档与代码一致；含边界/回滚/验收；链接可达'],
];

/** 10 个模块（模块 => [阶段, 中文名, 10 个功能, 范围模板]） */
$modules = [
    'M01' => ['S1', '数据架构与分片', [
        '分片键与路由', '分片元数据与注册', '跨库引用协议', '全局ID与主键策略', '容量模型与阈值',
        '分区与冷热分层', '读写分离与副本', '一致性与事件', '数据迁移与回滚', '分片观测与巡检',
    ], 'database/ app/Data/ app/Domain/'],
    'M02' => ['S1', '主体与角色', [
        '主体主数据', '买家角色', '卖家角色', '商家角色', '企业主体与资质',
        '角色切换与合并', '成员与权限', 'KYC与实名', '生命周期与冻结', '主体风险与黑名单',
    ], 'database/ app/Domain/ app/Repository/'],
    'M03' => ['S1', '物料主数据 10M', [
        '物料主表与编码', '属性体系与模板', '热属性索引', '类目与品牌', '替代料与关联',
        '去重与合并', '数据质量与校验', '批量导入与对账', '冷热归档', '物料搜索文档',
    ], 'database/ app/Repository/ app/Domain/'],
    'M04' => ['S2', '搜索与发现', [
        '索引构建', '聚合与筛选', '排序与召回', '搜索建议', '企业名录',
        '店铺与商品', 'SEO 落地页', '搜索缓存', '搜索埋点', '降级与兜底',
    ], 'app/Data/ app/Repository/ views/pages/'],
    'M05' => ['S3', '供需与交易', [
        '采购需求', 'RFQ 与报价', '比价与选择', '合同', '订单',
        '支付', '结算分账', '售后', '信用与账期', '交易风控',
    ], 'app/Domain/ app/Repository/ database/'],
    'M06' => ['S3', '库存与履约', [
        '多仓库存', '预占与释放', '批次与效期', '调拨', '履约计划',
        '物流轨迹', '逆向物流', '盘点', '库存预警', '履约SLA',
    ], 'app/Data/ app/Repository/ database/'],
    'M07' => ['S4', '网站与门户', [
        '首页', '企业名录页', '企业详情页', '物料与品类页', '店铺页',
        '买家工作台', '卖家工作台', '商家入驻', '运营后台', '移动端与无障碍',
    ], 'views/pages/ views/components/ public/'],
    'M08' => ['S5', '性能与缓存', [
        '页面与边缘缓存', '慢查询治理', '游标分页', 'Redis 热点', '异步与队列',
        '限流与熔断', '批量接口', '连接池与读副本', '大促容量', '降级预案',
    ], 'app/Data/ app/Infra/ config/'],
    'M09' => ['S5', '安全与合规', [
        '认证与授权', '租户隔离', '敏感数据与脱敏', '审计链', '文件与上传',
        'API 安全', '数据导出与合规', '删除治理', '密钥与依赖', '渗透与修复',
    ], 'app/Security/ app/Storage/ database/'],
    'M10' => ['S6', '可观测与交付', [
        '指标体系', '日志与追踪', '告警', 'SLO', '压测',
        '容量水位', '发布流水线', '回滚演练', '备份恢复', '成本优化',
    ], 'bin/ docs/ config/ storage/'],
];

$rows = [];
$index = 0;
foreach ($modules as $mCode => [$phase, $mLabel, $features, $scope]) {
    foreach ($features as $fi => $feature) {
        $fCode = sprintf('F%02d', $fi + 1);
        foreach ($actions as [$aCode, $aLabel, $aType, $aAccept]) {
            for ($seq = 1; $seq <= 10; $seq++) {
                $index++;
                $id = 'SCALE-' . str_pad((string) $index, 5, '0', STR_PAD_LEFT);
                $wave = (int) ceil($index / SCALE_WAVE_SIZE);
                $priority = $seq <= 3 ? 'P0' : ($seq <= 7 ? 'P1' : 'P2');
                $rows[] = [
                    'id' => $id,
                    'wave' => $wave,
                    'phase' => $phase,
                    'module' => $mCode,
                    'module_label' => $mLabel,
                    'feature_code' => $fCode,
                    'feature' => $feature,
                    'action_code' => $aCode,
                    'action' => $aLabel,
                    'seq' => $seq,
                    'priority' => $priority,
                    'type' => $aType,
                    'status' => 'PENDING',
                    'title' => "{$mLabel} · {$feature} · {$aLabel} · 批次{$seq}/10",
                    'scope' => $scope,
                    'acceptance' => $aAccept,
                ];
            }
        }
    }
}

if (count($rows) !== SCALE_TOTAL) {
    fwrite(STDERR, '生成数量错误：' . count($rows) . '，期望 ' . SCALE_TOTAL . PHP_EOL);
    exit(1);
}

// ------------------------------------------------------------------ CSV
$csvPath = STORAGE_PATH . '/scale-plan-10000.csv';
$fp = fopen($csvPath, 'wb');
if ($fp === false) { fwrite(STDERR, '无法写入 ' . $csvPath . PHP_EOL); exit(1); }
fputcsv($fp, ['id', 'wave', 'phase', 'module', 'module_label', 'feature_code', 'feature',
    'action_code', 'action', 'seq', 'priority', 'type', 'status', 'title', 'scope', 'acceptance'], ',', '"', '');
foreach ($rows as $r) {
    fputcsv($fp, [$r['id'], $r['wave'], $r['phase'], $r['module'], $r['module_label'], $r['feature_code'],
        $r['feature'], $r['action_code'], $r['action'], $r['seq'], $r['priority'], $r['type'], $r['status'],
        $r['title'], $r['scope'], $r['acceptance']], ',', '"', '');
}
fclose($fp);

// ------------------------------------------------------------------ 汇总
$byModule = [];
$byWave = [];
$byType = [];
$byPriority = [];
foreach ($rows as $r) {
    $byModule[$r['module']] = ($byModule[$r['module']] ?? 0) + 1;
    $byWave[$r['wave']] = ($byWave[$r['wave']] ?? 0) + 1;
    $byType[$r['type']] = ($byType[$r['type']] ?? 0) + 1;
    $byPriority[$r['priority']] = ($byPriority[$r['priority']] ?? 0) + 1;
}

$md = [];
$md[] = '# 10,000 条规模迭代任务队列（10万买家/卖家/商家/企业 + 1000万物料）';
$md[] = '';
$md[] = '> 生成器：`php platform/bin/build-scale-plan-10000.php`（幂等，覆盖生成物）';
$md[] = '> 机器可读：`storage/scale-plan-10000.csv`（10,000 行 + 表头）';
$md[] = '> 架构方案：[SCALE-DATA-ARCHITECTURE-100K-10M.md](SCALE-DATA-ARCHITECTURE-100K-10M.md)';
$md[] = '> 状态工具：`php platform/bin/scale-plan-status.php` / `php platform/bin/scale-plan-mark.php --ids=... --status=DONE`';
$md[] = '';
$md[] = '## 口径';
$md[] = '';
$md[] = '```text';
$md[] = '10 模块 × 10 功能 × 10 动作 × 10 批次 = 10,000 条';
$md[] = '每波 250 条 → 40 波；初始状态 PENDING，实施后由 scale-plan-mark.php 标记 DONE';
$md[] = '```';
$md[] = '';
$md[] = '## 模块分布';
$md[] = '';
$md[] = '| 模块 | 名称 | 阶段 | 任务数 |';
$md[] = '|---|---|---|---:|';
foreach ($modules as $mCode => [$phase, $mLabel]) {
    $md[] = "| {$mCode} | {$mLabel} | {$phase} | " . ($byModule[$mCode] ?? 0) . ' |';
}
$md[] = '| **合计** | | | **' . count($rows) . '** |';
$md[] = '';
$md[] = '## 类型 / 优先级分布';
$md[] = '';
$md[] = '| 类型 | 数量 | | 优先级 | 数量 |';
$md[] = '|---|---:|---|---|---:|';
$types = array_keys($byType);
$prios = array_keys($byPriority);
for ($i = 0; $i < max(count($types), count($prios)); $i++) {
    $t = $types[$i] ?? '';
    $p = $prios[$i] ?? '';
    $md[] = '| ' . $t . ' | ' . ($t !== '' ? $byType[$t] : '') . ' | | ' . $p . ' | ' . ($p !== '' ? $byPriority[$p] : '') . ' |';
}
$md[] = '';
$md[] = '## 波次';
$md[] = '';
$md[] = '| 波次 | 任务数 | 区间 |';
$md[] = '|---:|---:|---|';
foreach ($byWave as $w => $c) {
    $from = ($w - 1) * SCALE_WAVE_SIZE + 1;
    $to = $w * SCALE_WAVE_SIZE;
    $md[] = "| W{$w} | {$c} | SCALE-" . str_pad((string) $from, 5, '0', STR_PAD_LEFT) . ' → SCALE-' . str_pad((string) $to, 5, '0', STR_PAD_LEFT) . ' |';
}
$md[] = '';
$md[] = '## 全量任务';
$md[] = '';
$md[] = '| ID | 波次 | 阶段 | 模块 | 功能 | 动作 | 优先级 | 类型 | 状态 | 任务 | 范围 | 验收 |';
$md[] = '|---|---:|---|---|---|---|---|---|---|---|---|---|';
foreach ($rows as $r) {
    $md[] = '| ' . $r['id'] . ' | ' . $r['wave'] . ' | ' . $r['phase'] . ' | ' . $r['module'] . ' '
        . $r['module_label'] . ' | ' . $r['feature_code'] . ' ' . $r['feature'] . ' | ' . $r['action_code'] . ' '
        . $r['action'] . ' | ' . $r['priority'] . ' | ' . $r['type'] . ' | ' . $r['status'] . ' | '
        . $r['title'] . ' | ' . $r['scope'] . ' | ' . $r['acceptance'] . ' |';
}
$mdPath = PLATFORM_PATH . '/docs/SCALE-TASK-QUEUE-10000.md';
file_put_contents($mdPath, implode("\n", $md) . "\n");

echo 'rows:        ' . count($rows) . PHP_EOL;
echo 'csv:         ' . $csvPath . ' (' . number_format((int) filesize($csvPath)) . ' B)' . PHP_EOL;
echo 'md:          ' . $mdPath . ' (' . number_format((int) filesize($mdPath)) . ' B)' . PHP_EOL;
echo 'waves:       ' . count($byWave) . ' × ' . SCALE_WAVE_SIZE . PHP_EOL;
echo 'modules:     ' . count($byModule) . PHP_EOL;
echo 'initial:     DONE 0 / PENDING ' . count($rows) . PHP_EOL;
exit(0);
