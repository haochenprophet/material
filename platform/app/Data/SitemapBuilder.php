<?php
declare(strict_types=1);

/** 生成 sitemap XML，隔离 Router 中的 SEO 输出逻辑。 */
final class SitemapBuilder
{
    private const STATIC_PATHS = ['/', '/shops', '/bom', '/enterprise', '/enterprises', '/merchant', '/projects', '/comments', '/accessibility'];

    public static function productSitemap(?PDO $pdo): string
    {
        $urls = self::STATIC_PATHS;
        foreach (MaterialCategory::slugs() as $slug) { $urls[] = '/category/' . $slug; }
        $lastmod = [];
        if ($pdo !== null) {
            try {
                $stmt = $pdo->query("SELECT id, updated_at, expires_at FROM listing WHERE status='listed' AND deleted_at IS NULL ORDER BY id LIMIT 50000");
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) !== false && strtotime((string) $row['expires_at']) <= time()) {
                        continue;
                    }
                    $url = '/p/p' . (string) (int) $row['id'];
                    $urls[] = $url;
                    if (!empty($row['updated_at'])) { $lastmod[$url] = (string) $row['updated_at']; }
                }
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
            }
        }
        return self::xml(array_values(array_unique($urls)), $lastmod);
    }

    /** 静态页 + 品类页，供 sitemap index 拆分使用。 */
    public static function pageSitemap(): string
    {
        $urls = self::STATIC_PATHS;
        foreach (MaterialCategory::slugs() as $slug) { $urls[] = '/category/' . $slug; }
        return self::xml($urls);
    }

    /** 单页商品 sitemap，最多 50000 URL。 */
    public static function productChunk(?PDO $pdo, int $page = 1, int $perPage = 50000): string
    {
        $page = max(1, $page);
        $perPage = max(1, min(50000, $perPage));
        $urls = [];
        $lastmod = [];
        if ($pdo !== null) {
            try {
                $offset = ($page - 1) * $perPage;
                $stmt = $pdo->prepare("SELECT id, updated_at, expires_at FROM listing WHERE status='listed' AND deleted_at IS NULL AND (expires_at IS NULL OR expires_at > ?) ORDER BY id LIMIT {$perPage} OFFSET {$offset}");
                $stmt->execute([date('Y-m-d H:i:s')]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $url = '/p/p' . (string) (int) $row['id'];
                    $urls[] = $url;
                    if (!empty($row['updated_at'])) { $lastmod[$url] = (string) $row['updated_at']; }
                }
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
            }
        }
        return self::xml($urls, $lastmod);
    }

    /** sitemap 索引：页面、商品分片、企业。 */
    public static function sitemapIndex(?PDO $pdo, int $perPage = 50000): string
    {
        $perPage = max(1, min(50000, $perPage));
        $count = 0;
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM listing WHERE status='listed' AND deleted_at IS NULL AND (expires_at IS NULL OR expires_at > ?)");
                $stmt->execute([date('Y-m-d H:i:s')]);
                $count = (int) $stmt->fetchColumn();
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
            }
        }
        $chunks = max(1, (int) ceil($count / $perPage));
        $enterpriseCount = 0;
        if ($pdo !== null) {
            try {
                $enterpriseCount = (int) $pdo->query("SELECT COUNT(*) FROM sc_enterprise WHERE status='active'")->fetchColumn();
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
            }
        }
        $enterpriseChunks = max(1, (int) ceil($enterpriseCount / $perPage));
        $entries = ['/sitemaps/pages.xml'];
        for ($i = 1; $i <= $chunks; $i++) { $entries[] = '/sitemaps/products-' . $i . '.xml'; }
        for ($i = 1; $i <= $enterpriseChunks; $i++) { $entries[] = '/sitemaps/enterprises-' . $i . '.xml'; }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
        foreach ($entries as $url) {
            $xml .= '  <sitemap><loc>' . CuiHtml::e(Cui::absoluteUrl($url)) . '</loc></sitemap>' . PHP_EOL;
        }
        return $xml . '</sitemapindex>';
    }

    public static function enterpriseSitemap(?PDO $pdo): string
    {
        return self::enterpriseChunk($pdo, 1, 50000);
    }

    /** 单页企业 sitemap，最多 50000 URL。 */
    public static function enterpriseChunk(?PDO $pdo, int $page = 1, int $perPage = 50000): string
    {
        $page = max(1, $page);
        $perPage = max(1, min(50000, $perPage));
        $urls = [];
        $lastmod = [];
        if ($pdo !== null) {
            try {
                $offset = ($page - 1) * $perPage;
                $stmt = $pdo->query("SELECT id, updated_at FROM sc_enterprise WHERE status='active' ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}");
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $e) {
                    $url = '/enterprises/' . (int) ($e['id'] ?? 0);
                    $urls[] = $url;
                    if (!empty($e['updated_at'])) { $lastmod[$url] = (string) $e['updated_at']; }
                }
            } catch (Throwable $e) {
                AppLog::warning(__FILE__, $e);
            }
        }
        return self::xml($urls, $lastmod);
    }

    /** @param list<string> $urls @param array<string,string> $lastmod */
    public static function xml(array $urls, array $lastmod = []): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . PHP_EOL;
        foreach ($urls as $u) {
            $lm = $lastmod[$u] ?? '';
            $xml .= '  <url><loc>' . CuiHtml::e(Cui::absoluteUrl($u)) . '</loc>';
            if ($lm !== '') {
                $ts = strtotime($lm);
                if ($ts !== false) { $xml .= '<lastmod>' . date('c', $ts) . '</lastmod>'; }
            }
            $xml .= '</url>' . PHP_EOL;
        }
        return $xml . '</urlset>';
    }
}
