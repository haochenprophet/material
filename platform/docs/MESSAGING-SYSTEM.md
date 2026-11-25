# 实时通信 / 消息中心（AUT-1101–1200）

## 功能

- 一对一私信；
- 一对多群组；
- 联系买家 / 联系卖家（填写用户 ID 建一对一）；
- 未读数、会话列表、消息增量轮询；
- 成员权限校验；
- 消息中心 `/messages`，聊天区每 3 秒轮询新消息。

## 数据库

```text
sc_conversation
sc_conversation_member
sc_message
```

## API

```text
GET /api/messages/poll?c=<conversation_id>&after=<last_id>
```

需登录，返回该用户可见的新消息。

## 规则

- 只有会话成员可读写；
- 一对一按用户 ID 去重；
- 群聊至少 2 名成员；
- 消息 1–4000 字；
- 发送后自动更新发送者已读位；
- 不执行数据库删除。

## 测试

`tests/messaging.php`：12 PASS。
