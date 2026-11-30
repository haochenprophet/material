# 问题中心 / 供应链 / BOM 搜索引擎设计

日期：2026-12-01
目标：三个菜单从“页面内有数据”升级为“可按业务语义直接检索”，并接入全站统一搜索。

## 1. 问题中心

### 业务对象

```text
sc_issue               问题主单（编号、标题、描述、类型、优先级、SLA、来源）
sc_issue_5w2h          5W2H 根因/纠正/预防措施
sc_issue_note          处理备注
sc_issue_participant   参与人
sc_issue_watcher       关注人
```

### 搜索字段

- 问题编号；
- 标题；
- 描述；
- labels_json；
- queue_code；
- source_ref_id；
- 5W2H：what / why / where / root_cause / corrective_action；
- 备注 body。

### 可见范围

```text
reporter / assignee / active participant / watcher / admin
```

### 结果

```text
标题：问题标题
副标题：优先级 · 严重度 · 队列 · 状态 · 来源 / SLA
跳转：/issues/{id}
```

### 页面入口

```text
/issues、/issues/board、/issues/overview、/issues/trace、/issues/report
```

## 2. 供应链

### 业务对象

```text
sc_project            项目（名称/编号/负责人/阶段）
sc_inventory_summary  物料库存汇总（仓库/数量/预留/可用/价值）
sc_inventory_lot      库存批次（LOT/物料/仓库/数量/状态）
shipment              发货（发货单/承运商/运单号/状态）
```

### 搜索字段

- 项目名称/编号/负责人；
- 物料号/仓库；
- 批次号/物料名/仓库；
- 发货单号/运单号/承运商/状态。

### 可见范围

```text
admin（供应链控制台权限）
```

### 结果

```text
项目     /projects/{id}
库存     /inventory?part=...
批次     /inventory?part=...
发货     /buyer/orders?q=...
```

### 页面入口

```text
/supply-chain
/inventory
```

## 3. BOM

### 业务对象

```text
bom           BOM 主档（名称、版本、状态、项目、上传人）
bom_line      BOM 行（料号、品牌、数量、备注）
```

### 搜索字段

- BOM 名称/版本/状态；
- 关联项目名；
- 料号/品牌/行备注。

### 可见范围

```text
created_by 本人 + admin
```

### 结果

```text
标题：BOM 名称
副标题：项目 · 版本 · 状态
跳转：/bom/{id}
```

### 页面入口

```text
/bom
```

## 4. 持久化

BOM 上传成功后：

```text
BomUploadService 解析
→ BomPersistenceService 写入 bom / bom_line
→ 搜索引擎可检索
```

失败不阻断上传：只记 AppLog，页面仍展示本次会话解析结果。

## 5. 权限与安全

- 问题：参与关系过滤，不泄露他人问题；
- 供应链：admin 专属；
- BOM：上传人 + admin；
- 所有查询使用参数绑定；
- BOM 持久化只新增，不删除历史。

## 6. 验证

```text
问题 5W2H/参与人搜索
供应链项目/库存/批次/发货搜索
BOM 料号/项目搜索
全 scope 查询回归
```

测试：`tests/universal-search.php` 54 PASS。
