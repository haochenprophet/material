# 实时网关（AUT-2208）

`RealtimeGateway`：

- 频道订阅/退订；
- 发布事件与序号；
- 投递订阅者；
- 按序号回放；
- SSE 帧输出（EventSource fallback）；
- 空频道/事件拒绝。

边界：当前是内存网关 + SSE 语义，不是已部署 WebSocket 服务；生产需 WebSocket/Redis Pub/Sub。

测试：`tests/realtime-gateway.php` 13 PASS。
