# AI 辅助运营（AUT-277）

`OpsAssistantEngine`：

- 指标异常检测（z-score，spike/drop）；
- 信号分类（outbox/disk/error/latency/stockout/payment）；
- P0–P3 建议排序；
- 行动建议；
- 计划输出；
- 人工确认标记；
- 不自动删除/变更。

边界：规则引擎，不接大模型/自动执行；所有动作需人工确认。

测试：`tests/ops-assistant.php` 14 PASS。
