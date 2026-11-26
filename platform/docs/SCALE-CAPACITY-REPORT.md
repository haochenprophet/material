# 规模容量与 SLO 报表

- 生成：2026-11-26T17:30:44+08:00
- 健康度：**healthy**

## 计划进度

| 总数 | 完成 | 阻塞 | 进度 |
|---:|---:|---:|---:|
| 10000 | 5397 | 0 | 53.97% |

## 分片规划

| 实体 | 分片 | 键 | 单片行数 |
|---|---:|---|---:|
| enterprise | 4 | enterprise_id | 100,000 |
| material | 8 | material_id | 1,250,000 |
| listing | 8 | material_id | 3,750,000 |
| order | 16 | buyer_enterprise_id | 3,125,000 |

## 容量（3 副本）

| 集合 | 行数 | 模式 | GB |
|---|---:|---|---:|
| buyer | 100,000 | single_table | 0.41 |
| seller | 100,000 | single_table | 0.41 |
| merchant | 100,000 | single_table | 0.41 |
| enterprise | 100,000 | single_table | 0.41 |
| material | 10,000,000 | partitioned | 63.7 |
| listing | 30,000,000 | sharded | 105.61 |
| material_attr_index | 80,000,000 | sharded | 40.23 |
| order | 50,000,000 | sharded | 213.74 |

## SLO

| 服务 | 目标 | burn | 状态 |
|---|---:|---:|---|
| platform | 0.999 | 0.5 | healthy |

> 报表只读生成；告警处置见 `docs/ONCALL-RUNBOOK-SCALE.md`。
