# v3.76.0 发布说明

## 主题

问题提报页富文本化，以及富文本数据一致性收口。

## 新增

### 提报问题页 7 个 textarea 富文本

```text
问题描述
What / 问题现象
Why / 原因与影响
Who / 谁受影响
How / 如何复现
How / 如何处理
How / 如何验证
```

支持：

- 颜色、字体、字号；
- 加粗、斜体、下划线、删除线；
- 列表、引用；
- 超级链接；
- 单行紧凑模式；
- 新建阶段不内联上传资源，资源继续通过「多媒体描述」提交。

### 问题描述富文本闭环

- 新建时服务端 `RichText::sanitize(20000)`；
- 详情页 `RichText::html()` 安全显示；
- 旧纯文本描述兼容自动链接与 @提醒。

### 富文本数据一致性

- 相似问题匹配使用描述纯文本；
- 自动 Trace 的 Why 使用纯文本；
- 问题 CSV 导出剥离 HTML；
- 消息搜索摘要剥离 HTML。

## 安全

- `<script>`、iframe、表单、事件属性移除；
- 外部链接自动补 `nofollow ugc noopener noreferrer`；
- 内部资源 URL 白名单；
- CSRF + 登录 + 资源归属校验。

## 测试

新增/更新：

```text
tests/rich-editor.php        PASS 30 / FAIL 0
tests/universal-search.php   PASS 61 / FAIL 0
tests/issue-media.php        PASS 17 / FAIL 0
issue-center-ui.php          PASS 57 / FAIL 0
issue-5w2h.php               PASS 11 / FAIL 0
verify.php                   PASS 1,361 / FAIL 0 / WARN 0
release-check.php            READY
```

## 发布后检查

```text
/health → 3.76.0 / git-ai-test-v3.76.0
X-App-Version / X-Release-Id
tag ai-test-v3.76.0
```

回滚点：

```text
ai-test-v3.75.0
```
