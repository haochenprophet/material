# 人工决策记录（2026-11-25）

| 项目 | 用户选择 | 执行结果 |
|---|---|---|
| 真实支付/清算 | **保持 sandbox** | 不接真实资金；AUTO-042 ACCEPTED |
| 商家/LCSC 数据 | **继续 legacy + demo** | 不接真实商家/LCSC 授权数据；AUTO-043/044 ACCEPTED |
| 生产 MySQL/部署 | **不做生产变更** | 保留预发 runbook/备份演练；AUTO-045 ACCEPTED |
| 监控/安全/KYC | **暂缓外部接入** | 保留本地日志/权限；AUTO-046/047/048 ACCEPTED |
| GitHub 推送 | **能连就推，连不上跳过** | AUTO-049 SKIP；本地 commit/tag 保留 |
| 真机 | 已接受 CDP 390 仿真替代 | AUTO-041 DONE |
| 数据版权 | 使用 legacy/demo + 公开类目结构 | AUTO-037 ACCEPTED |

## 当前队列

```text
总任务：50
DONE：40
ACCEPTED：9
HUMAN：1（AUTO-049 GitHub 推送）
PENDING：0
```

## 边界

ACCEPTED 表示已按用户默认决策接受替代方案，**不等于真实生产能力已完成**。
真实支付/商家/生产部署/授权数据仍是生产 NO-GO 项，详见 `HUMAN-INTERVENTION.md`。
