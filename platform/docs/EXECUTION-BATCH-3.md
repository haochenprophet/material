# 最优执行方案 · 第三批（2026-11-28）

## 本批目标

按“先消除误导，再补上下文”的原则：

```text
UI-0061 询价对比页 → 统一到 /buyer/comparisons
UI-0137 物料图片页 → 增加 listing/审核/规格书上下文
```

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| UI-0061 询价总览 | DONE | `/quotes/compare` 不再把未含税最低单价叫“最优价”；行级跳 `/buyer/comparisons`；含税/授标只保留唯一主页面 |
| UI-0137 物料图片上下文 | DONE | `/seller/images` 增加 listing 状态、审核反馈、商品详情、规格书查看/下载 |

## 验收

```text
wave5-pages：   20 PASS
seller-listings：7 PASS
a11y：           92 PASS
```

## 边界

- 本批只读展示与导航收敛，无新表、无迁移；
- 不删除 `/quotes/compare` 路由，避免旧链接 404；
- 比价/授标权威页面保持 `/buyer/comparisons`；
- 规格书入口复用 `/p/{id}/datasheet`，不在图片页重复实现文件上传。

## 下一批

- UI-0661 供应商评分卡；
- UI-0631 IQC 来料检验真实数据；
- UI-0691 质量分析；
- 对账异常 → 问题中心/结算异议。
