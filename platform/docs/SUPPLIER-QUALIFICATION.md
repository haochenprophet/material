# 供应商准入 / 资格（SUPPLIER QUALIFICATION）

> 文件：`material/platform/app/Data/SupplierQualification.php`
> 测试：`material/platform/tests/supplier-qualification.php`（32 PASS）
> 定位：供应商准入评审的**领域规则与结构化结论**，纯数组输入输出，不访问数据库。

## 1. 能力范围

| 能力 | 入口 | 说明 |
|---|---|---|
| 供应商档案完整性 | `profileCompleteness()` | 必填字段缺失、完整度百分比 |
| KYC 资料完整性 | `kycCompleteness()` | 企业身份、联系人、协议等必填项 |
| KYC / 审核评分 | `kycScore()` | 身份 30 + 联系 15 + 材料 20 + 保证金 15 + 协议 20 |
| 证书有效期 | `certificateStatus()` | 有效、临近到期、过期、驳回、待审、无效、缺失 |
| 到期预警 | `expiryAlerts()` | 按 `expired` / `expiring` 分类 |
| 风险评分 / 等级 | `riskScore()`、`riskLevel()` | 0–100，低 / 中 / 高 / 严重 |
| 准入结论 | `evaluate()` | `approved` / `conditional` / `rejected` + 缺失项、阻断项、条件项 |
| 暂停 / 恢复 | `suspend()`、`resume()` | 恢复前重新评估，未通过不得 `active` |
| 黑名单 | `blacklist()` | 拉黑幂等；黑名单不可自动恢复 |
| 状态机 | `canTransition()`、`transition()` | 与 `sc_supplier.status` 枚举对齐 |

## 2. 快速使用

```php
$qualification = new SupplierQualification();

$result = $qualification->evaluate($supplier, $kyc, $certificates, [
    'today' => '2026-11-25',                 // 固定评估日，保证可回归
    'required_qualifications' => ['ISO9001'],
    'warning_days' => 30,
    'min_deposit' => 5000,
    'min_kyc_score' => 60,
]);

// $result['decision']       approved | conditional | rejected
// $result['next_status']    qualified（通过/条件通过）或原状态（拒绝）
// $result['missing']        结构化缺失项 [{category, field, label, blocking}]
// $result['blockers']       阻断项
// $result['conditions']     条件通过项
// $result['expiry_alerts']  过期 / 临近到期证书
// $result['risk_score'] / $result['risk_level']
```

`evaluate()` 不写库、不发通知、不执行任何删除；只返回结论供调用方写入/审批。

## 3. 与数据库表的映射

### 3.1 `sc_supplier`（供应商主档）

| 输入键 | 列 | 用途 |
|---|---|---|
| `code` | `code` | 必填，供应商编码 |
| `name` | `name` | 必填，供应商名称 |
| `supplier_type` | `supplier_type` | 必填，`manufacturer/distributor/broker/service` |
| `owner` | `owner` | 必填，负责人 |
| `email` / `phone` | `email` / `phone` | 必填，联系方式 |
| `status` | `status` | 状态机输入：`prospect/qualified/active/paused/blacklisted` |
| `rating` | `rating` | 风险因子：<2.0 高 / <3.0 中 / <4.0 低权重 |
| `lead_days` / `credit_days` | 同名列 | 预留，暂不参与准入结论 |
| `blacklisted` / `is_blacklisted` | — | 可选旁路标志，等价于 `status=blacklisted` |

### 3.2 `sc_supplier_qualification`（资质证书）

| 输入键 | 列 | 用途 |
|---|---|---|
| `qualification_type` / `type` | `qualification_type` | 证书类型；用于必选资质匹配（大小写不敏感） |
| `certificate_no` | `certificate_no` | 证书编号，仅用于提示 |
| `valid_until` | `valid_until` | 有效期，取日期部分按自然日计算 |
| `status` | `status` | `pending/valid/expired/rejected`；`valid_until` 优先判断过期 |
| `note` | `note` | 不参与计算 |

### 3.3 `merchant_kyc`（商家 KYC，参考映射）

供应商与商家是两套主体，`merchant_kyc` 只作为**同构字段参考**，不表示供应商直接写该表。

| 输入键 | 列 |
|---|---|
| `legal_name` / `license_no` / `tax_no` / `legal_person` | 同名列 |
| `contact_name` / `contact_phone` | 同名列 |
| `documents` | `documents`（JSON 或数组；只判断是否有材料） |
| `deposit_amount` | `deposit_amount`（比对 `min_deposit`） |
| `agreement_version` / `agreement_signed_at` | 同名列（协议必填） |
| `status` | `status`：`pending` 条件通过；`rejected/expired` 阻断；`verified` 正常 |

### 3.4 结论落库建议

| 结论 | 建议动作 |
|---|---|
| `approved` | `sc_supplier.status` → `qualified`；记录审核人与时间 |
| `conditional` | 可先保持 `qualified` 并记录 `conditions` 到 `note` / `review_note`，条件满足后转 `active` |
| `rejected` | **不新增状态**：`sc_supplier.status` 保持 `prospect`，拒绝原因写 `note`；`merchant_kyc` 场景写 `review_note` |
| `paused` | `sc_supplier.status` → `paused`，记录暂停原因 |
| `blacklisted` | `sc_supplier.status` → `blacklisted`，需人工审批与审计；恢复必须人工复核 |

