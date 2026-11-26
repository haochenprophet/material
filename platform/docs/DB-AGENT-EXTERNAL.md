# 外部数据库目录盘点与复用建议（DB-AGENT-EXTERNAL）

- 生成时间：2026-11-26
- 盘点范围：`E:\patent-sys\material\database`（12 份 SQL）+ `E:\patent-sys\database`（206 份 SQL dump）
- 目标库对照：`material/platform/database/generated/mats_platform_next2`（77 张表）
- 方式：**纯静态只读解析**（正则解析 dump 文本，不连接任何数据库、不连写库、不执行 DDL/DML/删除）
- 结论前置：外部 dump 是**演示级测试数据 + 企业遗留结构模板**，可复用的价值在**结构模式与字段域**，不在数据本身；**禁止直接导入生产**（第 6 节）。

---

## 0. 结论摘要

1. 共 **218 份 SQL、32,288,992 B（≈30.8 MiB）**，含 **7,948 条 `CREATE TABLE`**（**3,799 个唯一表名**），估算 **≈138,135 行数据**；其中 **91%（7,236 张）**是 `stock.sql`/`stock_d.sql` 的"每股一张表"同构时间序列。
2. 数据高度集中在 3 处：`hardware.sql`（27,907 行企业料号主数据）、`stock_d.sql`（88,054 行行情）、`world.sql`（5,302 行国家/城市字典）；**56 份文件是纯 DDL（0 行数据）**，典型是 `material/database` 的 9/12 份模板。
3. 与 `mats_platform_next2` **同名表仅 6 张**（address/contract/org/project/role/user），且**语义全不兼容**；**列名重叠 74 个**但多为 `name/status/remark/url` 等通用词，**不存在可直接对接的表**。
4. 真正可复用（跨文件反复出现）的是 8 个**结构模式**：5W1H 通用信封（27 份文件）、`url` 链接注册表（**175 处 / 136 份文件**）、`id<实体>+uuid+time` 三元组、组织树（parents/firstchild/nextsibling、left/right/height）、文件元数据（md5/size/url）、字典族（type/status/level/authorize）、时间序列（每股一表反模式）、ERP 事件表族（company 25 表）。
5. P0 建议只做三件事：**只读解析目录**、**`hardware.sql` → 影子库 `hardware_learning` → `legacy_part`/`material` 幂等映射**、**`sc_field_mapping` 映射注册表 + 校验清单**；其余（字典、URL 注册表、知识库、行情历史、组织树、地理字典）进 P1/P2 能力视图，不迁数据。
6. 7 条硬性理由阻止直接导入生产：来源授权不明、个人信息明文、含 `mysql.*` 系统表与凭据、dump 自带 **7,986 条 `DROP TABLE` + 12 条 `DROP DATABASE`**、字符集/结构不兼容、数据量与质量仅演示级、命名与保留字冲突。

### 0.1 最高价值 5 项（按收益排序）

| 排序 | 价值项 | 依据 | 落地形态 |
|---:|---|---|---|
| 1 | `hardware.sql` Greatwall CIS **27,907 行**企业料号库 | 全库存唯一具备生产体量的主数据（27,901 唯一料号、15 个 Part Type 桶） | `legacy_part`（已有）+ `material` 补 `datasheet_path/footprint/schematic_symbol` |
| 2 | **5W1H + `url` 链接注册表**（136 份文件同构） | 跨库最稳定、最高频的约定（`url` 175 处） | `sc_entity_context` + `sc_url_registry`（新增能力） |
| 3 | **33 列 `materiel` → 平台四表** 映射（14 直接 + 19 派生） | 已有 `FieldMapping.php`/`005_migration_legacy.sql` 可验证的完整链路 | 升级为 `sc_field_mapping` 注册表 + `v_material_master_enriched` |
| 4 | 组织树 / 文件元数据 / 字典族三件套 | `organization` 22 列树、`file` 17 列、`type` 28 库 30 处 | `v_org_tree`、`sc_file`（`md5→sha256`）、`sc_dict_item` |
| 5 | **"每股一表"（3,617 表）反模式**的改造经验 | 88,054 行行情 + 表数量爆炸的真实样本 | `price_history` 分区表设计（不照搬） |

---

## 1. 目录摘要

### 1.1 规模与结构统计（口径见附录 A）

| 指标 | 数值 | 说明 |
|---|---:|---|
| SQL 文件 | 218 | `material/database` 12 + `database` 206 |
| SQL 字节合计 | 32,288,992（≈30.8 MiB） | `database` 17,298,367 + `material/database` 14,990,625 |
| CREATE TABLE | 7,948 | 出现次数，含 `_d.sql` 镜像重复 |
| 唯一表名 | 3,799 | 去重后；其中 sh*/sz* 证券代码表占绝大多数 |
| 有表的文件 / 空表文件 | 213 / 5 | 空：`debt_d.sql`(0 B)、`manufacturer.sql`、`patch.sql`、`patch_url.sql`、`where.sql` |
| 有数据文件 / 纯 DDL 文件 | 162 / 56 | 纯 DDL 主要是 `material/database` 模板与 `contract/organization/address/file/image` 等 |
| 估算总行数 | ≈138,135 | `INSERT` 元组数 |
| 镜像 `_d.sql` 文件 | 55 | `xxx.sql` / `xxx_d.sql` 成对，内容近似重复 |
| 未解析文件 | 6 | `mysql.tar.bz2`（84,177,562 B，二进制备份）、`README.md`、`backup.sh`/`export.sh`/`import.sh`/`tar_mysql_db.sh` |

### 1.2 结构质量画像（重要）

