# 时间线功能发布清单

> 目标：把统一事件时间线从 `ai-test` 工作分支发布为可验收版本。
> 项目规则：不删除数据、不跳过门禁、不伪造测试结果。

## 1. 发布前

- [ ] 最新提交已在 `ai-test`，工作树干净；
- [ ] `git fetch origin` 成功；
- [ ] `git push origin ai-test` 成功；
- [ ] 全量 `php bin/release-check.php` 返回 `release: READY`；
- [ ] `tests/timeline.php` 全通过；
- [ ] `verify.php` 0 FAIL / 0 WARN；
- [ ] `release-manifest-audit` 全通过；
- [ ] `i18n_ui_residual` 全通过；
- [ ] 时间线 API 冒烟：
  - issue；
  - task；
  - store；
  - buyer；
  - merchant；
  - project；
- [ ] CSV 冒烟：
  - `/issues/{id}/trace.csv`；
  - `/task-center/task.csv?id=...`。

## 2. 版本

- 当前：`3.72.0` / `git-ai-test-v3.72.0`
- 时间线功能建议版本：`3.73.0`
- 需要更新：
  - `VERSION`
  - `RELEASE`
  - `README.md`
  - 相关验收文档
  - `manifest.json`（snapshot 生成，不手写）

## 3. 发布步骤

```powershell
# 1. 同步
git -C material fetch origin
git -C material merge --ff-only origin/ai-test

# 2. 最终门禁
php material/platform/bin/verify.php
php material/platform/bin/release-check.php

# 3. 版本
# 修改 VERSION / RELEASE 后：
git -C material add -A
php material/platform/bin/snapshot.php
git -C material add -A
git -C material commit -m "chore(release): v3.73.0 timeline"

# 4. 推送
git -C material push origin ai-test

# 5. 打 tag
php material/platform/bin/git-release.php
git -C material push origin ai-test-v3.73.0
```

## 4. 发布后

- [ ] 健康检查：`/health` 显示 `3.73.0`；
- [ ] `/issues/1/trace` 时间线可读；
- [ ] `/task-center/task?id=...` 时间线可读；
- [ ] `/seller/store` 店铺动态可见；
- [ ] `/supply-chain` 库存流水可见（有数据时）；
- [ ] `/api/v1/timeline/issue/1` 返回 `ok:true`；
- [ ] 移动端 390px 无横向溢出；
- [ ] 回滚路径：上一 tag `ai-test-v3.72.0`。

## 5. 已知边界

- 风控/质检为时点视图，不是完整审批事件流；
- 店铺/买家/卖家/商家为派生聚合；
- 库存流水基于 `sc_inventory_txn`，不是独立库存审计表；
- 附件不进入时间线摘要。
