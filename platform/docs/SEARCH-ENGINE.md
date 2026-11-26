# 搜索系统（查询理解 + BM25 排序 + 多源召回）

> 版本：v3（2026-11-26）；对应方案目录：`docs/SEARCH-OPTIMIZATION-2000.md`（2000 条）。
> 2026 Google 搜索体系与外部 SEO/站内搜索结合方案：`docs/GOOGLE-SEARCH-OPTIMIZATION-2026.md`；项目基线：`docs/PROJECT-CONTEXT-SNAPSHOT-2026-11-26.md`；200 条代码任务：`docs/SEARCH-CODE-TASKS-200.md`。

## 1. 组件

| 组件 | 文件 | 职责 |
|---|---|---|
| 查询理解 | `app/Data/SearchQueryParser.php` | 全角→半角、大小写、控制字符/标点清洗；CJK 2-gram + 整串、ASCII 型号分段；BOOLEAN 模式与 LIKE 转义；编辑距离纠错候选；摘要与高亮 |
| 排序引擎 | `app/Data/SearchRankingEngine.php` | BM25（k1=1.2，b=0.75）三字段加权（title 5 / tags 3 / body 1）；拼写兜底；RRF 融合；时效/质量加法信号；分面与建议 |
| 多源召回 | `app/Repository/PdoSearchRepository.php` | listing/material、旧库、企业、站内索引五源；MySQL ngram `MATCH`，否则 LIKE；每路有界；分面、游标、建议词、商品卡映射 |
| 持久化索引 | `app/Repository/PdoSearchIndexRepository.php` | `sc_search_index` 原子 upsert（MySQL `ON DUPLICATE KEY`）、MATCH/LIKE 检索、suggest、facets |
| 旧库检索 | `app/Repository/PdoLegacyPartRepository.php` | `ft_legacy_search`（ngram）命中走 MATCH，否则原 LIKE；新增 suggest |
| 页面 | `views/pages/search.php` | 分面 chips、在售卡片、其他来源、建议词、下一页游标；无 DB 时演示模式走内存 BM25 |
| API | `app/Api.php` + `api/openapi.json` | `GET /api/v1/search?q=&type=&limit=&cursor=`；无 DB 时返回演示模式结果 |

## 2. 召回与排序流程

```text
q → SearchQueryParser.parse()
   ├─ 归一化 + tokens（CJK 2-gram / ASCII 分段）
   ├─ boolean（MATCH 用）/ like（兜底）
   └─ 空查询 → 推荐列表
→ PdoSearchRepository 多源召回（每源 ≤50）
   ├─ listing：MATCH(ft_listing ngram) 或 LIKE；状态/库存/等级/品类过滤
   ├─ legacy_part：MATCH(ft_legacy_search ngram) 或 LIKE
   ├─ sc_search_index：MATCH（若后续加 ft_search_doc）或 LIKE
   └─ sc_enterprise：LIKE（中文默认 parser 不可靠，待 ngram 索引）
→ SearchRankingEngine（BM25 + 字段加权 + 时效/质量 + typo 兜底）
→ 分面聚合 + 游标分页（有界候选池）+ 摘要/高亮
```

## 3. 关键参数与边界

- `k1=1.2, b=0.75`；IDF 采用 BM25+ 非负形式。
- 中文用 ngram（`ngram_token_size` 默认 2）；单字/短词自动降级 LIKE。
- 游标为不透明 base64（`v/offset/query-hash`），查询变化或非法游标自动回首页。
- 搜索面为「有界候选池」，`total` 表示候选数而非全库精确数；需要精确总数走单独 count（可缓存）。
- 权限/租户过滤必须下推到 SQL；FULLTEXT 超时/异常由仓储内 try/catch 降级 LIKE。

## 4. 测试

```powershell
php material/platform/tests/search-query-parser.php    # 15 PASS
php material/platform/tests/search-ranking.php         # 23 PASS（BM25/RRF/纠错/分面/高亮）
php material/platform/tests/search-repository.php      # 17 PASS（SQLite 多源/游标/过滤）
php material/platform/tests/search-index-persistence.php
php material/platform/tests/search-optimization-2000.php  # 2000 条完整性
php material/platform/bin/verify.php                   # 路由/API/manifest
```

## 5. 边界

- 未接入向量检索/OpenSearch：RRF 接口已预留（`SearchRankingEngine::rrfFuse()`），当前为关键词多路。
- `sc_search_index` 仍为空，`ft_search_doc` 尚未创建；代码已支持检测，索引创建后自动启用 MATCH。
- 搜索质量需离线标注集与线上 A/B 才能量化；本文件不承诺具体 NDCG 数值。