| 维度 | 分布 | 含义 |
|---|---|---|
| 字符集 | `utf8` **7,718**（97.1%）、`latin1` 104、`utf16` 93、`utf8mb3` 16、`utf8mb4` 13、`gbk` 4 | 平台统一 `utf8mb4/utf8mb4_0900_ai_ci`；`utf16` 来自 MS Access 导出，**不能直接作为普通表默认字符集使用** |
| 引擎 | InnoDB 7,922、MyISAM 20、CSV 4、myisam 2 | 大写 MyISAM/CSV 全部属 `mysql.*` 系统库 dump；小写 `myisam` 2 张即 `hardware.sql` 的 MS Access 导出表 |
| 主键 | 有 PK 7,940 / 无 PK **8** | 无 PK：`hardware.sql.Greatwall CIS`、`hardware.sql.TMPPRTS`、`mysql(_d).general_log/slow_log/t` |
| 唯一键 | 7,471 表 | 大量"列组合做主键 + 同列再建 UK"的冗余写法 |
| **二级索引** | **仅 13 张表**（0.16%） | 除 7,236 张 stock 表外，712 张业务/元数据表也几乎没有查询索引，无法承接列表/检索 |
| 外键 | **仅 2 张**（`world.city`、`world.countrylanguage`） | 应用库 **100% 无外键**，引用完整性全靠应用层 |
| 列注释 | 462 表 | 注释覆盖率约 5.8%，语义只能靠列名与文件名推断 |
| 建表主键风格 | 复合主键常用于业务列：`materiel` 主键含 `time/name/type/barcode/date_code/priority` | 主键语义错误（随时间/属性变化），不可迁移 |

### 1.3 数据域分布

| 域 | 文件数 | 代表文件（表数/行数） | 价值判断 |
|---|---:|---|---|
| 硬件/元器件主数据 | 22 | `material/database/hardware.sql`（2 表 / **27,907 行**）、`database/hardware.sql`（10 表）、`hwdc`、`bluetooth_d`、`chip`、`fpga`、`pc`、`bmc`、`uboot`、`bios`、`item`、`product`、`spec`、`manufacturer`（0 表）、`driver`、`sdk`、`engine` | **最高**：唯一有生产级体量的主数据 |
| 知识/内容/文件 | 41 | `knowledge`（3 表 / 135 行）、`book`、`news`、`howtodo`、`iwant`、`question`、`what/who/where`、`file`、`image`、`pdf/audio/video`、`documentary`、`blog`、`bookmark`（173 行）、`manual`、`tutorials`、`translate`、`text`、`libary`、`search`、`mindmap`、`tree`、`timeline` | 中：URL 目录 + 知识链接模式可复用 |
| 组织/人事/政府 | 24 | `company.sql`（**25 表**）、`organization`（22 列树）、`people`（42 列）、`user`、`register`、`gov/govwr/egov`、`law`、`nation`（192 行）、`university`（90 行）、`military`、`level`、`authorize`、`admin`、`org`（3 列） | 中高：组织树/人员画像可借鉴，**含敏感个人信息** |
| 物料/库存/交易（ERP） | 22 | `materiel`（13 表 / 0 行）、`bill`（6/262 行）、`invoice`、`order`、`contract`、`customer`、`funds`、`debt`、`wage`、`salary`、`logistics`、`car`、`aircraft`、`address`（3 列）、`account`、`bank`、`constitute` | 高：字段域与平台 `material/listing/stock_*` 直接同构 |
| 编码/元数据/字典 | 18 | `type`、`status`、`field`、`table`、`uuid`、`sequence`、`code`（7 表 / 596 行）、`create`、`history`、`checkpoint`、`template`、`size`、`pin` | 中：字典规范化样板 |
| 医疗/生物 | 9 | `medical`、`tcm`、`disease`、`organ`、`bios`、`biosecurity`、`fish_scales` | 低：与物料平台无直接映射 |
| 金融/行情 | 3 | `price.sql`、`stock.sql`（**3,617 表**）、`stock_d.sql`（3,619 表 / **88,054 行**） | 结构经验高、数据无用 |
| MySQL 系统库/整机聚合 | 3 | `mysql_d.sql`（31 表 / 3,341 行）、`all_db_d.sql`（93 表整机 dump，含 `mysql.user`）、`all_db.sql`（71 表跨库合并） | **禁止导入**（第 6.3 条） |
| 其他/未归类 | 76 | 嵌入式与工具（`linux/os/uboot` dumps、`opensrc`、`src`、`compile`、`cpp`）、地理（`world` 5,302 行）、行业（`patent` 16 行、`relief`、`reservoir`、`radar`、`weather`、`water`、`farmland`）、知识与流程（`message`、`issue`、`sop`、`standard`、`training`、`task`）、纯结构（`patch`、`patch_url`、`debt_d` 0 字节） | 低：多为 3 列/单表脚手架 |

### 1.4 两个目录的定位差异

| 目录 | 定位 | 证据 |
|---|---|---|
| `material/database`（12 份） | **结构模板库**：9 份是 0 行 DDL，仅 `hardware.sql`（27,907 行 Greatwall CIS）、`test.sql`（19 行）、`status.sql`（2 行）有数据 | `materiel.sql` 13 表 0 行；`table.sql`/`tcm.sql`/`timeline.sql` 亦为模板 |
| `database`（206 份） | **微数据库集合 + 聚合库**：一库一文件，多为 3 列字典（`address/org/role/level/authorize` 等）或单表；`all_db(.d).sql` 是 71/93 表的跨库合并；`mysql_d.sql` 是系统库 | 128 份为单表文件；`all_db.sql` 合并 71 张业务表 |

