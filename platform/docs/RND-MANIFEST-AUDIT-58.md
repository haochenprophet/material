# 发布清单完整性审计（迭代 58）

> 目的：防止“新测试/组件/迁移存在，但没有进入快照清单”，导致发布包不可复现。

## 1. 审计发现

| 项 | 结果 |
|---|---|
| manifest 文件数 | 2338（快照后） |
| tests / views/components / database / docs 覆盖 | 100% 已冻结（含 `tests/support/router_slice.php`、`npi-stage-evidence-focus.php`） |
| 新文件 sha256 | 64 位十六进制，manifest 记录 |
| manifest/RELEASE 自冻结 | 未包含自身，避免自引用 |
| 关键新文件 | 134/135、gate-preview、pagedata-db、weekly-contract、roadmap 等均存在 |

## 2. 纠正的假设

最初尝试“所有 `tests/*.php` 必须逐条出现在 `bin/verify.php` 列表”，实际 verify 的显式列表只覆盖关键测试，其余由目录/清单机制覆盖；该假设被测试否定后，改为**清单覆盖**校验（更接近发布真实需求）。

## 3. 新增守卫

- `tests/release-manifest-audit.php` **7 PASS**：
  - manifest 可解析、文件数 ≥2300；
  - 8 个关键新文件存在且 sha256 合法；
  - tests/components/database/docs 递归全部命中 manifest；
  - RELEASE 标识存在、manifest/RELEASE 不自冻结。

## 4. 结论

当前快照清单完整；后续新增文件只要按发布流程 `git add → snapshot → verify/release-check`，即可被本测试拦截漏登记。无运行时行为变更。
