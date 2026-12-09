# 新能力入口可达性审计（第 70 轮）

> 目的：新能力（职能矩阵/财务/概念/硬件/NPI 预览/周报/校验器）不能只存在于文档或深链，必须有可发现的入口。

## 1. 入口现状

| 页面 | 已有入口 | 结论 |
|---|---|---|
| `/rnd` 驾驶舱 | 四联卡 → `/rnd/disciplines`、周报；Next actions | 可达 |
| `/rnd/disciplines` | 矩阵/硬件/财务/概念/审计/重复/owner/证据动作/影响预览；MD/JSON 周报；程序过滤 | 主入口，完整 |
| `/laptop-npi/programs/{id}` | R&D gate preview、Suggested gate evidence、Stage evidence focus、Preflight JSON | 可达 |
| `/rnd/excellence` | 原有五透镜/门禁/审计；**缺**新能力直达入口 | 本轮修复 |
| `/rnd/programs` 等 | 通过 `rnd-program-tabs` 可到 disciplines | 可达 |
| 运营/验收文档 | 校验器命令、样例、SOP | 文档入口完整 |

## 2. 本轮修复

- `/rnd/excellence` 页面 header actions 增加：
  - `Function matrix` → `/rnd/disciplines`
  - `Weekly report` → `/rnd/disciplines/report`
- 使用英文按钮标签，避免新增多语言正文残留；不改变页面数据与门禁逻辑。

## 3. 待办（低优先级）

1. `/rnd/metrics` 是否加入概念/硬件 KPI（需产品确认指标口径）。
2. NPI 列表页是否直接显示“门禁预检”徽标（需批量查询性能评估）。
3. 移动端导航是否增加“治理周报”入口（需 UI 评估）。

## 4. 验证

- `verify.php` 0 FAIL；`release-check` 仅既有 e2e 基线 BLOCKED；i18n UI 0。
- 页面契约测试检查 `/rnd/excellence` 含两个新入口；文档契约检查本审计存在。