---

## 2. 与 `mats_platform_next2` 的重叠与差异

### 2.1 同名表（6 张，全部语义不兼容）

| 外部表 | 外部定义 | 平台定义 | 差异与处理 |
|---|---|---|---|
| `address` | 3 列：`idaddress/name/time` | 平台 `address` 为收货地址（org/user 关联、省市区、联系人） | 仅名字相同；**不迁移** |
| `org` | 3 列：`idorg/name/time` | 平台 `org` 含 `parent_id/type/status/tenant` 等 | 外部是纯字典，可作枚举种子 |
| `role` | 3 列：`idrole/name/time` | 平台 `role` + `role_permission` + `org_member` 完整 RBAC | 外部无法承载权限模型 |
| `project` | 17 列：`idproject/name/serial_number/item/infor/type/owner/apply_time/…/schedule/position/source/url/status` | 平台 `project` 为供应链项目（org、时间、状态机） | 字段可作**申请/评审**补充参考 |
| `contract` | `contract.sql` 22 列（含 `from/to/amount/archive/archive_md5`）；`fish_scales.contract` 仅 1 列 | 平台 `contract` 为合同主表（金额、双方主体、状态机） | 22 列版本可参考"合同附件"模式 |
| `user` | `user.sql` 28 列（明文 `password/identification/question/answer`）；`mysql.user` 45 列权限位 | 平台 `user` + `user_identity` + `org_member`，密码 `password_hash` | **禁止迁移**（明文口令 + 身份信息）；仅结构参考 |

结论：**名称重叠 ≠ 结构兼容**。同名表反而最容易误判，导入前必须逐列比对（`bin/mapping-audit.php` 的既有做法）。

### 2.2 列名重叠（74 个）与含义

`action, address, alias, amount, approve, audio, author, barcode, city, code, contact, cost, country, credit, currency, customer, data_type, delivery, department, description, district, doc, email, file, from, id, idbill, idconstitute, image, imgage, item, key, level, logo, manufacture_date, measure, name, name_en, part_number, path, person, phone, price, priority, product, province, quantity, rate, remark, result, size, source, status, supplier, tax, telephone, text, time, title, to, total, type, unit, univalent, url, uuid, value, vedio, version, video, website, where, who, zone`

- 其中 **可直接语义对齐**的约 20 个：`part_number/barcode/supplier/price/quantity/unit/amount/tax/currency/url/logo/image/video/audio/file/size/remark/status/priority/name/description`。
- **易踩坑**：`idbill/idconstitute`（外部主键前缀命名，非平台 id）、`imgage`（拼写错误的图片列）、`vedio`（拼写错误的视频列）、`when/where/from/to/end/group/desc/key`（MySQL 保留字）、`time`（外部=创建/入库时间，平台=业务时间需区分）。

### 2.3 结构风格对照

| 维度 | 平台 `mats_platform_next2` | 外部 dump |
|---|---|---|
| 字符集/排序 | `utf8mb4` / `utf8mb4_0900_ai_ci` | `utf8` 为主（3 字节，emoji 截断）、`latin1/gbk/utf16` 混杂 |
| 主键 | `id BIGINT UNSIGNED AUTO_INCREMENT` + 业务唯一键 | `int(11)` 自增，常与业务列组复合主键 |
| 时间 | `DATETIME(3)` + `created_at/updated_at` 默认值 | `DATETIME` 无毫秒，`time/when` 语义混用，dump 内 `SET TIME_ZONE='+00:00'` |
| 二级索引 | 每表按查询面建复合索引 | 0.16% 表有二级索引 |
| 外键 | 少量关键外键 + 应用层约束 | 应用库 0 外键 |
| 注释 | 表/列 `COMMENT` | 5.8% 表有列注释 |
| 多租户/软删除/审计 | `tenant_id`、`status`、审计链 | 无租户、无软删除、无审计列 |
| 命名 | snake_case 语义化 | `id+实体`、5W1H、保留字、表名含空格（`` `Greatwall CIS` ``） |
| 数据规模 | 目标生产级 | 演示级（单库 0–600 行） |

---

## 3. 可复用结构模式

> 复用方式：**借模式、不借数据**。每个模式给出平台落点（新增能力视图/表，全部为建议，未建立）。

### P1 5W1H 通用信封（27 份文件完整具备）

- 字段集：`uuid, time, when/where/who/what/why/how, type, status, priority, remark, url`（`who` 出现在 349 张表、`where` 341、`what` 300、`when` 245、`time` 243、`status` 454、`remark` 443、`priority` 258、`uuid` 104）。
- 完整 5W1H 的文件：`materiel, request, tcm, timeline, audio, biosecurity, card, file, history, image, issue, message, medical_d, pqs5what, salary, solution, standard, tree, video, wage` 等。
- 价值：这是外部所有业务表的**统一元数据约定**，可直接映射为平台的"来源/上下文"层。
- 平台落点：`material_provenance`（已有）+ `documented_at/by/where` 语义；建议新增 `v_record_context`（记录级 5W1H 视图）与 `sc_entity_context` 表（`entity_type/entity_id/who/what/when/where/why/how`），可用于任意业务对象（订单/合同/质检/文件）的上下文挂载。
- 风险：`when/where/why` 与业务时间/地点混杂，需按 `entity_type` 定义取值域，否则退化为"什么都往里塞"的 EAV 陷阱。

### P2 URL 链接注册表（**175 处 / 136 份文件**，最高频复用）

