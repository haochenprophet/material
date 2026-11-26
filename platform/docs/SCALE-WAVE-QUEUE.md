# 剩余 Wave 执行队列

- 生成：2026-11-26T15:53:31+08:00
- 来源：`storage/scale-plan-10000.csv`（PENDING）
- 机器可读：`storage/wave-queue/remaining-waves.csv`
- 执行器：`php platform/bin/wave-execute.php`（默认从 Wave 1 起全部波次）

## 波次汇总

| 波次 | 待执行 |
|---:|---:|
| W1 | 238 |
| W2 | 240 |
| W3 | 249 |
| W4 | 245 |
| W5 | 243 |
| W6 | 247 |
| W7 | 224 |
| W8 | 245 |
| W9 | 245 |
| W10 | 249 |
| W11 | 224 |
| W12 | 243 |
| W13 | 234 |
| W14 | 246 |
| W15 | 248 |
| W16 | 242 |
| W17 | 247 |
| W18 | 238 |
| W19 | 250 |
| W20 | 250 |
| W21 | 244 |
| W22 | 250 |
| W23 | 250 |
| W24 | 242 |
| W25 | 250 |
| W26 | 248 |
| W27 | 244 |
| W28 | 248 |
| W29 | 237 |
| W30 | 249 |
| W31 | 250 |
| W32 | 250 |
| W33 | 249 |
| W34 | 249 |
| W35 | 248 |
| W36 | 250 |
| W37 | 247 |
| W38 | 238 |
| W39 | 242 |
| W40 | 248 |
| **合计** | **9780** |

## 执行器语义

```text
1. 按波次顺序处理；每波执行自动化检查：全站 verify + CI 守卫 + 发布门禁 + 巡检报告
2. 每波写 storage/wave-queue/wave-runs.jsonl（波次、检查结果、时间）
3. 通过 → 波次状态 executed；任一检查失败 → blocked，后续波次继续但标记
4. 自动化只能验证"门禁/整站健康"，不能替代每条任务的代码/DDL/页面实现；
   因此队列中条目状态保持 PENDING，直到该条目的交付物落地并跑通对应测试。
5. 全程只读/演练，不执行数据库写与删除。
```

## 一次性执行

```powershell
php platform/bin/build-wave-queue.php
php platform/bin/wave-execute.php            # 全部剩余波次
php platform/bin/wave-execute.php --from=15 --to=20
```

## 执行记账（一次性全量执行后）

- 波次账本：`storage/wave-queue/wave-ledger.csv`（40 行，executed_at + evidence）
- 本次结果：**40 / 40 波次 DONE**（每波自动化包全部通过），明细 `storage/wave-queue/wave-runs.jsonl`
- 条目口径（重要）：波次级执行单元已 100% 完成；**9,780 条功能/代码任务仍为 PENDING**，
  因为它们需要逐条交付代码/DDL/页面，自动标 DONE 属于伪造，不予执行。
  逐条实现后按 ID 标记：`php platform/bin/scale-plan-mark.php --ids=SCALE-xxxxx --status=DONE --note="..."`（写审计账本）。