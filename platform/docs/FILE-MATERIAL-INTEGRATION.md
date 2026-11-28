# 物料 × 文件管理系统关联方案（2026-11-28）

## 1. 目标

把“物理文件、版本、权限、审计”收敛到文件中心，把“物料、报价、品类、订单、问题”等业务对象只保留关联关系，避免每个业务表重复保存文件 URL、大小和权限。

```text
sc_file（唯一物理文件元数据，内容寻址 + 版本 + 配额）
   │ 1:N
sc_file_object_link（通用关联表：文件 → 物料/报价/订单/问题/企业）
   │
material / listing / order / issue / ...
```

`material_attachment` 保留为历史图片/图纸资产表，不物理迁移；新上传统一进入 `sc_file`，通过 `sc_file_object_link` 关联到 `material.id`。已有物料图库继续展示历史资产，新增文件走文件中心。

## 2. 最优方案

### 2.1 单一物理文件

- 文件内容只存一份，使用 SHA-256 内容寻址；
- `sc_file` 保存逻辑文件名、MIME、大小、可见性、分类、状态、版本；
- `sc_file_version` 保留历史版本；
- `sc_file_share` / `sc_file_download` 保留分享和下载审计；
- 不在 `material` / `listing` 表新增 `file_path` 字段。

### 2.2 通用业务关联

新增 `sc_file_object_link`：

| 字段 | 说明 |
|---|---|
| `file_id` | 指向 `sc_file.id` |
| `object_type` | material / listing / category / order / issue / enterprise / project |
| `object_id` | 业务主键字符串 |
| `object_label` | 展示名快照（防止对象删除后链接无法展示） |
| `object_url` | 站内安全 URL 快照 |
| `link_role` | image / datasheet / drawing / certificate / manual / attachment |
| `is_primary` | 主图/主文件 |
| `sort` | 排序 |
| `unlinked_at` | 软移除，不物理删除 |

唯一键：`(file_id, object_type, object_id, link_role)`，重复关联复用并恢复。

### 2.3 权限

读取：

```text
public      所有人
tenant      同企业
private     文件所有者 / 管理员
```

业务对象页按当前用户过滤；匿名只看到 `public`。上传到物料附件要求：

```text
listing.create 或 admin
```

文件所有者才能分享、编辑、回收站、恢复；业务对象只获得“关联/只读预览”。

### 2.4 路由与 UI

- 物料详情 `/p/{listing_id}` 增加“物料附件”区：
  - 历史 `material_attachment` 图库继续展示；
  - 新上传通过 `/files`（`action=link_upload`）写入 `sc_file` 并关联 `material.id`；
  - 文件链接统一进入 `/files/view?key=...`。
- 文件预览 `/files/view` 增加“关联对象”卡：
  - 显示对象类型、对象链接、用途、主文件标记；
  - 可回到物料/报价/订单/问题。
- 文件列表保留独立文件管理，不把业务附件混入“我的文件”默认视图；后续可增加“物料文件”筛选。

### 2.5 迁移与回填

1. 只新增 `096_file_object_links.sql`，不修改既有表；
2. 历史 `material_attachment` 不动，避免迁移失败；
3. 新上传立刻形成 `sc_file` + link；
4. P1 可做一次性回填：对历史 `material_attachment` 静态路径创建 `sc_file` 记录并关联，但必须先人工确认路径可读、SHA 可计算；
5. 生产执行前备份并人工确认迁移台账。

### 2.6 规格书（datasheet）入口

`link_role=datasheet` 是物料/商品规格书的统一角色：

- 物料详情 `/p/{id}` 提供「规格书」面板与统一入口 `/p/{id}/datasheet`（查看）/ `?download=1`（下载）；
- 有文件中心上传时优先跳 `/files/view`、`/files/download`；
- 兼容历史 `material_attachment.type=datasheet` 与 `material.datasheet_url`；
- 无上传时基于物料数据库字段实时生成 HTML（缺失字段「未提供」，不推断/不补造）；
- 卖家提报表单（`/seller/listings/new`、`/seller`）可随提报上传规格书，同一文件同时关联 material 与 listing；
- 详见 `MATERIAL-DATASHEET.md`。

## 3. 验收标准

```text
上传物料附件 → sc_file 落盘 + sc_file_version
              + sc_file_object_link(material)
物料详情 → 只显示当前用户可见文件
文件预览 → 反查关联物料/报价
分享链接 → 匿名只读，不暴露私有文件
回收站 → 物料关联保留但文件只读/不可下载
删除 → 无物理删除，link 软移除
规格书 → 上传优先文件中心，缺省实时生成，历史附件/外链兼容
```

## 4. 风险与边界

- 历史 `material_attachment` 与 `sc_file` 双轨，短期接受；
- 文件配额按所有者计算，业务对象不重复占配额；
- `object_url` 做站内路径校验，禁止开放重定向；
- 不新增 `ON DELETE CASCADE`，关联删除一律软移除；
- Office 在线协同编辑仍为 P1（见 `FILE-ONLINE-EDIT.md`）。

## 5. 后续

- 物料列表显示附件数（一次 `GROUP BY` 查询）；
- 采购/订单/项目的附件入口复用同一 `link_upload`；
- 对象级 ACL、文件病毒扫描、对象存储化、分片上传。