- 同构 11 列：`idurl, who, what, type, url, logo, when, status, remark, priority, where`。
- 覆盖物料数据手册、官网、资讯、书籍、知识条目、图片/音视频外链。
- 平台落点：`material.datasheet_url`（已有）、`material_attachment`、`listing_media` 之外，建议新增 `sc_url_registry`（`owner_type/owner_id/kind/url/logo_url/status/checked_at`），并把 `material.datasheet_status` 的可用性探测挂到该表。
- 风险：外部 URL 含 **内网地址**（`http://tp-caevm-01/ET_Main/...`）与**本地盘符**（`J:\DataSheet\...`），导入前必须做 URL 规范化为相对路径或对象存储 key（第 5.5 校验项 V6）。

### P3 `id<实体> + uuid + time` 三元组

- 模式：自增 `id<entity>` + 业务 `uuid(45)` + `time`；`uuid` 出现 104 张表 / 71 份文件。
- 价值：外部跨库引用靠 `uuid`（如 `materiel.why` 注释"point why database uuid"、`organization.value_uuid`、`item.father/child`），是**无外键世界的软引用协议**。
- 平台落点：`material.uuid`、`legacy_id` 已有；建议在 `import` 时保留 `legacy_uuid` 并加 `UNIQUE`，作为增量对账键（与 `FieldMapping` 的 `uuid → material.uuid` 一致）。
- 风险：`uuid` 是 `VARCHAR(45)` 非二进制、无格式校验、存在空串占位；导入需 `COALESCE(NULLIF(TRIM(uuid),''), UUID())`（`005_migration_legacy.sql` 已如此处理）。

### P4 组织树（`organization.sql` 22 列 + `tree.sql`）

- `organization`：`node/type(root,leaf)/parents/child/firstchild/nextsibling/name/value_type/value_uuid/value_url/value/result/feedback/relationship`。
- `tree`：`node/left/parent/rigth/height`（左-右-兄弟 + 高度，可做闭包/嵌套集）。
- 平台现状：`org` 仅 `parent_id` 扁平结构。
- 平台落点：建议 `v_org_tree`（递归 CTE 输出 `path/level/ancestors`）+ 可选 `org_closure(ancestor_id, descendant_id, depth)`；采购组织/供应商集团/店铺归属都能复用。
- 风险：外部树节点同时承载"值/结果/反馈"，是"节点即万能单元格"的过度泛化，平台应拆为 `org` + 业务属性表。

### P5 文件元数据（`file.sql` / `image.sql`）

- 17 列：`idfile, uuid, name, type, md5, size, url, time, when, where, who, what, why, how, status, priority, remark`。
- 平台落点：`sc_file`（`sha256/size_bytes/mime_type/version/visibility`，见 `048_file_management.sql`）与 `sc_file_version`。
- 映射：`name→original_name`、`type→mime_type`、`size→size_bytes`、`url→stored_path`、`md5→` 需**重算 sha256**（md5 只作历史指纹，不可作为主键去重）。
- 风险：外部 `md5` 可为空/重复；`url` 是路径而非对象 key。

### P6 字典族（type/status/level/authorize/what/who/where/why/how）

- 出现量：`type` 30 张表 / 28 文件、`status` 14、`what` 12、`who` 7、`pin` 7；`code.sql` 还有 `lang/token/token_type/class/temp/string`（596 行）。
- 形态统一：`id<dict>` + `name` + `time`（少数 + `uuid`）。
- 平台落点：`category` / `attr_def` / `attr_option` / `uom` / `package`（已有），建议补 `sc_dict_item(code, dict_key, label, sort, status, source)` 承载 `type/status/level/authorize` 四类，避免每来一个来源就加一张表。
- 风险：外部字典是**孤立字典**（无 dict_key 概念），同名 `type` 在 28 个库里含义不同（`bill.type=IN/OUT`、`item.type`、`materiel.type=类目`），合并必须带 `dict_key` 命名空间。

### P7 时间序列：每股一表（反模式，价值在"改造经验"）

- `stock.sql`：1 张 `ID`（symbol 主表）+ **3,617 张** `sh*/sz*` 表，全部同构 9 列（`idprice, date, y_close, open, close, high, low, volume, turnover`）；`stock_d.sql` 含 **88,054 行**。
- 问题：表数量膨胀 → `information_schema`/备份/DDL 成本高、无法跨标的查询、无法加索引、无复权字段与币种单位。
- 平台落点：建议 `price_history`/`quote_history`（`symbol_id, trade_date, open, high, low, close, prev_close, volume, turnover, currency`，按 `trade_date` 分区 + `(symbol_id, trade_date)` 主键），承接 `listing_tier_price` 的历史化。
- 风险：这是**反面教材**，不要照搬；仅复用"OHLC 字段语义"。

### P8 ERP 事件表族（`company.sql` 25 表）

- 表：`account/attendance/code/commit/creative/customer/device/feedback/idea/invest/issue/market/person/plan/production/release/repair/request/review/service/source/stock/test/url/work`。
- 高价值子模式：
  - `device`：资产 + 借用（`owner/custodian/borrower/borrow_time/return_time/sell_time/status(Lost,Damage,Normal,Lend,sell)`）→ 可映射平台"寄售/借用库存/资产"能力。
  - `source`：资源供给（`who 可提供者, what 资源, price, start_time/end_time, status(Available/occupied/damaged)`）→ 可映射 `supplier_offer` / 库存可售性。
  - `request→plan→production→test→review→release`：工单生命周期链 → 平台 `qc_task/qc_report/project_task` 的状态机参考。
  - `issue`（`who 发现 / who_owner 解决 / start/end / status 处理中/已解决`）→ 售后工单 `sc_service_ticket`。
