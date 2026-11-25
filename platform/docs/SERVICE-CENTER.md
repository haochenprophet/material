# 客户服务平台（买家/卖家/商家/企业）

## 页面

```text
/support
```

## 服务对象

```text
buyer      买家服务
seller     卖家服务
merchant   商家服务
enterprise 企业服务
```

## 分类

```text
账号与认证 / 订单与合同 / 交付与物流 / 质量与售后
结算与发票 / 库存与预测 / 技术支持 / 其他
```

## SLA

```text
紧急 urgent：2 小时
高 high：8 小时
普通 normal：24 小时
低 low：72 小时
```

## 能力

- 提交工单
- 工单列表
- 工单详情
- 用户/客服回复
- 状态流转
- SLA 超时标记
- 汇总指标

## 数据

```text
sc_service_ticket
sc_service_reply
```

## 边界

- 当前为平台内工单；邮件/短信/电话接入需适配器。
- 客服工作台可扩展为按服务对象分派。
- 不执行数据库删除。

测试：`tests/service-ticket.php` 13 PASS。
