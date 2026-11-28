# 最优执行方案 · 第五十四批（2026-11-28）

## 本批目标

IQC 录入时把规格书验真结果持久化，形成可追溯的质检证据。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| 105 字段 | DONE | spec_verified_status/file_key/revision/by/at |
| 自动验真 | DONE | IQC 创建后查 material datasheet 并 verify |
| 落库 | DONE | PdoQualityInspectionRepository::attachSpecVerification |
| 失败降级 | DONE | 验真失败不影响检验记录 |

## 迁移

```text
database/105_inspection_spec.sql
备份：storage/backups/mats_backup_20261128_202417.json
仅 ADD COLUMN，无删除；对象数仍 208
```

## 验收

```text
quality-inspection-persist：8 PASS / 0 FAIL
verify：1,138 PASS
release：READY
```

## 边界

- 验真只比较文件中心 datasheet 的 SHA/版本；
- 未关联 material 的检验不写 spec；
- 历史检验不回填；
- 无新表。

## 下一批

- 历史检验规格回填任务；
- 仓库/批次分配；
- 继续 1000 条清单。