- 风险：列名大量保留字（`from/to/where/when`）、`account.receipt` 是 BLOB 凭证、`person` 含身份证/银行卡/公积金 → 敏感字段清单。

---

## 4. 字段域 → 平台表映射建议

| # | 外部字段域 | 来源（文件/表/行数） | 平台目标 | 映射类型 | 说明 |
|---|---|---|---|---|---|
| M1 | 物料主数据（14 列 CIS） | `material/database/hardware.sql` `Greatwall CIS` / 27,907 行 | `legacy_part`（已有）→ `material` + `manufacturer` + `package` | 直接 + 派生 | `Part Type→category_key`（`LegacyPartClassifier` 13 类）、`Part Number→part_number`、`Greatwall Number→greatwall_number`、`Component_Name→name`、`Description→description`、`Value→value`、`Package_Type→package`；**新增** `Data_Sheet→datasheet_path`、`PCB Footprint/Schematic_Part→material_attr` |
| M2 | 物料台账（33 列） | `material/database/materiel.sql` `materiel` / 0 行（结构） | `material`/`listing`/`stock_lot`/`material_provenance` | 已 33/33 覆盖 | 见 `FieldMapping.php`（14 直接 + 19 派生）与 `005_migration_legacy.sql` |
| M3 | 入库/成本/批次 | 同上 `inbound_quantity/cost_price/total_cost/date_code/life_date` | `stock_lot`/`stock_txn`（OPENING） / `stock_balance` | 派生 | 已有脚本；需补"批次号来源=date_code 或 LEG-id"规则 |
| M4 | 序列号/条码/DPN | `materiel.serial_number/barcode/part_number`、`item` 表 | `material.barcode`、`material_alias`（别名/DPN） | 派生 | `material_alias` 可承接 `Greatwall Number` 第二料号 |
| M5 | 厂商 | `materiel.manufacturer`、`hardware Description`（供应商名） | `manufacturer` / `brand` | 派生（维表） | 需规范化（`IHHEC/MC/Realtek/ITE/UBIQ` 大小写与别名） |
| M6 | 封装/单位 | `hardware.Package_Type`、`materiel.type`、`code.type` | `package` / `uom` | 直接 | 平台 `package.code/name`；建议补 `package.family`（SMD/DIP/BGA…） |
| M7 | 库存/仓储 | `materiel.location/owner/to`、`company.device`、`company.source` | `stock_balance`/`warehouse`/`location`/`listing_stock` | 派生 | `location` 文本 → `location` 维表；`owner` → `store` |
| M8 | 价格/行情 | `price.sql`（`ID/price/sh000001`）、`stock*.sql` | `listing_tier_price`（现价）/ 建议 `price_history` | 结构复用 | 分层价、历史价、成本三者分离 |
| M9 | 组织/人员 | `organization`、`company.person/role/worker_number`、`people` | `org`/`org_member`/`user`/`user_identity` | 派生（脱敏后） | 仅映射 `org.name/node/parents`；**人员敏感字段禁止入库** |
| M10 | 文件/附件 | `file.sql`、`image.sql`、`contract.archive/archive_md5` | `sc_file`/`sc_file_version`/`material_attachment` | 派生 | `md5→sha256` 重算；`archive_type` → `mime_type` |
| M11 | 链接注册表 | 175 处 `url` 表 | 建议 `sc_url_registry`；现落 `material.datasheet_url` | 结构复用 | 见 P2 |
| M12 | 字典/枚举 | `type/status/level/authorize` 等 | `category`/`attr_def`/`attr_option`/建议 `sc_dict_item` | 派生 | 带 `dict_key` 命名空间 |
| M13 | 编码/知识 | `knowledge`(3 表/135 行)、`book/news/howtodo/question`、`code`(596 行) | 建议 `sc_knowledge_link`（P1） | 结构复用 | 平台当前无知识库表 |
| M14 | 地理 | `world.sql`(3 表/5,302 行)、`nation.sql`(192 行)、`university`(90 行) | `address.region`、`material_provenance.country` | 校验字典 | 建议作为"国家/地区代码"校验源（`country` 列 28 张表） |
| M15 | 合同/单据 | `contract.sql`（22 列）、`bill.sql`（6 表/262 行） | `contract`/`invoice`/`sales_order` | 参考 | `tax/amount/from/to/archive_*` 字段语义可对齐 |
| M16 | 专利/项目 | `patent.sql`（16 行）、`project`（17 列）、`all_db.patent_law*` | 建议 `patent` 域（P2） | 参考 | 仓库名 `patent-sys`，专利法与专利项目可作独立知识域 |

---

## 5. P0 方案：解析 / 映射 / 校验（不导入生产）

### 5.1 能力分层

| 级别 | 能力 | 是否碰数据库 | 前置 |
|---|---|---|---|
| **P0-A** | 外部目录只读解析器（结构目录 JSON + 报告） | 否（纯文件解析） | 无 |
| **P0-B** | `hardware.sql` → 影子库 `hardware_learning` → `legacy_part`/`material` 幂等导入 | 是（**新库，非生产**） | DBA 建库授权；备份 |
| **P0-C** | `sc_field_mapping` 映射注册表 + `v_material_master_enriched` | 是（**测试库** `mats_platform_next2`） | P0-B 通过 |
| **P0-D** | 校验清单（8 类）与验收报告 | 只读 | P0-B/C |
| P1 | `sc_dict_item`、`sc_url_registry`、`sc_knowledge_link`、`price_history` | 否（先只出设计） | P0 验收 |
| P2 | 组织树闭包、资产借用、地理字典、专利域 | 否 | P1 |

