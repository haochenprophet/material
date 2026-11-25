# GitHub 推送状态

## 已尝试

| 时间 | 方式 | 结果 |
|---|---|---|
| 2026-11-25 | 直连 `https://github.com` | 连接被重置 |
| 2026-11-25 | GitHub 边缘 IP + 本地 CONNECT 代理 | 成功推送 0.59.0；后续 TLS 握手失败 |
| 2026-11-25 | 重试直连 | `RPC failed / connection reset` |

## 当前

```text
origin/ai       230f3de  (0.59.0)
origin/ai-test  e4052f4  (0.59.0)
本地 ai-test    v0.61.1+
```

本地提交/tag 完整保留。未伪造“已推送”。

## 人工动作

恢复网络/可用代理后执行：

```bash
git -C material push origin ai ai-test --tags
```

或由人工把本地 tag/commit 推到可达远端。
