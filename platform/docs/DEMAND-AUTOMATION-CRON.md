# 需求中心自动化调度（cron）

## 1. 命令

```powershell
# 预演，不写业务数据
php platform/bin/demand-automation-schedule.php --buyer=7

# 执行，并把差异分派给触发人 1
php platform/bin/demand-automation-schedule.php --buyer=7 --execute --actor=1
```

参数：

| 参数 | 说明 |
|---|---|
| `--buyer` | 只同步该买家的支付核销；0/缺省为全局 |
| `--execute` | 实际执行；缺省为 dry-run |
| `--trigger` | 触发来源，默认 `cli` |
| `--actor` | 差异自动分派给该用户；0 为不分派 |

## 2. 建议周期

```text
每 5 分钟：dry-run 观察
每 15 分钟：--execute --actor=财务值班人
每日 01:00：全量对账 + 结算草稿
每日 09:00：催收扫描
```

## 3. 锁与幂等

- `sc_demand_automation_lock` 5 分钟租约；
- 同一时刻只允许一个运行；
- 运行结果写 `sc_demand_automation_run`；
- 开票、结算、催收都按账单/需求幂等；
- 锁表不可用时降级为可运行，仍保留运行审计。

## 4. 失败处理

- 运行失败写 `sc_demand_automation_run.status=failed`；
- 运营通知 `automation_failed`；
- 连续失败 ≥3 次升级为“自动化连续失败”告警；
- 财务页失败记录可一键“重试”；
- 差异超 24 小时自动通知；
- 不自动删除任何数据。

## 5. 监控

```text
最近运行状态/耗时
自动化失败数
平均耗时
跳过次数
差异池超时数
待开票数
待结算草稿数
```

财务页“自动化运行记录”直接显示：

```text
最近运行
成功
失败
平均耗时 / 跳过次数
```
