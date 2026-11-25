# 品类运营：管理 / 告警 / 压测

## 品类管理

`/admin/categories`

- 勾选/取消：启停首页、搜索、API 中的品类
- 排序：数字越小越靠前
- 保存到 `storage/category-settings.json`（运行时配置，不写代码）
- 至少保留一个启用品类
- 启停后直接访问 `/category/{slug}` 返回 404

## 告警规则

`bin/category-alerts.php`

```text
库存 < 50
价格 <= 0 / 空
交期 > 21 天
商家非 active
```

输出 CSV；无告警退出 0，有告警退出 1。

当前演示报价 0 告警（所有商家 active、价格/库存正常）。

## 压测

`bin/category-bench.php`

- 合成 25,270 条材料/报价（SQLite 内存库）
- 80 次品类报价查询
- 预算 P95 < 300ms

实测：

```text
rows=25270 queries=80 p50=2.92ms p95=3.38ms
budget p95<300ms: PASS
```

注意：这是查询逻辑压测，不是生产 MySQL 压测；真实 25k 导入后仍需在 MySQL/目标机器复测。

## 测试

`tests/category-admin.php` 6 条：启停、排序、默认类、拒绝全部禁用、恢复。

## 剩余

- 真机 390
- axe 自动审计
- Lighthouse
- Core Web Vitals
- 最终验收/CLOSURE
