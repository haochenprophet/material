# 智能客服（AUT-278）

`SupportAssistantEngine`：

- FAQ 关键词意图识别；
- 置信度；
- 情绪识别（正/中/负）；
- 快捷回答；
- 转人工升级；
- 未知意图兜底；
- 空消息/空知识库拒绝。

边界：规则引擎，不接大模型；回答来自知识库，升级后进入人工工单。

测试：`tests/support-assistant.php` 15 PASS。
