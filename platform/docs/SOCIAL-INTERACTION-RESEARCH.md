# 社交互动统一架构研究（收藏 / 评论 / 点赞 / 转发）

> 版本：v1.0（研究稿）  
> 日期：2026-11-26  
> 范围：`material/platform` 的 B2B 物料平台：店铺、买家、卖家、企业、物料、BOM、UI 物件  
> 性质：只读研究。本文只新增本文件，不修改代码/数据库/迁移，不连接数据库，不执行任何删除。  
> 快照：`VERSION` = 3.15.0；研究期间工作树出现并持续变化：`database/057_entity_interactions.sql`、`app/Data/EntityInteractionService.php`、`views/components/interaction-bar.php`、`app/Router.php` 的 `/interactions/*` 路由、`docs/SOCIAL-INTERACTIONS.md`、`tests/entity-interactions.php`（2026-11-26 11:00 左右）。本文把这些当作“现状基线”评估，不作为最终实现结论；最终以实现和产品确认为准。  
> 结论一句话：**统一语义、分表存储、统一统计/事件/服务**；不做一张大 `interaction` 表，也不做 7 类实体 × 4 类互动的 28 张分表。

---

## 目录

- [0. 结论先行](#0-结论先行)
- [1. 范围、方法与证据等级](#1-范围方法与证据等级)
- [2. 四类互动的产品语义与计数口径](#2-四类互动的产品语义与计数口径)
- [3. 数据模型：统一表 vs 分表](#3-数据模型统一表-vs-分表)
- [4. 抖音式工程做法拆解](#4-抖音式工程做法拆解)
- [5. 前端交互、登录、CSRF、防重复、分享、SEO/无 JS 降级](#5-前端交互登录csrf防重复分享seo无-js-降级)
- [6. 七类实体的差异化权限与可见性](#6-七类实体的差异化权限与可见性)
- [7. 100% 可用的验收清单](#7-100-可用的验收清单)
- [8. 哪些不能照搬抖音](#8-哪些不能照搬抖音)
- [9. 落地路线、迁移、回滚与指标](#9-落地路线迁移回滚与指标)
- [附录 A：DDL 草案（只加不删）](#附录-addl-草案只加不删)
- [附录 B：API 契约草案](#附录-bapi-契约草案)
- [附录 C：热度排序公式](#附录-c热度排序公式)
- [附录 D：测试数据与工具](#附录-d测试数据与工具)
- [附录 E：参考来源](#附录-e参考来源)

---

## 0. 结论先行

1. **存储选折中方案**：点赞、收藏是同构“用户-实体关系”，共用两张关系表；评论有内容、审核、树结构，单独一张；评论点赞单独一张；转发/分享是追加型事件，单独一张；计数统一放 `sc_entity_stat`。这比“一张万能 interaction 表”可控，也比“每实体每互动一张表”可维护。
2. **点赞/收藏接口用“目标状态”而不是“toggle”**：`PUT .../like {"active":true}`，前端负责把点击换算成目标状态。toggle 在超时重试、双击、多端并发下天然不幂等；目标状态 + 唯一索引 + 幂等键才是 100% 可用的基础。
3. **评论区做两层，不做无限嵌套**：根评论 + 回复；`root_id`、`parent_id`、`depth<=1`、`reply_to_user_id`。抖音公开形态也是两层；无限树在分页、计数、审核、删除、移动端都会失控。
4. **收藏夹是独立概念**：收藏关系（favorite）与收藏夹成员（folder item）分离；**移出收藏夹 ≠ 取消收藏**；收藏默认私密，公开收藏夹必须显式开启。
5. **转发与分享分开计数**：站内转发（forward，带权限、带附言）和站外分享（share，链接/口令/微信/二维码）是两类事件；抖音开放平台也把 `share_count` 与 `forward_count` 分成两个字段。
6. **计数一致性用“关系表为事实、统计表为缓存、定时对账 + 全量重建”**：B2B 规模不需要一上来就图存储 + 分桶 + MQ；但必须从第一天就有对账和重建脚本，否则计数一定漂移。
7. **权限先于互动**：每个实体必须有 canonical ID、租户归属、可见性、状态、所有者；没有实体解析器（EntityResolver）就不可能有可靠的越权防护。**BOM 当前缺少 `org_id`/项目成员表，是最高优先级的权限缺口。**
8. **不能照搬抖音**：不做兴趣推荐流、不做匿名、不做强社交关系、不做亿级互动基础设施、不做“点赞速度赛马”和娱乐化热度。B2B 的互动是决策辅助，不是流量分配。
9. **前端必须渐进增强**：服务端渲染的评论/计数/收藏列表在无 JS 时可用；JS 只负责乐观更新、登录拦截、防重复和跨端分享。CSRF、幂等键、`aria-pressed`、`aria-live` 是硬要求。
10. **验收以七类 P0 全过为准**：并发、重复提交、越权、计数一致、评论审核、分享埋点、可访问性；任何一项有 P0 未过，就不能宣称“100% 可用”。

### 0.1 关键决策表

| 决策 | 结论 | 主要理由 |
|---|---|---|
| 一张大 `interaction` 表 | **不采用** | 多态无法建外键；字段大量可空；点赞/评论/分享写放大与审核流程差异大；单表热点与索引膨胀 |
| 每实体每互动分表 | **不采用** | 7×4=28 张表，迁移/代码/统计重复；跨实体“我的收藏/我的点赞”要 UNION |
| 折中：关系分表 + 统一统计 + 统一事件 | **采用** | 同构关系复用；异构内容隔离；跨实体查询仍可走统一 type/id |
| 点赞/收藏主键 | `UNIQUE(user_id, entity_type, entity_id)` | 天然防重复；软取消用 `status`，不物理删 |
| 评论层级 | 两层（root + reply） | 与抖音公开形态一致；分页/计数/审核可控 |
| 评论计数 | 只计 `status='visible'`；pending 不计入公开数 | 审核中内容不能影响公信力 |
| 分享计数 | 事件数 + 去重人数 + 回流数分开 | 单一口径会被刷，也无法解释渠道效果 |
| 计数写入 | 关系写 + 统计表同事务原子增减 | 避免双写丢失；读多写少 |
| 计数修复 | 每日对账 + 全量重建 + 漂移告警 | 最终一致必须可证明、可修复 |
| 匿名互动 | 点赞/收藏/评论**不允许**；公开页分享可匿名 | B2B 责任可追溯；匿名只用于受控“匿名评价” |
| 推荐/热度 | 只做“有用/最新/热度”局部排序，不做推荐流 | B2B 用户是任务驱动搜索，不是内容消费 |

---

## 1. 范围、方法与证据等级

### 1.1 研究范围

本文覆盖四类互动：

- **收藏（favorite）**：把实体保存到“我的收藏/收藏夹”，供后续查找、比价、复用。
- **评论（comment）**：对实体发表文字/图片/视频/表情，支持回复；与“点评/评分”区分。
- **点赞（like）**：轻量认可；B2B 中可产品化为“有用”。
- **转发/分享（forward/share）**：站内再分发与站外传播。

覆盖七类实体：店铺 `store`、买家 `buyer`、卖家 `seller`、企业 `enterprise`、物料 `material`、BOM `bom`、UI 物件 `ui`。

> “UI 物件”按平台 `/ui` 组件库条目理解（如 `cui.button/primary`、`card.product`），属于内部设计资产，不是公开商品。若产品定义不同，只需替换实体解析器与可见性矩阵，不影响整体架构。

### 1.2 方法

1. **公开资料研究**：抖音开放平台文档、抖音相关专利、字节/腾讯/阿里/火山引擎工程文章、1688 商家规则、Web 分享与无障碍实践。
2. **平台代码只读核查**：`app/Router.php`、`app/Repository/PdoCommentRepository.php`、`database/047_universal_comments.sql`、`database/057_entity_interactions.sql`、`app/Data/EntityInteractionService.php`、`database/001/003/016`、`docs/ARCHITECTURE-AUDIT.md`、`docs/DB-AGENT-LIFECYCLE.md`、`docs/REPUTATION-PLAN.md` 等。
3. **不连库、不执行 SQL、不修改任何既有文件**。本文中的 DDL/API/公式均为**待评审草案**。

### 1.3 证据等级

| 等级 | 含义 | 本文用法 |
|---|---|---|
| A | 官方文档/专利/法规 | 计数口径、开放平台字段、审核分级、分享渠道能力 |
| B | 一线工程文章/可复现方案 | 唯一索引、Redis/MQ、分页、outbox、限流 |
| C | 第三方观察/用户经验帖 | 抖音收藏夹、点赞隐私、评论排序、分享通知等产品细节 |
| D | 本文推断/建议 | B2B 适配、权限矩阵、验收阈值 |

> 抖音内部实现不公开。凡是“抖音具体怎么算”的细节，本文尽量引用公开文档或专利；引用第三方观察时会标注“经验/观察”，不当作官方事实。产品数值（如收藏夹 1000 上限）也会标注“公开资料/经验帖口径，需产品实测”。

---

## 2. 四类互动的产品语义与计数口径

### 2.1 四类互动的定义与边界

| 交互 | 一句话定义 | 数据形态 | 可逆 | 默认可见 | 主要消费者 |
|---|---|---|---|---|---|
| 收藏 | 保存供以后使用 | 用户-实体关系（可多收藏夹） | 可取消 | 私密（本人/企业） | 本人、企业同事、采购审批 |
| 评论 | 公开表达、追问、讨论 | 内容 + 树关系 | 可软删/隐藏 | 公开或租户内 | 买家、卖家、企业成员、平台运营 |
| 点赞 | 轻量认可/有用 | 用户-实体关系 | 可取消 | 聚合数公开 | 所有人看聚合；本人看状态 |
| 转发 | 站内再分发 | 追加事件 | 可删（软删） | 权限内 | 同事、企业、会话成员 |
| 分享 | 站外传播 | 追加事件 + token | 链接可撤销 | 按实体可见性 | 外部访客、微信/企微/钉钉 |

**边界原则**：

- **收藏 ≠ 关注**：收藏是“私有保存”，关注是“持续订阅更新”。B2B 可以做“关注店铺/物料降价”，但不要与收藏混用计数。
- **评论 ≠ 点评**：平台已有 `material_review`（1–5 星、四维评分、信用）与 `material_comment`（讨论树）。点评影响信用，评论不影响信用；两者可以互相跳转，但不能合并计数。
- **点赞 ≠ 收藏**：点赞是公开轻信号，收藏是私有强意图；不要用一个 `interaction` 的 `type` 字段混存后又在列表里过滤，容易把“我的赞”和“我的收藏”混在一起。
- **转发 ≠ 分享**：转发发生在平台内、受权限约束、可带附言；分享是生成链接/token 给站外。计数必须分列。

### 2.2 收藏（favorite）

#### 2.2.1 产品语义

- 用户把实体加入“我的收藏”，可进一步归入收藏夹；收藏夹可私有、企业共享或公开。
- B2B 语义：**选型清单、比价清单、备选供应商、待询价物料、项目备料**。
- 收藏是强意图信号，但**默认不公开**；卖家只能看到聚合数，不能看到具体买家（除非买家主动询价/授权）。

#### 2.2.2 计数口径

| 指标 | 定义 | 去重 | 是否公开 | 说明 |
|---|---|---|---|---|
| `favorite_count` | 当前 `status='active'` 的收藏关系数 | 按 `(user, entity_type, entity_id)` 去重 | 公开实体公开；私有实体仅成员 | 取消再收藏不重复计数 |
| `favorite_user_count` | 去重用户数 | 同上 | 同上 | 与 `favorite_count` 在当前模型下相等；保留字段是为未来“企业代收藏/多角色”扩展 |
| `favorite_action_count` | 收藏动作次数（含取消/重收藏） | 不去重 | 不公开 | 仅运营分析，不用于 UI |
| `folder_count` | 用户收藏夹数 | — | 仅本人 | 有上限 |
| `folder_item_count` | 收藏夹内条目数 | 按 `(folder, favorite)` 去重 | 私有/共享/公开按夹子可见性 | 移出夹子不减 `favorite_count` |

**展示规则**：

- 公开实体：`N 人收藏`；N=0 时显示“收藏”而不是“0 人收藏”。
- 私密实体：不显示公开计数，只在成员视图显示。
- 卖家后台：显示聚合趋势（日/周新增、取消率），不显示买家身份。
- 收藏夹：默认显示“私密”；公开夹需二次确认，并提示“公开后他人可看到夹内内容”。

#### 2.2.3 取消、恢复、幂等

- 取消 = `status='removed'` + `removed_at/removed_by/reason`，不物理删除。
- 恢复 = 再次 `active`；唯一键不变，避免重复行。
- 幂等：`PUT /favorite {"active":true|false}`；同一幂等键重复请求返回同一结果；唯一索引兜底。
- 取消后是否保留收藏夹成员？建议：**取消收藏时把该 favorite 从所有夹子软移除**；5 分钟内“撤销”可恢复夹子归属，超过则只恢复收藏关系、不恢复夹子（避免用户困惑）。产品可配置。

#### 2.2.4 匿名与登录

- **必须登录**。未登录点击 → 登录拦截 + 保留 `return_to` 与待执行动作。
- 游客可以浏览公开实体的聚合收藏数，但不能收藏。
- 企业成员代企业收藏：记录 `actor_user_id` + `on_behalf_of_org_id`，企业管理员可审计。

#### 2.2.5 排序

- 我的收藏：`updated_at DESC, id DESC` 游标分页；支持按类型/收藏夹/时间筛选。
- 收藏夹列表：`sort ASC, updated_at DESC`。
- 热门收藏：按 `favorite_count` 时间窗（7/30 天）+ 去刷；**不作为主搜索排序**。

#### 2.2.6 可见性与内容安全

- 默认私密；公开收藏夹的名称、描述、封面要过内容审核（低风险，但可能被用于导流）。
- 公开夹内如果含私有 BOM/企业内容，必须逐条校验可见性，不能“夹子公开=内容公开”。
- 收藏夹分享：生成受控链接，权限继承夹子可见性；私有夹分享需显式授权 + 到期时间。

#### 2.2.7 反刷

- 频控：用户 120 次/分钟；IP/设备 300 次/分钟；企业租户 1000 次/分钟（示例，可配置）。
- 新账号（<24h）降权/限额；未实名/未认证账号限制公开夹。
- 卖家自收藏：不允许计入公开数，或标记 `self` 不计入。
- 异常增长：同一实体短时间大量新账号收藏 → 告警 + 抽样审核 + 计数剔除。
- 收藏数不作为搜索主排序，降低刷量收益。

#### 2.2.8 B2B 增强（建议）

| 能力 | 说明 | 优先级 |
|---|---|---|
| 收藏时价格/交期快照 | 记录 `snapshot_json`（价格、MOQ、交期、供应商、币种） | P1 |
| 收藏夹导出 | CSV/Excel，供采购比价/审批 | P1 |
| 收藏夹转询价单 | 选中条目 → 生成 RFQ/询价草稿 | P1 |
| 收藏夹加入 BOM | 选中物料 → 加入项目 BOM 行 | P2 |
| 企业共享夹 | 仅企业成员可见，角色控制 | P1 |
| 降价/缺货提醒 | 收藏实体状态变化 → 通知 | P2 |

### 2.3 评论（comment）

#### 2.3.1 产品语义

- 对实体发表文字/图片/视频/表情；支持回复；可被作者/实体所有者/平台管理员删除或隐藏。
- B2B 语义：**技术追问、参数确认、批次/替代料讨论、卖家答疑、使用经验**。
- 与点评分开：点评是结构化评分（质量/价格/交付/服务），评论是讨论；点评影响信用，评论不影响。

#### 2.3.2 计数口径

| 指标 | 定义 | 是否公开 | 说明 |
|---|---|---|---|
| `comment_count` | `status='visible'` 的评论总数（根 + 回复） | 公开实体公开 | 用于“N 条评论”；审核中、隐藏、删除不计 |
| `root_comment_count` | `status='visible'` 且 `root_id=0` 的根评论数 | 可公开 | 列表页“N 条讨论”更准确 |
| `reply_count` | 某根评论下 `visible` 回复数 | 公开 | 显示“展开 N 条回复” |
| `comment_like_count` | 评论被点赞的去重用户数 | 公开 | 与实体点赞分开 |
| `pending_count` | 审核中数量 | 仅作者/管理员 | 作者看到“审核中” |
| `hidden_count` | 被隐藏数量 | 仅管理员 | 用于风控/申诉 |

**展示规则**：

- 列表页显示根评论数 + 每条 `reply_count`；详情页显示总可见评论数时可注明口径。
- 删除的评论保留占位：“该评论已删除”，其回复仍可见/或整楼折叠，产品需明确。
- 审核中的评论仅作者可见，标注“审核中”；不得计入公开计数。

#### 2.3.3 取消、撤销、编辑

- 作者删除：软删 `status='deleted'`，`body` 可保留在审计表/版本表，前台显示占位；有回复时整楼保留结构。
- 管理员隐藏：`status='hidden'`，可申诉恢复；必须写审计。
- 编辑：建议 5 分钟内允许，保留 `edited_at` 与“已编辑”标记；超过 5 分钟不允许，避免“改口误导”。
- 撤回：不物理删除；用户注销时按 PII 策略匿名化，不删除讨论结构。

#### 2.3.4 幂等与重复提交

- 客户端生成 `Idempotency-Key`；服务端 `idempotency_key` 表按 `(key, scope='comment.create')` 去重，返回同一结果。
- 同一用户/实体/正文哈希在 10 秒内重复提交，直接返回已存在评论 ID 或 429（推荐前者，体验更好）。
- 数据库不建“正文唯一键”（正常用户可能发相同短句）；靠幂等键 + 频控 + 内容指纹。
- 双击/网络重试/浏览器回退不应产生重复评论。

#### 2.3.5 匿名与登录

- **必须登录**。B2B 评论要可追溯，默认展示昵称/企业认证徽章，不展示手机号/邮箱。
- “匿名评价”仅限点评场景：前台显示“匿名采购商（已认证）”，后台保留 `user_id` 供审核/申诉，且在隐私政策中说明。
- 不允许完全匿名评论；不允许游客评论。

#### 2.3.6 排序

- 根评论排序：`最新`、`最热`、`作者赞/置顶`；默认按业务选择：
  - 物料详情/店铺问答：默认“最热”或“有用优先”；
  - BOM/项目内讨论：默认“最新”。
- 回复排序：默认时间正序；可切换“最热”。
- 置顶：每个实体最多 1 条置顶（作者/卖家/管理员），置顶不参与热度衰减。
- 热度公式见附录 C；**不使用“点赞速度”作为主权重**，避免刷赞赛马。

#### 2.3.7 可见性

| 场景 | 可见范围 |
|---|---|
| 公开物料/店铺/企业公开页 | 所有人（含未登录）可读；登录后可评 |
| 企业租户内页面 | 仅企业成员 |
| 私有 BOM/项目 | 仅项目成员/企业成员 |
| 审核中 pending | 仅作者 + 管理员 |
| 被隐藏 hidden | 作者可见“已隐藏”占位？建议作者可见状态，其他人不可见；管理员全量可见 |
| 被删除 deleted | 所有人看到占位（或整楼折叠，产品定） |
| 企业间 | **不互通**；A 企业看不到 B 企业评论（参考飞书企业评论隔离实践） |

#### 2.3.8 内容安全

- 文本：敏感词/变体/拼音/拆字/谐音、联系方式（手机/微信/QQ/邮箱/二维码）、外链、广告法极限词、竞对诋毁、假货/翻新暗示。
- 图片：OCR 识别联系方式/二维码/水印；图片鉴黄/暴恐/政治敏感。
- 视频：抽帧 + ASR；B2B 可先不支持视频评论，降低审核成本。
- 分级处置：高风险直接拦截/删除；中风险转人工；低风险先发后审。
- 审核状态：`pending`（仅自己可见）→ `visible` / `rejected`；`hidden` 可申诉。
- 人工队列：按风险分排序；SLA 建议 P0 4 小时、P1 24 小时；超时告警。
- 审计：谁在何时因为什么规则/原因隐藏/删除，必须可查。

#### 2.3.9 反刷

- 频控：用户 5 条/分钟、30 条/小时、100 条/天；同实体 5 条/10 分钟；IP/设备更严。
- 新账号（<24h）先审后发；未认证账号限制外链/图片。
- 同质化：正文 SimHash/编辑距离；批量相似 → 拦截/降权。
- 互刷：同一对用户/设备/企业反复互动 → 风控标记。
- 卖家小号：卖家关联账号给自己的店铺/物料刷好评 → 识别 + 剔除 + 处罚。
- 举报：用户举报 → 进入队列；被举报内容可先折叠/隐藏；申诉通道。

#### 2.3.10 B2B 增强（建议）

| 能力 | 说明 | 优先级 |
|---|---|---|
| 结构化追问 | 型号/批次/测试条件/应用场景字段（可选） | P1 |
| 卖家回复 | 卖家/供应商官方回复，置顶/高亮 | P0 |
| 已采购标记 | `verified_purchase` 徽章 | P1 |
| 专家徽章 | 平台认证工程师/采购专家 | P2 |
| 评论转询价 | 用户勾选“同时发起询价” | P2 |
| 评论引用 BOM 行 | 从 BOM 行跳转到讨论 | P2 |

### 2.4 点赞（like）

#### 2.4.1 产品语义

- 轻量认可；B2B 中建议 UI 文案用“有用”而不是“点赞”（尤其评论/点评）。
- 点赞是公开的弱信号；**不作为搜索/推荐的主排序**，只作为“有用性”参考。
- 点赞对象：实体（店铺/买家/卖家/企业/物料/BOM/UI 物件）与评论。

#### 2.4.2 计数口径

| 指标 | 定义 | 去重 | 是否公开 |
|---|---|---|---|
| `like_count`（实体） | `status='active'` 的点赞关系数 | 按 `(user, entity_type, entity_id)` | 公开实体公开 |
| `comment_like_count` | 评论点赞去重用户数 | 按 `(comment_id, user_id)` | 公开 |
| `like_action_count` | 点赞动作次数（含取消/重复） | 不去重 | 不公开，仅分析 |

- 取消再点赞不重复计数；同一用户多端只算 1。
- 不允许“匿名点赞”：无法展示状态、无法防刷、无法审计。
- 点赞列表默认私密；谁点赞不公开；卖家只能看聚合。

#### 2.4.3 取消与幂等

- 取消 = `status='removed'`；恢复 = `active`；唯一键不变。
- 接口用 `PUT .../like {"active":false}`，不用 toggle。
- 并发：唯一索引 + 事务内 `SELECT ... FOR UPDATE` + 冲突重试；计数原子增减 + `GREATEST(0, ...)`。
- 幂等键：重复请求返回同一状态与计数，不重复写事件。

#### 2.4.4 排序与反刷

- 我的点赞：`updated_at DESC, id DESC` 游标分页；默认私密。
- 评论热排：点赞只占一部分权重，且加时间衰减；不采用“点赞速度”。
- 频控：用户 60 次/分钟；IP/设备 200 次/分钟；新号限额。
- 自赞：卖家/作者给自己实体点赞不计数（或直接禁止）。
- 互赞团伙：图关系/设备/IP/行为序列识别；异常计数剔除。

### 2.5 转发 / 分享（forward / share）

#### 2.5.1 产品语义

| 形态 | 定义 | 权限 | 典型渠道 |
|---|---|---|---|
| 站内转发 forward | 转发到企业动态、同事、会话，可附言 | 登录 + 实体可见 | 企业动态、消息、项目 |
| 站外分享 share | 生成链接/token/口令/二维码/海报 | 公开实体可匿名；私有实体需授权 | 微信、朋友圈、企微、钉钉、QQ、微博、邮件、复制链接 |

**B2B 语义**：把物料/店铺/企业资料发给同事、采购负责人、审批人；把公开物料发给外部供应商/客户；把 BOM 以受控链接发给项目成员。

#### 2.5.2 计数口径

| 指标 | 定义 | 是否公开 | 说明 |
|---|---|---|---|
| `share_count` | 成功分享动作数（append-only） | 可公开“N 次分享” | 同一用户重复分享是否计数？建议 UI 计动作，内部另算人数 |
| `share_user_count` | 去重分享用户数 | 不公开 | 评估传播广度 |
| `forward_count` | 站内转发事件数 | 可公开 | 与 share 分开 |
| `share_visit_count` | 分享链接打开次数 | 不公开/作者可见 | 归因用 |
| `share_unique_visit_count` | 去重访客数（hash） | 不公开 | 隐私最小化 |
| `share_conversion_count` | 分享带来的收藏/询价/注册 | 不公开 | 需归因窗口 |

**关键**：抖音开放平台把 `share_count` 与 `forward_count` 作为两个字段；`collect_count` 并不在公开视频数据字段里，说明“收藏”与“分享/转发”是不同口径。B2B 更要把“动作数、人数、回流、转化”分开，不能用一个数字包打天下。

#### 2.5.3 取消、撤销、幂等

- 分享事件是**追加型**，不做物理删除；历史计数保留。
- 分享链接可撤销/过期：`status='revoked'`、`expires_at`；撤销后访问 404/410。
- 站内转发可软删（作者/管理员），计数是否回退由产品定：建议 `forward_count` 回退，`share_count` 不回退（已发生的传播无法收回）。
- 幂等：客户端幂等键；同 user/entity/channel/10 秒去重；token 唯一索引。
- 重复点击分享按钮：前端防抖 + 服务端窗口去重，不重复生成 token。

#### 2.5.4 匿名与登录

- 公开实体：允许未登录分享（复制链接/系统分享），不归属用户，只计匿名事件；按 IP/设备限频。
- 私有/租户实体：必须登录 + 权限校验；分享链接带 token、到期、可撤销。
- 站内转发：必须登录；企业内转发记录 `on_behalf_of_org_id`。

#### 2.5.5 可见性与安全

- 分享落地页按实体可见性渲染：
  - 公开物料/店铺/企业：可公开、可被搜索引擎索引（按产品策略）；
  - 租户/私有 BOM：`noindex`，需 token/登录，敏感字段脱敏/水印；
  - UI 物件：内部 only，不生成外部分享。
- 分享标题/描述/图片必须过审核；禁止钓鱼/导流/虚假价格。
- 外链白名单、短链域名校验、二维码内容校验。
- 分享图/海报加平台水印与“价格以页面为准”提示，避免截图误导。

#### 2.5.6 反刷

- 频控：用户 20 次/分钟；IP/设备 60 次/分钟；匿名更严。
- 同 user/entity/channel 时间窗去重；同 IP 大量 token 生成 → 拦截。
- 回流异常：分享点击率/转化率突变 → 告警；渠道伪造 → 记录并降权。
- 分享数不作为主排序；刷分享收益低。

### 2.6 四类互动对比总表

| 维度 | 收藏 | 评论 | 点赞 | 转发/分享 |
|---|---|---|---|---|
| 数据形态 | 关系 + 夹子成员 | 内容 + 树 + 审核 | 关系 | 事件 + token |
| 是否登录 | 必须 | 必须 | 必须 | 站内必须；公开分享可匿名 |
| 可取消 | 是（软取消） | 作者删/管理员隐藏 | 是（软取消） | 链接撤销/转发软删 |
| 计数口径 | 去重人数 | visible 条数/根数/回复数 | 去重人数 | 动作数/人数/回流/转化 |
| 默认可见 | 私密 | 公开/租户 | 聚合公开、列表私密 | 按实体 |
| 审核 | 低（公开夹名称） | 高（文本/图片/视频） | 低 | 中（标题/图片/链接） |
| 幂等 | 唯一 + 目标状态 | 幂等键 + 内容指纹 | 唯一 + 目标状态 | 幂等键 + 时间窗 |
| 主要风险 | 隐私、刷收藏 | 广告/导流/恶意差评/刷评 | 刷赞、互赞 | 隐私泄露、钓鱼、刷分享 |
| B2B 价值 | 选型/采购清单 | 技术问答/信任 | 有用性 | 同事/审批/传播 |

### 2.7 取消/幂等/匿名/登录总表

| 交互 | 取消方式 | 幂等策略 | 匿名 | 登录要求 | 重复提交处理 |
|---|---|---|---|---|---|
| 收藏 | `status=removed` | `PUT desired` + 唯一 + 幂等键 | 否 | 必须 | 返回当前状态，不重复计数 |
| 评论 | 软删/隐藏 | 幂等键 + 同内容窗口 + 频控 | 仅受控匿名评价 | 必须 | 返回已有评论 ID 或 429 |
| 点赞 | `status=removed` | `PUT desired` + 唯一 + 幂等键 | 否 | 必须 | 返回当前状态，不重复计数 |
| 转发 | 软删 | 幂等键 + 时间窗 | 站内否 | 站内必须 | 同窗口去重 |
| 分享 | 链接撤销/过期 | 幂等键 + token 唯一 + 时间窗 | 公开页可 | 私有必须 | 不重复生成 token |

---

## 3. 数据模型：统一表 vs 分表

### 3.1 三种方案对比

| 方案 | 表数量 | 优点 | 缺点 | 适用 |
|---|---|---|---|---|
| A. 一张大 `interaction` | 1 | 新增实体零成本；跨实体查询简单 | 多态无法外键；字段大量可空；点赞/评论/分享写放大和审核流程混在一起；单表热点；索引膨胀；统计口径难统一 | 原型/极简 MVP |
| B. 每实体每互动分表 | 7×4=28 | 强约束、强类型、单表可控 | 迁移/代码/统计/权限重复；跨实体“我的收藏”要 UNION；新实体成本高 | 业务差异极大、团队极大 |
| C. **折中：关系分表 + 统一统计 + 统一事件 + 统一服务** | 核心 5–8 张 | 同构复用；异构隔离；可扩展；跨实体仍可查；统计统一 | 需要实体解析器/注册表；需要防多态脏数据 | **本平台推荐** |

**结论**：选 C。具体：

- `sc_entity_like`、`sc_entity_favorite`：同构关系表。
- `sc_comment`：内容/树/审核，单独。
- `sc_comment_like`：评论点赞，单独（索引局部性好，审核独立）。
- `sc_share_event`：追加事件，单独。
- `sc_entity_stat`：统一计数。
- `sc_favorite_folder` / `sc_favorite_item`：收藏夹。
- `sc_comment_moderation`：审核审计。
- `sc_entity_registry`：可选，实体索引/校验缓存，不是事实源。

### 3.2 推荐读写链路

```text
写请求
  → InteractionController（HTTP/CSRF/幂等键/限流）
  → InteractionService（鉴权 + EntityResolver + 频控 + 状态机）
      → 关系表（like/favorite/comment/comment_like）  ┐
      → 统计表（sc_entity_stat 原子增减）              ├ 同一 DB 事务
      → 审核队列（comment pending）                    │
      → integration_outbox（通知/搜索/推荐/审计）      ┘
  → 返回权威状态 + 计数 + request_id

读请求
  → EntityResolver（可见性/租户/状态）
  → sc_entity_stat（计数，可缓存 30–60s）
  → 关系表（viewer 状态：我是否赞/收藏）
  → sc_comment（根评论游标 + 回复游标）
  → 返回 data + meta
```

### 3.3 实体类型与 ID 规范

#### 3.3.1 白名单

只允许以下 `entity_type`：

| type | 语义 | 主键来源 | 租户归属 | 默认可见 | 存在性/权限校验 | 备注 |
|---|---|---|---|---|---|---|
| `store` | 店铺 | `store.id` | `store.org_id` | public（active） | `store.status='active'` | 店铺属于 org |
| `buyer` | 买家 | `user.id`（买家档案） | 通过 `org_member` 解析主组织 | private | `user.status='active'` | 不做公开“买家主页”，除非本人开启 |
| `seller` | 卖家 | `org.id`（商家组织） | `org.id` | public（active/认证） | `org.status='active'` | 与 store 区分；seller=商家身份，store=店铺 |
| `enterprise` | 企业 | **建议 `org.id`**；若坚持 `sc_enterprise.id` 则必须建 `org_id` 映射 | `org.id` | public 资料 + tenant 内部 | `org.status='active'` | 当前 `org` 与 `sc_enterprise` 双模型，见 3.11 |
| `material` | 物料 | `material.id` | 无（公共主数据） | public | `material.deleted_at IS NULL` | 目录主数据 |
| `bom` | BOM | `sc_bom.id`（推荐）或 `sc_bom.code`（若产品用编号） | **当前缺 `org_id`**，需补项目成员/租户 | private/tenant | 项目成员 + 企业成员；按所选 ID 唯一解析 | 最高风险项，见 3.11 |
| `ui` | UI 物件 | 字符串 key（如 `cui.button/primary`） | 无（内部） | internal | 设计系统注册表/静态清单 | 不是公开实体 |

> **当前实现口径 vs 建议**：`docs/SOCIAL-INTERACTIONS.md` 记录的是 `store=store.id`、`buyer=当前 user.id`、`seller=卖家组织 ID/用户 ID`、`enterprise=sc_enterprise.id`、`material=material.id`、`bom=BOM 编号`、`ui=key`。这些口径可以保留，但必须**固化到 EntityResolver 与 API 文档**，并且：
> - `seller` 二选一（建议 `org.id`），不要“组织 ID 或用户 ID”二义；
> - `enterprise` 若用 `sc_enterprise.id`，必须加 `org_id` 映射用于租户隔离；
> - `bom` 明确用 `sc_bom.id` 还是 `code`，且 `code` 要能唯一解析到 `sc_bom`；
> - `ui` 用注册表/静态清单校验，未知 key 404；
> - 禁止页面回退到 `Auth::id()` 或硬编码 `demo-bom`/`ui-kit`。

#### 3.3.2 ID 规范

- `entity_type VARCHAR(32)`，全小写，白名单枚举；禁止自由字符串。
- `entity_id VARCHAR(64)`：数字 ID 用十进制无前导零；UI 用 `^[a-z0-9][a-z0-9._/-]{0,63}$`。
- 禁止把租户、URL、路径、JSON 塞进 `entity_id`。
- 统一用 `utf8mb4_0900_ai_ci`，但 ID 比较建议 `utf8mb4_bin` 或应用层规范化，避免大小写歧义。
- 多态表不建外键；用 `EntityResolver` + 定时一致性任务补足；可选 `sc_entity_registry` 做索引缓存。

#### 3.3.3 实体解析器（EntityResolver）

每个 type 实现：

```text
resolve(type, id, viewer) -> EntityRef {
  type, id, tenant_org_id, owner_user_id, visibility, status,
  title, canonical_url, comment_locked, share_policy, metadata
}
```

规则：

1. **先校验 type 白名单**，非法 → 400。
2. **再查实体**，不存在/不可见 → 404（避免枚举）。
3. **再判可见性**：public / tenant / private / internal。
4. **再判互动权限**：登录、租户成员、角色、封禁、锁评、年龄/认证。
5. **再判管理权限**：实体所有者、企业管理员、平台运营。
6. 所有写路径必须走同一个 resolver，禁止 Router/视图各自拼 SQL。

### 3.4 表结构总览

| 表 | 作用 | 现状 | 建议 |
|---|---|---|---|
| `sc_entity_like` | 实体点赞关系 | 057 已建 | 补 `tenant_org_id`、`removed_at`、`source` |
| `sc_entity_favorite` | 实体收藏关系 | 057 已建 | 补 `tenant_org_id`、`removed_at`、`source` |
| `sc_comment` | 通用评论 | 047 已建 | 补 `tenant_org_id`、`root_id`、`depth`、`reply_to_user_id`、审核字段、`deleted_at` |
| `sc_comment_like` | 评论点赞 | 047 已建 | 补 `tenant_org_id`、`status`、`updated_at` |
| `sc_share_event` | 分享/转发事件 | 057 已建 | 补 `share_type`、`channel`、`tenant`、`ip/ua hash`、`status` |
| `sc_entity_stat` | 统一计数 | **缺** | 新建 |
| `sc_favorite_folder` | 收藏夹 | **缺** | 新建 |
| `sc_favorite_item` | 收藏夹成员 | **缺** | 新建 |
| `sc_comment_moderation` | 审核审计 | **缺** | 新建 |
| `sc_entity_registry` | 实体索引/校验缓存 | **缺** | 可选新建 |
| `sc_share_link` | 分享短链/token | 可用 `sc_share_event.share_token` | 可选拆分 |
| `sc_interaction_daily` | 互动日汇总 | **缺** | 可选，分析用 |

### 3.5 用户、租户、角色

#### 3.5.1 身份字段

在写路径中明确区分：

| 字段 | 含义 | 示例 |
|---|---|---|
| `actor_user_id` | 实际操作用户 | `user.id` |
| `tenant_org_id` | 本次操作归属租户（企业） | `org.id`；公共实体为 NULL |
| `on_behalf_of_org_id` | 代企业操作 | 企业成员收藏/评论 |
| `actor_role` | 操作时角色快照 | `buyer/seller/admin/ops` |
| `visibility_scope` | 该条互动的可见范围 | `public/tenant/private/internal` |
| `anonymous_session` | 匿名分享访客标识 | 随机 hash，不存 PII |

#### 3.5.2 租户模型

- 平台已有两套企业模型：`org`（001 主数据）与 `sc_enterprise`（032 商业规模）。**必须选一个 canonical**：
  - 推荐：`org` 作为租户/身份主键；`sc_enterprise` 作为企业资料扩展（1:1，加 `org_id`）。
  - 若短期不能改，至少在 `sc_enterprise` 上加 `org_id` 映射，互动表统一存 `org_id`，不要混用两套 ID。
- `org_member(org_id,user_id,role_id,status)` 是成员关系；`sc_enterprise_member(enterprise_id,user_id,member_role,status)` 是第二套；需要同步/合并策略。
- 角色：平台运营 `admin`、企业管理员 `owner/admin`、买家 `buyer`、卖家 `seller`、只读 `viewer`；互动权限由“实体可见性 + 角色 + 实体所有者”共同决定。

### 3.6 状态、软删除、唯一键

#### 3.6.1 状态机

**点赞/收藏关系**：

```text
(无) --insert--> active --取消--> removed --再点--> active
```

- `status ENUM('active','removed')`；`removed_at`、`removed_by`、`reason`。
- 不物理删除；唯一键 `(user_id, entity_type, entity_id)` 始终存在。

**评论**：

```text
提交 --> pending（新号/高风险）
   ├--> visible --> hidden（举报/审核） --> visible（申诉/复核）
   ├--> rejected（拒绝，作者可见）
   └--> deleted（作者/管理员删除，保留占位）
```

- `status ENUM('pending','visible','hidden','rejected','deleted')`。
- `deleted_at/deleted_by`；`body` 可在审计表保留，前台不展示。

**分享**：

```text
recorded --> revoked（撤销/过期）
```

- 追加型，不物理删除；token 可撤销。

#### 3.6.2 软删除与唯一键冲突

- 不要用“删除行”实现取消；否则唯一键失效、恢复困难、审计缺失。
- 不要用 `deleted_at` 作为唯一键的一部分（MySQL 允许多个 NULL，但组合键复杂）；用 `status`。
- 计数只统计 `status='active'` / `visible`。
- 数据保留：用户注销时匿名化 `user_id`（置 0 或映射到 `deleted_user`），保留匿名聚合；删除请求走人工确认流程。

### 3.7 评论层级

#### 3.7.1 两层模型

| 字段 | 含义 | 规则 |
|---|---|---|
| `root_id` | 根评论 ID；根评论为 0 | 回复的 `root_id` = 根评论 ID |
| `parent_id` | 直接父评论 ID；根评论为 0 | 回复回复时指向被回复的那条，但 `depth` 仍为 1 |
| `depth` | 0=根，1=回复 | 不允许 >1；更深回复在 UI 上 @ 对方，仍挂同一根 |
| `reply_to_user_id` | 被回复用户 | 用于“回复 @张三”展示 |
| `reply_count` | 根评论的回复数 | 只在根评论上维护 |
| `like_count` | 评论点赞数 | 每条评论维护 |
| `path` | 可选：`root_id/child_id` | 便于审计/导出；不做深层树查询 |

**为什么不做无限嵌套**：

- 抖音公开形态是两层（根评论 + 回复），二级回复有独立接口；无限树在移动端展示、分页、删除、计数、审核上都复杂。
- B2B 讨论不需要“盖楼”；需要的是“问题-回答-追问”，两层 + @ 足够。

#### 3.7.2 读模式

1. 根评论列表：`WHERE entity_type=? AND entity_id=? AND root_id=0 AND status='visible' ORDER BY <sort> LIMIT N`。
2. 每条根评论的回复：`WHERE root_id=? AND status='visible' ORDER BY id ASC LIMIT N`。
3. “展开 N 条回复”：单独接口/游标；不要一次拉全量。
4. 置顶：`is_pinned=1` 先出，其余按排序。
5. 删除占位：根评论删除时，若 `reply_count>0`，保留根占位 + 回复；否则整楼隐藏。

#### 3.7.3 写模式

```text
BEGIN;
  INSERT sc_comment (..., root_id, parent_id, depth, reply_to_user_id, status)
  IF parent_id>0:
     root_id = parent.root_id==0 ? parent.id : parent.root_id
     UPDATE sc_comment SET reply_count=reply_count+1 WHERE id=root_id
  IF status='visible':
     UPDATE sc_entity_stat SET comment_count=comment_count+1 ...
  INSERT integration_outbox (...)
COMMIT;
```

审核状态从 pending → visible 时再 +1；visible → hidden/deleted 时 -1；必须用状态机保证只加减一次。

### 3.8 评论点赞

- 单独表 `sc_comment_like(comment_id, user_id, status, tenant_org_id, created_at, updated_at)`。
- 唯一键 `(comment_id, user_id)`；`status` 支持取消。
- 计数：`sc_comment.like_count`（同事务原子增减）+ 可选 `sc_entity_stat.comment_like_count`（实体维度汇总，非必需）。
- 权限：能看评论的人才能点赞；被隐藏/删除的评论不能点赞；跨租户不能点赞。
- 反刷：与实体点赞共用频控；评论作者自赞不计数（或禁止）。

### 3.9 计数器一致性与重建

#### 3.9.1 事实源与缓存

- **事实源**：关系表（`sc_entity_like`、`sc_entity_favorite`、`sc_comment`、`sc_comment_like`、`sc_share_event`）。
- **缓存/汇总**：`sc_entity_stat`（实体维度）、`sc_comment.like_count/reply_count`（评论维度）。
- 读路径先读 stat；stat 缺失/过期时回源 COUNT 并回填；不要让每次详情页都 `COUNT(*)`。
- 缓存（Redis/APCu）只缓存 stat，TTL 30–60 秒；本人状态（我是否赞/收藏）不缓存或按用户短 TTL。

#### 3.9.2 写路径（点赞示例）

```text
BEGIN;
  -- 1) 创建或锁定关系行
  INSERT INTO sc_entity_like (user_id,entity_type,entity_id,status,tenant_org_id)
  VALUES (?,?,?, 'removed', ?)
  ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id);

  SELECT id,status FROM sc_entity_like
   WHERE user_id=? AND entity_type=? AND entity_id=? FOR UPDATE;

  -- 2) 目标状态与旧状态比较，算 delta
  IF old_status <> desired:
      UPDATE sc_entity_like SET status=desired, updated_at=NOW(3),
             removed_at = IF(desired='removed', NOW(3), NULL)
       WHERE id=?;
      delta = desired='active' ? +1 : -1;
      UPDATE sc_entity_stat
         SET like_count = GREATEST(0, like_count + delta),
             version = version + 1
       WHERE entity_type=? AND entity_id=?;
      INSERT INTO integration_outbox (...);
  -- 3) 同状态重复请求：delta=0，直接返回
COMMIT;
```

要点：

- 先 `INSERT ... ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)` 把“首插并发”变成行锁串行，避免两个事务都以为“不存在”而双插。
- 不要“先 SELECT 再 INSERT”裸奔；唯一索引是最后防线，但要捕获重复键并重试。
- 统计表更新和关系表更新必须在同一事务；`GREATEST(0, ...)` 防负数，但对账仍要能发现漂移。
- 事件写 `integration_outbox` 与业务同事务；消费者用 `integration_inbox` 去重（项目已有 035/036）。

#### 3.9.3 写路径（评论）

```text
BEGIN;
  INSERT sc_comment (... status='pending' 或 'visible')
  IF visible:
     UPDATE sc_entity_stat SET comment_count=comment_count+1 ...
  IF parent:
     UPDATE sc_comment SET reply_count=reply_count+1 WHERE id=root_id
  INSERT integration_outbox (...)
COMMIT;
```

审核流转单独事务：`pending→visible` +1；`visible→hidden/deleted` -1；每次流转写 `sc_comment_moderation`，保证幂等（`from_status` 必须匹配）。

#### 3.9.4 重建

**全量重建（每日低峰）**：

```sql
-- 点赞
INSERT INTO sc_entity_stat (entity_type, entity_id, like_count, updated_at)
SELECT entity_type, entity_id, COUNT(*), NOW(3)
FROM sc_entity_like
WHERE status='active'
GROUP BY entity_type, entity_id
ON DUPLICATE KEY UPDATE
  like_count=VALUES(like_count), updated_at=VALUES(updated_at);

-- 收藏
INSERT INTO sc_entity_stat (entity_type, entity_id, favorite_count, updated_at)
SELECT entity_type, entity_id, COUNT(*), NOW(3)
FROM sc_entity_favorite
WHERE status='active'
GROUP BY entity_type, entity_id
ON DUPLICATE KEY UPDATE favorite_count=VALUES(favorite_count), updated_at=VALUES(updated_at);

-- 评论（visible）
INSERT INTO sc_entity_stat (entity_type, entity_id, comment_count, updated_at)
SELECT entity_type, entity_id, COUNT(*), NOW(3)
FROM sc_comment
WHERE status='visible'
GROUP BY entity_type, entity_id
ON DUPLICATE KEY UPDATE comment_count=VALUES(comment_count), updated_at=VALUES(updated_at);

-- 分享（动作数；若按 unique 则 COUNT(DISTINCT user_id)）
INSERT INTO sc_entity_stat (entity_type, entity_id, share_count, updated_at)
SELECT entity_type, entity_id, COUNT(*), NOW(3)
FROM sc_share_event
WHERE status='recorded'
GROUP BY entity_type, entity_id
ON DUPLICATE KEY UPDATE share_count=VALUES(share_count), updated_at=VALUES(updated_at);
```

**增量修复**：按 `updated_at` 窗口（例如最近 2 小时）重算受影响实体；适合事件丢失后的补偿。

**对账**：

```sql
SELECT s.entity_type, s.entity_id, s.like_count, COALESCE(l.cnt,0) AS actual
FROM sc_entity_stat s
LEFT JOIN (
  SELECT entity_type, entity_id, COUNT(*) cnt
  FROM sc_entity_like WHERE status='active'
  GROUP BY entity_type, entity_id
) l ON l.entity_type=s.entity_type AND l.entity_id=s.entity_id
WHERE s.like_count <> COALESCE(l.cnt,0)
LIMIT 100;
```

- 对账任务每日跑，输出漂移报告；漂移 > 0.1% 或 > 5 条告警。
- 重建/对账必须写审计（谁、何时、范围、结果）。
- 计数表加 `version`/`rebuilt_at`，便于排查“哪次重建后开始漂移”。

#### 3.9.5 热点与降级

- B2B 预计单实体峰值远低于抖音；先用 DB 原子更新 + 索引，不急于 Redis 分桶。
- 若单实体写入出现锁等待：分桶计数（`entity_stat_shard 0..15`，读时求和）或 Redis `HINCRBY` + 定时回写；分桶是 P2，不是 P0。
- 降级：
  - Redis 不可用 → 直接读 DB stat；
  - 审核服务不可用 → 评论进 `pending`，不阻塞发布；
  - outbox 消费者失败 → 重试 + 死信 + 告警，不影响主写。
- 不接受“计数差几秒无所谓”到“差几千也无所谓”；B2B 的收藏数/评论数会影响采购判断，必须可对账。

### 3.10 审计、PII、保留

- 互动写操作记 `request_id`；管理操作（隐藏/删除/审核/导出）写 `audit_log` 或 `sc_audit_chain`。
- IP/UA 不明文存储：`ip_hash`、`ua_hash`，保留 90–180 天；仅风控/审计可查。
- 评论正文可能含 PII：审核/导出需脱敏；用户注销时匿名化作者信息，保留讨论结构。
- 分享 token 不含用户 ID；访客标识用随机 hash；不做跨站画像。
- 数据导出（收藏夹/评论）需权限校验 + 审计 + 限频。
- 所有删除（物理清理/保留期到期）走项目《DATABASE-DELETE-POLICY》人工确认流程；本文不建议任何物理删除。

### 3.11 现状基线与具体缺口（只读核查）

> 以下是 2026-11-26 11:00 左右对工作树的只读核查。`057` 与 `EntityInteractionService.php` 为未提交产物，可能仍在变化；以最终代码为准。

| 编号 | 现状 | 风险 | 建议 |
|---|---|---|---|
| G1 | 存在两套评论：`material_comment`（007，`parent_id/path/depth` 树）与 `sc_comment`（047，多态两层）；`/p/{id}/comments` 写 `material_comment`，`/comments` 写 `sc_comment`；互动条评论数读 `sc_comment` | 同一物料两套评论、两套计数；互动条可能显示 0 条而旧评论树有内容；审核割裂 | 明确主模型（建议 `sc_comment`），`material_comment` 冻结/只读迁移；不要双写长期化 |
| G2 | `/comments` GET 无权限/可见性校验；`entity_type/entity_id` 来自 `$_GET`；POST 只校验登录 + CSRF | 可读/可评他租户私有实体；IDOR | 所有读写走 `EntityResolver`；私有实体 404；评论列表按实体可见性过滤 |
| G3 | `PdoCommentRepository::like()` 先 `SELECT` 再 `INSERT`，唯一键冲突未捕获；计数 `UPDATE` 不在事务内 | 并发双击/重试 → 500 或计数多 1 | 目标状态 + 事务 + 唯一键兜底 + 重试 |
| G4 | `softDelete()` 只允许作者删除；无实体所有者/管理员审核/隐藏 | 卖家无法处理恶意评论；平台无法审核 | 增加 `hidden/rejected`、实体所有者/管理员权限、审核日志、申诉 |
| G5 | `sc_comment`/`sc_entity_like`/`sc_entity_favorite` 无 `tenant_org_id` | 无法按企业隔离/审计；跨租户查询靠实体表反查 | 增量补 `tenant_org_id`（公共实体 NULL） |
| G6 | 057 无统计表；`EntityInteractionService::state()` 每次 `COUNT(*)` 四张表 | 详情页/列表页 N+1；热点差 | 新建 `sc_entity_stat`；读缓存；定时重建 |
| G7 | `EntityInteractionService::toggle()` 用“读-改-写”实现 toggle；首插并发可能重复键 | 重试不幂等；双击状态翻转 | 改为 `PUT desired`；`INSERT ... ON DUPLICATE KEY` + 行锁 |
| G8 | `EntityInteractionService::share()` 要求登录；只按“同 user+entity 60 秒 10 次”限频；无渠道归因/UTM/回流 | 公开页分享不可用；刷分享；无法评估渠道 | 公开实体允许匿名分享；加 token/渠道/UTM/visitor hash/限频 |
| G9 | `EntityInteractionService::exists('ui')` 直接 `return true` | 任意 `ui` ID 都能互动，产生脏数据 | UI 物件注册表/静态清单校验；未知 key 404 |
| G10 | `EntityInteractionService::exists('seller')` 查询 `organization` 表，但主数据 schema 是 `org`；测试又自建 `organization` 表 | SQLite 测试通过、生产查不到；卖家互动被误判不存在 | 统一 `org`；测试用真实 schema；加集成测试 |
| G11 | `sc_project` 只有 `owner/customer`，没有 `org_id`；`sc_bom` 通过 `project_id` 关联 | 无法可靠判定 BOM 租户/成员；私有 BOM 可能越权 | 给 `sc_project` 加 `org_id` 或建 `sc_project_member`；BOM 权限解析必须基于成员表 |
| G12 | 无收藏夹、无收藏列表页、无“我的收藏”入口 | 收藏只是单点关系；B2B 选型清单无法落地 | 新建 folder/item；`/account/favorites`；导出/转询价 |
| G13 | 无评论审核队列、无举报/申诉、无风险分级 | 广告/联系方式/恶意差评无法处理 | 机审 + 人审 + 状态机 + 审计 + SLA |
| G14 | 已有 `views/components/interaction-bar.php`（表单 POST、`aria-pressed`、登录入口、复制分享链接），但无乐观更新、无 `aria-live`、无幂等键 | 双击/重试可能重复；读屏反馈不足；体验偏“整页刷新” | 渐进增强 + 四态 + 幂等键 + live region |
| G15 | `material_review` 与 `material_comment` 并存，且 `material_review` 有 `UNIQUE(user_id,listing_id)` | 点评/评论边界不清；重复评价 | 明确“点评=结构化评分，评论=讨论”；UI 分区；文档/API 分开 |
| G16 | 文件分享 `sc_file_share` 只有 24h TTL，无撤销状态/访问审计细粒度 | 私有文件分享不可控 | 复用 token 模式；加 `revoked_at`、访问日志、权限校验 |
| G17 | 互动条存在硬编码/回退 ID：`/bom` 用 `demo-bom`、`/ui` 用 `ui-kit`、`seller` 回退 `Auth::id()` | 互动写到“演示对象/错误对象”；计数不可解释；不同页面可能碰撞 | 用真实实体 ID；BOM 用 `sc_bom.id` 或 `code` 解析；UI 用注册表 key；seller 缺 org 时拒绝而非回退 |
| G18 | 当前 `/interactions/toggle` 是 POST toggle；前端整页表单提交；无幂等键/无四态 | 网络重试/双击可能翻转两次；无实时反馈 | 改为目标状态 PUT + 幂等键；前端渐进增强 |
| G19 | 当前“转发”只记录 `sc_share_event`（channel=link），未区分 forward/share，无 UTM/回流/撤销 | 转发与分享口径混在一起；无法评估渠道 | 拆 `share_type`/`channel`/`utm`/`status`；站内转发单独事件 |
| G20 | 当前计数直接 `COUNT(*)`（文档明确“不依赖缓存计数”）；正确性优先，但列表页/详情页成本高 | 低量级可接受；上量后 N+1/热点 | 保留 COUNT 作为回源；引入 `sc_entity_stat` + 对账，读缓存 30–60s |

**最优先修复顺序**：G2（越权）→ G11/G17（BOM 租户/真实 ID）→ G3/G7/G18（并发幂等）→ G1（双评论模型）→ G6/G20（计数）→ G12/G13/G14。

### 3.12 与当前 057 实现的关系（评审结论）

当前实现（057 + `EntityInteractionService` + `interaction-bar` + `/interactions/*` 路由 + 20 条测试）是一个**可用的 MVP 骨架**，以下部分建议保留：

| 已做对的部分 | 评价 |
|---|---|
| 统一 `entity_type` 白名单 + ID 正则 | 方向正确；需补真实 ID 校验/注册表 |
| 点赞/收藏唯一键 + 软状态 `active/removed` | 正确；不要物理删除 |
| 事务 + `SELECT ... FOR UPDATE` | 正确；需补首插并发/重复键重试 |
| 表单 POST + CSRF + 未登录跳登录 | 正确；无 JS 可用 |
| `aria-pressed`、`aria-label` | 正确；需补 `aria-live`/错误播报 |
| 服务层不提供 DELETE | 符合“删除需人工确认”政策 |
| 分享 token 唯一 + 60 秒限频 | 基础正确；需扩展渠道/归因/撤销 |

需要硬化的部分（按优先级）：

1. **实体解析**：`exists('ui')` 恒真、`bom` 非数字恒真、硬编码 `demo-bom`/`ui-kit`、`seller` 回退 `Auth::id()` —— 都会产生“脏互动对象”。必须改为真实实体解析 + 未知 404。
2. **幂等语义**：POST toggle 不是幂等；改为 `PUT desired` + `Idempotency-Key`；首插并发用 `INSERT ... ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)` + 行锁 + 重复键重试。
3. **计数**：COUNT 作为回源可以保留；增加 `sc_entity_stat` 缓存 + 每日对账 + 全量重建，避免列表页 N+1。
4. **租户/权限**：补 `tenant_org_id`；`/comments` 读写走实体可见性；BOM 补 `org_id`/成员表；企业/卖家/买家 ID 口径固化。
5. **评论审核**：`pending/hidden/rejected` + 审计 + 举报/申诉 + SLA；作者/实体所有者/管理员三权分立。
6. **收藏夹**：folder/item；私密默认；移出夹子 ≠ 取消收藏；导出/转询价。
7. **分享**：forward/share 分开；渠道/UTM/回流/撤销；私有 BOM 禁止外链。
8. **前端**：乐观更新四态、`aria-live`、无 JS 回退、防重复、跨端分享探测。
9. **测试**：SQLite schema 与 MySQL 对齐（`organization` → `org`）；补并发/越权/计数/审核/分享/无障碍用例。

> 结论：当前实现不需要推倒重来；按上述 9 项增量硬化即可。057 保持不动，新增 058 增量迁移；所有变更只加不删、可回滚、删除走人工确认。

---

## 4. 抖音式工程做法拆解

> 本章回答“抖音怎么做”，并给出“B2B 能借鉴什么”。产品细节来自公开资料/第三方观察，标注等级；工程方案来自公开工程文章/专利。

### 4.1 收藏夹（收藏管理）

#### 4.1.1 抖音产品形态（C 级观察 + A 级专利）

- 收藏按钮默认是五角星；收藏后内容进入“收藏”。
- 收藏默认**私密**（收藏旁有锁图标），可在隐私设置中把收藏/收藏夹设为公开。
- 支持创建多个收藏夹；收藏夹可命名、可公开/私密；支持批量管理、移动、移出。
- **移出收藏夹 ≠ 取消收藏**：移出后内容仍在“收藏”总列表里，只是不在该夹子；取消收藏要单独点星。
- 抖音会“猜你想创建”自动分类收藏；收藏夹右上角有“更多灵感”，按夹子主题推荐同类内容（C 级产品观察）。
- 单个收藏夹约 1000 条上限（经验帖口径，需实测）；收藏采集会话也有 1000 条上限（第三方工具文档）。
- 收藏相关专利（CN115599266B，抖音视界）描述：点击已收藏控件的收藏按钮时，不只做取消收藏，而是展示“收藏关联页面”，包含取消收藏引导 + 收藏管理引导，提升收藏管理便捷性（A 级）。

#### 4.1.2 工程做法

```text
favorite(user, entity)           -- 收藏关系（唯一）
favorite_folder(user, name)      -- 收藏夹
favorite_item(folder, favorite)  -- 夹子成员（多对多）
```

- 关系与夹子分离；移出夹子只删/软删 `favorite_item`，不动 `favorite`。
- 收藏总数 = `COUNT(favorite WHERE status=active)`；夹子数 = `COUNT(favorite_item WHERE status=active)`。
- 列表游标：`(updated_at, id)`；夹子内按 `sort, created_at`。
- 公开夹：夹子可见性 + 内容逐条可见性双重校验；不能因为夹子公开就暴露私有内容。
- 缓存：收藏总数缓存 30–60 秒；我的收藏列表不缓存（或按用户短 TTL）。

#### 4.1.3 B2B 适配

- 收藏夹 = **选型清单/采购清单/备选供应商**；支持价格快照、导出、转询价、加入 BOM。
- 企业共享夹：角色控制（owner/admin/buyer/viewer）；企业管理员可审计。
- 默认私密；公开夹仅用于“公开选型/案例”，需审核，且不暴露买家身份。
- 单夹上限建议 1000，单用户收藏上限 10000（可配置），防止滥用。

### 4.2 点赞列表（喜欢列表）

#### 4.2.1 抖音产品形态（C 级观察）

- 个人主页有“喜欢”列表；隐私设置分三档：主页喜欢列表（公开/私密）、作品点赞信息（公开/互关朋友可见/任何人不可见）、点赞作品推荐给朋友开关。
- 点赞数公开；谁点赞默认不公开；把喜欢列表设为私密后，别人看不到你的喜欢，你也可能看不到别人的点赞（产品联动）。
- 点赞列表按时间倒序、游标分页；支持取消点赞。
- 点赞是推荐系统的重要信号（但 B2B 不应照搬）。

#### 4.2.2 工程做法（B 级）

- 关系表 + 唯一索引 `(user_id, target_type, target_id)`；取消用软状态。
- 计数与关系分离：内容表/计数表存 `like_count`；关系表回答“我赞过没”“我的点赞列表”。
- 大流量：图存储/边表 + KV 计数 + MQ 异步 + 最终一致（公开工程文章）；点赞状态可缓存，计数允许秒级延迟，但本人操作立即可见。
- 幂等：唯一索引 + `INSERT IGNORE/ON DUPLICATE KEY`；消费端去重。
- 列表：`(user_id, status, updated_at, id)` 覆盖索引；游标分页，不用 offset。
- 反刷：频控、账号质量、设备指纹、异常曲线；刷赞不计入推荐。

#### 4.2.3 B2B 适配

- 点赞列表默认**私密**；卖家只能看聚合，不能看“谁赞了”。
- 评论/点评用“有用”替代“点赞”，且只允许已采购/已认证用户投票（提高信号质量）。
- 点赞**不作为搜索排序主信号**；只作为“有用评论”排序的一部分。

### 4.3 转发计数（share / forward）

#### 4.3.1 抖音产品形态（A 级文档 + C 级观察）

- 抖音开放平台视频数据字段包含：`digg_count`（点赞）、`comment_count`（评论）、`share_count`（分享）、`forward_count`（转发）、`play_count`、`download_count`；公开视频数据接口的常见字段中**不含收藏**（以实际接口版本为准）。
- 星图/互动率口径通常用“分享量”；分享与转发是两个字段，是否把转发算进“分享”由统计方定义。
- 站内“转发”可带评论、发到动态；站外“分享”有微信/朋友圈/QQ/复制链接/口令/二维码等渠道。
- 网页版分享能力受限，通常要用 App 复制链接/口令；微信内直接跳转受限制，所以“口令”是重要渠道。
- 作者能看到分享数，但通常看不到具体谁分享到哪；部分转发者可见；分享会给作者通知（C 级观察）。
- 分享到微信/朋友圈后，回流/打开率依赖落地页与 App 唤起，统计要分渠道。

#### 4.3.2 工程做法

```text
share_event(id, user_id, entity_type, entity_id, share_type, channel,
            share_token, share_url, utm_source, ip_hash, ua_hash,
            status, created_at, expires_at, revoked_at)
```

- 事件追加；`share_count` = `COUNT(*)`（可按时间窗/渠道）；`share_user_count` = `COUNT(DISTINCT user_id)`。
- token 唯一；落地页校验 token + 实体可见性 + 过期/撤销。
- 渠道枚举：`link/copy/wechat/wechat_moments/qq/qzone/weibo/email/sms/native/qrcode/poster/internal`。
- UTM/短链/二维码；回流事件写 `share_visit` 或 analytics 表；注意隐私。
- 幂等：同 user/entity/channel 10 秒窗口去重；客户端幂等键。
- 频控：用户 20/分钟、IP 60/分钟；匿名更严。
- 归因：`share_id` 贯穿落地页 → 注册/询价/收藏；归因窗口 7/30 天可配置。

#### 4.3.3 B2B 适配

- 区分“转发给同事”（站内，权限内）与“分享给外部”（公开/授权）。
- 私有 BOM 分享必须 token + 到期 + 可撤销 + 水印 + 访问审计；默认禁止外部分享。
- 分享数不作为主排序；重点看“分享→询价/收藏”的转化。
- 企微/钉钉/微信渠道优先；不依赖“口令”作为唯一路径。

### 4.4 评论楼中楼

#### 4.4.1 抖音产品形态（A 级接口 + C 级观察）

- 评论结构是**两层**：一级评论（根评论）+ 二级回复（楼中楼）；没有更深的嵌套。
- 一级评论接口返回 `comment_id`、`reply_count`；二级回复用 `comment_id` 单独分页拉取；两套游标。
- 外部列表按点赞/热度排序；点进某条评论后，楼中楼按回复/叠楼排序（第三方观察）；“展开 N 条回复”。
- 评论可删除：作者可删自己的评论；视频作者可删自己视频下的评论；他人视频下只能删自己的；支持批量管理、举报（C 级观察）。
- 审核中评论可能“仅自己可见”；高粉/大 V 评论区更严格；无人工置顶（普通评论按热度）。
- 评论支持文字/图片/表情（部分场景视频/图集），但 B2B 不必全支持。

#### 4.4.2 工程做法

- 根评论与回复分表/分索引：`(entity_type, entity_id, root_id=0, status, sort_key, id)` 与 `(root_id, status, id)`。
- 只维护根评论的 `reply_count`；回复数变化用原子增减。
- 根评论排序键：`hot_score` 或 `(created_at,id)`；回复按 `id` 正序或 `like_count`。
- 游标：根 `(sort_key,id)`；回复 `(id)`；不 offset。
- 删除：软删 + 占位；有回复的根评论保留结构；无回复可折叠。
- 审核：状态机 + 队列 + 审计；作者/实体所有者/管理员三权分立。
- 扇出：大流量下新评论异步写、广播；B2B 可同步写 + outbox 通知。

#### 4.4.3 B2B 适配

- 两层足够；不需要“盖楼”。
- 评论与点评分开；评论不直接改信用。
- 卖家回复高亮；已采购徽章；专家徽章。
- 审核更严：联系方式、广告法、假货/翻新、竞对诋毁。
- 企业内评论与公开评论隔离；A 企业看不到 B 企业评论（飞书式隔离）。

### 4.5 热度排序

#### 4.5.1 抖音式权重（C 级观察 + A 级专利）

第三方观察总结的权重：点赞速度、回复数、作者点赞、账号权重、评论长度；发布后 15 分钟互动曲线决定热评；账号权重高初始权重高。这些是“观察/经验”，不是官方公式。

抖音相关专利（CN117112774A，评论排序）公开要点：

- 内容满足评论更新条件时，对每条评论判断“已发表时长是否达到第一衰减时长”；
- 达到后用“评论内容参数值 + 评论者参数值 + 已发表时长”重算热度；
- 热度值与已发表时长**负相关**；
- 按热度排序；新评论初始化热度；
- 衰减时长可设 30/60/90/120 天；
- 内容参数可基于字数/字数权值；评论者参数可基于“是否为作者评论”。

这是“时间衰减 + 内容质量 + 评论者质量”的经典组合，比“点赞速度”更抗刷。

#### 4.5.2 B2B 排序建议

见附录 C。核心：

- **不要用点赞速度**；用“有用票 + 回复 + 已采购/认证 + 时间衰减”。
- 作者/卖家回复加少量权重；广告/联系方式/外链扣分。
- 置顶覆盖热度；置顶最多 1 条。
- 排序可解释：UI 显示“为什么排前面”（有用/最新/已采购），避免黑箱。

### 4.6 分享渠道

#### 4.6.1 抖音渠道（C 级观察）

- 站内：转发到动态、私信、群聊；可附言。
- 站外：微信好友、朋友圈、QQ、QQ 空间、微博、复制链接、复制口令、二维码、海报、系统分享。
- 微信内直接唤起抖音受限制，常走“口令 + 复制链接”；网页版分享能力弱。
- 分享后可回流到 App/落地页；作者收到分享通知，但不一定知道具体渠道/对象。

#### 4.6.2 工程做法

- 移动端优先 `navigator.share`（Web Share API），能力探测；失败降级为复制链接 + 引导。
- 微信内：微信 JS-SDK（`updateAppMessageShareData`/`updateTimelineShareData`），服务端签名；企微/钉钉各自 JSBridge；**不要只判断 UA，要探测能力**。
- 桌面：复制链接、二维码（扫码到移动端）、邮件。
- 所有分享链接带 `share_id`/UTM；落地页展示 OG 卡片；回流埋点。
- 不加载多个第三方 SDK（体积/隐私/失败率）；用原生 API + 按需桥接。

### 4.7 反刷与内容安全

#### 4.7.1 抖音公开信息（C 级，第三方数据）

- 评论审核响应约 0.8 秒；30 分钟内超过 20 条评论、或对同一视频连续评论 5 次以上，容易触发风控；单季度过滤违规评论超 2.1 亿条（第三方文章数据，非官方）。
- 处置分级：警告 → 功能限制 → 短期封禁 → 永久封号；评论“仅自己可见”常见于审核/风控。
- 风控专项“平安守护”针对众包欺诈、恶意举报、违规导流、评论水军等（官方公告报道）。
- 审核分级：高风险删除、中风险人工复核、低风险正常发布（相关专利 CN115187104A 的风险分级思路）。

#### 4.7.2 B2B 反刷清单

| 层 | 手段 | 说明 |
|---|---|---|
| 网关 | IP/用户/租户/接口维度限流 | 令牌桶/滑动窗口；429 + Retry-After |
| 账号 | 新号限制、实名/企业认证、信用分 | 未认证不能发外链/图片 |
| 设备 | 设备指纹、IP 信誉、代理检测 | 不与隐私政策冲突 |
| 行为 | 操作间隔、页面停留、序列 | 脚本通常 <2 秒提交 |
| 内容 | 敏感词/变体、联系方式、外链、图片 OCR、ASR | 分级处置 |
| 关系 | 互刷/团伙/同设备多账号 | 图分析/规则 |
| 业务 | 卖家自赞/小号好评、竞对恶意差评 | 交易/订单/设备关联 |
| 人工 | 举报队列、申诉、SLA | 可解释、可审计 |

#### 4.7.3 B2B 审核策略

- 公开物料/店铺评论：先发后审（低风险）+ 高风险先审；新号先审。
- 企业内评论：可后审/抽审，但仍需审计。
- 私有 BOM 评论：默认仅成员可见，审核可放宽，但防泄密/防导流。
- 点评：必须绑定交易/采购凭证才显示“已采购”；恶意差评可申诉，但不因商家投诉直接删除。

### 4.8 规模与取舍

| 维度 | 抖音（公开资料） | 本平台建议 | 结论 |
|---|---|---|---|
| 互动量 | 亿级用户、千万级 QPS 读 | 10 万租户、百万级互动、峰值 1k QPS | 不上图存储/分片集群 |
| 计数 | 图/边 + KV 计数 + MQ + 最终一致 | DB 原子计数 + 缓存 + 对账 | DB 优先 |
| 存储 | 分库分表/图存储 | 单库 + 读写分离 + 归档 | 预留分片键，不提前分 |
| 审核 | 大规模机审 + 人审 | 机审 API + 小团队人审 | 外采/规则优先 |
| 推荐 | 兴趣推荐 | 搜索/目录/任务驱动 | 不做推荐流 |
| 社交 | 关注/好友/私信 | 无强社交；企业协作 | 不做社交图谱 |

---

## 5. 前端交互、登录、CSRF、防重复、分享、SEO/无 JS 降级

### 5.1 乐观更新（Optimistic UI）

#### 5.1.1 四态模型

不要把按钮状态当成一个 boolean。至少四态：

```text
confirmed: 服务端最后确认的状态（true/false）
desired:   用户最新意图（true/false）
pending:   是否有请求在飞
error:     最近一次错误
```

- 点击时：`desired = !confirmed`；立即用 `desired` 渲染；`pending=true`。
- 请求成功：`confirmed = response.active`；用服务端返回的计数覆盖本地；`pending=false`；清 error。
- 请求失败：回滚到 `confirmed`；`pending=false`；显示错误；`aria-live` 播报；允许重试。
- 竞态：每次请求带递增 `requestId`；只接受最新请求的响应；旧响应丢弃。
- 多端：其他端操作后，下一次刷新/轮询以服务端为准。

#### 5.1.2 可访问性

- 用原生 `<button>`；`aria-pressed="true|false"`；`aria-label` 包含动作与当前计数，例如“取消点赞，当前 128 人点赞”。
- `aria-live="polite"` 区域播报“已点赞，共 129 人点赞”；错误用 `role="alert"`。
- 焦点保持在按钮；不要因为 DOM 重绘丢焦点。
- 颜色 + 图标 + 文本三重表达；不能只靠颜色。
- `prefers-reduced-motion` 下关闭弹跳/缩放动画。

#### 5.1.3 计数展示

- 服务端返回权威计数；乐观阶段可 +1/-1；成功后以服务端为准。
- 大数缩写（1.2k/1.2万）只用于展示，`aria-label` 用完整数字。
- 计数为 0 时不显示“0”，显示动作词；避免“0 人收藏”的冷启动尴尬。

### 5.2 登录拦截

- 未登录点击收藏/点赞/评论/转发：
  1. 不跳空白登录页；保留当前页 URL + 待执行动作（type/id/action/desired/folder）。
  2. 跳 `/login?next=<current>`；登录成功后回到原页。
  3. 用 `sessionStorage` 保存待执行动作（TTL 10 分钟）；登录后提示“已登录，是否继续刚才的操作？”并自动执行一次（或让用户再点，产品定）。
  4. 不要自动执行“高风险动作”（如发布评论、公开分享），只自动恢复“点赞/收藏”这类低风险动作；评论回到输入框并保留草稿。
- 游客可读：评论列表、收藏数、点赞数、公开分享按钮；写操作一律拦截。
- 登录后刷新 CSRF token；避免旧表单 403。

### 5.3 CSRF

- 现有平台表单使用 `_csrf` 隐藏字段 + `hash_equals`；保持。
- 所有写接口：
  - Cookie：`HttpOnly`、`SameSite=Lax`（跨站 POST 不带）；生产 `Secure`。
  - 表单：`_csrf`；fetch：`X-CSRF-Token` 头（不要把 token 放 URL）。
  - 服务端校验：token + Origin/Referer（同源）；跨域 CORS 白名单。
  - 登录/退出后轮换 token；旧 token 失效。
  - 不使用 GET 做写操作（现有 `/logout` GET 是演示，生产改 POST）。
- JSON API 可用 double-submit token 或 session-bound token；不要只依赖 `SameSite`。
- CSRF 失败返回 403 + 明确错误码，不要空响应。

### 5.4 防重复点击 / 重复提交

| 层 | 做法 |
|---|---|
| UI | 点击后 `disabled` + `aria-busy`；300ms 防抖；请求中忽略重复点击 |
| 请求 | 每次用户意图生成 `Idempotency-Key`（UUID）；重试复用同一个 key |
| 服务端 | `idempotency_key(key,scope)` 唯一；同 key 返回首次响应；TTL 24h |
| 数据库 | 唯一索引兜底；`INSERT ... ON DUPLICATE KEY`；捕获重复键 |
| 语义 | 点赞/收藏用目标状态，不用 toggle；评论用内容指纹 + 频控 |
| 超时 | 客户端超时后先查状态（GET），再决定是否重试；不要盲目重发 |
| 多端 | 以服务端为准；本地状态可过期；下一次交互刷新 |

**返回码约定**：

- 首次写：200/201 + 结果。
- 重复幂等键：200 + 首次结果（不报 409，避免前端报错）。
- 状态冲突（例如评论已被删除）：409 + 当前状态。
- 限流：429 + `Retry-After`。
- 未登录：401（API）/302（页面）。
- 无权限：403；不可见：404（防枚举）。

### 5.5 跨端分享

#### 5.5.1 能力探测优先级

```text
1. 站内分享（登录 + 权限）→ 内部转发/消息
2. navigator.share（移动端浏览器/部分 WebView）→ 系统分享面板
3. 容器桥接（微信 JS-SDK / 企微 / 钉钉）→ 对应分享接口
4. 复制链接 + 二维码 + 邮件 → 通用降级
```

- **不要只判断 UA**；运行时检查对象/方法是否存在，失败走降级。
- 微信 JS-SDK 需要服务端签名（`jsapi_ticket`），缓存并处理过期；只注入需要的 API。
- 企微/钉钉桥接同理；回调可能静默失败，加超时与降级。
- 分享链接统一走短链/带 `share_id`；落地页 OG 标题/描述/图；微信内不保证直接唤起 App，提供“复制链接/浏览器打开”提示。
- 桌面端：二维码（扫码到手机）、复制链接、邮件。
- 分享图/海报：服务端生成或 Canvas；水印 + 价格免责声明；图片审核。

#### 5.5.2 测试矩阵

| 容器 | 测试点 |
|---|---|
| 微信 iOS/Android | 好友/朋友圈分享标题、图、链接；签名失败降级 |
| 企业微信 | 分享到会话；权限；外部分享限制 |
| 钉钉 | 分享卡片；回调 |
| Safari iOS | `navigator.share`；取消；权限 |
| Android Chrome | `navigator.share`；Intent |
| 桌面浏览器 | 复制链接、二维码、邮件 |
| 无 JS | 复制链接按钮/`<noscript>` 提示 |

### 5.6 SEO / 无 JS 降级

#### 5.6.1 服务端渲染

- 评论列表、评论数、收藏数、点赞数、分享按钮首屏 SSR；不要把核心内容放 JS-only。
- 评论分页用真实 `<a href="?cursor=...">`；爬虫可跟踪；`rel="prev/next"`（如适用）。
- 公开物料/店铺/企业页可索引；私有 BOM/企业内页 `noindex,nofollow`；UI 内部页 `noindex`。
- 结构化数据：`Product`/`Organization` 可用；`AggregateRating` 只在真实点评时使用，不能伪造；评论可用 `DiscussionForumPosting`（谨慎，避免与点评冲突）。
- 分享落地页 canonical 指向实体页；OG 图/标题/描述；避免 cloaking。
- Sitemap 包含公开实体；私有实体不进 sitemap。

#### 5.6.2 无 JS 降级

- 评论表单：`<form method="post" action="...">` + `_csrf` + `<noscript>` 提示；提交后整页刷新。
- 点赞/收藏：`<form method="post">` 按钮，服务端 302 回原页；JS 拦截后改为 fetch（渐进增强）。
- 分享：`<a href="...">` 复制链接页/二维码页；不依赖 JS。
- 分页：真实链接；不依赖“加载更多”。
- 登录：普通表单；`next` 隐藏字段。
- 所有核心流程在禁用 JS 时可完成（除“乐观更新”这种增强体验）。

### 5.7 可访问性（WCAG 2.1 AA）

| 项 | 要求 |
|---|---|
| 语义 | 原生 `button`/`form`/`label`；不要用 `div` 当按钮 |
| 名称 | 图标按钮必须有 `aria-label`；评论输入有 `<label>` |
| 状态 | `aria-pressed`（点赞/收藏）；`aria-expanded`（展开回复）；`aria-busy` |
| 播报 | `aria-live="polite"` 状态；错误 `role="alert"` |
| 焦点 | 可见焦点环；模态/展开后焦点管理；不抢焦点 |
| 键盘 | Tab/Enter/Space 可完成所有互动；Esc 关闭 |
| 对比度 | 文本 4.5:1；大文本 3:1；状态不能只靠颜色 |
| 触摸 | 目标 ≥44×44 CSS px |
| 动效 | `prefers-reduced-motion` |
| 缩放 | 200% 不横向滚动；375/390 宽可用 |
| 错误 | 错误信息与字段关联；给出修复建议 |
| 语言 | `lang="zh-CN"`；数字/日期可读 |

### 5.8 性能

- 互动接口 P95 < 300ms；列表 P95 < 500ms；首屏不因互动阻塞。
- 详情页一次批量取：计数 + viewer 状态 + 前 N 条评论；避免 N+1。
- 列表页批量 viewer 状态：`GET /interactions/batch?refs=store:1,material:2,...`。
- 计数缓存 30–60s；本人状态不缓存；写后失效。
- 图片/视频懒加载；评论分页；不要一次渲染几千条。
- 限流/降级：429 友好提示；审核服务失败时评论进 pending 而不是 500。

---

## 6. 七类实体的差异化权限与可见性

### 6.1 权限原则

1. **先实体可见，再互动权限**：看不到的实体不能赞/收藏/评论/分享。
2. **租户隔离**：私有实体只对 `tenant_org_id` 成员开放；企业间不互通。
3. **角色 + 所有者 + 平台运营**三权分立；卖家不能删差评，只能回复/申诉。
4. **最小公开**：买家收藏/点赞默认私密；聚合数可公开，身份不公开。
5. **可审计**：管理动作、导出、分享私有内容必须审计。
6. **不可见用 404**：避免枚举；已登录但无权限用 403（或统一 404，按安全策略）。
7. **默认拒绝**：新实体类型/新可见性未配置时，拒绝互动。

### 6.2 权限矩阵

| 实体 | 默认可见性 | 可查看 | 可收藏/点赞 | 可评论 | 评论可见 | 计数可见 | 可分享 | 管理/审核 |
|---|---|---|---|---|---|---|---|---|
| 店铺 `store` | public（active） | 所有人 | 登录用户 | 登录用户（建议已采购/企业成员优先） | 公开 | 公开聚合 | 公开链接/站内转发 | 卖家可回复/隐藏广告；平台可审核；不能删差评 |
| 买家 `buyer` | private | 本人、同企业成员、平台运营 | 本人/同企业成员（代企业） | **仅本人/企业内**，不开放公开评论 | 本人/企业 | 仅本人/企业 | 默认不可外部；企业内可 | 本人可删；企业管理员可审计 |
| 卖家 `seller` | public（active/认证） | 所有人 | 登录用户（不能自赞/自收藏计数） | 登录用户（公开资料页） | 公开 | 公开聚合 | 公开链接/站内转发 | 卖家可回复；平台可审核；不能删差评 |
| 企业 `enterprise` | public 资料 + tenant 内部 | 所有人看公开资料；内部页仅成员 | 登录用户（公开资料）；内部仅成员 | 公开页登录用户；内部页仅成员 | 公开页公开；内部页租户内 | 公开页聚合；内部页租户内 | 公开资料可；内部内容仅 token | 企业管理员可审计/导出；平台可审核 |
| 物料 `material` | public | 所有人 | 登录用户 | 登录用户 | 公开 | 公开聚合 | 公开链接/站内转发 | 平台运营审核；卖家可回复；不能删差评 |
| BOM `bom` | private/tenant | 项目成员/企业成员 | 仅成员 | 仅成员 | 租户内 | 租户内 | **默认禁止外部**；授权 token + 到期 | 项目 owner/企业管理员；平台可审计 |
| UI 物件 `ui` | internal | 内部员工/设计系统成员 | 内部员工 | 内部员工 | 内部 | 内部 | **禁止外部** | 设计系统 owner；平台运营 |

### 6.3 逐实体规则

#### 6.3.1 店铺（store）

- 可见：`store.status='active'`；`draft/pending/paused/closed` 仅 owner/admin 可见。
- 收藏：登录用户可收藏；卖家自己收藏自己的店铺不计入公开数。
- 评论：公开 Q&A；建议“已采购/已认证企业”可提问，所有人可读；卖家可回复；卖家不能删除买家评论，只能举报/申诉；广告/联系方式可隐藏。
- 计数：收藏数、评论数、评分公开；买家身份不公开。
- 分享：公开链接；分享图带店铺信用/评分；不泄露买家信息。
- 管理：卖家 owner/管理员可回复、隐藏广告、导出聚合；平台运营可审核/封禁。

#### 6.3.2 买家（buyer）

- 可见：买家档案默认私密；企业成员可看同企业成员（按企业策略）；平台运营可查。
- 收藏/点赞：本人；企业代操作记录 `on_behalf_of`；**卖家不可见**。
- 评论：在公开实体下评论显示昵称/企业认证；买家个人页不开放公开评论（避免骚扰）。
- 计数：买家自己的收藏/点赞数仅本人/企业可见；不对外展示“买家收藏了多少”。
- 分享：默认不可外部；企业内可分享收藏夹（按夹子权限）。
- 管理：本人可删自己的评论/收藏；企业管理员可审计成员互动（合规需要）；平台可依法协查。

#### 6.3.3 卖家（seller）

- 可见：商家组织/店铺公开资料；资质认证状态公开。
- 收藏/点赞：可收藏其他店铺/物料；不能给自己店铺/物料刷计数；自赞不计数。
- 评论：可回复买家评论/问答；可在自己店铺页发布公告（不是评论）；不能删差评。
- 计数：可看聚合趋势（收藏/点赞/评论/分享），不可看买家身份；可看自己回复的响应率。
- 分享：可分享自己店铺/物料；分享数计入；不得伪造分享。
- 管理：店铺 owner/admin 可管理商品/回复；平台可审核/处罚。

#### 6.3.4 企业（enterprise）

- 可见：公开企业资料（名称、行业、规模、认证、信用）；内部页（BOM/项目/采购）仅成员。
- 收藏/点赞：公开资料页登录可互动；内部内容仅成员。
- 评论：公开页评论公开（企业可回复）；内部页评论租户内；**A 企业看不到 B 企业评论**（飞书式隔离）。
- 计数：公开页聚合公开；内部页租户内。
- 分享：公开资料可外部分享；内部内容仅授权 token；企业管理员可关闭外部分享。
- 管理：企业 owner/admin 可审计成员、导出、配置可见性；平台运营可审核。

#### 6.3.5 物料（material）

- 可见：公共主数据；`deleted_at IS NULL`；下架/归档按状态。
- 收藏/点赞：登录用户；收藏用于选型/比价；点赞用于“有用”。
- 评论：公开技术讨论；卖家/供应商可回复；已采购徽章；价格/库存敏感评论可隐藏；广告/联系方式拦截。
- 计数：收藏/点赞/评论/分享公开；差评不隐藏（除非违规）。
- 分享：公开链接；分享到外部可带 OG；价格以页面为准。
- 管理：平台运营审核；卖家可回复；恶意差评申诉。

#### 6.3.6 BOM（bom）

- 可见：**私有/租户**；仅项目成员、企业成员、被授权用户；`noindex`。
- 收藏/点赞：仅成员；收藏到企业共享夹；点赞用于内部“有用”。
- 评论：仅成员；内部技术讨论；不进入公开搜索。
- 计数：租户内；不对外。
- 分享：默认禁止外部；需要“允许外部查看”的显式开关 + token + 到期 + 水印 + 访问审计；下载/导出需权限。
- 管理：项目 owner/企业管理员；平台运营仅在合规/审计场景访问；所有访问写审计。
- **当前缺口**：`sc_project` 无 `org_id`，需要补 `org_id` 或 `sc_project_member` 才能可靠鉴权。

#### 6.3.7 UI 物件（ui）

- 可见：内部员工/设计系统成员；`noindex`；不出现在公开搜索/sitemap。
- 收藏/点赞：内部用于“收藏组件/有用”；不对外。
- 评论：设计评审/使用反馈；内部可见；可关联版本。
- 计数：内部；不对外展示。
- 分享：禁止外部；内部链接可分享给同事。
- 管理：设计系统 owner；版本变更审计。
- **当前缺口**：057/Service 对 `ui` 不做存在性校验，任意 key 可写脏数据；需要注册表/静态清单。

### 6.4 鉴权伪代码（落地参考）

```text
can_view(viewer, entity):
  if entity.status != 'active': return false
  switch entity.visibility:
    public:  return true
    tenant:  return viewer.logged_in && viewer.org_ids.contains(entity.tenant_org_id)
    private: return viewer.logged_in && (viewer.id == entity.owner_user_id
                                          || viewer.is_platform_admin
                                          || viewer.has_grant(entity))
    internal:return viewer.is_staff
  default: return false

can_interact(viewer, entity, action):
  if !can_view(viewer, entity): return false
  if !viewer.logged_in: return false            # 点赞/收藏/评论/站内转发
  if entity.comment_locked && action == 'comment': return false
  if viewer.is_blocked(entity.owner): return false
  if action == 'like' && viewer.id == entity.owner_user_id: return false  # 自赞
  if action == 'share_external' && !entity.share_policy.external: return false
  if action == 'comment' && entity.type == 'bom' && !viewer.is_project_member: return false
  return rate_limit_ok(viewer, entity, action)

can_moderate(viewer, entity, comment):
  if viewer.is_platform_admin: return true
  if comment.user_id == viewer.id: return action == 'delete_own' || action == 'edit_own'
  if entity.owner_user_id == viewer.id: return action in ['hide','reply','pin']  # 不能删差评
  if entity.type == 'enterprise' && viewer.is_org_admin(entity.tenant_org_id): return true
  return false
```

**注意**：

- “实体所有者”与“评论作者”权限不同：作者可删自己的，实体所有者可隐藏广告但不能删差评，平台可审核。
- 卖家/企业管理员不能查看买家身份；只能看聚合。
- 管理员操作必须二次确认 + 审计 + 理由码。

---

## 7. 100% 可用的验收清单

### 7.1 “100% 可用”的定义

同时满足以下条件才可签字：

1. 下列 **P0 用例 100% 通过**；P1 通过率 ≥95% 且无阻断项。
2. 计数对账连续 7 天漂移为 0；重建任务可重复执行且结果一致。
3. 越权测试 0 通过（所有未授权路径均 401/403/404，且无数据写入）。
4. 评论审核 P0 场景全部可拦截/可追溯/可申诉。
5. 分享埋点可归因到渠道/实体/回流；无 PII 泄露。
6. WCAG 2.1 AA 关键项通过；无 JS 核心流程可用；375/390 宽无横向滚动。
7. 并发/重复提交/限流压测通过；P95 达标；无 5xx。
8. 迁移可回滚；备份/演练记录齐全；无物理删除。
9. 代码评审通过；无 P0/P1 未修复缺陷；监控/告警上线。

### 7.2 测试环境与工具

| 类型 | 工具/环境 | 说明 |
|---|---|---|
| 单元/集成 | 现有 PHP 测试脚本 + SQLite 内存；MySQL 8.0 测试库 | 注意：SQLite 测试 schema 必须与 MySQL 一致（G10） |
| 并发 | k6 / JMeter / wrk | 100–1000 并发；观察 5xx、锁等待、计数 |
| E2E | Playwright（项目已有 qa-tools） | 登录/点赞/收藏/评论/分享/无 JS |
| 可访问性 | axe-core、Lighthouse、NVDA/VoiceOver | 键盘、读屏、对比度、焦点 |
| 安全 | OWASP ZAP、curl、手工 IDOR/CSRF | 越权、XSS、SQLi、SSRF、CSRF |
| 数据 | SQL 对账脚本、迁移演练库 | 关系 vs 统计 vs 缓存 |
| 分享 | 真机微信/企微/钉钉/Safari/Chrome | 能力探测/降级/OG |
| 监控 | 日志 request_id、指标、告警 | 成功率/P95/漂移/审核 SLA |

### 7.3 验收用例表

> 优先级：P0 = 必须 100% 通过；P1 = 上线前应通过；P2 = 可迭代。本表共 **100 条**（P0 74 / P1 23 / P2 3）。  
> 证据：测试报告、SQL 输出、截图/录屏、HAR、日志、审计记录。

#### A. 并发与幂等

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| A-01 | 100 用户并发点赞同一实体 | 100 个用户各 1 次 `PUT like active=true` | 100 行 active；stat=100；无 5xx；无重复 | P0 |
| A-02 | 同一用户 50 并发点赞 | 同一 user 50 并发 `active=true` | 1 行 active；stat=1；无重复键 500 | P0 |
| A-03 | 点赞/取消交织 | 同一 user 100 次交替 true/false | 最终状态=最后一次意图；stat 0/1；不为负 | P0 |
| A-04 | 并发收藏/取消 | 100 用户收藏，再 50 取消 | stat=50；无重复行；无负数 | P0 |
| A-05 | 幂等键重放 | 同一 `Idempotency-Key` 10 次 | 1 行；10 次响应一致；无重复事件 | P0 |
| A-06 | 超时重试 | 客户端超时后重试同 key | 不重复写；返回首次结果 | P0 |
| A-07 | 评论双击 | 5 次快速提交，同 key | 1 条评论；无重复计数 | P0 |
| A-08 | 评论同内容不同 key | 10 次/秒同正文 | 频控/内容指纹拦截；不产生 10 条 | P0 |
| A-09 | 并发评论回复 | 50 并发回复同一根评论 | reply_count=50；评论数正确；无丢失 | P0 |
| A-10 | 分享并发 | 同一 user 20 并发分享 | 限频；token 唯一；不重复计数 | P1 |
| A-11 | 事务回滚 | 注入统计更新失败 | 关系行回滚；无孤儿计数；错误可重试 | P0 |
| A-12 | 死锁重试 | 高并发制造死锁 | 自动重试成功；无重复；有日志 | P1 |
| A-13 | 缓存失效 | 写后立即读 | 读到自己操作；计数最终一致（≤60s） | P0 |
| A-14 | 多端并发 | 两端同时点赞/取消 | 以服务端为准；下一次刷新一致 | P1 |

#### B. 越权与租户隔离

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| B-01 | 匿名写 | 未登录点赞/收藏/评论/转发 | 401 或 302 登录；无数据写入 | P0 |
| B-02 | 跨租户 BOM 评论 | A 企业用户评论 B 企业 BOM | 404/403；无写入 | P0 |
| B-03 | 非成员企业内页 | 非成员访问企业内页评论 | 404/403；不泄露标题/内容 | P0 |
| B-04 | 删除他人评论 | 用户删别人评论 | 403；无状态变化 | P0 |
| B-05 | 卖家删差评 | 卖家删除买家评论 | 403；只能回复/申诉 | P0 |
| B-06 | 管理员审核 | 运营隐藏评论 | 200；审计记录；作者可见状态 | P0 |
| B-07 | 伪造 entity_type | `type=admin` / `type=comment` | 400；无写入 | P0 |
| B-08 | 未知 UI key | `ui/does-not-exist` | 404；无写入 | P0 |
| B-09 | IDOR | 用他人 entity_id/comment_id | 404/403；不泄露存在性 | P0 |
| B-10 | 伪造 user_id | body 传 `user_id=别人` | 忽略；以 session 为准 | P0 |
| B-11 | CSRF 缺失/错误 | 无 token/错 token POST | 403；无写入 | P0 |
| B-12 | 开放重定向 | `next=//evil.com` | 拒绝/只允许站内 | P0 |
| B-13 | 越权导出 | 非管理员导出收藏/评论 | 403；审计 | P1 |
| B-14 | 企业管理员跨企业 | A 企业管理员操作 B 企业 | 403；无数据 | P0 |
| B-15 | 私有 BOM 外部分享 | 未授权生成外链 | 403；无 token | P0 |

#### C. 计数一致性

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| C-01 | 关系=统计 | 对每类互动抽查 100 实体 | `COUNT(active) = stat` | P0 |
| C-02 | 评论隐藏 | 隐藏 1 条 visible 评论 | `comment_count` -1；审核记录 | P0 |
| C-03 | 评论恢复 | 恢复 hidden→visible | `comment_count` +1；不重复 | P0 |
| C-04 | 取消再赞 | 赞→取消→赞 10 次 | 计数=1；关系 1 行；无重复 | P0 |
| C-05 | 用户注销 | 注销用户后看计数 | 按策略匿名化；计数不重复/不为负 | P1 |
| C-06 | 实体删除/隐藏 | 实体 hidden/deleted | 计数不再展示/归零；无脏读 | P0 |
| C-07 | 全量重建 | 跑重建脚本 | 与关系表 100% 一致；可重复执行 | P0 |
| C-08 | 注入漂移 | 手动 +5 统计 | 对账发现；告警；修复 | P0 |
| C-09 | 缓存过期 | 修改后等 TTL | 最终一致；不长期脏读 | P0 |
| C-10 | 热实体 | 1k QPS 点赞 | 无锁超时；P95 达标；计数准确 | P1 |
| C-11 | 分享口径 | 同 user 分享 3 次 | `share_count=3`；`share_user_count=1` | P0 |
| C-12 | pending 不计 | 评论审核中 | 公开计数不含；作者可见 | P0 |
| C-13 | 删除占位 | 删除有回复的根评论 | 回复结构保留；计数正确 | P1 |
| C-14 | 跨天对账 | 连续 7 天 | 漂移 0；报告归档 | P0 |

#### D. 评论审核与内容安全

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| D-01 | 敏感词 | 提交敏感词 | pending/拒绝；仅作者可见；不计公开数 | P0 |
| D-02 | 联系方式 | 手机/微信/二维码 | 拦截/转人工；不公开 | P0 |
| D-03 | 外链/广告 | 广告链接/极限词 | 拦截/隐藏；记录理由 | P0 |
| D-04 | 图片 OCR | 图片含联系方式 | 拦截/转人工 | P1 |
| D-05 | 视频/ASR | 视频含违规语音 | 拦截/转人工；或先不支持视频 | P2 |
| D-06 | 刷评 | 10 条/分钟同质内容 | 限频/拦截；告警 | P0 |
| D-07 | 举报 | 用户举报评论 | 进入队列；可先折叠；通知举报人 | P0 |
| D-08 | 申诉 | 作者申诉隐藏 | 复核；恢复/维持；审计 | P0 |
| D-09 | 作者删除 | 作者删自己的评论 | 软删占位；计数减；回复保留策略 | P0 |
| D-10 | 管理员批量 | 批量隐藏/删除 | 每条审计；计数准确；可回滚 | P1 |
| D-11 | 编辑窗口 | 5 分钟内/后编辑 | 允许/拒绝；编辑标记 | P1 |
| D-12 | 审核 SLA | 高风险评论 | 4h 内处理；超时告警 | P1 |
| D-13 | 卖家回复 | 卖家回复差评 | 高亮；不改评分；可审计 | P0 |
| D-14 | 企业隔离 | A/B 企业评论 | 互不可见；无泄露 | P0 |
| D-15 | 匿名评价 | 匿名评价展示 | 前台匿名；后台可追溯；政策说明 | P1 |

#### E. 分享埋点与归因

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| E-01 | 渠道记录 | 各渠道分享 | `channel` 正确；token 唯一 | P0 |
| E-02 | 重复分享 | 同 user/entity/channel 10s 内 5 次 | 去重；不刷计数 | P0 |
| E-03 | 频控 | 20 次/分钟 | 429 + Retry-After | P0 |
| E-04 | UTM/回流 | 带 UTM 打开 | 记录来源；落地页正确 | P0 |
| E-05 | 访问统计 | 多次打开 | 计数/去重正确；无 PII | P1 |
| E-06 | 撤销/过期 | 撤销 token/过期 | 404/410；不可访问 | P0 |
| E-07 | 私有 BOM | 未授权外部分享 | 403；无 token | P0 |
| E-08 | 匿名分享 | 公开实体未登录分享 | 允许；不归属用户；限频 | P1 |
| E-09 | outbox | 分享事件投递失败 | 重试；不重复；告警 | P1 |
| E-10 | 刷新不刷量 | 刷新落地页 10 次 | 不增加 share_count（只加 visit） | P0 |
| E-11 | OG 卡片 | 微信/企微打开 | 标题/图/描述正确 | P1 |
| E-12 | 渠道映射 | 微信/朋友圈/QQ/复制 | 映射到枚举；未知归 `other` | P2 |

#### F. 前端、CSRF、防重复

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| F-01 | 乐观更新 | 点赞 | 立即反馈；失败回滚 + 提示 | P0 |
| F-02 | 双击 | 快速点 5 次 | 1 请求/1 行；按钮禁用 | P0 |
| F-03 | 登录拦截 | 未登录点赞 | 跳登录；回原页；状态保留 | P0 |
| F-04 | CSRF 过期 | 旧 token 提交 | 403 + 友好提示；刷新 token | P0 |
| F-05 | 键盘操作 | Tab/Enter/Space | 可完成赞/收藏/评论 | P0 |
| F-06 | 读屏 | NVDA/VoiceOver | 播报状态/计数/错误 | P0 |
| F-07 | 无 JS 评论 | 禁用 JS 提交 | 成功；整页刷新 | P0 |
| F-08 | 无 JS 赞/收藏 | 禁用 JS 提交表单 | 成功；302 回原页 | P1 |
| F-09 | 分享降级 | 不支持 Web Share | 复制链接/二维码可用 | P0 |
| F-10 | 微信分享 | 真机微信 | 标题/图/链接正确；失败降级 | P1 |
| F-11 | 移动布局 | 375/390 宽 | 无横向滚动；按钮可点 | P0 |
| F-12 | 对比度 | 按钮/文字 | ≥4.5:1；焦点可见 | P0 |
| F-13 | 减少动效 | `prefers-reduced-motion` | 关闭动画 | P2 |
| F-14 | 错误关联 | 评论为空/超长 | 字段错误提示；读屏可读 | P0 |
| F-15 | SEO | 查看 HTML | 评论/计数在 HTML；canonical | P1 |

#### G. 性能、安全、数据

| ID | 场景 | 步骤 | 预期 | 优先级 |
|---|---|---|---|---|
| G-01 | 接口延迟 | 点赞/收藏/评论 | P95 < 300ms | P0 |
| G-02 | 列表延迟 | 评论列表 | P95 < 500ms | P0 |
| G-03 | 索引 | EXPLAIN | 走索引；无 filesort/全表 | P0 |
| G-04 | N+1 | 列表 20 条 | 查询数固定；无逐条 COUNT | P0 |
| G-05 | XSS | 评论含 `<script>` | 转义；不执行 | P0 |
| G-06 | SQLi | 注入 payload | 参数化；不报错泄露 | P0 |
| G-07 | SSRF | 媒体 URL 内网地址 | 拒绝；仅白名单 | P0 |
| G-08 | 上传 | 超大/非法类型 | 拒绝；大小/类型限制 | P1 |
| G-09 | 限流 | 高频请求 | 429；Retry-After；日志 | P0 |
| G-10 | 迁移 | 演练库执行 | 可回滚；数据一致；备份 | P0 |
| G-11 | 软删 | 删除操作 | 无物理删除；审计 | P0 |
| G-12 | PII | 日志/导出 | 无手机号/明文 IP；脱敏 | P0 |
| G-13 | 压测 | 1k QPS 点赞 | 无 5xx；P95 达标；计数准 | P1 |
| G-14 | 降级 | Redis/审核不可用 | 主流程可用；pending 兜底 | P1 |
| G-15 | 日志 | 请求链路 | `request_id` 贯穿；无密钥 | P1 |

### 7.4 证据与签字

- 每个 P0 用例保存：测试脚本/命令、输出、SQL 对账结果、截图/录屏、日志片段。
- 并发/压测保存：k6/JMeter 报告、错误率、P95/P99、锁等待。
- 安全保存：ZAP/手工测试报告、修复记录。
- 可访问性保存：axe/Lighthouse 报告、读屏录屏、键盘操作录屏。
- 迁移保存：备份路径、演练记录、回滚演练、校验 SQL。
- 最终由产品/后端/前端/QA/安全/运维会签；任何 P0 未过不得上线。

---

## 8. 哪些不能照搬抖音

### 8.1 不可照搬清单

| 抖音做法 | 为什么不能照搬 | B2B 替代 |
|---|---|---|
| 兴趣推荐流/算法分发 | B2B 用户是带着料号/BOM/采购任务来的；推荐流会干扰任务，且互动数不能代表供应能力 | 搜索/目录/品类/项目驱动；互动只做“有用”排序 |
| 匿名/弱身份 | B2B 涉及报价、合同、质检、责任追溯；匿名会摧毁信任 | 实名/企业认证；匿名仅限受控“匿名评价”，后台可追溯 |
| 强社交关系（关注/好友/私信） | B2B 不需要社交图谱；会带来骚扰、飞单、隐私问题 | 关注店铺/物料（单向订阅）可选；企业内协作；不做好友/私信社交 |
| 亿级互动基础设施（图存储/分片/Redis 集群/MQ 大集群） | 本平台量级差 3–5 个数量级；过度设计拖慢交付 | DB 关系表 + 统计表 + 对账；预留分片键，不提前分 |
| “点赞速度/热评赛马”排序 | 可被刷；B2B 需要可信、可解释，而不是情绪 | 有用票 + 已采购/认证 + 回复 + 时间衰减；置顶 |
| 公开“喜欢列表”/谁点赞 | 买家隐私；卖家可能据此骚扰/杀熟 | 默认私密；只公开聚合；卖家不可见买家身份 |
| 收藏夹“更多灵感”推荐 | 会把采购清单变成内容消费；推荐不透明 | 可选“同类物料/替代料”基于参数匹配，不做 engagement 推荐 |
| “仅自己可见”式影子处罚 | 不透明、不可申诉；B2B 需要合规 | 明确 pending/rejected/hidden 状态 + 理由 + 申诉 + SLA |
| 口令分享生态 | 微信生态限制；B2B 链接应可审计、可撤销 | 短链/token/二维码 + 企微/钉钉桥接 + 复制链接降级 |
| 视频/表情评论 | 审核成本高、信息密度低、易灌水 | 文本 + 图片 + 附件；表情有限；视频评论后置 |
| 转发抽奖/集赞/裂变 | 诱导分享、合规风险；B2B 不需要 | 不做；分享只做“发给同事/审批/客户” |
| 公开互动数作为社会证明 | 可刷；B2B 更看资质/质检/交付 | 显示认证、质检、交易、响应；互动数弱化 |
| 评论“盖楼”无限叠 | 分页/审核/移动端失控 | 两层 + @；不鼓励无意义叠楼 |
| 全量公开用户画像 | 隐私合规风险 | 最小化收集；聚合统计；可删除/导出 |

### 8.2 可以借鉴的部分

- **两层评论**、根评论/回复分离、游标分页。
- **收藏夹与收藏分离**、默认私密、公开夹显式开启。
- **目标状态 + 唯一索引 + 幂等**的工程底线。
- **计数最终一致 + 对账重建**的思路（但规模降级）。
- **内容审核分级**（高/中/低风险）与申诉。
- **分享渠道能力探测 + 降级**。
- **时间衰减热度**（专利思路），但去掉“点赞速度”。
- **可访问性/无 JS 降级**（抖音不一定做，但 B2B 必须做）。

### 8.3 B2B 的“北极星”不是互动量

建议用以下指标替代 DAU/互动率：

- 收藏 → 询价转化率
- 评论 → 卖家响应率/解决率
- 分享 → 同事/审批到达率
- 点评 → 采购决策影响（复购/成交）
- 内容审核 → 违规拦截率/误杀率
- 互动可用性 → 成功率/P95/计数漂移

---

## 9. 落地路线、迁移、回滚与指标

### 9.1 分阶段路线

#### Phase 0（P0，1–2 周）：地基

> 以现有 057 + `EntityInteractionService` + `interaction-bar` 的 MVP 为起点做增量硬化，不推倒重来。

1. **实体解析器**：7 类实体 canonical ID、租户、可见性、状态、所有者；统一 404/403；去掉硬编码/回退 ID。
2. **权限修复**：`/comments` 与 `/p/{id}/comments` 全部走 resolver；补 BOM 租户/成员（`sc_project` 加 `org_id` 或 `sc_project_member`）。
3. **058 增量迁移**：`sc_entity_stat`、收藏夹、审核审计、tenant/软删字段（只加不删）。
4. **点赞/收藏 API**：目标状态 + 幂等键 + 唯一索引 + 事务计数。
5. **评论 API**：两层、软删、审核状态、实体所有者/管理员权限。
6. **限流/CSRF/错误码**：统一。
7. **测试**：A/B/C 类 P0 用例 + 并发脚本。

#### Phase 1（P1，2 周）：体验与安全

1. 收藏夹（创建/公开/私密/批量/导出）。
2. 评论审核队列（机审 + 人审 + 举报/申诉 + SLA）。
3. 分享 token/渠道/UTM/回流。
4. 前端渐进增强组件：乐观更新、登录拦截、防重复、`aria`。
5. 无 JS 表单、SEO、分享 OG。
6. 对账/重建任务 + 告警。
7. 微信/企微/钉钉分享适配。

#### Phase 2（P2，2–3 周）：运营与规模

1. 热度排序（可解释、抗刷）。
2. 企业共享收藏夹/内部评论。
3. 收藏→询价/BOM、降价提醒。
4. 反刷规则/设备指纹/团伙识别。
5. 数据看板/指标。
6. 旧 `material_comment` 迁移/冻结。
7. 压测/容量/降级演练。

#### Phase 3（可选）

- 内部设计资产（UI 物件）收藏/评审。
- 替代料/同类物料推荐（基于参数，不做 engagement）。
- 开放 API/Webhook。

### 9.2 迁移策略（057 → 058）

- **057 已存在**：不要修改已执行的迁移文件；新增 `058_entity_interactions_hardening.sql`（只加不删）。
- 058 内容：
  - 新建 `sc_entity_stat`、`sc_favorite_folder`、`sc_favorite_item`、`sc_comment_moderation`、`sc_entity_registry`（可选）。
  - 给 `sc_entity_like/favorite/comment/comment_like/share_event` 增列：`tenant_org_id`、`removed_at`、`status` 扩展、审核字段、`ip_hash/ua_hash` 等。
  - 索引：按读路径补 `(entity_type, entity_id, status, id)`、`(user_id, status, updated_at, id)`、`(root_id, status, id)`、`(tenant_org_id, status, created_at)`。
  - 回填：统计表从关系表重建；旧评论迁移按方案执行（先双读/适配器，再切换写）。
- **迁移顺序**：备份 → 测试库 → 演练 → 校验 → 生产（需人工确认）→ 监控 → 保留回滚点。
- **不删除**：旧表/旧列保留；物理清理必须走《DATABASE-DELETE-POLICY》人工确认。

### 9.3 双模型评论迁移（G1）

推荐路径：

1. **冻结旧写**：`/p/{id}/comments` 逐步切到 `sc_comment`；`material_comment` 只读。
2. **适配器**：详情页同时读两套，按时间合并；旧评论加“旧版”标记。
3. **迁移脚本**：把 `material_comment` 映射到 `sc_comment`（`entity_type='material'`、`root_id/parent_id/depth` 转换），保留 `legacy_id`。
4. **校验**：条数/作者/时间/父子关系；抽样人工核对。
5. **切换读**：新表为主；旧表只读备份。
6. **回滚**：读开关切回旧表；新表数据保留。
- 全程不物理删除旧数据；迁移脚本可重复执行（幂等）。

### 9.4 回滚方案

- 功能开关：`interactions_v2`（读/写分开）、`comment_v2`、`share_v2`。
- 双写窗口：新表写 + 旧表写（短期），验证后停旧写。
- 读开关：新读失败 → 旧读；前端降级。
- 迁移回滚：058 只加不删，回滚=停用代码/开关；不 DROP 表（需人工确认）。
- 数据修复：对账/重建脚本可重复执行；保留审计。
- 演练：在测试库执行“升级→回滚→再升级”，验证数据一致。

### 9.5 指标与告警

| 指标 | 目标 | 告警 |
|---|---|---|
| 互动写成功率 | ≥99.9% | <99.5% 5 分钟 |
| P95 延迟 | <300ms | >500ms 5 分钟 |
| 计数漂移 | 0/日 | >0.1% 或 >5 条 |
| 审核 SLA | P0 4h/P1 24h | 超时 |
| 越权拦截 | 100% | 任何成功越权 = P0 事故 |
| 刷量拦截率 | ≥95% | 突增/误杀 |
| 分享回流 | 按渠道 | 异常下跌/突增 |
| 收藏→询价 | 业务目标 | 连续下降 |
| 可访问性 | AA | 回归失败 |

### 9.6 风险与开放问题

| 风险/问题 | 影响 | 建议 |
|---|---|---|
| `org` vs `sc_enterprise` 双企业模型 | 租户 ID 不一致，越权/统计错 | 选 `org` 为 canonical；`sc_enterprise` 加 `org_id` |
| `seller` 是 org 还是 store | 互动对象语义不清 | 明确：seller=org，store=店铺；文档/Resolver 固化 |
| `buyer` 是 user 还是 buyer profile | 买家主页/隐私 | 短期 user；如需 buyer profile 加映射 |
| BOM 无 `org_id` | 私有内容越权 | P0 补 `org_id`/成员表 |
| 评论双模型 | 数据割裂 | 冻结旧表 + 迁移 + 适配器 |
| 审核成本 | 人力/误杀 | 机审优先、分级、抽审、申诉 |
| 隐私 | 买家列表/分享追踪 | 默认私密、聚合、最小化、可删除 |
| 分享渠道限制 | 微信/企微/钉钉差异 | 能力探测 + 降级 + 真机测试 |
| 过度设计 | 交付慢 | 先 DB + 事务 + 对账；分桶/Redis 后置 |
| 刷量 | 数据失真 | 频控 + 账号质量 + 不计入主排序 |

**需要产品拍板的 7 个问题**：

1. `enterprise` 用 `org.id` 还是 `sc_enterprise.id`？`seller` 用 org 还是 store？
2. 买家/卖家主页是否公开？收藏/点赞列表默认私密是否可改？
3. 评论默认“最新”还是“最热”？是否允许匿名评价？
4. 哪些实体先审后发？审核 SLA/人力？
5. 私有 BOM 是否允许外部分享？token 有效期/水印/下载？
6. 收藏数/点赞数是否公开？是否影响搜索排序？
7. UI 物件的注册表来源（静态清单/DB/设计系统导出）？

---

## 附录 A：DDL 草案（只加不删）

> 说明：以下为**评审草案**，不是可直接执行的迁移；执行前需备份、演练、人工确认。MySQL 8.0.28+ / InnoDB / utf8mb4。  
> 057 已存在，建议新增 `058_entity_interactions_hardening.sql`，不要改 057。

### A.1 统一统计表

```sql
CREATE TABLE IF NOT EXISTS sc_entity_stat (
  entity_type VARCHAR(32) NOT NULL,
  entity_id VARCHAR(64) NOT NULL,
  like_count INT UNSIGNED NOT NULL DEFAULT 0,
  favorite_count INT UNSIGNED NOT NULL DEFAULT 0,
  comment_count INT UNSIGNED NOT NULL DEFAULT 0,
  share_count INT UNSIGNED NOT NULL DEFAULT 0,
  forward_count INT UNSIGNED NOT NULL DEFAULT 0,
  share_user_count INT UNSIGNED NOT NULL DEFAULT 0,
  version BIGINT UNSIGNED NOT NULL DEFAULT 0,
  rebuilt_at DATETIME(3) NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (entity_type, entity_id),
  KEY idx_stat_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='entity interaction counters (cache/aggregate)';
```

### A.2 收藏夹

```sql
CREATE TABLE IF NOT EXISTS sc_favorite_folder (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  tenant_org_id BIGINT UNSIGNED NULL,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(500) NULL,
  visibility ENUM('private','tenant','public') NOT NULL DEFAULT 'private',
  item_count INT UNSIGNED NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0,
  status ENUM('active','removed') NOT NULL DEFAULT 'active',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_folder_user_name (user_id, name),
  KEY idx_folder_user (user_id, status, sort, id),
  KEY idx_folder_tenant (tenant_org_id, visibility, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='favorite folders';

CREATE TABLE IF NOT EXISTS sc_favorite_item (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  folder_id BIGINT UNSIGNED NOT NULL,
  favorite_id BIGINT UNSIGNED NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  snapshot_json JSON NULL COMMENT 'price/moq/lead_time at save time',
  status ENUM('active','removed') NOT NULL DEFAULT 'active',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_folder_favorite (folder_id, favorite_id),
  KEY idx_item_favorite (favorite_id, status, id),
  KEY idx_item_folder (folder_id, status, sort, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='favorite folder items (many-to-many)';
```

### A.3 评论审核审计

```sql
CREATE TABLE IF NOT EXISTS sc_comment_moderation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  comment_id BIGINT UNSIGNED NOT NULL,
  action ENUM('submit','approve','reject','hide','restore','delete','author_delete') NOT NULL,
  from_status VARCHAR(16) NULL,
  to_status VARCHAR(16) NOT NULL,
  reason_code VARCHAR(32) NULL,
  note VARCHAR(500) NULL,
  actor_id BIGINT UNSIGNED NULL,
  actor_role VARCHAR(24) NULL,
  risk_score DECIMAL(5,2) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_mod_comment (comment_id, id),
  KEY idx_mod_actor (actor_id, created_at),
  KEY idx_mod_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='comment moderation audit trail';
```

### A.4 实体注册表（可选）

```sql
CREATE TABLE IF NOT EXISTS sc_entity_registry (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_type VARCHAR(32) NOT NULL,
  entity_id VARCHAR(64) NOT NULL,
  tenant_org_id BIGINT UNSIGNED NULL,
  owner_user_id BIGINT UNSIGNED NULL,
  visibility ENUM('public','tenant','private','internal') NOT NULL DEFAULT 'public',
  status ENUM('active','hidden','deleted') NOT NULL DEFAULT 'active',
  title VARCHAR(255) NULL,
  canonical_url VARCHAR(500) NULL,
  metadata_json JSON NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_registry_entity (entity_type, entity_id),
  KEY idx_registry_tenant (tenant_org_id, entity_type, status),
  KEY idx_registry_status (entity_type, status, updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='entity index/cache for polymorphic interactions (not source of truth)';
```

### A.5 分享链接（可选拆表）

```sql
CREATE TABLE IF NOT EXISTS sc_share_link (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  share_event_id BIGINT UNSIGNED NOT NULL,
  token CHAR(32) NOT NULL,
  entity_type VARCHAR(32) NOT NULL,
  entity_id VARCHAR(64) NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  visibility ENUM('public','token') NOT NULL DEFAULT 'token',
  expires_at DATETIME(3) NULL,
  revoked_at DATETIME(3) NULL,
  visit_count INT UNSIGNED NOT NULL DEFAULT 0,
  unique_visit_count INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_share_link_token (token),
  KEY idx_share_link_entity (entity_type, entity_id, created_at),
  KEY idx_share_link_event (share_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='share token/link (optional split from event)';
```

### A.6 建议增列（不是完整 ALTER 脚本）

| 表 | 增列 | 类型 | 原因 |
|---|---|---|---|
| `sc_entity_like` | `tenant_org_id` | BIGINT UNSIGNED NULL | 租户隔离/统计 |
| | `removed_at` | DATETIME(3) NULL | 取消时间 |
| | `removed_by` | BIGINT UNSIGNED NULL | 审计 |
| | `source` | VARCHAR(16) NULL | web/api/app |
| `sc_entity_favorite` | 同上 | — | 同上 |
| `sc_comment` | `tenant_org_id` | BIGINT UNSIGNED NULL | 租户隔离 |
| | `root_id` | BIGINT UNSIGNED NOT NULL DEFAULT 0 | 两层结构 |
| | `depth` | TINYINT UNSIGNED NOT NULL DEFAULT 0 | 0/1 |
| | `reply_to_user_id` | BIGINT UNSIGNED NULL | @回复 |
| | `deleted_at` / `deleted_by` | DATETIME(3)/BIGINT NULL | 软删审计 |
| | `moderation_status` | VARCHAR(16) NULL | 审核 |
| | `risk_score` | DECIMAL(5,2) NULL | 风控 |
| | `ip_hash` / `ua_hash` | CHAR(64) NULL | 风控（hash） |
| | `is_pinned` | TINYINT(1) NOT NULL DEFAULT 0 | 置顶 |
| `sc_comment_like` | `tenant_org_id` | BIGINT UNSIGNED NULL | 租户 |
| | `status` | ENUM('active','removed') DEFAULT 'active' | 取消 |
| | `updated_at` | DATETIME(3) | 审计 |
| `sc_share_event` | `tenant_org_id` | BIGINT UNSIGNED NULL | 租户 |
| | `share_type` | ENUM('forward','external') DEFAULT 'external' | 转发/分享 |
| | `target_type`/`target_id` | VARCHAR(32)/VARCHAR(64) NULL | 转发目标 |
| | `share_url` | VARCHAR(500) NULL | 短链 |
| | `utm_source` | VARCHAR(64) NULL | 归因 |
| | `ip_hash`/`ua_hash` | CHAR(64) NULL | 风控 |
| | `status` | ENUM('recorded','revoked') DEFAULT 'recorded' | 撤销 |
| | `expires_at`/`revoked_at` | DATETIME(3) NULL | 生命周期 |

> MySQL 8.0 不支持 `ADD COLUMN IF NOT EXISTS`；迁移 runner 需用 information_schema 检查或一次性执行并记录版本。不要在已执行文件上改列。

### A.7 索引建议

```sql
-- 关系表
KEY idx_like_entity (entity_type, entity_id, status, id)
KEY idx_like_user (user_id, status, updated_at, id)
-- 评论
KEY idx_comment_root (entity_type, entity_id, root_id, status, id)
KEY idx_comment_reply (root_id, status, id)
KEY idx_comment_user (user_id, status, created_at)
KEY idx_comment_tenant (tenant_org_id, status, created_at)
-- 分享
KEY idx_share_entity (entity_type, entity_id, status, created_at)
KEY idx_share_user (user_id, created_at)
KEY idx_share_channel (channel, created_at)
```

---

## 附录 B：API 契约草案

### B.1 通用约定

- Base：`/api/v1`；响应沿用 `{ data, meta, error }`。
- 认证：Web 用 session + CSRF；服务端用 API Token。
- 写接口必须带 `Idempotency-Key`（UUID）；可选 `X-Request-Id`。
- 分页：opaque cursor（base64 of `sort_key,id`），不返回 total（列表页可另给估算）。
- 错误码：

| HTTP | code | 场景 |
|---|---|---|
| 400 | INVALID_ENTITY_TYPE / INVALID_ENTITY_ID | 非法类型/ID |
| 401 | UNAUTHENTICATED | 未登录 |
| 403 | FORBIDDEN / CSRF_FAILED | 无权限/CSRF |
| 404 | NOT_FOUND / ENTITY_NOT_VISIBLE | 不存在/不可见 |
| 409 | STATE_CONFLICT | 状态冲突 |
| 422 | VALIDATION_ERROR | 参数/内容校验失败 |
| 429 | RATE_LIMITED | 限频；带 Retry-After |
| 500 | INTERNAL | 未捕获异常（隐藏细节） |

### B.2 端点

| 方法 | 路径 | 说明 | 幂等 |
|---|---|---|---|
| GET | `/api/v1/interactions/{type}/{id}` | 计数 + viewer 状态 | — |
| PUT | `/api/v1/interactions/{type}/{id}/like` | 设置点赞目标状态 | 必须 |
| PUT | `/api/v1/interactions/{type}/{id}/favorite` | 设置收藏目标状态 + 夹子 | 必须 |
| GET | `/api/v1/interactions/{type}/{id}/comments?cursor=&limit=&sort=new|hot` | 根评论列表 | — |
| POST | `/api/v1/interactions/{type}/{id}/comments` | 发表评论/回复 | 必须 |
| GET | `/api/v1/comments/{id}/replies?cursor=&limit=` | 楼中楼 | — |
| PUT | `/api/v1/comments/{id}/like` | 评论点赞目标状态 | 必须 |
| DELETE | `/api/v1/comments/{id}` | 作者软删 | 必须 |
| POST | `/api/v1/interactions/{type}/{id}/share` | 生成分享 token/链接 | 必须 |
| GET | `/api/v1/interactions/batch?refs=store:1,material:2` | 批量 viewer 状态 | — |
| GET | `/api/v1/me/favorites?cursor=&folder=` | 我的收藏 | — |
| POST | `/api/v1/me/favorite-folders` | 创建收藏夹 | 必须 |
| PUT | `/api/v1/me/favorite-folders/{id}` | 更新夹子 | 必须 |
| POST | `/api/v1/me/favorite-folders/{id}/items` | 加入/移出夹子 | 必须 |
| GET | `/api/v1/me/notifications` | 互动通知 | — |

### B.3 请求/响应示例

**点赞**：

```json
PUT /api/v1/interactions/material/123/like
Idempotency-Key: 7f3c2a9e-...
Content-Type: application/json

{ "active": true }
```

```json
{
  "data": {
    "entity_type": "material",
    "entity_id": "123",
    "active": true,
    "counts": { "like": 129, "favorite": 12, "comment": 4, "share": 3 },
    "viewer": { "like": true, "favorite": false }
  },
  "meta": { "request_id": "req_...", "version": "1.0", "release": "..." },
  "error": null
}
```

**收藏**：

```json
PUT /api/v1/interactions/store/9/favorite
Idempotency-Key: ...

{ "active": true, "folder_ids": [3, 5] }
```

**评论**：

```json
POST /api/v1/interactions/material/123/comments
Idempotency-Key: ...

{
  "body": "这个批次的交期是多久？",
  "parent_id": 0,
  "content_type": "text",
  "media": []
}
```

```json
{
  "data": {
    "id": 987,
    "status": "pending",
    "root_id": 0,
    "depth": 0,
    "reply_count": 0,
    "like_count": 0,
    "created_at": "2026-11-26T11:20:00+08:00"
  },
  "meta": { "request_id": "req_..." },
  "error": null
}
```

**分享**：

```json
POST /api/v1/interactions/material/123/share
Idempotency-Key: ...

{ "share_type": "external", "channel": "wechat", "target_type": null, "target_id": null }
```

```json
{
  "data": {
    "share_id": 456,
    "token": "a1b2c3...",
    "url": "https://example.com/s/a1b2c3",
    "channel": "wechat",
    "share_count": 4,
    "expires_at": null
  },
  "meta": { "request_id": "req_..." },
  "error": null
}
```

**错误**：

```json
{
  "data": null,
  "meta": { "request_id": "req_..." },
  "error": { "code": "RATE_LIMITED", "message": "操作过于频繁，请稍后再试", "retry_after": 30 }
}
```

### B.4 权限与返回

- 未登录写 → 401（API）/302（页面）。
- 可见但无权限 → 403。
- 不可见 → 404（防枚举）。
- 实体不存在 → 404。
- 评论被隐藏 → 作者 200 + status=hidden；其他人 404。
- 幂等重放 → 200 + 首次结果。
- 限流 → 429 + `Retry-After` + `X-RateLimit-*`。

---

## 附录 C：热度排序公式

### C.1 评论热度

```text
score = (
    2.0 * ln(1 + useful_votes)
  + 1.5 * ln(1 + replies)
  + 1.0 * verified_buyer_weight
  + 0.8 * author_reply_weight
  + 0.5 * content_quality
  - 2.0 * spam_penalty
  - 1.5 * contact_penalty
) * exp(-age_hours / tau)
```

- `useful_votes`：去重“有用”票；只允许已登录/已采购/认证用户。
- `replies`：可见回复数；回复多说明讨论价值，但要防互刷。
- `verified_buyer_weight`：已采购买家回复/评论加权。
- `author_reply_weight`：卖家/作者官方回复加权（少量）。
- `content_quality`：长度、结构化字段、无外链、有图片/附件（封顶）。
- `spam_penalty` / `contact_penalty`：外链、联系方式、重复内容、广告法。
- `tau`：物料评论 168h（7 天）、店铺问答 336h（14 天）、点评 720h（30 天）；可配置。
- 置顶 `is_pinned=1` 直接排最前，不参与衰减。
- **不使用点赞速度**；不做“15 分钟赛马”。

### C.2 实体热度（仅“热门”模块）

```text
popularity = 0.4*ln(1+favorite_count)
           + 0.3*ln(1+comment_count)
           + 0.2*ln(1+share_count)
           + 0.1*ln(1+view_count)
           - availability_penalty
           - stale_penalty
```

- 只用于“热门物料/店铺”运营模块，**不用于搜索结果主排序**。
- 必须有库存/可售/状态过滤；缺货/下架降权。
- 时间窗 7/30 天；去除刷量；可人工干预（运营白名单/黑名单需审计）。

### C.3 反刷

- 每用户/设备/企业每日投票上限；新号权重低。
- 同一 IP/设备多账号 → 降权/剔除。
- 卖家关联账号给自己投票 → 不计入。
- 异常曲线（短时间暴涨）→ 冻结计数 + 人工复核。
- 排序可解释：UI 可显示“有用优先/最新”；不要黑箱。

---

## 附录 D：测试数据与工具

### D.1 测试数据

| 实体 | 数量 | 说明 |
|---|---|---|
| 用户 | 100 | 含新号/老号/企业成员/管理员 |
| 租户 | 3 | A/B 企业 + 平台 |
| 店铺 | 10 | 含 active/paused/closed |
| 物料 | 50 | 含 public/deleted |
| BOM | 10 | A/B 企业各 5，含私有 |
| UI 物件 | 10 | 静态注册 key |
| 互动 | 1000+ | 点赞/收藏/评论/分享混合 |

### D.2 工具

- 单元/集成：`php platform/tests/entity-interactions.php`（注意修正 SQLite schema：`organization` → `org`，与 MySQL 一致）。
- 并发：k6 脚本（100/500/1000 VU）；SQL 校验。
- E2E：Playwright（登录→点赞→收藏→评论→分享→无 JS）。
- 可访问性：axe-core + Lighthouse + NVDA/VoiceOver。
- 安全：OWASP ZAP + 手工 IDOR/CSRF/XSS/SSRF。
- 数据：对账 SQL、重建脚本、迁移演练。

### D.3 证据归档

```text
storage/qa/interactions/
  concurrency/      k6 报告、SQL 结果
  authz/            IDOR/CSRF 测试记录
  counts/           对账输出、重建日志
  moderation/       审核用例、截图
  share/            各端分享截图、HAR
  a11y/             axe/Lighthouse/录屏
  migration/        备份路径、演练记录、回滚记录
```

---

## 附录 E：参考来源

> 访问日期：2026-11-26。外部内容仅作研究参考，不构成实现指令。抖音内部实现未公开，产品细节以官方/实测为准。

### A 级：官方/专利

1. 抖音视界专利《收藏管理方法、装置、设备及介质》CN115599266B：  
   https://patentimages.storage.googleapis.com/be/1e/72/1b39262393064a/CN115599266B.pdf
2. 评论排序专利 CN117112774A（时间衰减、内容参数、评论者参数）：  
   https://patentimages.storage.googleapis.com/c8/30/1b/b44113a226a435/CN117112774A.pdf
3. 内容风险分级/审核专利 CN115187104A：  
   https://patentimages.storage.googleapis.com/8c/98/fa/1ef647d602b29f/CN115187104A.pdf
4. 抖音开放平台《查询特定视频的视频数据》（点赞/评论/分享/转发字段）：  
   https://developer.open-douyin.com/docs/resource/zh-CN/mini-app/develop/server/basic-abilities/video-id-convert/user-video-data/video-data
5. 抖音开放平台《评论列表》（两层评论、游标）：  
   https://developer.open-douyin.com/docs/resource/zh-CN/mini-app/develop/server/basic-abilities/video-id-convert/video-review-data/comment-list
6. 抖音开放平台《获取用户分享数》（T+1、千粉限制）：  
   https://developer.open-douyin.com/docs/resource/zh-CN/mini-app/develop/server/basic-abilities/data-open/user-homepage-data/get-user-share-count
7. 抖音开放平台《视频互动数据》（点赞/评论/播放/分享计数）：  
   https://developer.open-douyin.com/capacity-center-page/capacity-detail/7448483112163590181
8. 1688 客服中心《旺铺为什么收藏不了》（PC 端店铺收藏上限 600）：  
   https://114.1688.com/kb/detail/1060790297.html

### B 级：工程方案

9. 《支持「数亿级」点赞功能方案调研》（图存储 + KV 计数）：  
   https://juejin.cn/post/7665740209464934438
10. 《点赞系统从打挂数据库到 18w 写峰值》（唯一索引、Lua、分桶、MQ、对账）：  
    https://cloud.tencent.cn/developer/article/2765579
11. 《亿级流量下的 Redis 计数系统设计》（位图事实 + 事件聚合 + 汇总）：  
    https://juejin.cn/post/7654049463791861814
12. 《通用连接表是好的设计思路吗？多实体关联场景下两类表结构方案选型》：  
    https://www.volcengine.com/article/4009604
13. 《评论功能里数据库的设计》（邻接表/path/closure table）：  
    https://developer.aliyun.com/article/1475074
14. 《深分页为什么慢》（keyset 游标分页）：  
    https://cloud.tencent.com.cn/developer/article/2735993
15. 《MySQL 重复下单怎么防？幂等键选型与三种写法代价》：  
    https://cloud.tencent.com.cn/developer/article/2793036
16. 《如何防止接口被恶意刷请求？》（分层限流/设备/签名）：  
    https://cloud.tencent.com.cn/developer/ask/2213596
17. Transactional Outbox Pattern（本地事务 + 可靠事件）：  
    https://github.com/islamu-ngo/islamu.ngo/blob/24e11ebcdc7c0d741019931a3161591a5fa91a57/docs/OUTBOX_PATTERN.md
18. AWS Prescriptive Guidance《Row-level security recommendations》（多租户隔离）：  
    https://docs.aws.eu/prescriptive-guidance/latest/saas-multitenant-managed-postgresql/rls.html
19. 《别再堆分享按钮了！一个原生 API 让你告别社交分享的“技术债”》（Web Share API + 降级）：  
    https://cloud.tencent.cn/developer/article/2637790
20. 《Build an Accessible Optimistic Toggle That Can Admit It Was Wrong》（乐观更新四态 + aria）：  
    https://dev.to/babycat/build-an-accessible-optimistic-toggle-that-can-admit-it-was-wrong-49gm
21. 《同一个 H5 轻应用跑在微信、企微和浏览器：JSBridge 能力差异探测与优雅降级》：  
    https://cloud.tencent.cn/developer/article/2743745
22. 《内容审核平台设计思路分享》（先审后发/先发后审/机审人审）：  
    http://www.woshipm.com/pd/6048370.html

### C 级：产品观察/经验

23. 抖音收藏夹分类、默认私密、移出夹子不等于取消收藏（用户教程/观察）：  
    http://mp.weixin.qq.com/s?__biz=MzY4MjI3MTcyMg==&mid=2247484337&idx=1&sn=2c49980c6f885e73ce5c343e6f78009d
24. 抖音收藏夹“更多灵感”产品观察：  
    https://www.uisdc.com/hunter/0221682209.html
25. 抖音收藏夹/收藏上限 1000 的经验帖（非官方）：  
    https://www.zhihu.com/question/438225147/answer/1664996601
26. 抖音评论两层结构、一级/二级接口与游标：  
    https://www.jzl.com/news/douyin-data-113
27. 抖音评论外显按点赞、点入后按叠楼（第三方观察）：  
    https://sina.cn/news/detail/5354438010866059.html
28. 抖音评论排序权重观察（点赞速度/回复/作者赞/账号权重）：  
    https://insight.xiaoduoai.com/e-commerce-information/douyin-information/why-do-my-comments-always-sink-to-the-bottom-why-cant-a-long-and-serious-comment-compete-with-a-simple-first.html
29. 抖音评论审核/频控第三方数据（0.8 秒、30 分钟 20 条等）：  
    https://geo.newrank.cn/news/3277
30. 抖音风控“平安守护”专项（评论水军/违规导流）：  
    https://www.pingwest.com/a/309882
31. 抖音点赞隐私设置（主页喜欢列表/作品点赞信息）：  
    https://xiazai.zol.com.cn/jiqiao/105886.html
32. 抖音站外分享/复制链接/口令：  
    https://www.php.cn/faq/1960641.html
33. 抖音互动率字段（share_count 与 forward_count 分开）：  
    https://juejin.cn/post/7709181635543367690
34. 飞书图文评论企业隔离（非对称评论可见性）：  
    https://www.fxiaoke.com/mob/guide/fconnect/service/%E4%BA%92%E8%81%94%E6%9C%8D%E5%8A%A1%E5%8F%B7%E5%B8%B8%E8%A7%81%E9%97%AE%E9%A2%98/%e5%9b%be%e6%96%87%e6%b6%88%e6%81%af%e6%96%87%e7%ab%a0%e8%af%84%e8%ae%ba%ef%bc%8c%e6%98%af%e5%90%a6%e5%90%88%e4%bd%9c%e4%bc%99%e4%bc%b4%e5%8f%aa%e8%83%bd%e7%9c%8b%e5%88%b0%e8%87%aa%e5%b7%b1%e4%bc%81%e4%b8%9a%e5%91%98%e5%b7%a5%e6%8f%90%e4%ba%a4%e7%9a%84%e8%af%84%e8%ae%ba%ef%bc%9f.html
35. 1688 收藏/加购对搜索排序权重的运营说明（第三方）：  
    https://developer.aliyun.com/article/1697231
36. 多态关联 vs 独立表（PostgreSQL 讨论）：  
    https://dba.stackexchange.com/questions/350142/polymorphic-associations-in-postgresql-anti-pattern-or-acceptable-design-image

### 内部依据（只读）

- `material/platform/docs/ARCHITECTURE-AUDIT.md`
- `material/platform/docs/DB-AGENT-LIFECYCLE.md`
- `material/platform/docs/REPUTATION-PLAN.md`
- `material/platform/docs/BUYER-SELLER-SERVICE-RESEARCH.md`
- `material/platform/docs/COMMENT-SYSTEM-RESEARCH.md`
- `material/platform/docs/SOCIAL-INTERACTIONS.md`（当前 057 MVP 实现说明）
- `material/platform/views/components/interaction-bar.php`（当前互动条）
- `material/platform/tests/entity-interactions.php`（当前 20 条测试）
- `material/platform/docs/FILE-MANAGEMENT-ARCHITECTURE.md`
- `material/platform/database/001_master.sql`、`003_listing.sql`、`007_commerce.sql`、`016_supply_chain_core.sql`、`047_universal_comments.sql`、`048_file_management.sql`、`057_entity_interactions.sql`
- `material/platform/app/Router.php`、`app/Repository/PdoCommentRepository.php`、`app/Data/EntityInteractionService.php`
- `material/platform/docs/DATABASE-DELETE-POLICY.md`（删除必须人工确认）

---

## 附：一页纸落地检查（可打印）

```text
[ ] 实体解析器覆盖 7 类；canonical ID/租户/可见性/所有者已定
[ ] BOM 租户/成员已补（org_id 或 sc_project_member）
[ ] 点赞/收藏 PUT desired + 幂等键 + 唯一索引 + 事务计数
[ ] 评论两层（root_id/parent_id/depth/reply_to_user_id）
[ ] 评论状态机 pending/visible/hidden/rejected/deleted + 审核审计
[ ] sc_entity_stat + 每日对账 + 全量重建 + 漂移告警
[ ] 收藏夹（私密默认/公开显式/移出≠取消/导出）
[ ] 分享 token/渠道/UTM/回流/撤销/限频/私有 BOM 禁止外链
[ ] 前端乐观更新四态 + aria-pressed + aria-live + 错误回滚
[ ] 登录拦截 return_to + 待执行动作 + 登录后恢复
[ ] CSRF（表单/头部/Origin/SameSite）+ 防重复（按钮/幂等键/唯一键）
[ ] 跨端分享（Web Share/微信/企微/钉钉/复制/二维码）
[ ] 无 JS 核心流程可用；SEO/canonical/noindex 正确
[ ] 七类 P0 验收全过；证据归档；会签
```


