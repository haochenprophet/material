# 推荐埋点（AUT-2218）

新增：

- `052_recommendation_events.sql`：`sc_recommendation_event`；
- `PdoRecommendationEventRepository`：曝光/点击/转化、CTR、热门实体、用户历史。

能力：

```text
impression / click / convert
算法与分数
CTR
Top 实体
用户历史
参数校验
```

测试：`tests/recommendation-events.php` 13 PASS。
