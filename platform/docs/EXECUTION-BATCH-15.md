# 最优执行方案 · 第十五批（2026-11-28）

## 本批目标

在 IQC 详情中展示规格书 SHA/版本验真结果，避免“有文件但版本不对”。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| SpecVerificationService | DONE | 校验 datasheet 是否存在、SHA-256 是否匹配、版本是否满足期望 |
| QC 规格书验真 | DONE | 按物料关联文件中心 datasheet，展示 verified/missing/mismatch/outdated |
| 只读边界 | DONE | 不读外部证书、不做 OCR/签章，不修改文件 |

## 验真状态

```text
missing    缺少规格书/哈希
mismatch   SHA-256 与期望不一致
outdated   版本低于期望
verified   SHA 与版本匹配
```

## 验收

```text
spec-verification：6 PASS / 0 FAIL
QC 页面：200，无 500
```

## 边界

- 规格书文件来自 `sc_file` + `sc_file_object_link(role=datasheet)`；
- 历史 material_attachment 未回填；
- 无数据库迁移；
- 下一批接照片/检验项明细。

## 下一批

- 质检照片；
- 供应商绩效接质量/交付；
- 发票 additive schema；
- 继续 1000 条清单。
