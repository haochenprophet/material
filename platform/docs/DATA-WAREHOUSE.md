# 数据仓库（AUT-274）

`DataWarehouseEngine`：

- 事实表载入（键校验/增量追加）；
- 维度表；
- SUM / AVG / COUNT 聚合；
- 未知维度键归入 unknown；
- 空批次/非法行拒绝。

边界：内存星型模型，不替代 ClickHouse/数仓；正式 ETL 需调度与持久化。

测试：`tests/data-warehouse.php` 12 PASS。
