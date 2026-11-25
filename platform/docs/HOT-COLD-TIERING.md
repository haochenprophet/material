# 冷热分层（AUT-038）

## 分类

```text
热数据：最近 30 天，主库 + 缓存
温数据：30–365 天，主库/只读副本
冷数据：365 天以上，归档/只读库
```

## 工具

```powershell
php platform/bin/tier-report.php
```

输出：

```text
hot_rows / warm_rows / cold_rows / total_rows
policy
executed=false
```

## 原则

- 只读分类，不自动搬数据。
- 冷数据归档仍需人工确认 DELETE。
- 热数据优先缓存/索引，温数据走只读副本，冷数据进归档。
- 分层阈值可按业务配置。

## 当前实现

`DataTierPlanner` + `tests/tier-planner.php` 8 PASS。