> `sc_supplier.status` 枚举没有 `rejected`，因此“拒绝”是评审结论而不是生命周期状态。

## 4. 判定规则

### 4.1 证书状态

| 状态 | 条件 | 是否阻断 |
|---|---|---|
| `valid` | 距离到期日 > `warning_days` | 否 |
| `expiring` | 0 ≤ 剩余天数 ≤ `warning_days`（默认 30） | 否，转条件通过 |
| `expired` | 剩余天数 < 0，或输入 `status=expired` | 是 |
| `rejected` | 输入 `status=rejected` | 是 |
| `pending` | 输入 `status=pending` | 是 |
| `invalid` | 日期格式非法（如 `2026-02-30`） | 是 |
| `missing` | `valid_until` 为空 | 是 |

- 日期按 `Asia/Shanghai` 的自然日计算，只取 `Y-m-d`，不比较时分秒。
- `required_qualifications` 为空时，所有已登记资质都视为准入材料；非空时只有必选类型的异常阻断，非必选异常降级为条件项。

### 4.2 风险评分

风险分 0–100，越高越危险。主要因子：

- 黑名单 +100；KYC 拒绝/过期 +60；暂停 +25；
- 档案缺失每项 +8（上限 32）；KYC 缺失每项 +6（上限 32）；
- 证书过期 +55/项、其他不可用 +50/项（上限 80）；必选资质缺失 +50/项（上限 70）；
- 证书临近到期 +15/项（上限 30）；保证金不足、材料缺失各 +10；
- 供应商评分 <2.0 +30、<3.0 +15、<4.0 +5。

风险等级：`<=20` 低、`<=45` 中、`<=70` 高、`>70` 严重。
若存在阻断项，最终风险至少为“高”；若仅条件项，至少为“中”。

### 4.3 准入结论优先级

1. 存在任一阻断项 → `rejected`；
2. 无阻断但有条件项 → `conditional`；
3. 均无 → `approved`。

条件项包括：证书临近到期、KYC 待审核、保证金不足、评分 <3.0、KYC 评分低于阈值、人工复核等。
`next_status`：通过/条件通过建议 `qualified`；拒绝保持原状态。

## 5. 状态机

```text
prospect  -> qualified | blacklisted
qualified -> active | paused | blacklisted
active    -> paused | blacklisted
paused    -> active | qualified | blacklisted
blacklisted -> (无自动流转，只能人工复核后另行处理)
```

- `suspend()`：仅 `qualified` / `active` 可暂停。
- `resume()`：仅 `paused` 可恢复；恢复前重新 `evaluate()`，必须 `approved` 才允许 `active`；证书过期等阻断项会阻止恢复。
- `blacklist()`：幂等；重复拉黑返回 `changed=false`。
- 所有动作只返回“是否允许 + 目标状态 + 原因”，不写数据库、不发通知。

## 6. 风控边界

1. **不访问数据库**：类与测试均无 SQL、无 PDO、无文件写入；不执行任何删除（遵循 `docs/DATABASE-DELETE-POLICY.md`）。
2. **不做真实核验**：未接入 OCR、工商/征信、证书发证机构核验；`documents` 只校验是否上传，不校验真伪。
3. **黑名单为输入标志**：不接外部黑名单/制裁名单；拉黑需人工审批与审计，恢复必须人工复核。
4. **人工兜底**：`qualified` / `active` / `blacklisted` 的最终落库应由有权限的运营/风控人员确认，评审引擎只给建议。
5. **演示数据边界**：当前评分、保证金阈值、预警天数为可配置业务参数，不代表监管结论；生产需结合合同与法务规则。
6. **主体边界**：供应商（`sc_supplier`）与商家（`merchant_kyc`）不是同一主体；`merchant_kyc` 仅作字段参考，不能据此把商家认证视为供应商准入完成。
7. **时间边界**：按自然日、`Asia/Shanghai` 计算；跨境或多时区场景需在调用方统一 `today`。
8. **不改共享文件**：本模块不改 `Router`、`verify`、`release`、`backlog`，不影响既有发布链路。

## 7. 测试

```bash
php -l material/platform/app/Data/SupplierQualification.php
php -l material/platform/tests/supplier-qualification.php
php material/platform/tests/supplier-qualification.php
```

当前结果：**32 PASS / 0 FAIL**。覆盖：

- 档案完整 / 缺失字段；
- KYC 满分与缺失；
- 证书有效、30 天预警边界、31 天仍有效、过期、非法日期；
- 到期预警分类；
- 准入通过、证书过期拒绝、必选资质缺失拒绝；
- 黑名单拒绝与风险等级；
- KYC 待审、保证金不足、评分 3.0/2.9 边界的条件通过；
- 档案不完整、暂停状态拒绝；
- 暂停 / 恢复 / 过期阻止恢复 / 非法状态流转 / 拉黑幂等；
- 空输入与低风险边界。
