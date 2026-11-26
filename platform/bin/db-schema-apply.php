<?php
declare(strict_types=1);

/**
 * 数据库 Schema 加固执行器（幂等、可回放、可回滚记录）。
 *
 * 用法（需要 DB_DSN/DB_USER/DB_PASS）：
 *   php platform/bin/db-schema-apply.php --dry-run     # 只打印将执行的 DDL
 *   php platform/bin/db-schema-apply.php               # 执行 DDL（新增表/索引/CHECK/外键）
 *   php platform/bin/db-schema-apply.php --backfill    # 回填发现台账/CASCADE 登记/覆盖登记
 *   php platform/bin/db-schema-apply.php --verify      # 只读校验（不执行任何 DDL）
 *
 * 原则：
 *  - 只做“新增”：CREATE TABLE IF NOT EXISTS / ADD INDEX / ADD UNIQUE / ADD CHECK / ADD FOREIGN KEY；
 *  - 不删除、不修改既有列、不改数据行；
 *  - 每次执行前查 information_schema 判重，天然可重复运行；
 *  - 所有变更写入 sc_db_schema_change（含 rollback_sql），供人工回滚时参考；
 *  - 破坏性回滚（DROP/CONVERT）不在本脚本内执行。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo 'CLI only';
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

$opts = getopt('', ['dry-run', 'backfill', 'verify']);
$dryRun = isset($opts['dry-run']);
$verifyOnly = isset($opts['verify']);
$backfillOnly = isset($opts['backfill']);

$pdo = Database::pdo();
$db = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($db === '') {
    fwrite(STDERR, "无法确定当前数据库\n");
    exit(2);
}

final class SchemaApplier
{
    private const POLYMORPHIC = [
        'object_id', 'entity_id', 'aggregate_id', 'biz_id', 'ref_id', 'request_id',
        'external_id', 'event_id', 'external_refund_id', 'run_id', 'subject_id',
        'account_id', 'legacy_id', 'product_id', 'batch_id', 'campaign_id',
    ];

    private const NATURAL_KEYS = [
        'code', 'no', 'sku', 'email', 'mobile', 'username', 'uuid', 'token',
        'biz_no', 'order_no', 'part_number', 'certificate_no',
    ];

    private const NUMERIC_DOMAIN = '(amount|price|cost|qty|quantity|rate|score|percent|balance|on_hand|reserved|available|weight|budget|spent|commission|fee|deposit|discount|tax)';

    /** @var array<int, array{type:string,object:string,ddl:string,rollback:string,detail:array<string,mixed>}> */
    private array $plan = [];

    /** @var array<int, array{type:string,object:string,ddl:string,rollback:string,status:string,detail:array<string,mixed>}> */
    private array $applied = [];

    /** @var array<int, array{type:string,object:string,reason:string}> */
    private array $skipped = [];

    public function __construct(private PDO $pdo, private string $db, private bool $dryRun)
    {
    }

    // ---------------------------------------------------------------- 元数据

    private function tableExists(string $table): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
        $st->execute([$this->db, $table]);
        return (int) $st->fetchColumn() > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND INDEX_NAME=?');
        $st->execute([$this->db, $table, $index]);
        return (int) $st->fetchColumn() > 0;
    }

    private function constraintExists(string $table, string $name): bool
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=? AND TABLE_NAME=? AND CONSTRAINT_NAME=?');
        $st->execute([$this->db, $table, $name]);
        return (int) $st->fetchColumn() > 0;
    }

    private function leadingIndex(string $table, string $column): ?string
    {
        $st = $this->pdo->prepare(
            'SELECT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND SEQ_IN_INDEX=1 AND COLUMN_NAME=? LIMIT 1'
        );
        $st->execute([$this->db, $table, $column]);
        $name = $st->fetchColumn();
        return $name === false ? null : (string) $name;
    }

    /** @return array<string,string> column => column_type */
    private function columns(string $table): array
    {
        $st = $this->pdo->prepare('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');
        $st->execute([$this->db, $table]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(string) $row['COLUMN_NAME']] = (string) $row['COLUMN_TYPE'];
        }
        return $out;
    }

    /** @return array<int, array{name:string,non_unique:int,columns:array<int,string>}> */
    private function indexes(string $table): array
    {
        $st = $this->pdo->prepare('SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY INDEX_NAME, SEQ_IN_INDEX');
        $st->execute([$this->db, $table]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $name = (string) $row['INDEX_NAME'];
            $out[$name] ??= ['name' => $name, 'non_unique' => (int) $row['NON_UNIQUE'], 'columns' => []];
            $out[$name]['columns'][] = (string) $row['COLUMN_NAME'];
        }
        return array_values($out);
    }

    private function scalar(string $sql): int
    {
        return (int) $this->pdo->query($sql)->fetchColumn();
    }

    private function quoteIdent(string $ident): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $ident)) {
            throw new InvalidArgumentException('非法标识符: ' . $ident);
        }
        return '`' . $ident . '`';
    }

    // ---------------------------------------------------------------- 计划

    private function add(string $type, string $object, string $ddl, string $rollback, array $detail = []): void
    {
        foreach ($this->plan as $p) {
            if ($p['ddl'] === $ddl) {
                return;
            }
        }
        $this->plan[] = ['type' => $type, 'object' => $object, 'ddl' => $ddl, 'rollback' => $rollback, 'detail' => $detail];
    }

    private function skip(string $type, string $object, string $reason): void
    {
        $this->skipped[] = ['type' => $type, 'object' => $object, 'reason' => $reason];
    }

    // ---------------------------------------------------------------- 1. 登记表

    private function planRegistryTables(): void
    {
        $tables = [
            'sc_db_schema_finding' => <<<'SQL'
CREATE TABLE IF NOT EXISTS `sc_db_schema_finding` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `database_name` VARCHAR(64) NOT NULL DEFAULT 'mats_platform_next2',
  `table_name` VARCHAR(64) NOT NULL,
  `capability` VARCHAR(40) NOT NULL,
  `finding_key` VARCHAR(160) NOT NULL,
  `severity` ENUM('P0','P1','P2','info') NOT NULL DEFAULT 'P2',
  `classification` ENUM('real','false_positive','not_applicable','needs_review') NOT NULL DEFAULT 'needs_review',
  `action` ENUM('none','add_index','add_unique','add_constraint','manual_only','register') NOT NULL DEFAULT 'register',
  `evidence_json` JSON NULL,
  `status` ENUM('open','accepted','rejected','done') NOT NULL DEFAULT 'open',
  `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_finding` (`database_name`,`table_name`,`capability`,`finding_key`),
  KEY `idx_finding_class` (`classification`,`severity`,`table_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='去重 schema 发现台账：一行=表+能力，不按 surface 重复'
SQL,
            'sc_db_cascade_guard' => <<<'SQL'
CREATE TABLE IF NOT EXISTS `sc_db_cascade_guard` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `constraint_name` VARCHAR(64) NOT NULL,
  `child_table` VARCHAR(64) NOT NULL,
  `parent_table` VARCHAR(64) NOT NULL,
  `delete_rule` ENUM('CASCADE','SET NULL','RESTRICT','NO ACTION') NOT NULL,
  `risk_level` ENUM('high','medium','low') NOT NULL DEFAULT 'low',
  `requires_manual_confirm` TINYINT(1) NOT NULL DEFAULT 1,
  `retention_reason` VARCHAR(255) NULL,
  `reviewed_by` VARCHAR(64) NULL,
  `reviewed_at` DATETIME(3) NULL,
  `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_cascade_guard` (`constraint_name`),
  KEY `idx_cascade_parent` (`parent_table`,`risk_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='CASCADE 删除风险登记（与 DATABASE-DELETE-POLICY 联动）'
SQL,
            'sc_db_schema_change' => <<<'SQL'
CREATE TABLE IF NOT EXISTS `sc_db_schema_change` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `change_no` VARCHAR(48) NOT NULL,
  `change_type` ENUM('create_table','add_index','add_unique','add_check','add_fk','backfill','other') NOT NULL,
  `object_name` VARCHAR(128) NOT NULL,
  `ddl_text` TEXT NOT NULL,
  `rollback_sql` TEXT NULL,
  `status` ENUM('applied','skipped','failed') NOT NULL DEFAULT 'applied',
  `detail_json` JSON NULL,
  `applied_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_change_no` (`change_no`),
  KEY `idx_change_object` (`object_name`,`change_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='已执行 schema 变更台账（含回滚 SQL）'
SQL,
        ];
        foreach ($tables as $name => $ddl) {
            if ($this->tableExists($name)) {
                $this->skip('create_table', $name, '已存在');
                continue;
            }
            $this->add('create_table', $name, $ddl, '-- 回滚（删除表，需人工确认）：DROP TABLE ' . $name);
        }
    }

    // ---------------------------------------------------------------- 2. 唯一键

    private function planUniqueKeys(): void
    {
        $targets = [
            // 表 => [索引名, 列, 说明]
            'listing_media' => ['uk_listing_media_path', ['listing_id', 'path'], '同一 listing 同一文件路径唯一'],
            'payment_split' => ['uk_payment_split_acct', ['payment_id', 'account_type', 'account_id'], '同一支付单同一分账账户唯一'],
        ];
        foreach ($targets as $table => [$index, $cols, $why]) {
            if (!$this->tableExists($table)) {
                $this->skip('add_unique', $table, '表不存在');
                continue;
            }
            if ($this->indexExists($table, $index)) {
                $this->skip('add_unique', $table, '唯一键已存在: ' . $index);
                continue;
            }
            $where = implode(' AND ', array_map(static fn (string $c): string => '`' . $c . '` <=> `' . $c . '`', $cols));
            $group = implode(',', array_map(static fn (string $c): string => '`' . $c . '`', $cols));
            $dupes = $this->scalar('SELECT COUNT(*) FROM (SELECT ' . $group . ' FROM `' . $table . '` GROUP BY ' . $group . ' HAVING COUNT(*) > 1) x');
            if ($dupes > 0) {
                $this->skip('add_unique', $table, '存在重复值 ' . $dupes . ' 组，需先治理: ' . $why);
                continue;
            }
            $this->add(
                'add_unique',
                $table,
                'ALTER TABLE `' . $table . '` ADD UNIQUE INDEX `' . $index . '` (' . $group . ')',
                '-- 回滚（删除索引，需人工确认）：ALTER TABLE `' . $table . '` DROP INDEX `' . $index . '`',
                ['columns' => $cols, 'reason' => $why]
            );
        }
    }

    // ---------------------------------------------------------------- 3. 账本自然键

    private function planLedgerNaturalKey(): void
    {
        if (!$this->tableExists('sc_db_optimization_task')) {
            return;
        }
        if ($this->indexExists('sc_db_optimization_task', 'uk_task_natural')) {
            $this->skip('add_unique', 'sc_db_optimization_task', '自然唯一键已存在');
            return;
        }
        $dupes = $this->scalar(
            'SELECT COUNT(*) FROM (SELECT table_name, capability, surface FROM sc_db_optimization_task
             GROUP BY table_name, capability, surface HAVING COUNT(*) > 1) x'
        );
        if ($dupes > 0) {
            $this->skip('add_unique', 'sc_db_optimization_task', '存在重复 (table,capability,surface) ' . $dupes . ' 组');
            return;
        }
        $this->add(
            'add_unique',
            'sc_db_optimization_task',
            'ALTER TABLE `sc_db_optimization_task` ADD UNIQUE INDEX `uk_task_natural` (`table_name`,`capability`,`surface`)',
            '-- 回滚（删除索引，需人工确认）：ALTER TABLE `sc_db_optimization_task` DROP INDEX `uk_task_natural`',
            ['reason' => '消除 seed 按序号写 task_no 造成的账本漂移']
        );
    }

    // ---------------------------------------------------------------- 4. CHECK

    /** @return array<string, array{name:string,expr:string,why:string}> */
    private function checkPlan(): array
    {
        return [
            'payment' => ['name' => 'chk_schema_payment_amount', 'expr' => '`amount` > 0', 'why' => '支付金额必须为正'],
            'refund' => ['name' => 'chk_schema_refund_amount', 'expr' => '`amount` > 0', 'why' => '退款金额必须为正'],
            'payout' => ['name' => 'chk_schema_payout_amount', 'expr' => '`amount` > 0', 'why' => '放款金额必须为正'],
            'payment_split' => ['name' => 'chk_schema_split_amount', 'expr' => '`amount` > 0 AND `reversed_amount` >= 0 AND `reversed_amount` <= `amount`', 'why' => '分账金额与冲正金额一致'],
            'settlement' => ['name' => 'chk_schema_settlement_amount', 'expr' => '`gross_amount` >= 0 AND `net_amount` >= 0 AND `refund_amount` >= 0 AND `refund_amount` <= `gross_amount`', 'why' => '结算金额非负且退款不超应收'],
            'settlement_line' => ['name' => 'chk_schema_settlement_line_amount', 'expr' => '`gross_amount` >= 0 AND `net_amount` >= 0 AND `refund_amount` >= 0 AND `refund_amount` <= `gross_amount`', 'why' => '结算明细金额约束'],
            'invoice' => ['name' => 'chk_schema_invoice_amount', 'expr' => '`amount` >= 0 AND `tax_amount` >= 0 AND `tax_rate` BETWEEN 0 AND 100', 'why' => '发票金额与税率'],
            'quote_line' => ['name' => 'chk_schema_quote_line_amount', 'expr' => '`unit_price` >= 0 AND `qty` > 0 AND `tax_rate` BETWEEN 0 AND 100', 'why' => '报价行价格/数量/税率'],
            'sales_order' => ['name' => 'chk_schema_order_amount', 'expr' => '`discount` >= 0 AND `paid_amount` >= 0 AND `refund_amount` >= 0 AND `refund_amount` <= `paid_amount`', 'why' => '订单折扣/已付/退款关系'],
            'sales_order_line' => ['name' => 'chk_schema_order_line_amount', 'expr' => '`qty` > 0 AND `unit_price` >= 0 AND `amount` >= 0', 'why' => '订单行数量/金额'],
            'sc_contract' => ['name' => 'chk_schema_contract_amount', 'expr' => '`amount` >= 0', 'why' => '合同金额非负'],
            'sc_quote' => ['name' => 'chk_schema_sc_quote_amount', 'expr' => '`total_amount` >= 0', 'why' => '报价总额非负'],
            'reconciliation_item' => ['name' => 'chk_schema_recon_amount', 'expr' => '`expected_amount` >= 0 AND `actual_amount` >= 0', 'why' => '对账金额非负'],
            // 第二批：库存/生产/需求/评分域（表为空或存量合规，执行前自动校验 0 违规）
            'sc_inventory_lot' => ['name' => 'chk_schema_lot_qty', 'expr' => '`quantity` >= 0 AND `reserved` >= 0 AND `reserved` <= `quantity`', 'why' => '批次数量与预留一致性'],
            'sc_inventory_txn' => ['name' => 'chk_schema_txn_qty', 'expr' => '`quantity` <> 0', 'why' => '库存流水数量不能为 0'],
            'sc_inventory_summary' => ['name' => 'chk_schema_inv_summary_qty', 'expr' => '`quantity` >= 0 AND `reserved` >= 0 AND `available` >= 0', 'why' => '库存汇总非负'],
            'sc_inventory_forecast' => ['name' => 'chk_schema_inv_forecast_amount', 'expr' => '`qty_forecast` >= 0 AND `price_forecast` >= 0', 'why' => '库存预测非负'],
            'sc_shortage' => ['name' => 'chk_schema_shortage_gap', 'expr' => '`gap_qty` >= 0', 'why' => '缺口数量非负'],
            'sc_demand' => ['name' => 'chk_schema_demand_qty', 'expr' => '`quantity` > 0', 'why' => '需求数量为正'],
            'sc_allocation' => ['name' => 'chk_schema_alloc_qty', 'expr' => '`quantity` > 0', 'why' => '分配数量为正'],
            'sc_forecast' => ['name' => 'chk_schema_forecast_qty', 'expr' => '`quantity` >= 0', 'why' => '预测数量非负'],
            'sc_inspection' => ['name' => 'chk_schema_inspection_qty', 'expr' => '`quantity` >= 0', 'why' => '质检数量非负'],
            'sc_production_order' => ['name' => 'chk_schema_po_qty', 'expr' => '`quantity` > 0', 'why' => '生产数量为正'],
            'sc_material_issue' => ['name' => 'chk_schema_issue_qty', 'expr' => '`quantity` > 0', 'why' => '领料数量为正'],
            'sc_bom_line' => ['name' => 'chk_schema_bom_line_qty', 'expr' => '`quantity_per` > 0 AND `scrap_rate` >= 0 AND `scrap_rate` < 1', 'why' => 'BOM 用量/损耗率'],
            'promotion_campaign' => ['name' => 'chk_schema_campaign_budget', 'expr' => '`budget` >= 0 AND `spent` >= 0 AND `spent` <= `budget`', 'why' => '推广预算与消耗'],
            'material_credit' => ['name' => 'chk_schema_credit_score', 'expr' => '`score` >= 0 AND `positive_rate` BETWEEN 0 AND 100', 'why' => '物料信誉评分域'],
            'merchant_credit' => ['name' => 'chk_schema_merchant_credit_score', 'expr' => '`score` >= 0 AND `positive_rate` BETWEEN 0 AND 100', 'why' => '商家信誉评分域'],
            'sc_enterprise_metric' => ['name' => 'chk_schema_metric_score', 'expr' => '`delivery_score` >= 0 AND `delivery_score` <= 100 AND `quality_score` >= 0 AND `quality_score` <= 100 AND `response_rate` >= 0 AND `response_rate` <= 100', 'why' => '企业指标 0-100'],
            'stock_balance' => ['name' => 'chk_schema_balance_onhand', 'expr' => '`on_hand` >= 0 AND `reserved` >= 0 AND `reserved` <= `on_hand`', 'why' => '在手/预占一致性'],
            'stocktake_line' => ['name' => 'chk_schema_stocktake_qty', 'expr' => '`book_qty` >= 0 AND (`counted_qty` IS NULL OR `counted_qty` >= 0)', 'why' => '盘点数量非负'],
        ];
    }

    private function planChecks(): void
    {
        foreach ($this->checkPlan() as $table => $spec) {
            if (!$this->tableExists($table)) {
                $this->skip('add_check', $table, '表不存在');
                continue;
            }
            if ($this->constraintExists($table, $spec['name'])) {
                $this->skip('add_check', $table, 'CHECK 已存在');
                continue;
            }
            $violations = $this->scalar('SELECT COUNT(*) FROM `' . $table . '` WHERE NOT (' . $spec['expr'] . ')');
            if ($violations > 0) {
                $this->skip('add_check', $table, '存量数据不满足 CHECK: ' . $violations . ' 行');
                continue;
            }
            $this->add(
                'add_check',
                $table,
                'ALTER TABLE `' . $table . '` ADD CONSTRAINT `' . $spec['name'] . '` CHECK (' . $spec['expr'] . ')',
                '-- 回滚（删除约束，需人工确认）：ALTER TABLE `' . $table . '` DROP CHECK `' . $spec['name'] . '`',
                ['expr' => $spec['expr'], 'reason' => $spec['why']]
            );
        }
    }

    // ---------------------------------------------------------------- 5. 外键

    /** @return array<int, array{child:string,column:string,parent:string,rule:string,name:string}> */
    private function fkPlan(): array
    {
        return [
            ['child' => 'refund', 'column' => 'settlement_id', 'parent' => 'settlement', 'rule' => 'SET NULL', 'name' => 'fk_schema_refund_settlement'],
            ['child' => 'sc_comment_like', 'column' => 'comment_id', 'parent' => 'sc_comment', 'rule' => 'RESTRICT', 'name' => 'fk_schema_comment_like_comment'],
            ['child' => 'sc_conversation_member', 'column' => 'conversation_id', 'parent' => 'sc_conversation', 'rule' => 'RESTRICT', 'name' => 'fk_schema_conv_member_conversation'],
            ['child' => 'sc_file_download', 'column' => 'file_id', 'parent' => 'sc_file', 'rule' => 'RESTRICT', 'name' => 'fk_schema_file_download_file'],
            ['child' => 'sc_file_share', 'column' => 'file_id', 'parent' => 'sc_file', 'rule' => 'RESTRICT', 'name' => 'fk_schema_file_share_file'],
            ['child' => 'sc_file_version', 'column' => 'file_id', 'parent' => 'sc_file', 'rule' => 'RESTRICT', 'name' => 'fk_schema_file_version_file'],
            ['child' => 'sc_followup_event', 'column' => 'case_id', 'parent' => 'sc_followup_case', 'rule' => 'RESTRICT', 'name' => 'fk_schema_followup_event_case'],
            ['child' => 'sc_followup_notification', 'column' => 'case_id', 'parent' => 'sc_followup_case', 'rule' => 'RESTRICT', 'name' => 'fk_schema_followup_notification_case'],
            ['child' => 'sc_material_approval', 'column' => 'request_id', 'parent' => 'sc_material_request', 'rule' => 'RESTRICT', 'name' => 'fk_schema_material_approval_request'],
            ['child' => 'sc_message_receipt', 'column' => 'message_id', 'parent' => 'sc_message', 'rule' => 'RESTRICT', 'name' => 'fk_schema_message_receipt_message'],
            ['child' => 'sc_service_reply', 'column' => 'ticket_id', 'parent' => 'sc_service_ticket', 'rule' => 'RESTRICT', 'name' => 'fk_schema_service_reply_ticket'],
            ['child' => 'sc_task_dependency', 'column' => 'task_id', 'parent' => 'sc_task', 'rule' => 'RESTRICT', 'name' => 'fk_schema_task_dep_task'],
            ['child' => 'sc_task_dependency', 'column' => 'depends_on_id', 'parent' => 'sc_task', 'rule' => 'RESTRICT', 'name' => 'fk_schema_task_dep_depends'],
            ['child' => 'sc_task_log', 'column' => 'task_id', 'parent' => 'sc_task', 'rule' => 'RESTRICT', 'name' => 'fk_schema_task_log_task'],
        ];
    }

    private function planForeignKeys(): void
    {
        foreach ($this->fkPlan() as $fk) {
            $label = $fk['child'] . '.' . $fk['column'];
            if (!$this->tableExists($fk['child']) || !$this->tableExists($fk['parent'])) {
                $this->skip('add_fk', $label, '表不存在');
                continue;
            }
            if ($this->constraintExists($fk['child'], $fk['name'])) {
                $this->skip('add_fk', $label, '外键已存在');
                continue;
            }
            $childCols = $this->columns($fk['child']);
            $parentCols = $this->columns($fk['parent']);
            if (!isset($childCols[$fk['column']])) {
                $this->skip('add_fk', $label, '子列不存在');
                continue;
            }
            if (!isset($parentCols['id'])) {
                $this->skip('add_fk', $label, '父表无 id 列');
                continue;
            }
            if ($childCols[$fk['column']] !== $parentCols['id']) {
                $this->skip('add_fk', $label, '类型不一致: ' . $childCols[$fk['column']] . ' vs ' . $parentCols['id']);
                continue;
            }
            $orphans = $this->scalar(
                'SELECT COUNT(*) FROM `' . $fk['child'] . '` c LEFT JOIN `' . $fk['parent'] . '` p ON p.`id` = c.`' . $fk['column'] . '`
                 WHERE c.`' . $fk['column'] . '` IS NOT NULL AND p.`id` IS NULL'
            );
            if ($orphans > 0) {
                $this->skip('add_fk', $label, '存在孤儿行 ' . $orphans);
                continue;
            }
            $indexName = $this->leadingIndex($fk['child'], $fk['column']);
            if ($indexName === null) {
                $support = 'idx_schema_fk_' . substr($fk['child'] . '_' . $fk['column'], 0, 40);
                $this->add(
                    'add_index',
                    $fk['child'],
                    'ALTER TABLE `' . $fk['child'] . '` ADD INDEX `' . $support . '` (`' . $fk['column'] . '`)',
                    '-- 回滚（删除索引，需人工确认）：ALTER TABLE `' . $fk['child'] . '` DROP INDEX `' . $support . '`',
                    ['reason' => '外键支撑索引']
                );
                $indexName = $support;
            }
            $this->add(
                'add_fk',
                $label,
                'ALTER TABLE `' . $fk['child'] . '` ADD CONSTRAINT `' . $fk['name'] . '` FOREIGN KEY (`' . $fk['column'] . '`) REFERENCES `' . $fk['parent'] . '` (`id`) ON DELETE ' . $fk['rule'] . ' ON UPDATE NO ACTION',
                '-- 回滚（删除外键，需人工确认）：ALTER TABLE `' . $fk['child'] . '` DROP FOREIGN KEY `' . $fk['name'] . '`',
                ['rule' => $fk['rule'], 'support_index' => $indexName]
            );
        }
    }

    // ---------------------------------------------------------------- 执行

    public function planAll(): void
    {
        $this->planRegistryTables();
        $this->planUniqueKeys();
        $this->planLedgerNaturalKey();
        $this->planChecks();
        $this->planForeignKeys();
    }

    /** @var array<int, array{change_no:string,item:array<string,mixed>}> */
    private array $pendingRecords = [];

    /** @return array<string,mixed> */
    public function execute(): array
    {
        $seq = 0;
        foreach ($this->plan as $item) {
            $changeNo = 'SCH-' . date('Ymd-His') . '-' . str_pad((string) (++$seq), 3, '0', STR_PAD_LEFT);
            if ($this->dryRun) {
                $this->applied[] = ['type' => $item['type'], 'object' => $item['object'], 'ddl' => $item['ddl'], 'rollback' => $item['rollback'], 'status' => 'dry-run', 'detail' => $item['detail']];
                continue;
            }
            try {
                $this->pdo->exec($item['ddl']);
                $this->applied[] = ['type' => $item['type'], 'object' => $item['object'], 'ddl' => $item['ddl'], 'rollback' => $item['rollback'], 'status' => 'applied', 'detail' => $item['detail']];
                if (!$this->record($changeNo, $item, 'applied')) {
                    // 变更台账表尚未建立（例如本轮同时创建它），记入待补录
                    $this->pendingRecords[] = ['change_no' => $changeNo, 'item' => $item];
                }
            } catch (Throwable $e) {
                $this->applied[] = ['type' => $item['type'], 'object' => $item['object'], 'ddl' => $item['ddl'], 'rollback' => $item['rollback'], 'status' => 'failed', 'detail' => $item['detail'] + ['error' => $e->getMessage()]];
                $this->record($changeNo, $item, 'failed', $e->getMessage());
            }
        }
        // 补录：台账表在本轮稍后才创建时，DDL 已成功但未能即刻登记
        foreach ($this->pendingRecords as $pending) {
            $this->record($pending['change_no'], $pending['item'], 'applied');
        }
        $this->pendingRecords = [];
        return ['dry_run' => $this->dryRun, 'applied' => $this->applied, 'skipped' => $this->skipped];
    }

    private function record(string $changeNo, array $item, string $status, ?string $error = null): bool
    {
        if (!$this->tableExists('sc_db_schema_change')) {
            return false;
        }
        try {
            $st = $this->pdo->prepare(
                'INSERT INTO sc_db_schema_change (change_no,change_type,object_name,ddl_text,rollback_sql,status,detail_json)
                 VALUES (?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE status=VALUES(status), detail_json=VALUES(detail_json)'
            );
            $st->execute([
                $changeNo,
                $item['type'],
                $item['object'],
                $item['ddl'],
                $item['rollback'],
                $status,
                json_encode(['detail' => $item['detail'], 'error' => $error], JSON_UNESCAPED_UNICODE),
            ]);
            return true;
        } catch (Throwable) {
            // 登记失败不影响 DDL 结果
            return false;
        }
    }

    // ---------------------------------------------------------------- 回填

    /** 台账去重 + 误报分类 + 覆盖登记 */
    public function backfillFindings(): array
    {
        if (!$this->tableExists('sc_db_optimization_task') || !$this->tableExists('sc_db_schema_finding')) {
            return ['skipped' => '缺少账本或登记表'];
        }
        $numeric = self::NUMERIC_DOMAIN;

        $sql = <<<SQL
INSERT INTO sc_db_schema_finding
  (database_name, table_name, capability, finding_key, severity, classification, action, evidence_json, status)
SELECT database_name, table_name, capability,
       COALESCE(JSON_UNQUOTE(JSON_EXTRACT(finding_json,'$.finding')),''),
       CASE
         WHEN capability='cascade' AND table_name IN ('contract','receipt','shipment','payout','outbox','merchant_kyc','verification','sc_contract','sc_inventory_txn','sc_inspection','sc_production_order','material_provenance') THEN 'P0'
         WHEN capability IN ('foreign_keys','check_constraints','cascade') THEN 'P1'
         ELSE 'P2' END,
       CASE
         WHEN capability IN ('primary_key','engine','naming') THEN 'not_applicable'
         WHEN capability='cascade' THEN 'real'
         WHEN capability='charset' THEN 'real'
         WHEN capability='comments' THEN 'real'
         WHEN capability='check_constraints' THEN IF(EXISTS(
             SELECT 1 FROM information_schema.COLUMNS c
             WHERE c.TABLE_SCHEMA='{$this->db}' AND c.TABLE_NAME=sc_db_optimization_task.table_name
               AND c.DATA_TYPE IN ('decimal','int','bigint','smallint','tinyint','double')
               AND c.COLUMN_NAME REGEXP '{$numeric}'
               AND c.COLUMN_NAME NOT REGEXP '(_id$|^id$)'), 'real','not_applicable')
         WHEN capability='foreign_keys' THEN IF(EXISTS(
             SELECT 1 FROM information_schema.COLUMNS c
             WHERE c.TABLE_SCHEMA='{$this->db}' AND c.TABLE_NAME=sc_db_optimization_task.table_name
               AND c.COLUMN_NAME LIKE '%\\_id'
               AND c.COLUMN_NAME NOT IN ('object_id','entity_id','aggregate_id','biz_id','ref_id','request_id','external_id','event_id','external_refund_id','run_id','subject_id','account_id','legacy_id','product_id')
               AND c.COLUMN_NAME <> 'id'), 'real','not_applicable')
         WHEN capability='unique_keys' THEN IF(EXISTS(
             SELECT 1 FROM information_schema.COLUMNS c
             WHERE c.TABLE_SCHEMA='{$this->db}' AND c.TABLE_NAME=sc_db_optimization_task.table_name
               AND c.COLUMN_NAME IN ('code','no','sku','email','mobile','username','uuid','token','biz_no','order_no','part_number','certificate_no')), 'real','not_applicable')
         ELSE 'needs_review' END,
       CASE
         WHEN capability IN ('cascade','foreign_keys','check_constraints','charset','comments') THEN 'manual_only'
         WHEN capability='unique_keys' THEN 'add_unique'
         ELSE 'none' END,
       JSON_OBJECT('issue_rows',COUNT(*),'surfaces',COUNT(DISTINCT surface),
                   'sample_finding',MIN(JSON_UNQUOTE(JSON_EXTRACT(finding_json,'$.finding')))),
       'open'
FROM sc_db_optimization_task
WHERE status='issue'
GROUP BY database_name, table_name, capability,
         COALESCE(JSON_UNQUOTE(JSON_EXTRACT(finding_json,'$.finding')),'')
ON DUPLICATE KEY UPDATE evidence_json=VALUES(evidence_json),
  classification=VALUES(classification), action=VALUES(action), severity=VALUES(severity)
SQL;
        if ($this->dryRun) {
            return ['dry_run' => true, 'finding_sql' => $sql];
        }
        $this->pdo->exec($sql);
        $findings = $this->scalar('SELECT COUNT(*) FROM sc_db_schema_finding');

        // CASCADE 风险登记
        $cascade = <<<SQL
INSERT INTO sc_db_cascade_guard
  (constraint_name, child_table, parent_table, delete_rule, risk_level, requires_manual_confirm, retention_reason)
SELECT rc.CONSTRAINT_NAME, rc.TABLE_NAME, rc.REFERENCED_TABLE_NAME, rc.DELETE_RULE,
  CASE
    WHEN rc.CONSTRAINT_NAME IN ('fk_contract_order','fk_receipt_order','fk_shipment_order','fk_payout_settlement',
      'fk_outbox_event','fk_kyc_store','fk_verification_org','fk_sc_contract_project','fk_sc_txn_lot',
      'fk_sc_inspection_lot','fk_sc_po_project','fk_prov_material') THEN 'high'
    WHEN rc.CONSTRAINT_NAME IN ('fk_bom_project','fk_merchant_store','fk_campaign_store','fk_sc_alloc_project',
      'fk_sc_alt_project','fk_sc_bom_project','fk_sc_demand_project','fk_sc_forecast_project','fk_sc_opp_customer',
      'fk_sc_event_project','fk_sc_quote_project','fk_sc_shortage_project','fk_sc_supplier_qual',
      'fk_supplier_material_material','fk_supplier_material_supplier','fk_supplier_offer_material',
      'fk_supplier_offer_supplier') THEN 'medium'
    ELSE 'low' END,
  1,
  CASE WHEN rc.DELETE_RULE='CASCADE' THEN '级联删除会连带删除子表记录，需人工确认' ELSE NULL END
FROM information_schema.REFERENTIAL_CONSTRAINTS rc
WHERE rc.CONSTRAINT_SCHEMA='{$this->db}' AND rc.DELETE_RULE='CASCADE'
ON DUPLICATE KEY UPDATE risk_level=VALUES(risk_level), parent_table=VALUES(parent_table), delete_rule=VALUES(delete_rule)
SQL;
        $this->pdo->exec($cascade);
        $cascadeRows = $this->scalar('SELECT COUNT(*) FROM sc_db_cascade_guard');

        // 覆盖缺口：账本未登记的表 / 表-能力-面缺失
        $coverage = <<<SQL
INSERT INTO sc_db_schema_finding
  (database_name, table_name, capability, finding_key, severity, classification, action, evidence_json, status)
SELECT '{$this->db}', t.TABLE_NAME, 'coverage', 'capability_not_generated', 'P1', 'real', 'manual_only',
       JSON_OBJECT('reason','账本未生成该表任务','ddl_source','database/generated/mats_platform_next2/001_master.sql'),
       'open'
FROM information_schema.TABLES t
WHERE t.TABLE_SCHEMA='{$this->db}' AND t.TABLE_TYPE='BASE TABLE'
  AND t.TABLE_NAME NOT IN (SELECT DISTINCT table_name FROM sc_db_optimization_task)
  AND t.TABLE_NAME NOT LIKE 'sc\\_db\\_schema\\_%'
  AND t.TABLE_NAME <> 'sc_db_cascade_guard'
ON DUPLICATE KEY UPDATE evidence_json=VALUES(evidence_json)
SQL;
        $this->pdo->exec($coverage);
        // 审计工具表本身不需要能力审计，历史 coverage 行标记为不适用
        $this->pdo->exec(
            "UPDATE sc_db_schema_finding
             SET classification='not_applicable', status='done'
             WHERE capability='coverage'
               AND (table_name LIKE 'sc\\_db\\_schema\\_%' OR table_name='sc_db_cascade_guard')"
        );
        $coverageRows = $this->scalar("SELECT COUNT(*) FROM sc_db_schema_finding WHERE capability='coverage' AND status='open'");

        return ['findings' => $findings, 'cascade_guard' => $cascadeRows, 'coverage' => $coverageRows];
    }

    /** @return array<string,mixed> */
    public function verify(): array
    {
        $out = [
            'database' => $this->db,
            'base_tables' => $this->scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='{$this->db}' AND TABLE_TYPE='BASE TABLE'"),
            'innodb_tables' => $this->scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='{$this->db}' AND TABLE_TYPE='BASE TABLE' AND ENGINE='InnoDB'"),
            'foreign_keys' => $this->scalar("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='{$this->db}'"),
            'check_constraints' => $this->scalar("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='{$this->db}' AND CONSTRAINT_TYPE='CHECK'"),
            'unique_indexes' => $this->scalar("SELECT COUNT(DISTINCT TABLE_NAME, INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='{$this->db}' AND NON_UNIQUE=0 AND INDEX_NAME<>'PRIMARY'"),
            'registry' => [
                'sc_db_schema_finding' => $this->tableExists('sc_db_schema_finding') ? $this->scalar('SELECT COUNT(*) FROM sc_db_schema_finding') : null,
                'sc_db_cascade_guard' => $this->tableExists('sc_db_cascade_guard') ? $this->scalar('SELECT COUNT(*) FROM sc_db_cascade_guard') : null,
                'sc_db_schema_change' => $this->tableExists('sc_db_schema_change') ? $this->scalar('SELECT COUNT(*) FROM sc_db_schema_change') : null,
            ],
            'ledger' => $this->tableExists('sc_db_optimization_task') ? [
                'tasks' => $this->scalar('SELECT COUNT(*) FROM sc_db_optimization_task'),
                'issue' => $this->scalar("SELECT COUNT(*) FROM sc_db_optimization_task WHERE status='issue'"),
                'pending' => $this->scalar("SELECT COUNT(*) FROM sc_db_optimization_task WHERE status='pending'"),
                'distinct_units' => $this->scalar('SELECT COUNT(*) FROM (SELECT table_name,capability FROM sc_db_optimization_task GROUP BY table_name,capability) x'),
            ] : null,
        ];
        $out['ok'] = $out['innodb_tables'] === $out['base_tables']
            && $out['foreign_keys'] >= 160
            && $out['check_constraints'] >= 14;
        return $out;
    }
}

$applier = new SchemaApplier($pdo, $db, $dryRun);

if ($verifyOnly) {
    echo json_encode($applier->verify(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}

if ($backfillOnly) {
    echo json_encode($applier->backfillFindings(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}

$applier->planAll();
$result = $applier->execute();
$result['verify'] = $applier->verify();
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
$failed = array_filter($result['applied'], static fn (array $a): bool => $a['status'] === 'failed');
exit($failed === [] ? 0 : 1);
