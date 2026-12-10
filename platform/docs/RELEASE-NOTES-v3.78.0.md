# v3.78.0 发布说明

## 主题

执行 v3.77.0 后续建议：任务/消息资源鉴权下发、富文本 plain-text 物化、R&D 与交易备注接入。

## 资源鉴权

- 新增 `sc_rich_resource`（149）；
- 新增 `GET /resources/{id}`；
- 任务/消息内联资源改为私有存储 `storage/rich-resource`；
- 任务 Trace `media[]` 附件私有化；
- 旧 `/uploads/tasks|messages` 改为鉴权兼容垫片；
- 会话资源要求 `isActiveMember`（left_at IS NULL）；
- Range 支持后缀、越界 416、HEAD。

## plain-text

- 迁移 150 增加生成 plain 列：
  - issue description
  - issue note body
  - issue trace search
  - 5W2H search
  - task trace body
  - message body
- 搜索、相似问题优先使用 plain 列，无列环境自动回退；
- 搜索过滤内部备注、撤回/删除消息。

## 列宽

- 迁移 151 扩宽 5W2H 单行富文本字段、Trace Remark、聚合 plain 列；
- 避免 HTML 撑爆 VARCHAR / TEXT。

## 新增富文本

- R&D：
  - requirements acceptance_criteria
  - iterations goal
  - releases notes
  - excellence focus reason
- 交易备注：
  - buyer orders note
  - buyer contracts note
  - buyer payments note
- 交易备注 HTML 超 500 时降级纯文本；API 输出纯文本。

## 测试

```text
rich-editor.php      PASS 35 / FAIL 0
rich-resource.php    PASS 15 / FAIL 0
universal-search     PASS 61 / FAIL 0
rnd-pages            PASS 36 / FAIL 0
rnd-excellence-pages PASS 248 / FAIL 0
batch19-contract     PASS 128 / FAIL 0
batch20-order        PASS 57 / FAIL 0
batch20-payment      PASS 104 / FAIL 0
verify.php           PASS 1,361 / FAIL 0 / WARN 0
release-check.php    READY
```

## 发布后检查

```text
/health → 3.78.0 / git-ai-test-v3.78.0
X-App-Version / X-Release-Id
tag ai-test-v3.78.0
```

回滚点：

```text
ai-test-v3.77.0
```
