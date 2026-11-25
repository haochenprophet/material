# 灰度与回滚（AUT-215）

## 回滚计划

```powershell
php platform/bin/rollback-plan.php
```

输出：

```text
当前分支/commit/tag
上一个 tag
回滚步骤
命令预览
executed=false
requires_human_confirmation=true
```

## 原则

- 只生成计划，不执行切换/删除。
- 回滚前先确认故障、备份、SHA-256。
- 在隔离实例验证回滚版本。
- 人工确认后切换发布目录/镜像。
- 回滚后必须跑 verify/release-check。

## 灰度建议

1. 先内测账号；
2. 5% 流量；
3. 25% / 50%；
4. 全量；
5. 任一步错误率/延迟异常即停止并回滚。

当前为只读脚本与流程基线，未接负载均衡/发布平台。
