# 库存预占锁（AUT-2204）

`PdoInventoryReservationRepository`：

- `stock_balance` 行锁（MySQL `FOR UPDATE`）；
- 可用量 = on_hand − reserved；
- 预占、释放、消耗；
- 事务内更新；
- 可用不足/重复释放/无库存拒绝；
- 过期时间。

边界：SQLite 无行锁，生产 MySQL 才生效；并发压测待后续。

测试：`tests/inventory-reservation.php` 12 PASS。
