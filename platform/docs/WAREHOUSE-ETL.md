# 数据仓库 ETL（AUT-2219）

`DataWarehouseEtlEngine`：

- 订单日聚合；
- GMV / 回款 / 订单数；
- 增量（after id）；
- 快照 JSON 落盘；
- 非法日期/负金额拒绝。

CLI：

```powershell
php platform/bin/dw-etl.php
```

输出：

```text
storage/dw/daily.json
storage/dw/checkpoint.json
```

本地当前无订单，结果：

```text
orders=0
days=0
last_id=0
```

测试：`tests/warehouse-etl.php` 11 PASS。
