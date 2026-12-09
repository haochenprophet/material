# strict 部署注入与核验（G3/G4）

> 目标：让 `RND_GATE_STRICT` 在 CLI 与 FPM worker 中可注入、可核验、可回滚。
> 本项目**没有 .env 加载器**；只读取 `getenv`，因此必须由进程管理器注入。

## 1. PHP-FPM

```ini
; deploy/php-fpm-pool.conf（示例，不自动修改生产）
clear_env = no
env[RND_GATE_STRICT] = 1
```

- 修改后 `systemctl reload php-fpm`（或对应服务）使 worker 重建。
- 若保持 `clear_env = yes`，必须显式 `env[RND_GATE_STRICT]`，否则 worker 看不到。
- 多 pool/多版本需分别配置。

## 2. systemd（CLI/worker）

```ini
[Service]
Environment=RND_GATE_STRICT=1
```

`daemon-reload` + 重启服务；`systemctl show <svc> -p Environment` 核验。

## 3. 核验

```bash
php platform/bin/rnd-gate-strict-scan.php --status --json
```

- 输出 `strict=true/false`、`env_value`、`sapi`、`pid`；
- FPM 内可临时加只读调试路由/命令执行同一函数，确认 worker 实际值；
- 批量预扫：`php platform/bin/rnd-gate-strict-scan.php --json`。

## 4. 回滚

1. 移除 FPM/systemd 注入并 reload/restart；
2. `--status` 确认 `strict=false`；
3. 观察日志无新增 `严格门禁未通过`；
4. 已产生的 `npi_gate_blocked` 审计不可撤销，记录工单。

## 5. 限制

- 本文只给配置示例；不自动改 deploy 文件。
- 生效依赖具体部署拓扑，需运维在预发实测后签字。
- 审计补录/监控告警仍需 G4 后续实现。
