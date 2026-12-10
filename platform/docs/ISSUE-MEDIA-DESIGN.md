# 问题多媒体描述 · 设计与开发方案

> 版本：v3.74.0 · 2026-12-10
> 目标：把问题描述从纯文本升级为「文字 + 图片 + 声音 + 视频 + 文件 + 超级链接」的完整证据入口。

## 1. 需求丰富

原描述框只能输入文字，现场问题经常需要：

- 截图：报错界面、批次标签、质检照片；
- 声音：电话沟通、现场异响、语音说明；
- 视频：设备动作、包装破损、发货过程；
- 文件：PDF 报告、Excel 对账、Word 说明、ZIP 证据包；
- 超级链接：外部工单、云盘报告、监控回放。

因此描述区升级为：

```text
文字描述（必填）
  + 多媒体附件（可选，最多 9 个文件）
  + 超级链接（可选，最多 5 个）
  + 可见范围（公开 / 内部）
```

## 2. 数据库

新增 additive 迁移：

```text
database/147_issue_media.sql
```

表：

```sql
sc_issue_media (
  id, issue_id, uploader_user_id,
  media_type,        -- image/video/audio/file/link
  storage_key,       -- 非 link：存储相对路径
  external_url,      -- link：http(s)
  title, mime, size_bytes, sha256,
  visibility,        -- public/internal
  sort_order, created_at
)
```

特点：

- 不改原表、不删除原数据；
- 新建独立表，问题附件与描述媒体互不影响；
- 索引按 `issue_id + sort_order`，列表稳定排序；
- 无外键级联删除，避免隐式删除。

## 3. 存储与安全

新增：

```text
app/Storage/IssueMediaStorage.php
app/Repository/PdoIssueMediaRepository.php
app/Domain/IssueMediaService.php
```

### 文件限制

| 类型 | 扩展名 | 上限 |
|---|---|---:|
| 图片 | jpg/jpeg/png/gif/webp | 8MB |
| 视频 | mp4/webm | 50MB |
| 声音 | mp3/wav/m4a/ogg/aac/webm | 25MB |
| 文件 | pdf/zip/docx/xlsx/txt/csv | 20MB |
| 合计 | — | 100MB |

### 安全控制

- 白名单扩展名；
- 服务端 `finfo` MIME；
- 魔数校验（JPEG/PNG/GIF/WEBP/MP4/WEBM/MP3/WAV/M4A/OGG/PDF/ZIP/DOCX/XLSX）；
- 图片尺寸校验；
- 随机文件名，不覆盖、不拼接用户路径；
- 文件落在 `storage/issue-media`，**不放在 public**；
- 鉴权路由 `/issues/media/{id}` 下发；
- 校验问题可见性、内部可见性；
- 支持 HTTP Range，便于音频/视频拖动；
- 强制 `X-Content-Type-Options: nosniff`；
- 非媒体类型强制下载；
- 链接只接受 `http(s)`，带 `rel="nofollow ugc noopener noreferrer"`。

## 4. 上传流程

```text
填写文字
  ↓
选择/拖入文件，或浏览器录音
  ↓
前端预览 + 数量/大小即时提示
  ↓
提交 /issues（multipart/form-data + CSRF）
  ↓
服务端校验全部文件
  ↓
存储文件到 storage
  ↓
创建问题
  ↓
写入 sc_issue_media
  ↓
跳转问题详情
```

若媒体写入失败，问题仍创建，详情页提示补充；不会回滚已创建的问题。

## 5. UI

新增组件：

```text
views/components/issue-media-composer.php
views/components/issue-media-gallery.php
public/assets/js/issue-media.js
```

创建页：

- 拖拽/点击上传；
- 图片/视频/音频预览；
- 声音录制（MediaRecorder）；
- 链接行增删；
- 可见范围；
- 无 JS 时仍可上传文件和填写链接。

详情页：

- 图片网格；
- 视频播放器；
- 音频播放器；
- 文件下载卡；
- 链接卡；
- 内部可见标识；
- 明确的多媒体描述标题。

## 6. 测试

```text
tests/issue-media.php
```

覆盖：

- 扩展名白名单；
- 音频类型归类；
- 非法扩展拒绝；
- 音频魔数/大小校验；
- 链接规范化/非法链接/数量上限；
- SQLite 仓储写入、排序、内部可见性过滤；
- 创建表单/编辑器/详情页/鉴权路由/迁移契约。

HTTP 冒烟：

- 创建带音频和链接的问题；
- 详情页展示多媒体；
- `/issues/media/{id}` 返回正确 Content-Type/Length。

## 7. 部署

```powershell
php material/platform/bin/db-migrations-apply.php --database=mats_platform_next2 --files=147 --execute
```

迁移为 `CREATE TABLE IF NOT EXISTS`，不包含 DROP/DELETE/TRUNCATE。

## 8. 已知边界

- 音频录制依赖浏览器 MediaRecorder；不支持时回退文件上传；
- 媒体写入问题后失败时，问题会保留并提示补充；
- 没有自动清理未关联的孤儿文件（后续可加离线清道夫，不能自动删除业务数据）；
- 文件类型以白名单为准，不接受任意附件。
