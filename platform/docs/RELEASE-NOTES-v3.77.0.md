# v3.77.0 发布说明

## 主题

富文本资源安全加固、问题提报页富文本与最终验收矩阵。

## 新增/修复

### 安全加固

- 拒绝 `javascript:` 链接；
- 拒绝 `data:` 图片；
- 拒绝协议相对 `//evil.example`；
- 拒绝 `../`、`\` 路径穿越；
- 拒绝外部视频 `poster`；
- 200KB 以上 HTML 降级为纯文本；
- 样式属性继续白名单过滤。

### 问题提报页

- 7 个 textarea 富文本化；
- 问题描述服务端 `RichText::sanitize(20000)`；
- 详情页富文本安全渲染；
- 新建阶段不内联资源，提交后可在追踪页补充。

### 数据一致性

- 相似问题使用描述纯文本；
- 自动 Trace Why 使用纯文本；
- 问题 CSV 剥离 HTML；
- 消息搜索摘要剥离 HTML。

### 验收文档

- `docs/RICH-EDITOR-FINAL-ACCEPTANCE.md`
- 需求、页面、资源、安全、测试、发布全矩阵。

## 测试

```text
tests/rich-editor.php        PASS 33 / FAIL 0
tests/issue-media.php        PASS 17 / FAIL 0
tests/comment-rich.php       PASS 14 / FAIL 0
tests/universal-search.php   PASS 61 / FAIL 0
issue-center-ui.php          PASS 57 / FAIL 0
issue-5w2h.php               PASS 11 / FAIL 0
messaging.php                PASS 20 / FAIL 0
task-center.php              PASS 41 / FAIL 0
a11y.php                     PASS 92 / FAIL 0
i18n-ui-residual             PASS 5 / FAIL 0
i18n-locale-coverage         PASS 32 / FAIL 0
verify.php                   PASS 1,361 / FAIL 0 / WARN 0
release-check.php            READY
```

## 发布后检查

```text
/health → 3.77.0 / git-ai-test-v3.77.0
X-App-Version / X-Release-Id
tag ai-test-v3.77.0
```

回滚点：

```text
ai-test-v3.76.0
```
