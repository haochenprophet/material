# 代码审计最终报告 · 2026-11-27

- 仓库：`E:\patent-sys\material`
- 分支：`ai-test`
- 版本：`3.44.0`
- 审计方式：自动循环 + 每轮修复 + 全量测试/发布门禁
- 轮次：F-001 ~ F-099
- 约束：未执行任何数据库删除、DDL 或 DML

## 1. 总体指标

```text
code-audit files=607
lint_fail=0
findings=61
accepted=37
critical=0
high=0
medium=0
low=24
```

```text
verify.php：1,110 PASS / 0 FAIL
release-check.php：READY
release-check 测试项：246
```

```text
搜索评测（19 条代理标注）：
NDCG@10 = 0.8934
MRR     = 0.8947
零结果率 = 10.53%
```

## 2. 已修复问题分类

### 安全

- Host 头注入 canonical/sitemap/JSON-LD
- 站内跳转反斜杠开放重定向
- Session 严格模式/仅 Cookie
- HTTPS 自动 Secure Cookie
- 登录失败限流 + 并发计数锁
- 登录未知账号计时侧信道（demo + DB）
- API Token 热路径写入节流
- API 请求体 1MB 上限
- API 固定窗口限流原子化
- CSP `object-src 'none'`
- 生产登录页隐藏 DB 测试账号
- 内部控制台路由权限（scale/account/finance statements/customers/suppliers/materials/leads/analytics/inventory/tasks/supply-chain）

### 搜索

- 过期 listing 从搜索/建议/详情/品类/店铺/sitemap 全链路移除
- 搜索游标绑定筛选条件
- 搜索结果 total/游标不再被 2×limit 截断
- 搜索筛选库存/质检只返回 listing
- 建议排除过期 listing
- 搜索缓存：首屏缓存、写后失效、并发击穿锁、过期清理

### SEO / 结构化数据

- Product：品牌、主图、评分聚合、成色、价格有效期、绝对 URL
- BreadcrumbList：绝对 URL
- 品类 CollectionPage：ItemList
- 企业 Organization：logo、绝对 URL
- 首页 Organization
- sitemap index + 商品/企业分片 + 缓存头
- 私有页面 noindex + 移出 sitemap
- 品类分页 canonical / 筛选页 noindex

### 数据库 / 并发

- 企业/店铺商品批量导入事务化
- 批量 upsert 去除重复查询
- 企业批量缓存失效一次
- 评论删除父计数回减、孤儿回复阻止
- 评论点赞并发唯一键幂等
- 私聊/企业/店铺商品并发唯一键冲突处理
- 信用重算 prepared + 聚合查询
- 搜索索引回填事务化
- 索引评审稿 083/084（未执行）

### 可观测性 / 工程

- AppLog + SafeIo 显式 I/O
- 缓存/告警/报告/限流状态原子写
- API fallback 异常日志
- code-audit `--gate`
- 发布测试补齐 storefront/comment-system
- key-rotation 篡改测试确定性

## 3. 数据库状态（只读检查）

```text
数据库对象：167（162 表 + 5 视图）
listing          = 199
material         = 199
legacy_part      = 25,267
sc_search_index  = 0
sc_enterprise    = 0
sc_search_event  = 不存在
```

### 待 DBA / 人工评审

```text
083  sc_search_index FULLTEXT     未执行
084  listing 搜索/生命周期索引     未执行
068  sc_search_event               未执行
回填 sc_search_index               等待 DDL
```

## 4. 明确暂缓

- `F-010` RfqEngine / InvoiceTaxEngine 大文件拆分：风险高，暂不硬拆。
- `F-008` SitemapBuilder 已抽取；Router 仍有部分 SEO 组合逻辑。
- `F-004` 数据库 DDL/回填：等待人工评审与备份/回滚流程。
- 3 个大文件 + 24 条 low（CLI/测试可选 I/O、`@`）保留在审计报告中。

## 5. 数据库删除政策

```text
默认拒绝任何 DELETE / TRUNCATE / DROP / ALTER ... DROP
需要：目标库表 + WHERE + 影响行数 + 备份 + SQL + 回滚 + 人工确认
本轮未执行任何数据库删除、DDL 或 DML
```

## 6. 结论

- 自动审计循环已完成 99 个编号问题。
- 当前代码审计无 critical/high/medium 未解决项。
- 全量 verify 与 release 门禁通过。
- 剩余事项集中在数据库 DDL/回填与高风险大文件重构，均需人工决策。

## 7. 停止记录（2026-11-27 10:00 Asia/Shanghai）

自动审计循环按计划停止，不再创建新的审计修复任务。

### 停止时验证

```text
verify.php        1,110 PASS / 0 FAIL
release-check     READY
code-audit gate   PASS
critical/high     0 / 0
medium            0
low               24
```

### 停止前追加的 UI 修复

用户反馈 `http://127.0.0.1:8095/` 页面 UI 异常，停止前已完成：

- 登录 POST 500：Router 旧版 `LoginThrottle` 调用已移除；
- 商品详情主图/缩略图撑破容器；
- 阶梯价表 720px 最小宽度撑出购买面板；
- 商城页 ready 状态保留 320px 空白；
- CSS/JS 资源缓存戳加入文件 mtime；
- 生产登录错误提示不再泄露测试密码；
- 新增 `tests/login-flow.php` 与 UI 布局断言。

详见 `docs/UI-FIX-2026-11-27.md`。

### 最终仓库状态

```text
分支        ai-test
最新 UI 提交 7324baa
工作区      clean
8095 服务   运行中（php -S，后台任务保持）
```

### 人工后续

```text
083 sc_search_index FULLTEXT
084 listing 搜索/生命周期索引
068 sc_search_event
sc_search_index 回填
F-010 大文件拆分
F-008 剩余 Router SEO 组合逻辑
```

以上均需人工 DBA/架构评审，未在自动循环中执行。
