-- 088 记录身份补充：订单分片键 + 读模型表（additive；CREATE TABLE IF NOT EXISTS）
-- 背景：PHP 代码引用 sales_order.buyer_enterprise_id 与 sc_seller_order_read / sc_rfq_quote_read，
--       真实库缺失；按设计 order 域按 buyer_enterprise_id 分片。
-- 安全：仅新增列/索引/表；不含 DROP/DELETE/TRUNCATE。

-- 1) 订单分片键
ALTER TABLE `sales_order` ADD COLUMN `buyer_enterprise_id` BIGINT UNSIGNED NULL AFTER `buyer_org_id`;
ALTER TABLE `sales_order` ADD INDEX `idx_sales_order_buyer_ent` (`buyer_enterprise_id`);

-- 2) 卖家订单读模型（CQRS）
CREATE TABLE IF NOT EXISTS `sc_seller_order_read` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1)),
  `seller_id` BIGINT UNSIGNED NOT NULL,
  `order_no` VARCHAR(64) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `total` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `buyer_name` VARCHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_seller_order_read_uuid` (`uuid`),
  UNIQUE KEY `uk_seller_order_read_no` (`seller_id`, `order_no`),
  KEY `idx_seller_order_read_status` (`seller_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) RFQ 报价读模型（CQRS）
CREATE TABLE IF NOT EXISTS `sc_rfq_quote_read` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1)),
  `rfq_id` BIGINT UNSIGNED NOT NULL,
  `quote_id` BIGINT UNSIGNED NOT NULL,
  `buyer_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `supplier_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `price` DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
  `qty` DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rfq_quote_read_uuid` (`uuid`),
  UNIQUE KEY `uk_rfq_quote_read_pair` (`rfq_id`, `quote_id`),
  KEY `idx_rfq_quote_read_supplier` (`supplier_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
