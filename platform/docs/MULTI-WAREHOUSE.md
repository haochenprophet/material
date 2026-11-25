# 多仓发货（AUT-407）

`MultiWarehouseAllocator`：

- 跨仓库存分配；
- 同区域优先；
- 优先级/成本排序；
- 拆单发货；
- 缺货背单；
- 零库存/空仓/零需求拒绝。

边界：内存分配，不锁库存；生产需 FOR UPDATE/预留表防超卖。

测试：`tests/multi-warehouse.php` 13 PASS。
