# Jobs 24 条理念 · 实现追踪矩阵（v3.71.0）

> 目的：证明 `JOBS-PRINCIPLES-RND.md` 的 24 条理念不是“口号”，每条都有系统落点、判定规则与验证证据。
> 证据目录：`RndExcellenceEngine`（规则/评分）、`RndExcellencePageData`（页面）、`PdoRndExcellenceRepository`（持久化）、`tests/rnd-excellence-*.php`。

## 1. 五透镜与 24 PI

- Focus 5 条：PI-01/06/19/20/21；Craft 5 条：PI-03/04/05/14/22；
- Ownership 3 条：PI-02/16/17；Accountability 6 条：PI-07/08/09/10/11/18；
- Ship 5 条：PI-12/13/15/23/24。
- 自动判定 19 条；manual 5 条（PI-09/15/20/23/24），系统标 manual，不伪造覆盖，需季度人工评审纪要。

## 2. 逐条追踪

| PI | 理念 | 透镜 | 系统落点/字段 | 判定规则（自动/人工） | 验证证据 |
|---|---|---|---|---|---|
| PI-01 | 专注就是说不 | focus | `focusPortfolio` WIP/上限、kill/defer 记录 | 自动：WIP≤上限 + 有 Kill/Defer 记录 | domain gateBlockers/focus；pages 组合专注 |
| PI-02 | 端到端掌控 | ownership | `craft.integration` | 自动：≥3 | domain Craft、pages 评分卡 |
| PI-03 | 科技与人文交叉 | craft | `craft.experience` | 自动：≥3 | domain/页面五透镜 |
| PI-04 | 设计是“怎么运作” | craft | `craft.design` | 自动：≥3 | domain/页面 |
| PI-05 | 品味与质量门槛 | craft | `redlines[]`、Craft 阈值 80 | 自动：红线为空且均分≥80/单维≥3 | domain 红线阻断、gateBlockers |
| PI-06 | 愿景来自领导层 | focus | `vision{user,pain,north_star,not_doing,mission,success_metric}` | 自动：六字段完整 | domain Vision 阻断、评估表单 |
| PI-07 | 小团队 A 级选手 | accountability | `team{size,a_players,key_roles}`、`committee_risk` | 自动：A 玩家/团队非空且无委员会风险 | domain、DRI/评分卡 |
| PI-08 | DRI 直接负责人 | accountability | `vision.dri` + `dri_scopes{stage,checks,tasks,risks,decisions}` | 自动：程序 DRI 非空；部分深度缺失→阻断 | domain DRI 15 条、repo DRI |
| PI-09 | 直接反馈/争论后拍板 | accountability | 人工评审纪要（决策日志/异议） | manual（不伪造） | principleCoverage manual、运营手册 |
| PI-10 | 高管贴近产品评审 | accountability | `review{last,next,cadence}`、评审 status | 自动：节奏/最近/下次合规；逾期→门禁 | integration 评审 status、reviewCalendar |
| PI-11 | 保密与最小知悉 | accountability | `secrecy` + 页面级密级矩阵 | 自动：密级枚举；页面/写守卫按权限 | pages 三视角、contract 密级 |
| PI-12 | 原型驱动 | ship | `demo.evidence_type/ref` | 自动：类型+引用非空 | domain Demo、页面证据 |
| PI-13 | Real Artists Ship | ship | `ship.milestone_committed/actual/delay_reason/tradeoffs` | 自动：承诺里程碑；延期无理由→阻断 | domain Ship、gateBlockers |
| PI-14 | 简洁 | craft | `craft.simplicity` | 自动：≥3 | domain/页面 |
| PI-15 | 现实扭曲力场（不欺骗） | ship | 人工评审：风险透明/挑战记录 | manual | principleCoverage manual |
| PI-16 | 端到端体验与生态 | ownership | `craft.integration` | 自动：≥3 | domain/页面 |
| PI-17 | 产品真相与叙事一致 | ownership | `claims[]`（claim/evidence/verified） | 自动：逐条证据+验证，缺证据→阻断 | domain Claim、页面 Claim |
| PI-18 | A 玩家/好奇心/使命感 | accountability | `team.a_players/size`、`vision.mission` | 自动：A 玩家比例与使命字段 | domain、页面 |
| PI-19 | 使命驱动 | focus | `vision.mission` | 自动：非空 | domain/页面 |
| PI-20 | 利润是结果 | focus | 人工评审：价值/财务双轨纪要 | manual | principleCoverage manual |
| PI-21 | 果断砍项目 | focus | `sc_rnd_excellence_focus` kill/defer + reason/revisit | 自动：记录存在（归档只 UPDATE） | repo focus、pages |
| PI-22 | 细节偏执与工艺 | craft | `craft.quality` | 自动：≥3 | domain/页面 |
| PI-23 | 连接点/跨域学习 | ship | 人工评审：复盘/知识库纪要 | manual | principleCoverage manual |
| PI-24 | 生死视角与冒险 | ship | 人工评审：战略下注/止损纪要 | manual | principleCoverage manual |

## 3. 验证命令

```powershell
php platform/tests/rnd-excellence-domain.php        # 162 PASS：24 PI 度量/覆盖/评分/门禁
php platform/tests/rnd-excellence-contract.php      # 61 PASS：常量/字段/页面/密级契约
php platform/tests/rnd-excellence-pages.php         # 78 PASS：展示/表单/权限/脱敏
php platform/tests/rnd-excellence-integration.php   # 55 PASS：SQLite 门禁/事件/NPI 映射
php platform/bin/verify.php                         # 冻结后 0 FAIL
```

## 4. 边界

- 5 条 manual PI 依赖人工评审纪要；系统只展示 manual，不自动判定，避免伪造覆盖。
- 自动判定映射（如 PI-02/16 同用 `craft.integration`）为当前版本口径，产品口径变化需同步 `PRINCIPLE_MEASURES` 与本文。
- 密级、DRI、WIP 等规则在 `RndExcellenceEngine` 单点维护；页面/门禁/测试均引用同一口径。
