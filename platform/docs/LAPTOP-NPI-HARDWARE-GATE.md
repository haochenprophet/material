# 笔电 NPI 硬件门禁扩展 · 方案（迭代 2）

> 目标：把 Jobs 笔电研发原则（取舍、原型、热/电池、SKU 精简、可维修性）落成 NPI 阶段门禁，不改变既有 24 PI 语义。
> 范围：纯函数 + 数据模型 + 只读检查；数据库删除/破坏性变更禁止。

## 1. 六道门禁

| key | 证据要求 | 失败 |
|---|---|---|
| tradeoff_table | ≥1 条取舍，含决策/A/B 方案/影响 | 阻断 |
| prototype_evidence | 原型轮次 ≥2 | 阻断 |
| thermal_validation | 已验证且最高表面温度 ≤45℃ | 阻断 |
| battery_validation | 已验证且 Wh>0、续航>0 | 阻断 |
| sku_deletion | 必须声明是否新增 SKU/接口；新增则必须写删除项 | 阻断 |
| serviceability_decision | repairable/sealed/modular + 理由 | 阻断 |

附加告警：取舍未记录“被删项”。

## 2. 输入 schema（assessment.hardware_json 计划）

```json
{
  "tradeoffs": [
    {"decision":"电池不可换","option_a":"可换","option_b":"一体","cost_delta":-12.5,"impact":"厚度-1.2mm/续航+2h","dropped":"可换电池仓"}
  ],
  "prototype_rounds": 3,
  "thermal": {"validated": true, "max_surface_c": 43.5},
  "battery": {"validated": true, "wh": 70, "hours": 12},
  "new_sku": true,
  "sku_deletion": "取消 13 英寸旧模具",
  "serviceability": {"decision": "sealed", "reason": "一体成型优先，键盘/电池返厂"}
}
```

## 3. 集成点（后续迭代）

1. 迁移 133：`sc_rnd_excellence_hardware`（program_id 唯一、hardware_json、updated_by/at），仅 CREATE；
2. 仓储：save/read + 事件 `hardware_saved`（哈希链）；
3. 页面：卓越工作台“笔电硬件就绪”面板 + NPI 阶段页阻断提示；
4. 门禁：R&D/NPI 批准前并入 `hardwareGateBlockers`（仅当程序类型=笔电/NPI）；
5. 权限：`rnd.manage` 写；secret 项目受密级门禁；
6. 测试：repository/db-e2e/pages/contract/integration。

## 4. 本轮已实现（纯函数）

- `RndExcellenceEngine::HARDWARE_GATES`（6 项）；
- `hardwareReadiness(array $input)`：返回 gates/blockers/warnings/ready/complete/total/tradeoffs；
- `hardwareGateBlockers(array $input)`：可直接并入阶段门；
- 测试：`tests/rnd-excellence-hardware.php` **29 PASS**（空输入 6 阻断、完整 6/6、热/电池/原型/SKU/可维修性、持续负载/可维修证据子检查、告警、确定性）。

## 6. 迭代 19：联合验收子检查（向后兼容）

在原有 6 门禁内增加“存在即强校验”的子检查，旧 payload 不追溯：

| 门禁 | 子检查（仅当对应 payload 存在） | 来源 |
|---|---|---|
| 热验证 | `sustained_load.load_minutes ≥ 30`、`max_surface_c ≤ 45`、`throttled=false` | S11 |
| 电池验证 | `sustained_load.battery_hours ≥ 5` | S11 |
| 可维修性决策 | `repair_evidence.disassembly_steps ≥ 5`、`key_parts_reachable=true`、`tools` 非空、`fasteners_standard=true` | S9/S12 |
| 可维修性命中服务寿命 | 存在 `spare_parts_years`/`manual_available`/`key_modules_replaceable`/`regulatory_scope` 任一：备件≥5 年、手册可用、关键模块可换、法规口径 `applies`/`not_applicable` + 备注非空 | S13/S14/S15 |
| 电池可更换（EU Art.11） | 存在 `battery_replaceable_by_user`/`battery_applies_date`/`battery_exception_note` 任一：显式 yes/no、适用日 `YYYY-MM-DD`；no 时例外备注非空 | S17/S18/S19 |

可视化（迭代 68）：硬件面板 `Battery user`/`Applies` 列、NPI 预览 `Battery user-replaceable` 摘要、离线样例含 2027-02-18；仅展示，不改状态。
| 取舍表（模块化） | `modular=true` 时 `thickness_delta_mm`、`weight_delta_g`、`connector_cycles ≥ 10000` 必须齐全 | S10 |

> 取舍：不新增第 7/8 个门禁，避免破坏既有 6/6 口径与历史数据；联合验收以子检查形式落在 thermal/battery/serviceability 三门内。

## 6.1 NPI 阶段预置行动清单（迭代 51）

NPI 项目详情只读预览将失败硬件门禁键映射为英文证据建议（`Suggested gate evidence (read-only)`），并列出概念/卓越阻断处理入口；仅建议，不自动改状态、不改变阶段决策硬门禁。

阶段证据焦点（迭代 54）：`Stage evidence focus (read-only)` 按“必需→状态”排序当前阶段未完成检查 Top8，不替代 NPI 检查项工作流。

逾期优先（迭代 69）：焦点表按“逾期→必需→Due→状态”排序并显示 Due 列/逾期计数；仍只读，不改 NPI 检查项状态。

决策↔审计一致性（迭代 72）：`decisionConsistencyFromRows` 对阶段 `gate_decision` 与 `npi_gate_decision` 审计做只读对照，WARN 分类 missing_audit / orphan_audit / decision_mismatch（含 approved→go 别名归一）；页面只显示分类+阶段，不改决策。

批准阶段证据完整性（迭代 75）：`decisionEvidenceGaps` 对已批准阶段检查 reviewer、decided_at、必需检查项完成度，WARN 分类 missing_reviewer / missing_decided_at / required_checks_incomplete；只读，不撤回批准。

上轮卡点（迭代 55）：`npi_gate_blocked` 事件记录 `blocked_by`（hardware/concept/excellence/duplicate_mapping）与 `hardware_failed_keys`；NPI 详情只展示分类与失败键摘要，不展示 reason 全文。

预发校验器（迭代 62）：`php platform/bin/rnd-hardware-validate.php [--json] payload.json`（或 `-` 读 stdin）离线校验 6 门禁与子检查，退出码 0=全通过/1=有阻断/2=参数错误；不连数据库、不写文件。

Preflight JSON（迭代 65）：`GET /laptop-npi/programs/{id}/preflight.json`（`npi.view`）返回同一预览摘要 + 离线命令提示，`Cache-Control: no-store`；只读，不改变阶段决策。

## 5. 非目标

- 不替代 DVT/PVT 实验室记录；
- 不自动判定硬件安全合规（需实验室/认证）；
- 不改变 24 PI 分数与既有门禁口径；
- 不做数据库删除/历史重写。