### 5.2 P0-A 只读解析器规范

- 输入：两个目录的全部 `*.sql`（`Get-ChildItem -Recurse -Filter *.sql`）。
- 解析：`CREATE TABLE` 块 → 表名、列名/类型/长度/可空/默认/AUTO_INCREMENT/注释、PK/UK/普通索引/FK、`ENGINE/DEFAULT CHARSET/COLLATE`；`INSERT INTO` 计数与元组数。
- 输出（只写 `platform/storage/db-external/`，不写库）：
  - `schema-catalog.json`：每文件 → 库名、表数、列数、索引、字符集、估算行数、域标签；
  - `schema-report.md`：与本文同口径的统计；
  - `field-domains.csv`：`file,table,column,type,comment,domain_guess`。
- 约束：**不执行 SQL**；含 `DROP TABLE` 的文件只统计不执行；遇到 `#[0-9]` 记录数注释直接采用。
- 验收：输出 `218 文件 / 7,948 CREATE TABLE / 3,799 唯一表名 / ≈138,135 行` 与本文口径一致（允许 ±1% 因边界写法）。

### 5.3 P0-B 影子库导入（沿用 `import-legacy-parts.php` 先例）

1. **建库（仅影子库）**：`CREATE DATABASE hardware_learning DEFAULT CHARSET utf8mb4`（库名受 `migration-run.php` 同款白名单校验：仅 `*_learning` / `mats_platform_*`）。
2. **字符集重建**：`hardware.sql` 表声明为 `ENGINE=myisam DEFAULT CHARSET=utf8mb4`（MS Access 导出），需按目标 MySQL 8 重建为 `InnoDB/utf8mb4`；**禁止**把 `utf16` 声明原样执行（第 6.5 条）。
3. **落表**：建 `stg_greatwall_cis`（**14 列全保留 + 原始行哈希**，`source_row_hash=sha256(part_type|part_number|component_name)`），再映射到 `legacy_part`（`ON DUPLICATE KEY UPDATE`，见 `platform/app/Repository/PdoLegacyPartRepository.php`）。
4. **补齐能力列**：`legacy_part` 现有 `part_type/category_key/subcategory_key/part_number/greatwall_number/component_name/description/value/package_type`，缺 `datasheet_path/footprint/schematic_symbol/part_limit`；`Optional`、`Sub-category` 实测 100% 空可直接丢弃。新增列用**加列 DDL（additive）**，不删不改现有列。
5. **阈值对齐**：现脚本要求 `>=25,260`，实测 **27,904 行可解析**（27,907 条 INSERT 中 3 条列数异常需人工复核），导入后 `legacy_part` 应 ≈27,901（3 行重复料号按 `source_key` 去重）。
6. **不触碰生产**：目标 PDO 只连 `hardware_learning`；生产 `mats_platform_next2` 前后行数快照 diff 必须为 0。
7. **回滚**：影子库可整库重建（`DROP DATABASE hardware_learning` 属删除，**必须按 `DATABASE-DELETE-POLICY.md` 人工确认**后才可执行；默认保留）。

### 5.4 P0-C 映射注册表（草案，**未执行**）

```sql
-- 建议：platform/database/063_field_mapping_registry.sql（草案，未执行；061/062 已被规模主体/物料占用）
CREATE TABLE IF NOT EXISTS sc_field_mapping (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  source_domain VARCHAR(32) NOT NULL,     -- materiel | hardware_cis | company | price
  source_table  VARCHAR(64) NOT NULL,
  source_column VARCHAR(64) NOT NULL,
  target_table  VARCHAR(64) NOT NULL,
  target_column VARCHAR(64) NOT NULL,
  transform     VARCHAR(32) NOT NULL DEFAULT 'direct', -- direct|derive|enum|concat|todo
  status        ENUM('mapped','derived','unmapped','blocked') NOT NULL DEFAULT 'unmapped',
  note          VARCHAR(255) NULL,
  created_at    DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_field_map (source_domain, source_table, source_column, target_table, target_column),
  KEY idx_field_map_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='外部字段映射注册表';
```

- 由 `FieldMapping.php`（33 列）+ 本文 M1（14 列）生成 seed；`bin/mapping-audit.php` 改为读表并输出 `mapped/derived/unmapped` 覆盖率。
- 验收：`unmapped = 0`、`blocked` 仅限敏感字段（password/identification/bank_card/authentication_string）。

### 5.5 P0-D 校验清单（8 类，全部只读）

| 编号 | 校验 | 方法 | 通过标准 |
|---|---|---|---|
| V1 | 行数核对 | `COUNT(*)` vs 解析值 | `legacy_part` ≈27,901 ±0；差异逐行登记 |
| V2 | 唯一性 | `source_key`/`part_number` 重复 | 重复=3 行（已知）且全部去重成功 |
| V3 | 空值率 | 按列统计 `''`/`NULL`/`#N/A` | `Optional`=100% 空 → 丢弃；`Data_Sheet` 缺失 485（1.7%）；`Sub-category` 100% 空 → 丢弃 |
| V4 | 枚举白名单 | `Part Type` ∈ 15 值 | 16 行（`ASUS_SYMBOL` 15、`0BBATTERY` 1）**未被 `LegacyPartClassifier` 覆盖** → 必须补映射或标 `unmapped`，禁止静默落 `ic` |
| V5 | 字符集 | 逐表检查 `DEFAULT CHARSET` | 目标库 100% `utf8mb4`；`utf16/latin1/gbk` 来源须转码并记录失败行 |
| V6 | 敏感字段/内网地址 | 列名黑名单 + URL 正则 | 黑名单列 0 导入；`tp-caevm-01`、`J:\DataSheet\` 等内网路径 0 暴露（改写为相对 key 或空） |
| V7 | 引用完整性 | `material.manufacturer_id/package_id/category_id` | 100% 命中维表（未命中→"未识别"兜底 id=1/99） |
| V8 | 生产零变更 | 导入前后生产快照 diff | 生产表行数/`CHECKSUM TABLE` 无变化 |

### 5.6 执行顺序与停止条件

```text
P0-A 解析（无库）
  → P0-B 影子库导入（新库）
    → P0-D V1–V7 校验
      → P0-C 映射注册表（测试库 mats_platform_next2）
        → V8 生产快照 diff
          → 人工评审 → 才讨论是否进 P1
