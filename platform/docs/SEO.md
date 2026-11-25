# SEO 优化（AUT-186）

已实现：

- canonical URL
- `og:type/site_name/title/description/url`
- `twitter:card`
- robots meta
- `robots.txt`
- 全站 `sitemap.xml`（静态页 + 品类）
- 企业 sitemap 保留
- 结构化数据（企业详情 JSON-LD）
- 移动 viewport
- 单一 h1/标题层级

验证：

```text
/seo.php → 10 PASS
/sitemap.xml → 200
/robots.txt → 200
```
