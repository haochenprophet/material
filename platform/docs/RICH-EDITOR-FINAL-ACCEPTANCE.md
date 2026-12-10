# 富文本资源编辑器 · 最终验收矩阵

> 版本基线：v3.76.0 / 当前 HEAD 含安全加固  
> 目标：问题追踪页全部文本框富文本资源化，并复用至问题、任务、消息。

## 1. 需求映射

| 需求 | 实现 | 证据 |
|---|---|---|
| 追踪页全部 textarea | 13 个 textarea → RichEditor | `/issues/8/track` 19 个编辑器 |
| 追踪页单行描述字段 | 6 个 text input → 紧凑 RichEditor | 页面 6 个 `is-compact` |
| 图片 | 上传 + 内联 `<img>` | `/issues/media/upload`、`/task-center/media/upload`、`/messages/media/upload` |
| 视频 | 上传 + 内联 `<video>` | 扩展名/MIME/魔数校验 |
| 声音 | 上传 + 内联 `<audio>` | IssueMediaStorage / CommentMediaStorage |
| 文件 | 上传 + 链接 | PDF/ZIP/DOCX/XLSX/TXT/CSV |
| 超链接 | 工具栏 + 服务端安全属性 | `nofollow ugc noopener noreferrer` |
| 颜色 | 文字颜色 | `<font color>` / 白名单样式 |
| 字体 | 字体、字号 | `fontName` / `fontSize` |
| 后台数据库记录 | 5W2H/描述/备注/Trace/消息正文 | 文本列 + `sc_issue_media` |
| 文件/视频管理 | 存储、类型、大小、鉴权/公开路径 | `IssueMediaStorage` / `CommentMediaStorage` |
| 超链接生成 | 编辑器 link 按钮 + 富文本清洗 | `RichText::safeLink()` |
| 全站同类输入 | 问题新建/详情/Trace、任务 Trace、消息 | 见下表 |

## 2. 页面覆盖

| 页面 | 字段 | 资源 |
|---|---|---|
| `/issues/{id}/track` | 13 个 textarea | 问题资源鉴权接口 |
| `/issues/{id}/track` | 6 个单行描述 | 问题资源鉴权接口 |
| `/issues/new` | 7 个 textarea | 新建阶段不内联，提交后补资源 |
| `/issues/{id}` | 公开/内部回复 | 问题资源鉴权接口 |
| `/issues/{id}/trace` | Why / How / Remark | 问题资源鉴权接口 |
| `/task-center/task` | Trace 正文 | 任务公开 uploads |
| `/messages` | 消息正文 | 消息公开 uploads |

## 3. 安全验收

- `<script>` / iframe / form / input 移除；
- `on*` 事件属性移除；
- `javascript:` / `data:` 媒体拒绝；
- `//evil.example` 协议相对链接拒绝；
- `../` 路径穿越拒绝；
- 外部 `video poster` 拒绝；
- 外链强制 `nofollow ugc noopener noreferrer`；
- `style` 属性白名单 + 危险表达式拒绝；
- 200KB 以上 HTML 降级纯文本；
- CSRF、登录、资源归属校验；
- 时间线/CSV/搜索摘要剥离 HTML。

## 4. 自动化验收

```text
tests/rich-editor.php： PASS 33 / FAIL 0
tests/issue-media.php： PASS 17 / FAIL 0
tests/universal-search.php：PASS 61 / FAIL 0
issue-center-ui.php： PASS 57 / FAIL 0
issue-5w2h.php： PASS 11 / FAIL 0
comment-rich.php： PASS 14 / FAIL 0
messaging.php： PASS 20 / FAIL 0
task-center.php： PASS 41 / FAIL 0
a11y.php： PASS 92 / FAIL 0
i18n-ui-residual： PASS 5 / FAIL 0
i18n-locale-coverage： PASS 32 / FAIL 0
verify.php： PASS 1,361 / FAIL 0 / WARN 0
```

## 5. 发布验收

```text
v3.75.0 已发布：全站富文本基础能力
v3.76.0 已发布：问题提报页富文本 + 数据一致性
v3.77.0 待发布：富文本安全加固
```

## 6. 已知边界

- 新建问题阶段无内联资源；
- 任务/消息内联资源为公开 uploads；
- 需求中心、售后、结算、R&D 部分长文本未接入；
- 富文本未建立独立 plain-text 全文索引；
- 富文本依赖 JS 同步隐藏字段，服务端始终二次清洗。
