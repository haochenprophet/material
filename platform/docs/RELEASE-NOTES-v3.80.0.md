# v3.80.0 发布说明

## 主题

需求规格富文本 + 售后原因富文本 + 后续建议收口。

## 新增

- 需求发布 `spec` / `quality_requirements` 升级为富文本；
- 需求详情使用 `RichText::html()` 渲染；
- 卡片摘要使用纯文本；
- 去重 hash、内容风控使用纯文本；
- 需求模板保存/回填支持富文本并服务端清洗；
- 售后原因富文本，`reason` 扩为 `MEDIUMTEXT`，新增 `reason_plain`；
- 售后搜索、CSV 使用纯文本。

## 此前版本已包含

v3.78 / v3.79：

- 任务/消息资源鉴权下发；
- 旧 uploads 鉴权垫片；
- plain-text 物化列；
- R&D 与交易备注富文本；
- 5W2H/Trace 列宽扩展。

## 测试

```text
rich-editor.php      PASS 37 / FAIL 0
rich-resource.php    PASS 15 / FAIL 0
universal-search     PASS 61 / FAIL 0
demand-center        PASS 161 / FAIL 0
batch21-after-sales  PASS 113 / FAIL 0
rnd-pages            PASS 36 / FAIL 0
rnd-excellence-pages PASS 248 / FAIL 0
verify.php           PASS 1,361 / FAIL 0 / WARN 0
release-check.php    READY
```

## 发布后检查

```text
/health → 3.80.0 / git-ai-test-v3.80.0
tag ai-test-v3.80.0
```

回滚点：`ai-test-v3.79.0`。