停止条件：任一项未达标即停在影子库，不做任何生产写入。
```

---

## 6. 禁止直接导入生产的原因

### 6.1 来源与授权不明（最高优先级）

- `E:\patent-sys\database\README.md` 明确："**all data only for test**"（全部数据仅供测试），仓库以 `git clone` 方式公开分发，**无任何授权声明**。
- `material/database/hardware.sql` 头部为 **MS Access → MySQL 转换导出**（`sourcefilename=D:/database/as_cae_all071229_simp.mdb`，工具 "MS Access to MySQL 5.5.282"），内容是**企业真实料号库**（Greatwall CIS 27,907 行），含 Intel/ASUS 等厂商料号、内部服务器 URL（`http://tp-caevm-01/ET_Main/...`）、内部盘符（`J:\DataSheet\...`）与 CAD 库命名（`nbs_*`/`gw_*`）。
- 结论：属于**第三方商业秘密/著作权材料**，直接进生产会带来数据授权与合规风险；只能作为"影子库结构样本"。

### 6.2 个人信息明文（合规红线）

- `user.sql` / `register.sql`：`password`（明文 `VARCHAR(45)`）、`identification`（证件号）、`question/answer`（找回问题答案）。
- `people.sql`：`id_card`、`bank_card`、`houses_provident_fund`、`phone`；`company.person`：`Identity_number`、`bank_card`、`basic_salary`；`wage/salary/attendance`：薪资与考勤。
- 结论：导入即构成个人信息违规处理；即便脱敏也需授权与最小化审查。

### 6.3 含 MySQL 系统表与凭据

- `mysql_d.sql`（31 表/3,341 行）、`all_db_d.sql`（整机 dump）、`bluetooth_d.sql`、`user(_d).sql` 含 `mysql.user`（45 列，含 `authentication_string`、`*_priv` 权限位）、`db`、`tables_priv`、`proxies_priv`、`general_log`、`slow_log`。
- 结论：导入会**覆盖生产权限表与日志配置**，属直接生产事故；这些文件必须整份排除（黑名单）。

### 6.4 dump 自带删除语句（与删除策略直接冲突）

- 实测 **7,986 条 `DROP TABLE` + 12 条 `DROP DATABASE`**，分布在 213 份文件中（每份 dump 都是 `DROP TABLE IF EXISTS` + `CREATE` 的重建式导出）。
- 结论：直接执行 dump = 执行批量删除，**违反 `DATABASE-DELETE-POLICY.md`**（删除需人工确认、需备份、需回滚方案）；且 `mysql` 客户端按文件顺序执行无法逐条确认。

### 6.5 字符集与结构不兼容

| 问题 | 证据 | 后果 |
|---|---|---|
| `utf16` 默认字符集 | 93 张表（`hardware/hwdc/bluetooth` 等 MS Access 导出） | MySQL 8 的 `utf16` 只用于国家字符集，不能作为普通表默认字符集，DDL 需重建为 `utf8mb4` |
| `latin1`/`gbk` 混排 | 104 / 4 张表 | 中文乱码（`company.sql` 25 表全 latin1） |
| 三字节 `utf8` | 7,718 张表 | emoji/生僻字截断，与平台 `utf8mb4` 不兼容 |
| 无二级索引 | 7,948 张中仅 13 张 | 列表/检索/导出会全表扫描 |
| 复合主键含业务列 | `materiel` 主键含 `time/name/type/barcode/date_code/priority` | 主键随属性变动，无法做稳定外键 |
| 每股一表 | `stock` 3,617 表 | 表数量爆炸，备份/DDL/information_schema 成本失控 |
| 保留字列名 | `when/where/from/to/end/group/desc/key` | 全量 SQL 需反引号转义，ORM 与手写 SQL 易错 |
| 表名含空格/非 ASCII | `` `Greatwall CIS` ``、`` `TMPPRTS` `` | 跨库跨工具兼容性差 |

### 6.6 数据规模与质量仅演示级

- 全库合计约 **13.8 万行**，单个微库 0–600 行；`material/database` 9/12 份为 **0 行纯 DDL**。
- `hardware.sql` 真实缺陷：3 行重复料号、`Optional` 100% 空、`Sub-category` 100% 空、`Data_Sheet` 缺 485 行、`Greatwall Number` 缺 201 行、存在 MS Access 脏值 `#N/A`/` NULL`。
- `stock_d.sql` 88,054 行仅 OHLC，无复权、无币种/单位，无法作为行情源。
- 结论：不满足生产主数据的完整性/一致性/可追溯要求，只能做**测试夹具**。

### 6.7 命名与平台约定冲突

