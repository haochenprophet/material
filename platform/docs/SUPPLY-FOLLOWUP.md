# 供应链跟单跟料（AUT-1401–1400）

## 全流程

```text
备料 material_ready
→ 生产 production
→ 运输 transport
→ 物流 logistics
→ 交付 delivery
→ 检验 inspection
→ 付款 payment
→ 关闭 closed
```

## 自动通知

每次建立/推进阶段，自动生成：

- 供应商通知
- 采购/买家通知
- 平台通知

站内通知落 `sc_followup_notification`，状态 `sent`；页面展示。

## 页面

```text
/enterprise/followup
```

- 建立跟单（物料/供应商/采购单）
- 跟单列表、阶段、逾期
- 阶段推进
- 事件时间线
- 自动通知列表

## 时效

```text
备料 24h / 生产 72h / 运输 24h / 物流 48h
交付 24h / 检验 24h / 付款 72h
```

逾期在列表中标记。

## 边界

- 通知为平台内通知；外部短信/邮件/微信需接适配器。
- 供应商用户绑定后可直接进入消息中心。
- 不执行数据库删除。

测试：`tests/supply-followup.php` 12 PASS。
