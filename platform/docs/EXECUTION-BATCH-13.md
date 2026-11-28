# 最优执行方案 · 第十三批（2026-11-28）

## 本批目标

修复文件关联的真实越权风险：任何卖家都应只能把文件关联到自己店铺的物料/listing。

## 已落地

| 条目 | 状态 | 说明 |
|---|---|---|
| FileLinkAccessPolicy | DONE | 管理员或对象所属店铺 org 成员才可关联；其他对象类型默认拒绝 |
| `/files` link_upload 接入 | DONE | 上传前校验对象存在与归属，失败记录 `file.link_denied` |
| 防任意 material/listing | DONE | 卖家不能把公开文件关联到他人商品伪造规格书 |
| 对象存在性 | DONE | 管理员也要校验对象存在，避免脏关联 |

## 授权规则

```text
admin              → 对象存在即可
seller/listing.create → material/listing 必须属于本店 org
其他对象类型       → 非管理员暂不开放
无企业/店铺归属    → 拒绝
```

## 验收

```text
file-link-access：8 PASS / 0 FAIL
file-management-e2e：111 PASS / 0 FAIL
```

## 边界

- 只做上传前授权，不改历史关联数据；
- 历史越权关联需人工审计，不自动删除；
- 管理员仍可跨店关联，但写审计；
- 未新增迁移。

## 下一批

- 文件关联撤销 UI（软移除）；
- 质检规格书验真；
- 发票 additive schema；
- 继续 1000 条清单。
