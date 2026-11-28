# 最优执行方案 · 第五十五批（2026-11-28）

## 用户问题

文件点击预览后进入 PDF 预览页，没有关闭按钮，无法返回上一界面。

## 修复

| 条目 | 状态 | 说明 |
|---|---|---|
| 页头关闭 | DONE | 预览页 actions 增加「✕ 关闭预览」 |
| PDF 内吸顶关闭 | DONE | PDF iframe 上方 sticky 关闭按钮 |
| 返回逻辑 | DONE | 同源 referrer + history.back；失败回退 /files |
| 键盘 | DONE | Esc 关闭 |
| 无 JS 降级 | DONE | 回退链接 /files |

## 验收

```text
/files/view?key=...：200
关闭按钮渲染：4 处
verify：待跑
release：待跑
```

## 边界

- 关闭优先返回上一页；直接打开预览时回文件管理；
- 不改变预览权限、不写库；
- 无迁移。