- 外部 `idmateriel/idbill/idprice` 与平台 `material.id/legacy_id` 体系不同；`type/status` 是**孤立字典**而非平台 `category/attr_def/uom/package`；无 `tenant_id`/软删除/审计列/`DATETIME(3)`；时间语义 `time` vs `created_at` vs `when` 混淆。
- 结论：直接导入会把平台的"语义化 + 多租户 + 审计"约定打回遗留形态，迁移成本高于重建。

---

## 7. 验收标准（DoD）

| # | 验收项 | 判定 | 证据 |
|---|---|---|---|
| A1 | 目录统计可复现 | 218 文件 / 7,948 表 / 3,799 唯一表名 / ≈138,135 行 | `storage/db-external/schema-report.md` |
| A2 | 只读纪律 | 全流程 0 次数据库写、0 次 DDL/DML/删除；解析器不执行 SQL | 命令记录 + 无 `DROP` 执行日志 |
| A3 | 影子库隔离 | 目标库仅 `hardware_learning`（或 `*_learning`），生产 `mats_platform_next2` 行数/校验和不变 | 导入前后 `CHECKSUM TABLE` diff = 0 |
| A4 | 幂等 | 连续执行 2 次，`legacy_part` 行数不变（≈27,901） | 两次 `COUNT(*)` 相同 |
| A5 | 映射完整 | `mapping-audit.php` 退出码 0；`mapped+derived=47`（33+14），`unmapped=0`，`blocked` 仅敏感列 | 脚本输出 |
| A6 | 校验 8 类 | V1–V8 全通过或差异逐条登记 | 校验报告 |
| A7 | 敏感/内网零暴露 | 黑名单列 0 行；`tp-caevm-01`/`J:\DataSheet` 0 出现 | grep 结果 |
| A8 | 文档一致 | 本文档第 1 节数字与 A1 报告一致；表格项与代码路径一致 | 交叉核对 |
| A9 | 删除合规 | 任何 `DROP`/清理都走 `DATABASE-DELETE-POLICY.md` 人工确认；本次盘点**未执行任何删除** | 无删除记录 |

---

## 8. 边界与不做的事

- 本文档与盘点过程**不导入数据、不写数据库、不修改除本文档外的任何文件、不执行删除**。
- 不连接外部写库；未使用 `mysql` 客户端执行任何语句。
- 不创建 P0/P1 中建议的表/视图/脚本（草案仅写在文档里，落地需单独任务与人工确认）。
- `hardware.sql` 的 27,907 行**不在本次复制/入库**；P0-B 需用户另行授权后执行。
- 外部 dump 中的数据**不得**用于对外演示页面（内网地址、厂商料号、个人信息均为风险源）。
- 50,000 平台任务账本（`sc_db_optimization_task`）不收录本次盘点，与 `DB-TASK-DISTRIBUTION.md` 的边界保持一致。

---

## 附录 A 统计口径

| 指标 | 口径 |
|---|---|
| 文件数 | `*.sql`，不含 `README.md`、`*.sh`、`*.tar.bz2` |
| CREATE TABLE 数 | 文本中出现次数（含 `_d.sql` 镜像重复，故 > 唯一表名数） |
| 唯一表名 | 全库去重表名（3799，其中 sh*/sz* 证券代码表约 3.6k） |
| 行数 | `INSERT INTO` 语句数 + `),(` 元组数（近似，Big dump 不做逐行解析） |
| 有数据文件 | 至少 1 条 `INSERT INTO` |
| PK/UK/索引/FK | 由 `CREATE TABLE` 块内 `PRIMARY KEY`/`UNIQUE KEY`/`KEY`/`FOREIGN KEY` 解析 |
| 字符集/引擎 | `DEFAULT CHARSET=` / `ENGINE=` 的最后一个匹配（表级） |
| 数据域 | 以文件名 + 表名 + 列名语义归类；非表分区 |

## 附录 B 与现有 PHP 能力的对接点

| 现有组件 | 路径 | 本文用途 |
|---|---|---|
| 字段映射（33 列） | `platform/app/Domain/FieldMapping.php` | P0-C 种子；M2 映射来源 |
| 品类分类器 | `platform/app/Domain/LegacyPartClassifier.php` | M1 `Part Type→category`；V4 发现 16 行未覆盖 |
| legacy_part 仓储 | `platform/app/Repository/PdoLegacyPartRepository.php` | 影子库读取接口 |
| 导入脚本（先例） | `platform/bin/import-legacy-parts.php` | P0-B 模板；阈值 25,260 需对齐 27,901 |
| 映射审计 | `platform/bin/mapping-audit.php` | A5 验收；扩展为读 `sc_field_mapping` |
| 遗留迁移 DDL | `platform/database/generated/mats_platform_next2/005_migration_legacy.sql` | `stg_materiel` + 期初库存模式，M3 复用 |
| legacy 表 DDL | `platform/database/015_legacy_parts.sql` | M1 落点；建议 additive 加列 |
| 迁移执行器 | `platform/bin/migration-run.php` + `app/Domain/MigrationRunner.php` | 只允许 `mats_platform_*` 空库，影子库需同款白名单 |
| 能力账本 | `platform/database/055_db_capability.sql` + `bin/db-capability-worker.php` | 只读 `information_schema` 检查模式，P0-A 可复用其输出契约 |
| 文件管理 | `platform/database/048_file_management.sql` | M10 `md5→sha256` 映射 |
| 删除策略 | `platform/docs/DATABASE-DELETE-POLICY.md` | 6.4/8 引用；影子库清理需确认 |
| 现有相关文档 | `DB-CAPABILITY.md`、`DB-TASK-DISTRIBUTION.md`、`FIELD-MAPPING.md`、`CATALOG-SOURCE.md` | 边界与术语对齐 |
