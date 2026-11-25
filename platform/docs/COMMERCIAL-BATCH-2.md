# 商业规模化执行批次 2

## 新增完成（累计 13 / 1,000）

| 任务 | 内容 | 证据 |
|---|---|---|
| COM-0103 | 角色权限 | 成员角色白名单/重复成员幂等/状态更新 |
| COM-0106 | 企业认证 | pending→active 审核激活 |
| COM-0407 | SEO/结构化数据 | 企业详情 JSON-LD；sitemap.xml |
| COM-0501 | 注册/入驻 | `createPending` 企业入驻基线 |
| COM-0502 | 认证状态 | `setStatus` 审核/暂停/关闭 |

## 新增代码能力

- `createPending`：企业入驻（pending）
- `setStatus`：审核激活/暂停/关闭
- `findByCode`：企业编码查询
- 成员角色与状态
- 企业指标 upsert
- 企业详情 JSON-LD
- `/enterprises/sitemap.xml`：企业公开 URL sitemap
- 测试：enterprise-scale 17 PASS

## 队列

```text
DONE 13 / PENDING 987
```

## 非阻塞

10 万/100 万真实数据导入、生产压测仍 OUT_OF_SCOPE，不影响队列。
