# 企业物料流程（物料 / 替代料 / 申请 / 采购 / 签核）

## 链路

```text
物料主数据 sc_material
  → 替代料 sc_alternative
  → 物料申请 sc_material_request
  → 签核 sc_material_approval
  → 采购 sc_material_procurement
```

## 状态

```text
申请：submitted → approved / rejected → ordered → received
采购：ordered → received / cancelled
签核：pending → approved / rejected
```

## 页面

```text
/enterprise/materials
```

- 物料搜索
- 替代料查看
- 物料申请
- 待签核队列（批准/驳回）
- 已批准申请生成采购单

## 规则

- 只有 `submitted` 可签核；
- 只有 `approved` 可采购；
- 采购金额 = 数量 × 单价；
- 申请号唯一；
- 所有写操作需登录 + CSRF；
- 不执行数据库删除。

## 测试

`tests/enterprise-material-flow.php`：12 PASS。
