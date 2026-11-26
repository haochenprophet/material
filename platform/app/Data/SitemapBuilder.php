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

    public static function enterpriseSitemap(?PDO $pdo): string
    {
        $items = [];
        if ($pdo !== null) {
            try { $items = (new PdoEnterpriseRepository($pdo))->publicDirectory('', '', '', '', null, 100)['items']; }
            catch (Throwable $e) { AppLog::warning(__FILE__, $e); }
        }
        $urls = [];
        $lastmod = [];
        foreach ($items as $e) {
            $url = '/enterprises/' . (int) ($e['id'] ?? 0);
            $urls[] = $url;
            if (!empty($e['updated_at'])) { $lastmod[$url] = (string) $e['updated_at']; }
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
