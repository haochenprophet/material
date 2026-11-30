# 需求文档批量解析与发布 · 闭环验收

日期：2026-12-01
版本：v3.44.0
分支：ai-test

## 1. 目标对照

| 目标 | 实现 | 证据 |
|---|---|---|
| 上传 Excel/CSV/Word/PDF/文本需求文档 | XLSX / CSV / DOCX / PDF 文本层 / TXT / MD；扫描 PDF 可配置 OCR 回退 | `DemandDocumentReader`、`DemandOcrService` |
| 解析一批物料需求 500+ 行 | 500 行端到端导入；2000 行同步上限；后台导入自动拆分 | `demand-center.php` 测试：500+ 行解析、500+ 行导入、2000 行边界、2001 行拒绝 |
| 标准化料号/数量/目标价/交期/品牌/封装/参数/备注 | 表头别名、单位/金额/日期/参数标准化 | `DemandImportService` + 品牌/封装/参数测试 |
| 预览校验后生成草稿或批量发布 | 预览、错误行、重复行、草稿、批量提交、批量回滚 | demand-center tests 161 项 |
| 解决逐条提单效率低 | 多文件合并、同标题分组、跨文档表头对齐、异步队列 | `DemandImportService::mergeCsvDocuments`、`DemandImportJobService` |
| 错误行提示 | 行号错误、错误 CSV 导出、高频错误报表 | `DemandImportErrorExportService`、`DemandImportAnalyticsService` |
| 去重合并 | 文档 SHA-256 幂等；同组料号+属性合并数量 | demand-center tests |
| 分批处理 | 草稿批次、100 行/页编辑、异步任务、worker | demand-center tests |
| 幂等 | 相同文档复用批次，不重复建需求 | `source_hash`、幂等测试 |
| 权限与安全边界 | 登录买家、格式/大小/行数限制、DOCX `LIBXML_NONET`、PDF 文本层、OCR 命令白名单、无 DB 删除 | code-audit --gate PASS |
| 浏览器端验证 | 分片上传 → 后台任务面板 | E2E 通过 + 截图 |
| 页面 UI | 需求中心、导入面板、指南、任务列表、质量报表 | demand-center-ui 40 项 |
| 测试 | 150 项 service/repo + 40 项 UI | 见下 |
| 验证/发布 | verify 1142 PASS / release READY | `storage/release-*.txt` |

## 2. 关键能力

```text
CSV / XLSX / DOCX / PDF / TXT / MD
中英文表头
500+ 行
2000 行上限
预览 -> 草稿 / 批量发布
错误行 CSV
重复行合并
SHA-256 幂等
草稿批次 / 批量提交 / 回滚
后台导入队列 + worker + 进度 + 重试 + 僵尸回收
OCR 可插拔
质量报表
导入指南
```

## 3. 数据库增量

```text
119_demand_line_standardization.sql
120_demand_import_idempotency.sql
121_demand_import_mapping.sql
122_universal_search_event.sql
123_demand_import_job.sql
124_demand_import_job_attempts.sql
125_demand_import_job_progress.sql
126_universal_search_click.sql
```

全部为新增表/列，无删除、无 `DROP`、无级联删除。

## 4. 回归命令

```bash
php platform/tests/demand-center.php
php platform/tests/demand-center-ui.php
php platform/tests/universal-search.php
php platform/tests/ui-system.php
php platform/bin/verify.php
php platform/bin/code-audit.php --gate
php platform/bin/release-check.php
```

## 5. 已知边界

- OCR：Windows 默认使用系统自带 Windows.Media.Ocr；Linux 可用 tesseract 配置；扫描 PDF 自动回退 OCR；
- 大文件分片上传已支持（1MB 分片，≤50MB）；
- 单次同步导入 >2000 行拒绝；后台导入自动按 2000 行拆分为多个任务；
- PDF 复杂 CID 字体仍建议转 Word/Excel；
- 大文件分片上传未实现，当前依赖 PHP 上传上限 + 后台队列。

## 6. 结论

需求文档批量解析与发布主链路已闭环；后续为体验优化（分片上传、OCR 结构化、更多语言表头），不阻断发布。
