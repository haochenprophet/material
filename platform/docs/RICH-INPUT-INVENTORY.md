# 富文本资源输入 · 全站分析

> 目标：所有需要“长文本 + 资源”的输入，复用统一 RichEditor；单行短文本不强行塞入完整工具栏。

## 1. 问题追踪页当前输入

`/issues/{id}/track` 已改造的 13 个 textarea：

```text
What / 问题现象
Why / 原因与影响
Who / 谁受影响
How / 如何复现
How / 如何处理
How / 如何验证
根因分析
纠正措施
预防措施
验证说明（5W2H 表单）
闭环备注（5W2H 表单）
验证说明（验证表单）
闭环备注（闭环表单）
```

能力：

- 加粗/斜体/下划线/删除线；
- 有序/无序列表；
- 引用；
- 字体、字号、文字颜色；
- 清除格式；
- 超级链接；
- 图片/视频/声音/文件资源上传；
- 资源落库、鉴权下发、Range 播放；
- 保存时服务端富文本白名单清洗；
- 旧纯文本自动兼容。

单行短字段：

```text
谁提报 / 建议负责人 / 发生环节 / 对象类型 / 对象编号 / 影响范围 / 数量 / 金额 / 工时
```

保留原生 input；下一波可增加“插入链接/引用”紧凑工具，但不加颜色字体，避免表单噪声。

## 2. 全站同类输入候选

### 批次 A：问题中心

- 问题详情公开/内部回复；
- 问题 Trace 的 Why / How / 备注；
- 问题 5W2H 新建页；
- 问题追踪页（本轮已完成）。

### 批次 B：协作与任务

- 任务中心 Trace 正文；
- 消息正文；
- 客服/服务单描述；
- 需求中心描述与审核意见。

### 批次 C：交易与履约

- 采购需求说明；
- 售后申请原因；
- 合同备注；
- 结算/信用备注；
- 风控原因摘要。

### 批次 D：研发与供应

- R&D 项目/缺陷/需求描述；
- NPI 检查项、风险、决策备注；
- 供应链项目备注；
- 质检异常说明。

### 不改造

- 搜索框；
- 数量/金额/日期 input；
- 单行编号/名称字段；
- 配置项短文本；
- 只读表格单元。

## 3. 统一标准

```text
framework: views/components/rich-editor.php
sanitizer: app/Data/RichText.php
storage: IssueMediaStorage + sc_issue_media
upload: POST /issues/media/upload
serve: GET /issues/media/{id}
js: public/assets/js/rich-editor.js
css: app-extra.css / rich-editor
```

字段资源使用：

```text
sc_issue_media.scope = 'field'
sc_issue_media.field_key = 表单字段名
```

## 4. 后续轮次

1. 问题详情回复 + 备注富文本；
2. 问题 Trace Why/How/备注富文本；
3. 抽离通用 `RichTextArea` 组件，减少页面重复；
4. 扩展到任务/消息/需求；
5. 交易/售后/结算；
6. R&D/NPI/供应链；
7. 全站输入审计、测试、发布。
