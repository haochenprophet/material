# 运维 Runbook（AUT-218）

## 1. 服务不可用

```powershell
php platform/bin/failure-drill.php
php platform/bin/capacity-report.php
php platform/bin/verify.php
```

- 检查 PHP/DB/磁盘/备份；
- 切只读/降级；
- 必要时按 `rollback-plan.php` 回滚；
- 不删除数据。

## 2. 数据库连接失败

1. 检查 MySQL 进程/端口/账号；
2. `db-live.php`、`data-validate.php`；
3. 只读模式；
4. 恢复备份需人工确认。

## 3. 磁盘不足

```powershell
php platform/bin/capacity-report.php
```

- 查看 Top 表与文件存储；
- 清理需人工确认，不自动删除；
- 扩容/归档。

## 4. Outbox 失败堆积

- 检查 `integration_outbox failed`；
- 修复消费者后重新 claim；
- 死信人工重放；
- 不直接改业务表。

## 5. 消息/通知积压

- 检查 `sc_message`、`sc_followup_notification`、`sc_service_ticket`；
- 限流/降级；
- 扩容消费者。

## 6. 文件存储异常

- `storage/files` 权限/空间；
- 下载审计；
- 不删除物理文件，先隔离。

## 7. 安全事件

- 保留审计链；
- 禁用账号/Token；
- 不删除日志；
- 按合规流程上报。

## 8. 回滚

```powershell
php platform/bin/rollback-plan.php
```

- 只读生成计划；
- 必须人工确认；
- 回滚后跑 verify/release-check。

## 9. 值班记录

- 时间、影响、操作、证据、恢复时间；
- 复盘进入 `AUTONOMOUS-LOOP-LOG.md`。
