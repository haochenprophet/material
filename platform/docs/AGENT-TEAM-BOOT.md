# 智能体团队持久化与自动加载

## 保存了什么

| 内容 | 路径 |
|---|---|
| 机器可读团队配置 | [agent-team.json](../config/agent-team.json) |
| 30 个 Agent 花名册 | [AGENT-TEAM-REGISTRY.md](AGENT-TEAM-REGISTRY.md) |
| 30 个上下文胶囊 | [docs/agents/](agents/) |
| 启动/校验 CLI | [agent-team-boot.php](../bin/agent-team-boot.php) |
| 注册表测试 | [agent-team-registry.php](../tests/agent-team-registry.php) |
| DSH profile 配置备份 | [dsh-profile/](../config/dsh-profile/) |

每个胶囊保存：

```text
name / title / category / last_known_status
model route
mission
持久产物
验证入口
文件边界
启动提示词
交接约束
```

胶囊是**可执行上下文**，不是模型隐藏推理记录；原始隐藏推理无法导出，但任务、产出、边界、验证方式和启动提示已完整保存。

## 下次启动如何自动加载

根 Agent 在新开发/优化任务开始时执行：

```powershell
php material/platform/bin/agent-team-boot.php --validate
php material/platform/bin/agent-team-boot.php --plan --json
```

第二条命令输出按 `launch_policy.waves` 分批的 Agent 列表。根 Agent 按 wave 调用 `subagent`，每个 Agent 使用注册表中的 `spawn_prompt`。

## 启动策略

```text
30 个 Agent
6 个/批
默认 provider: deepseek-account
model: deepseek-flash
reasoning: high
auto_load: true
root_only: true
child_must_not_spawn: true
```

## 递归保护

- 只有根 Agent 可以启动整个团队；
- 子 Agent 看到本文件时不得再次启动全团队；
- 避免 30 × 30 递归 spawn；
- 重任务启动全团队，问答/单文件小改可只启动相关 Agent；
- 用户明确“启动所有智能体”时必须全量启动。

## 安全边界

- 数据库 `DELETE/TRUNCATE/DROP/ALTER DROP` 仍需人工确认；
- 注册表不保存 API Key、密码和令牌；
- DSH profile 备份只保存配置结构，不保存凭据值；
- Agent 写入范围由 `scope_hint` 声明，共享文件由 Lead 合并。
