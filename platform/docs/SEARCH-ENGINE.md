# 搜索系统（AUT-275）

`SearchRankingEngine`：

- 文档索引（id/title/body/tags/meta）；
- 中文 bigram + 空格/标点分词；
- 标题 5 分、正文 1 分、标签 3 分；
- 状态/元数据过滤；
- 摘要片段；
- 前缀建议；
- 非法索引/缺 id 拒绝。

边界：内存排序，不替代 OpenSearch；索引持久化/增量同步由 EnterpriseSearchIndexer 后续接入。

测试：`tests/search-ranking.php` 14 PASS。
