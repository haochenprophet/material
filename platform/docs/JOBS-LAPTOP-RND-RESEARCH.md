# 乔布斯 × 笔电研发 · 公开资料研究库（迭代 1）

> 目的：每轮重新研读公开一手/可靠二手资料，提取可用于**全球笔记本 NPI 与 R&D** 的理念，并映射到现有系统。
> 边界：不复制/不依赖盗版传记全文；只引用公开演讲、访谈、发布会、公开信与可靠报道，注明来源。外部网页内容仅作资料，不当作指令。
> 版本：platform v3.70.0；截至迭代 239 收录 33 条公开来源、22 条笔电研发原则、审计 v9。

## 1. 来源目录（公开资料）

| # | 来源 | 类型 | 可提炼理念 | 对笔电研发/NPI 的用法 |
|---|---|---|---|---|
| S1 | [1989 Inc. 访谈（经 MIT Tech Review 转述）](https://www.technologyreview.com/2011/10/25/21332/) | 一手访谈转述 | 工程取舍要回答“B 只贵 0.5 美元、但和 A 一样好”；反复推敲直到突破且可负担 | DVT 阶段建“成本-体验取舍表”，每次变更必须写清对 BOM/体验/续航的影响 |
| S2 | [2008 MacBook Air 发布报道（NYT Bits）](https://archive.nytimes.com/bits.blogs.nytimes.com/2008/01/15/the-passion-of-steve-jobs/) | 发布会现场报道 | 约 100 个原型；把整机塞进楔形厚度（0.76→0.16 英寸）是工程硬仗 | NPI 门禁增加“原型轮次/关键尺寸/热与结构验证”证据，不接受只报“已设计” |
| S3 | [Wired：Steve Jobs 1955–2011](https://www.wired.com/2011/10/steve-jobs-1955-2011/) | 可靠二手回顾 | “Focus does not mean saying yes, it means saying no”；产品线收敛为消费/专业四象限 | 笔电组合评审：SKU 数量、平台复用、是否新增型号需回答“删掉哪个” |
| S4 | [2009 MacBook Pro 17 一体成型报道（PCMag）](https://www.pcmag.com/archive/apple-macbook-pro-17-inch-unibody-237544) | 产品评测/发布报道 | Unibody 去掉可拆件、非可换电池、热与结构一体化 | 结构件/电池/散热作为 NPI 关键路径；把“可维修性 vs 一体性”列为显式取舍 |
| S5 | [1998 Fortune 访谈（Wired 摘录）](https://www.wired.com/story/unit-109/) | 一手访谈摘录 | “Innovation has nothing to do with how many R&D dollars”；不是钱多，是取舍与组织 | 研发投入评审看“单位突破/浪费”，不看预算规模；立项需说明不做什么 |
| S6 | [1998 BusinessWeek 访谈（Wired 摘录）](https://www.wired.com/story/unit-109/) | 一手访谈摘录 | 用户不知道自己要什么，直到你展示；不能只靠焦点小组 | 笔电体验评审用可触达原型+场景任务，不只问卷；关键体验需 demo 证据 |
| S7 | [Jony Ive / Jobs 笔电产品线分歧报道（MacTech 转述）](https://www.mactech.com/2024/10/16/apple-design-guru-jony-ive-purportedly-wanted-to-combine-the-macbook-air-macbook-pro-into-one-product-line-2/) | 二手报道（可信度中） | Jobs 坚持消费/专业两条笔电线，Ive 想合并为一条；设计 vs 工程/产品存在张力 | 笔电平台策略评审记录“合并 vs 双线”的收益/风险，不把设计偏好当结论 |
| S8 | [乔布斯“简单比复杂更难”语录（中文二手）](https://laoyaoba.com/n/254528) | 二手语录 | 简化需要先把思路理清；简单是结果不是起点 | 笔电 BOM/SKU/接口精简必须有“删除清单”和验证，不以堆功能为创新 |
| S9 | [iFixit：维修评分方法](https://www.ifixit.com/News/75533/how-ifixit-scores-repairability) | 公开方法论（一手） | 高可维修=非破坏拆装、关键件优先可达、标准工具、模块可独立更换 | 把“可维修性”从主观判断变成可核对的拆解步骤/紧固件/关键件可达证据 |
| S10 | [Framework：About](https://frame.work/sg/en/about) | 厂商公开声明（一手，营销口径） | 模块化/可维修不必以厚重、昂贵为代价，但需长期兼容与结构设计 | 模块化取舍需同时验证厚度/重量/成本/连接器寿命，不能只写“支持维修” |
| S11 | [MacRumors：Apple 谈 15 英寸 MacBook Air 设计（访谈转述）](https://www.macrumors.com/2023/06/13/apple-discusses-15-inch-macbook-air-design/) | 可靠二手（访谈转述） | 续航一致来自热控回路与软硬件协同，持续负载/突发负载要分别验证 | 热与电池门禁增加“持续负载 + 续航”联合场景，而不是各自单独通过 |
| S12 | [iFixit × Lenovo：可维修性协作](https://www.ifixit.com/News/95395/ifixit-and-lenovo-work-together-to-make-laptop-repairability-the-standard) | 公开合作报道（一手参与方） | 开发过程即拆解评估、沿线缆/紧固件优先维修路径设计 | NPI DVT 前增加“可维修性拆解评审”，把维修路径纳入结构设计输入 |
| S13 | [iFixit 笔记本可维修性评分](https://www.ifixit.com/Repairability/Laptop_Repairability_Scores) | 公开评分方法论（一手） | 模块化/备件/手册/拆解难度形成可比较分数（如 Framework 16 高分） | 可维修门禁增加备件年限/手册/关键模块可换证据 |
| S14 | [Apple Environmental Progress Report 2025（公开报告归档）](https://archive.org/stream/apple-environmental-reports-archive_202306/Apple_Environmental_Progress_Report_2025_djvu.txt) | 厂商公开报告（一手，口径自述） | 电池维修可用至产品停售后 10 年（受备件可得性约束），维修可及性进入设计考量 | NPI 记录“服务年限/备件策略”，不只记录 sealed/repairable |
| S15 | [EU ESPR 可维修性横向要求（JRC 2025 公开材料）](https://susproc.jrc.ec.europa.eu/product-bureau/sites/default/files/2025-11/Stakeholder%20meeting%20PPT_website.pdf) | 监管公开材料（一手，范围需核对） | 可维修性要求按品类分阶段；不能把手机/平板规则直接套到笔电 | 门禁增加“适用法规/不适用理由”字段，避免误用合规口径 |
| S16 | [EU 可维修规则一年回顾（Yahoo Tech 转述）](https://tech.yahoo.com/computing/articles/even-apple-leaning-repairability-eu-120000956.html) | 可靠二手（报道） | 2025 年 Ecodesign 规则主要覆盖手机/平板，笔电另受其他法规约束 | 作为 S15 的范围注脚；正式合规以法条/法务确认为准 |
| S17 | [EU Battery Regulation (EU) 2023/1542（官方文本入口）](https://eur-lex.europa.eu/eli/reg/2023/1542/oj) | 法规文本（一手） | 便携电池可移除/可更换要求；2027-02-18 起强制（Art.11），有例外 | 硬件门禁记录电池更换合规口径/截止日，不只写“可维修” |
| S18 | [Bitkom：Battery Removability 2027 合规摘要](https://www.bitkom-compliance-solutions.com/en/news/battery-removability-requirements-become-mandatory-2027) | 合规服务商解读（二手） | 用户可用市售工具移除/更换且不损坏设备/电池；例外需核对 | 作为 S17 的可执行解读；最终以法务/公告为准 |
| S19 | [The Verge：User-replaceable batteries are coming back](https://www.theverge.com/column/939026/user-replaceable-batteries-eu-european-union-legislation) | 可靠二手（报道） | 规则覆盖笔记本等便携设备，2027 生效；行业设计将回摆 | 提醒 NPI 时间线把 2027 电池可更换作为硬约束评估 |
| S20 | [EU 电池可拆卸指南 OJ C/2025/214](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=OJ:C_202500214) | 官方法规解释（公报，**已被 2026 版取代**） | Art.11 可拆卸/可更换/通用工具/说明书可得；义务 2027-02-18 起，例外清单仍变 | 电池门禁补“更换耗时/工具类别/例外法规依据”；正式引用改“条例 2023/1542 第11条 + 授权条例 (EU) 2026/1770 + 指南 C/2026/5531”，2025 版仅作历史参照 |
| S21 | [EU 生态设计工作计划 2025–2030 COM(2025) 187](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:52025DC0187) | 官方政策路线图 | 可维修性评分等横向前置要求趋势 | 概念阶段采集“评分就绪度”；路线图非现行义务 |
| S22 | [Intel Core Ultra Series 3（Panther Lake）CES 2026 报道](https://www.techpowerup.com/344763/intel-launches-core-ultra-series-3-panther-lake-mobile-processors-on-intel-18a-node) | 厂商新闻稿转载（二手） | 平台基线三角：算力/续航/设计覆盖；数字须绑定参考设计与负载条件 | 宣传值不得直接当验收阈值；门禁只认“条件+实测” |
| S23 | [GB/T 37507-2025（ISO 21502:2020 采标）](https://openstd.samr.gov.cn/bzgk/std/newGbInfo?hcno=1A62CB6675D7C79A483323B77305F776) | 国家标准（推荐性） | 阶段门是版本化决策点：商业论证/风险/收益再确认，三态+责任人 | 指南非认证标准；引用注版次/采标关系 |
| S24 | [AIAG APQP 3rd Edition](https://www.aiag.org/training-and-resources/manuals/details/APQP-3) | 行业手册（付费） | 门禁=标准交付物清单+必需角色签核，禁止跳级 | 汽车语境需裁剪；全文付费 |
| S25 | [Apple Environmental Progress Report 2026（FY2025）新闻稿](https://www.apple.com.cn/newsroom/2026/04/apple-accelerates-progress-with-highest-ever-recycled-material-in-its-products/) | 厂商公开报告/新闻稿（一手，自述口径） | 再生材料、回收、减排与产品设计绑定；对外环保数字需核算边界 | 自述数据不等于单产品验收；门禁只作方向与证据要求，正式披露需第三方/法务 |
| S26 | [Directive (EU) 2022/2380 通用充电接口](https://eur-lex.europa.eu/eli/dir/2022/2380/oj) | 法规文本（一手） | 2026-04-28 起笔电须提供 USB-C 充电口（有例外/过渡） | 适用范围/例外以法条与成员国转化文本为准；接口门禁记录适用性与例外 |
| S27 | [Directive (EU) 2024/1799 维修权](https://eur-lex.europa.eu/eli/dir/2024/1799/oj) | 法规文本（一手） | 维修权要求覆盖笔电显示等部件；成员国转化期限 2026-07-31 | 不等于“所有部件可换”；门禁记录适用部件/备件/维修条件与法务确认 |
| S28 | [EU 电池新规设计影响（The Verge 报道转述）](https://www.digitaltoday.co.kr/en/view/59751/eu-new-rules-spur-removable-battery-designs-headphones-e-readers-game-devices-redesigned) | 可靠二手（2026-06 报道） | 2027-02-18 起内置电池设备须可用市售标准工具拆换，专用设备/复杂流程不合规 | 电池门禁同时验证“工具+流程+可达性”，不以“可拆”标签代替实测（最终以法条/法务为准） |
| S29 | [Apple Self Service Repair（官方入口）](https://support.apple.com/self-service-repair) | 厂商官方服务（一手，范围/地区自述） | 维修生态=原厂件+工具+手册+诊断的可组合交付 | NPI 服务就绪检查增加“手册/备件/工具/诊断”四件套，厂商自述只作方向 |
| S30 | [PIRG：Failing the Fix 2026](https://pirg.org/resources/failing-the-fix-2026/) | 消费者组织年度报告（公开方法论） | 笔电可维修评分沿用法国五类权重，拆解权重更高；品牌分用于比较而非单机验收 | 可维修评分必须可解释（分类/权重/来源），不能拿品牌平均分替代本产品证据 |
| S31 | [EU JRC 维修评分系统报告（公开 PDF）](https://swissrecycle.ch/fileadmin/user_upload/pdfs/Firmen/Drehscheibe_KLW/Reuse_Repair/jrc114337_report_repair_scoring_system_final_report_v3.2_pubsy_clean-1.pdf) | 欧盟联合研究中心公开报告（二手引用法规） | 法国指数五类：文档/拆解与工具/备件供应/备件价格/产品特定；EU 2016/1371 含三年商业保证与服务选项 | 把“评分来源/分类/保证年限/备件价格”作为门禁证据字段，而非营销话术 |
| S32 | [PIRG Failing the Fix 2026 报道](https://tech.yahoo.com/computing/articles/apple-lenovo-rank-least-repairable-163054305.html) | 媒体转述消费者组织评分（二手） | 品牌层排名基于法国指数；拆解权重更高；EPREL 数据加入 | 品牌排名只作方向，机型级维修证据才能进入 NPI 门禁 |
| S33 | [OpenAI：加速实体世界工程开发](https://openai.com/index/accelerating-engineering-for-the-physical-world/) | 厂商自述（一手但利益相关） | AI 可辅助 CAD/仿真/图纸/跨学科变更；制造约束仍需人类评审 | AI 产出必须绑定评审、仿真/试产证据与制造约束，迭代速度不等于质量 |

> 说明：S1/S2/S5/S6 为一手访谈或现场报道的转述/摘录；S3/S4/S7/S8 为可靠二手。传记全文不可用，故不引用未公开章节。

## 2. 笔电研发可执行原则（16 条）

1. **取舍显式化**：每个硬件/体验决策记录 A/B 方案、成本差、续航/热/厚度影响、被删项（S1/S4）。
2. **原型轮次是证据**：NPI 阶段必须给出原型数量、关键尺寸/热/跌落/续航实测，而不是“已评审”（S2）。
3. **少而好**：新增 SKU/接口/型号必须回答“删掉哪个”，产品线保持消费/专业清晰（S3/S7）。
4. **体验先于问卷**：关键体验用可操作原型验证；焦点小组只作输入，不作结论（S6）。
5. **一体化取舍**：结构/电池/散热/可维修性放在同一张 trade-off 表，NPI 门禁检查是否显式接受（S4）。
6. **创新效率**：预算不是创新代理指标；评审看突破密度、返工与浪费（S5）。
7. **可维修性可度量**：拆解步骤、关键件优先可达、标准工具/紧固件、模块独立更换，形成可核对证据（S9/S12）。
8. **模块化要付结构账**：模块化与轻薄可并存，但必须验证厚度/重量/成本/连接器寿命与公差（S10，厂商口径需打折）。
9. **热-续航联合验证**：持续负载与突发负载分别测试，热控回路与续航目标一起验收（S11，二手访谈）。
10. **可维修寿命是产品寿命**：备件年限、维修手册、关键模块可换性要进入 NPI 证据，而不是只写“可维修”（S13/S14）。
11. **法规口径分层**：先确认品类适用范围，再谈合规；门禁记录“适用法规/不适用理由”，禁止把其他品类规则直接套用（S15/S16）。
12. **电池可更换有硬截止日**：2027-02-18 起 EU 便携电池可移除/可更换要求适用笔电（有例外），NPI 时间线必须把该日期与设计影响纳入门禁（S17/S18/S19，最终以法务确认为准）。
13. **平台声明必须绑定条件**：算力/续航/温度/重量等对外数字必须带参考设计、负载、测试条件才可作为门禁依据；否则只记录为“待验证声明”（S22）。
14. **阶段门是版本化决策点**：检查表 + 必需角色签核 + 继续/调整/终止三态与责任人，禁止跳级；行业标准（S23/S24）只作裁剪参考，不直接套用。
15. **接口/维修法规进入设计门禁**：USB-C 充电（2026-04-28 笔电适用）与维修权（2026-07-31 转化）必须记录适用范围、例外、适用部件/备件条件，不能只写“符合欧盟”（S26/S27，具体以法条/法务为准）。
16. **环保/材料声明必须可核算**：再生材料、回收、减排等对外声明需绑定核算边界与验证来源；厂商自述只作方向，不直接作为产品门禁通过依据（S25）。
17. **电池可更换看流程而不是标签**：2027 起 EU 要求用市售标准工具可达/可换，专用设备或复杂流程不符合；门禁须记录工具、步骤、耗时与例外依据（S28，最终以法条/法务为准）。
18. **维修生态四件套**：原厂/兼容备件、工具、手册、诊断能力缺一不可；只提供零件不算服务就绪（S29，厂商自述需打折）。
19. **维修评分要可解释**：评分必须标明分类、权重、来源与适用机型；品牌平均分不能替代本产品实测证据（S30/S31）。
20. **服务承诺是商业契约**：保证年限、备件价格、上门/寄修选项要进入合同/门禁证据，而非只在宣传页（S31，最终以法条/合同为准）。
21. **品牌维修排名只作方向**：拆解权重高的品牌评分不能替代机型级拆解/备件/文档证据（S32，二手转述需打折）。
22. **AI 加速设计要绑评审**：AI 辅助 CAD/仿真/图纸可提速，但制造约束、试产与人类评审证据不可省；迭代次数不是质量（S33，厂商自述需谨慎）。

## 3. 映射到现有系统

| 原则 | 现有 PI/字段 | 覆盖 | 缺口 |
|---|---|---|---|
| 取舍显式化 | Craft / Ship / gate blockers | 部分 | 无“硬件取舍表/删除清单”字段 |
| 原型轮次证据 | Ship 里程碑 | 部分 | 无 DVT/PVT 原型轮次与实测证据 |
| 少而好 | Focus / WIP 上限 | 部分 | 无 SKU/接口/型号删除门禁 |
| 体验先于问卷 | Craft / demo_json | 部分 | demo 为文本，无场景任务/可用性结论 |
| 一体化取舍 | 无 | 未覆盖 | 热/电池/结构/可维修性 trade-off 缺失 |
| 创新效率 | 评分/评审 | 部分 | 无返工/浪费/突破密度指标 |
| 可维修性可度量 | 硬件门禁 `serviceability_decision` | 部分 | 无拆解步骤/关键件可达/工具清单证据 |
| 模块化结构账 | SKU/接口门禁 | 部分 | 无连接器寿命/公差/厚度成本对照 |
| 热-续航联合验证 | thermal/battery 两门禁 | 部分 | 缺“持续负载+续航”联合场景与同一张验收表 |
| 可维修寿命 | serviceability 门禁 | 部分 | 缺备件年限/手册/关键模块可换证据 |
| 法规口径分层 | serviceability/SKU 门禁 | 未覆盖 | 缺“适用法规/不适用理由”字段 |

## 4. 本轮审计结论（迭代 1）

- 现有卓越层偏“软件研发治理”，对**笔电硬件 NPI** 的关键路径（热、电池、结构、原型轮次、SKU 精简、可维修性）覆盖不足；
- 不改变既有 24 PI 语义，新增能力应作为 **NPI 硬件门禁扩展**（下一轮方案设计）；
- 先做最小闭环：数据模型/表单/只读检查，避免影响现有门禁与发布。

## 5. 迭代 18 增量审计（v2）
- 新增 S9–S12 后，硬件门禁的“可维修性”从单一决策升级为**可核对证据链**：拆解步骤、关键件可达、工具/紧固件、模块更换路径。
- 模块化（S10）与可维修性（S9/S12）存在张力：本系统要求同一张取舍表记录厚度/重量/成本/连接器寿命，禁止只写“模块化=好”。
- 热-续航（S11）必须联合验收：建议在 hardware payload 增加 `sustained_load` 场景（至少记录持续负载温度、续航小时、是否降频），否则 thermal/battery 各自 PASS 不代表整机体验 PASS。
- 公开资料边界：Apple/Framework 的对外口径经过营销筛选，不能替代真实 BOM/测试数据；以上仅作为**门禁问题清单**，不当作已证实结论。

### 下一批优化项（按优先级）

| 优先级 | 优化项 | 落点 |
|---|---|---|
| P2 | hardware payload 增 `sustained_load`（持续负载温度/续航/降频） | 135 数据模型 + 硬件表单 + 2 项测试 |
| P2 | 可维修性证据（拆解步骤数/关键件可达/工具清单） | 硬件表单 + `hardwareReadiness` 细化 |
| P3 | 模块化结构账（厚度/重量/成本/连接器寿命） | trade-off 表扩展 | DONE（迭代 20，`modular=true` 子检查） |
| P3 | 公开来源年度复核（S9–S12 链接与口径） | 研究库维护 |

## 6. 迭代 47 增量审计（v3）
- 新增 S13–S16 后，可维修性从“结构上可拆”扩展到**寿命证据**：备件年限、维修手册、关键模块可换性、服务策略（S13/S14）。
- 法规口径需分层：S15/S16 显示 2025 EU Ecodesign 规则主要覆盖手机/平板，笔电适用性需法务/品类确认；门禁只记录“适用/不适用理由”，不自行判定合规。
- 厂商报告（S14）是自述口径，不能替代独立拆解/法务意见；iFixit 评分（S13）是独立方法论但仍是外部评分，不等于本产品实测。
- 下一批优化：
  1. serviceability 子检查增加 `spare_parts_years`（≥5）、`manual_available`、`key_modules_replaceable`（迭代 48 DONE）；
  2. 增加 `regulatory_scope`（applies/not_applicable + note），仅记录不自动判合规（迭代 48 DONE）；
  3. 硬件表单/门禁测试同步（迭代 48 DONE）。

## 7. 迭代 66 增量审计（v4）

- 新增 S17–S19 后，法规口径从“是否适用”进一步细化到**单项要求/截止日**：电池可移除/可更换（Art.11，2027-02-18）应作为独立门禁字段，而不是只塞在 `regulatory_scope.note`。
- 现有 `regulatory_scope`（applies/not_applicable+note）仍成立，但不足以表达“某单项要求适用、另一项不适用”；下一轮建议扩展为结构化字段（battery_replaceable_by_user、applies_date、exception_note）。
- 时间线：2027 前量产的笔电平台需在 NPI 规划阶段评估电池结构/工具/备件；例外必须法务书面确认。
- 边界：二手合规解读不能替代法条/法务；本条只作为门禁问题清单。

## 8. 迭代 95 增量审计（v5）

- S20–S24 把“法规证据”推进到字段级：电池可更换需补更换耗时、工具类别、通用/专用工具、例外法规依据；现有 `repair_evidence`（拆解步骤/工具/关键件）可复用，字段不必重造。
- 来源复核：S20 的 2025 版指南已由授权条例 (EU) 2026/1770 + 更新指南 C/2026/5531 取代，正式引用以“条例第11条 + 2026/1770 + C/2026/5531”为准；S23/S24 为推荐性/付费手册，S21 为路线图，S22 为厂商宣传——均不能单独作为强制门禁依据，硬门禁必须回落到条例/强制标准/合同。
- S22 给出“平台声明必须绑定参考设计/负载条件”的通用原则：硬件 payload 的 thermal/battery 已要求持续负载场景，但需在文案/审计里明确“宣传值≠验收值”。
- S23/S24 确认“阶段门=版本化决策点 + 检查表 + 独立签核”；当前系统已有决策审计与三态（go/hold/kill/recycle），缺口是签核独立性/角色绑定与“未签核不得放行”的强约束。
- S21 只是路线图，不作为强制门禁；用于概念阶段“评分就绪度”字段规划。
- 新增 2 条原则后，研究库共 14 条原则、24 条来源；下一批优化按“证据字段→门禁签核→平台声明条件”推进。

## 9. 迭代 130 增量审计（v6）

- S25–S27 把“合规/环保声明”推进到可执行门禁问题：USB-C 充电适用/例外、维修权适用部件、环保数据核算边界。
- 来源复核：S25 为 Apple 自述新闻稿（非第三方审计单产品数据）；S26/S27 为欧盟指令文本，需成员国转化与法务确认；不得把“指令生效”等同于“全型号立即合规”。
- S26 时间线：笔电充电接口要求 2026-04-28 起适用（有例外）；S27 转化截止 2026-07-31，范围以成员国文本为准。
- 现有 `regulatory_scope`/`repair_evidence` 可承载“适用性/例外/部件/备件”字段，但缺少“声明核算边界/验证来源”字段；建议下一轮加 `claim_verification`（source/boundary/verifier），仅记录不自动判合规。
- 新增 2 条原则后，研究库共 16 条原则、27 条来源；三份新来源均不能单独作为强制放行依据，硬门禁仍回落到法条/合同/实测。

## 10. 迭代 172 增量审计（v7）

- S28/S29 把“可维修”进一步拆成**流程可达性 + 服务四件套**：工具/步骤/耗时/例外是门禁证据，备件/工具/手册/诊断是服务就绪条件。
- 来源复核：S28 为 The Verge 报道的转述（2026-06），不是法条原文；S29 为 Apple 官方服务入口，范围/地区/机型自述，不能证明每个部件可 independent 维修。硬门禁仍回落到条例/合同/实测。
- 现有 `hardware_json.repair_evidence` 已覆盖拆解步骤/工具/关键件，可复用；缺口是“服务四件套”与“诊断可及性”显式字段，以及把“宣称可换”与“实测可达”分开记录。
- 下一步（不阻塞当前门禁）：在硬件 payload 增设 `service_kit`（parts/tools/manual/diagnostics 四布尔）与 `battery_replace_time_min`，仅记录、不自动判合规；UI 在硬件门禁详情展示缺失项。
- 新增 2 条原则后，研究库共 **18 条原则、29 条来源**；两份新来源均不能单独作为强制放行依据。

## 11. 迭代 207 增量审计（v8）

- S30/S31 把“可维修评分/服务承诺”从口号推进到**可解释证据**：分类、权重、来源、机型、保证年限、备件价格必须可追溯。
- 来源复核：S30 为消费者组织公开方法论/品牌评分；S31 引用 2016/1371 与法国指数，但仍是二手整理，正式义务以法规原文/成员国文本为准。
- 现有 `service_kit`（parts/tools/manual/diagnostics）与 `battery_replace_time_min` 可复用；缺口是 `repair_score`/`repair_score_source`/`guarantee_years`/`spare_part_price_index` 等显式字段。
- 下一步（不阻塞当前门禁）：硬件 payload 增 `repair_evidence_meta`（score/source/method/guarantee_years），只记录不自动判合规；矩阵表显示来源与年份。
- 新增 2 条原则后，研究库共 **20 条原则、31 条来源**；S30/S31 均不能单独作为强制放行依据。

## 12. 迭代 239 增量审计（v9）

- S32 为媒体转述 PIRG 2026 报告：确认品牌排名基于法国指数/EPREL，拆解权重更高，但**仍是品牌层信号**；已有 `repair_evidence_meta` 可记录机型级来源/方法，门禁不因品牌分自动放行。
- S33 为 OpenAI 自述 AI 辅助硬件工程：可加速 CAD/仿真/图纸，但明确制造约束仍需人工；建议 AI 产出必须绑定评审/试产证据，不得用“迭代次数/生成速度”替代质量门禁。
- 现有 NPI/矩阵已能记录评审与证据；第 240 轮已落 `ai_design` 证据字段（AI assisted/tool/reviewer/evidence/iterations），只读展示，不改变门禁；评审人强绑定与 ai 生成物归档策略仍待定。
- v9 后研究库 **33 来源 / 22 原则**；S32/S33 均不能单独作为强制放行依据。

## 9. 迭代日志

| 轮次 | 新增内容 | 验证 |
|---|---|---|
| 1 | 研究库 S1–S8、六原则、6 项映射/4 项缺口 | 文档评审；verify 收口 |
| 2 | 硬件门禁纯函数 6 gates + 22 项测试 + 方案文档 | hardware 22 PASS；release-check 无新增失败 |
| 3 | 职能矩阵/财务/概念聚合引擎 + 26 项测试 + 方案 | function-matrix 26 PASS；verify 1291 |
| 4 | 迁移 134 三表 + 仓储 + 27 项测试 | repo 27 PASS；release-check 无新增失败；verify 1293 |
| 18 | 增量研究 S9–S12、原则 7–9、审计 v2、下一批优化项 | 文档评审；链接可追溯；无代码风险 |
| 47 | 增量研究 S13–S16、原则 10–11、审计 v3、法规口径分层 | 文档评审；外部口径 caveat；无代码风险 |
| 66 | 增量研究 S17–S19、原则 12、审计 v4（电池可更换截止日） | 文档评审；法务口径 caveat；无代码风险 |
| 95 | 增量研究 S20–S24、原则 13–14、审计 v5（平台声明条件/门禁决策点） | 文档评审；来源口径 caveat；无代码风险 |
| 130 | 增量研究 S25–S27、原则 15–16、审计 v6（接口/维修权/环保声明） | 法规文本+厂商自述 caveat；无代码风险 |
| 172 | 增量研究 S28–S29、原则 17–18、审计 v7（电池流程可达/服务四件套） | 二手报道+厂商自述 caveat；无代码风险 |
| 207 | 增量研究 S30–S31、原则 19–20、审计 v8（维修评分可解释/服务契约） | 消费者组织+欧盟报告 caveat；无代码风险 |
| 239 | 增量研究 S32–S33、原则 21–22、审计 v9（品牌排名方向/AI 设计评审） | 媒体转述+厂商自述 caveat；无代码风险 |
