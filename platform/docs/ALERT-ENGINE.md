# 监控告警（AUT-2215）

`AlertEngine`：

- 阈值规则；
- severity critical/warning；
- 冷却去重；
- 静默窗口；
- critical 升级标记；
- 低于阈值自动清除；
- 触发列表；
- 未知规则/空规则/零静默拒绝。

边界：纯规则引擎；未接短信/电话/IM 通道。

测试：`tests/alert-engine.php` 13 PASS。
