# GitHub 推送规则（2026-11-25 更新）

## 规则

> **频次：每完成一批任务，集中 push 一次；不逐 commit push。**



`bin/push-if-available.php`：

```text
能连接 GitHub  → git push origin ai ai-test --tags
不能连接       → SKIP，退出 0，不阻塞队列
连接可达但 push 失败 → 报错，需人工处理
```

判断：

- `https://github.com` HTTP 可访问（2xx/3xx）才 push
- 当前检查 `github_http: 0` → SKIP
- 不伪造“已推送”
- 本地 commit/tag 始终保留

## 当前结果

```text
SKIP: GitHub 不可达
AUTO-049 → SKIP
```

## 手工推送

网络恢复后：

```bash
git -C material push origin ai ai-test --tags
```
