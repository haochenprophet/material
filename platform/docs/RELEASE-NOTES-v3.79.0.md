# v3.79.0 发布说明

## 主题

售后原因富文本化 + 后续建议收口。

## 新增

- 售后问题描述升级为富文本；
- `sc_after_sales_case.reason` 扩为 `MEDIUMTEXT`；
- 新增 `reason_plain` 生成列与索引；
- 售后搜索使用 plain 列（SQLite/旧库回退）；
- 售后 CSV 输出纯文本；
- 表单不内联资源，避免售后链路引入公开文件。

## 此前 v3.78.0 已包含

- 任务/消息资源鉴权下发；
- 旧 uploads 鉴权垫片；
- plain-text 物化列；
- R&D 与交易备注富文本；
- 5W2H/Trace 列宽扩展。

## 测试

```text
rich-editor.php      PASS 36 / FAIL 0
rich-resource.php    PASS 15 / FAIL 0
universal-search     PASS 61 / FAIL 0
batch21-after-sales  PASS 113 / FAIL 0
rnd-pages            PASS 36 / FAIL 0
rnd-excellence-pages PASS 248 / FAIL 0
verify.php           PASS 1,361 / FAIL 0 / WARN 0
release-check.php    READY
```

## 发布后检查

```text
/health → 3.79.0 / git-ai-test-v3.79.0
tag ai-test-v3.79.0
```

回滚点：`ai-test-v3.78.0`。
