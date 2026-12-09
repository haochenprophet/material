# Store Overview API

只读店铺概况接口，按当前登录账号的店铺上下文返回。

## Endpoint

```http
GET /api/v1/store/overview
```

认证：登录会话 + `listing.view` 权限。

## Response

```json
{
  "ok": true,
  "generated_at": "2026-12-09T20:00:00+08:00",
  "store": {
    "id": 6,
    "name": "华强北工控优选",
    "slug": "hqb-industrial",
    "status": "active",
    "grade": "A",
    "score": 82,
    "review_count": 12,
    "response_hours": 12,
    "min_order_qty": 1,
    "service_tags": ["原厂渠道", "全检"],
    "shipping_policy": "48 小时内发货",
    "after_sales_policy": "7 天质量异议处理",
    "tagline": "工业连接器 · 原厂渠道",
    "announcement": "春节交期安排",
    "vacation_mode": 0,
    "vacation_note": "",
    "vacation_until": "",
    "low_stock_threshold": 10,
    "service_hours": "周一至周五 9:00-18:00",
    "service_phone": "13800000000"
  },
  "dashboard": {
    "listed": 99,
    "pending": 0,
    "rejected": 0,
    "draft": 0,
    "orders": 3,
    "pending_orders": 1,
    "reviews": 12
  },
  "finance": {
    "orders": 3,
    "gross": 1200.0,
    "commission": 60.0,
    "service_fee": 12.0,
    "net": 1128.0,
    "settle_pending": 400.0
  },
  "kyc": {
    "status": "verified",
    "legal_name": "示例企业",
    "reviewed_at": "2026-12-09 10:00:00"
  },
  "review_summary": {
    "total": 12,
    "average": 4.75,
    "distribution": {"5": 9, "4": 2, "3": 1, "2": 0, "1": 0}
  },
  "inventory_value": {
    "items": 99,
    "units": 12000,
    "value": 560000.0
  },
  "top_materials": [
    {
      "id": 101,
      "part_number": "RC0402-10K",
      "title": "0402 10K 电阻",
      "price": 0.01,
      "quantity": 50000,
      "review_count": 4,
      "avg_rating": 4.75
    }
  ],
  "orders": {
    "total": 3,
    "gmv": 1200.0,
    "paid": 800.0,
    "by_status": {"paid": 1, "completed": 2}
  },
  "after_sales": {
    "total": 0,
    "open": 0,
    "refunded": 0,
    "amount": 0.0,
    "by_status": {}
  },
  "fulfillment": {
    "shipments": 1,
    "in_transit": 0,
    "delivered": 1,
    "pending": 0,
    "by_status": {"delivered": 1}
  },
  "trend": [
    {"date": "2026-12-09", "label": "12-09", "count": 1, "amount": 400.0}
  ],
  "promotions": [],
  "announcements": [],
  "featured": []
}
```

## Errors

| HTTP | error | 说明 |
|---|---|---|
| 403 | forbidden | 无 listing.view 权限 |
| 403 | store_not_bound | 当前账号无店铺上下文 |
| 404 | store_not_found | 店铺不存在 |
| 500 | internal_error | 服务端异常 |

## 边界

- 只读，不修改订单、库存、售后、活动。
- 只返回当前店铺上下文，不跨店。
- 不返回买家姓名、电话、地址等敏感信息。
- 外部调用必须经过登录会话；不使用公开 API Key。
