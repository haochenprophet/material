<?php
declare(strict_types=1);

/**
 * 网站页面审计：对 HTML/响应头做只读检查，输出通过/失败/人工项与分数。
 * 结果可直接交给 WebsiteOptimization50000::planForAudit() 映射为落地方案。
 * 不访问数据库、不修改页面。
 */
final class WebsiteAuditEngine
{
    /**
     * @param array<string,string> $headers 响应头（键大小写不敏感）
     * @return array<string,mixed>
     */
    public function audit(string $html, array $headers = [], string $surface = ''): array
    {
        $headers = array_change_key_case($headers, CASE_LOWER);
        $auto = $this->autoResults($html, $headers, $surface);
        $checks = [];
        $failed = [];
        $passed = [];
        $weighted = 0.0;
        $weightSum = 0.0;
        $manual = [];
        foreach (WebsiteOptimizationChecks::data() as $check) {
            $code = $check['code'];
            if (isset($auto[$code])) {
                $r = $auto[$code];
                $status = $r['pass'] ? 'pass' : 'fail';
                if ($r['pass']) {
                    $passed[] = $code;
                } else {
                    $failed[] = $code;
                }
                $weighted += ((int) $check['weight']) * (float) $r['score'];
                $weightSum += (int) $check['weight'];
                $checks[$code] = [
                    'label' => $check['label'],
                    'theme' => $check['theme'],
                    'status' => $status,
                    'score' => $r['score'],
                    'detail' => $r['detail'],
                    'audit' => $check['audit'],
                ];
            } else {
                $manual[] = $code;
                $checks[$code] = [
                    'label' => $check['label'],
                    'theme' => $check['theme'],
                    'status' => 'manual',
                    'score' => null,
                    'detail' => '需人工/实验验证',
                    'audit' => $check['audit'],
                ];
            }
        }
        $score = $weightSum > 0 ? round($weighted / $weightSum, 4) : null;
        return [
            'surface' => $surface,
            'score' => $score,
            'auto_count' => count($auto),
            'manual_count' => count($manual),
            'failed' => array_values(array_unique($failed)),
            'passed' => array_values(array_unique($passed)),
            'manual' => array_values(array_unique($manual)),
            'checks' => $checks,
            'html_bytes' => strlen($html),
            'audited_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public function auditFile(string $path, string $surface = ''): array
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException('文件不存在: ' . $path);
        }
        return $this->audit((string) file_get_contents($path), [], $surface);
    }

    /** @return array<string,mixed> */
    public function auditUrl(string $url, string $surface = ''): array
    {
        $target = parse_url($url);
        $base = parse_url(APP_BASE_URL);
        $allowed = ['127.0.0.1', 'localhost', (string) ($base['host'] ?? '')];
        $host = (string) ($target['host'] ?? '');
        if ($host === '' || !in_array($host, $allowed, true)) {
            throw new InvalidArgumentException('只允许审计本站/本地地址: ' . $host);
        }
        $context = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true, 'header' => "User-Agent: WebsiteAudit/1.0\r\n"]]);
        $html = @file_get_contents($url, false, $context);
        $headers = [];
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) {
                $pos = strpos($line, ':');
                if ($pos !== false) {
                    $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                }
            }
        }
        if ($html === false) {
            throw new RuntimeException('抓取失败: ' . $url);
        }
        return $this->audit($html, $headers, $surface);
    }

    /**
     * @param array<string,string> $headers
     * @return array<string,array{pass:bool,score:float,detail:string}>
     */
    private function autoResults(string $html, array $headers, string $surface): array
    {
        $title = $this->first('/<title[^>]*>(.*?)<\/title>/is', $html);
        $desc = $this->metaContent($html, 'description');
        $canonical = preg_match('/<link[^>]+rel=["\']canonical["\'][^>]*>/i', $html) === 1;
        $h1 = preg_match_all('/<h1\b/i', $html);
        $h2 = preg_match_all('/<h2\b/i', $html);
        $imgs = preg_match_all('/<img\b[^>]*>/i', $html);
        $imgTags = $this->tags($html, 'img');
        $altOk = 0;
        foreach ($imgTags as $tag) {
            if (preg_match('/\balt\s*=\s*["\'][^"\']*["\']/i', $tag) === 1) {
                $altOk++;
            }
        }
        $lazy = 0;
        foreach ($imgTags as $tag) {
            if (preg_match('/\bloading\s*=\s*["\']lazy["\']/i', $tag) === 1) {
                $lazy++;
            }
        }
        $viewport = $this->metaContent($html, 'viewport');
        $lang = preg_match('/<html\b[^>]*\blang\s*=\s*["\'][^"\']+["\']/i', $html) === 1;
        $og = 0;
        foreach (['og:title', 'og:description', 'og:url', 'og:image'] as $prop) {
            if (preg_match('/<meta[^>]+property=["\']' . preg_quote($prop, '/') . '["\'][^>]*>/i', $html) === 1) {
                $og++;
            }
        }
        $jsonLd = preg_match('/<script[^>]+type=["\']application\/ld\+json["\']/i', $html) === 1;
        $robots = $this->metaContent($html, 'robots');
        $inputs = $this->tags($html, 'input');
        $inputTotal = 0;
        $inputLabeled = 0;
        foreach ($inputs as $tag) {
            if (preg_match('/\btype\s*=\s*["\'](?:hidden|submit|button|reset)["\']/i', $tag) === 1) {
                continue;
            }
            $inputTotal++;
            if (preg_match('/\baria-label\s*=\s*["\'][^"\']+["\']/i', $tag) === 1 || preg_match('/\bid\s*=\s*["\']([^"\']+)["\']/i', $tag, $m) === 1 && preg_match('/<label[^>]+for=["\']' . preg_quote($m[1], '/') . '["\']/i', $html) === 1) {
                $inputLabeled++;
            }
        }
        $buttons = $this->elements($html, 'button');
        $emptyButtons = 0;
        foreach ($buttons as $el) {
            if (trim(strip_tags($el)) === '' && preg_match('/\baria-label\s*=\s*["\'][^"\']+["\']/i', $el) !== 1) {
                $emptyButtons++;
            }
        }
        $links = $this->elements($html, 'a');
        $emptyLinks = 0;
        foreach ($links as $el) {
            if (trim(strip_tags($el)) === '' && preg_match('/\baria-label\s*=\s*["\'][^"\']+["\']/i', $el) !== 1) {
                $emptyLinks++;
            }
        }
        $css = preg_match_all('/<link[^>]+rel=["\']stylesheet["\']/i', $html);
        $js = preg_match_all('/<script[^>]+src=/i', $html);
        $analytics = preg_match('/gtag|googletagmanager|analytics|baidu|umami|plausible|matomo/i', $html) === 1;
        $cta = preg_match('/询价|报价|购买|联系|收藏|加入清单|立即咨询|拿样/u', $html) === 1;
        $price = preg_match('/¥|￥|价格|单价/u', $html) === 1;
        $terms = preg_match('/MOQ|起订|交期|货期|运费|含税/u', $html) === 1;
        $trust = preg_match('/认证|质检|售后|信用|保障/u', $html) === 1;
        $login = preg_match('/登录|注册|login|signin/i', $html) === 1;
        $pagination = preg_match('/rel=["\'](?:next|prev)["\']|加载更多|下一页|cursor=/u', $html) === 1;
        $skip = preg_match('/skip-link|跳到主内容|跳到主要内容/u', $html) === 1;
        $ariaState = preg_match('/aria-pressed|aria-expanded|aria-live|aria-current/u', $html) === 1;
        $alert = preg_match('/role=["\']alert["\']|aria-live/u', $html) === 1;
        $noindex = $robots !== '' && stripos($robots, 'noindex') !== false;
        $private = in_array($surface, ['admin-overview', 'admin-dashboard', 'admin-listings', 'admin-categories', 'admin-category-quality', 'admin-credits', 'admin-kyc', 'admin-payments', 'admin-commission', 'admin-api-tokens', 'seller-workbench', 'seller-listings', 'seller-new', 'seller-kyc', 'seller-images', 'enterprise-materials', 'enterprise-followup', 'files', 'messages', 'tasks', 'trace', 'ui-kit'], true);
        $cache = isset($headers['cache-control']) || isset($headers['etag']) || isset($headers['last-modified']);
        $sec = 0;
        foreach (['content-security-policy', 'x-frame-options', 'x-content-type-options', 'referrer-policy'] as $h) {
            if (isset($headers[$h])) {
                $sec++;
            }
        }
        $titleLen = mb_strlen(trim(strip_tags($title)));
        $descLen = mb_strlen(trim($desc));

        return [
            'C01' => $this->r($h1 === 1, $h1 === 1 ? 1.0 : 0.0, 'h1 数量=' . $h1),
            'C09' => $this->r($viewport !== '' && stripos($viewport, 'width=device-width') !== false, $viewport !== '' ? 1.0 : 0.0, 'viewport=' . $viewport),
            'S01' => $this->r($titleLen >= 10 && $titleLen <= 60, $this->band($titleLen, 10, 60), 'title 长度=' . $titleLen),
            'S02' => $this->r($descLen >= 30 && $descLen <= 180, $this->band($descLen, 30, 180), 'description 长度=' . $descLen),
            'S03' => $this->r($canonical, $canonical ? 1.0 : 0.0, $canonical ? 'canonical 存在' : '缺少 canonical'),
            'S04' => $this->r($h1 === 1 && ($h2 === 0 || $h1 === 1), $h1 === 1 ? 1.0 : 0.0, 'h1=' . $h1 . ' h2=' . $h2),
            'S05' => $this->r($jsonLd, $jsonLd ? 1.0 : 0.0, $jsonLd ? 'JSON-LD 存在' : '缺少 JSON-LD'),
            'S06' => $this->r($h1 === 1 && preg_match('/<nav\b|breadcrumb/i', $html) === 1, preg_match('/<nav\b|breadcrumb/i', $html) === 1 ? 1.0 : 0.4, '内链/面包屑'),
            'S07' => $this->r($imgs === 0 || ($altOk / max(1, $imgs)) >= 0.9, $imgs === 0 ? 1.0 : $altOk / max(1, $imgs), 'alt ' . $altOk . '/' . $imgs),
            'S09' => $this->r($private ? $noindex : !$noindex, ($private ? $noindex : !$noindex) ? 1.0 : 0.0, 'robots=' . $robots . ($private ? '（私有页）' : '（公开页）')),
            'S10' => $this->r($og >= 3, $og / 4, 'OG 标签=' . $og . '/4'),
            'P02' => $this->r($css <= 3 && $js <= 6, $css <= 3 && $js <= 6 ? 1.0 : 0.3, 'CSS=' . $css . ' JS=' . $js),
            'P03' => $this->r($imgs === 0 || $lazy / max(1, $imgs) >= 0.5, $imgs === 0 ? 1.0 : $lazy / max(1, $imgs), 'lazy ' . $lazy . '/' . $imgs),
            'P04' => $this->r(!preg_match('/<link[^>]+(?:fonts\.googleapis|\.woff2?|font\.css)[^>]*>/i', $html) || preg_match('/font-display|rel=["\']preload["\'][^>]*font/i', $html) === 1, preg_match('/font-display|rel=["\']preload["\'][^>]*font/i', $html) === 1 || !preg_match('/<link[^>]+(?:fonts\.googleapis|\.woff2?|font\.css)[^>]*>/i', $html) ? 1.0 : 0.5, '字体处理'),
            'P06' => $this->r($cache, $cache ? 1.0 : 0.0, '缓存头=' . ($cache ? '有' : '无')),
            'P09' => $this->r($pagination || $imgs < 20, $pagination ? 1.0 : 0.6, '分页/加载更多'),
            'A01' => $this->r($lang && $viewport !== '', ($lang ? 0.5 : 0.0) + ($viewport !== '' ? 0.5 : 0.0), 'lang=' . ($lang ? '有' : '无') . ' viewport=' . ($viewport !== '' ? '有' : '无')),
            'A02' => $this->r($skip, $skip ? 1.0 : 0.3, 'skip-link=' . ($skip ? '有' : '无')),
            'A04' => $this->r($inputTotal === 0 || $inputLabeled / max(1, $inputTotal) >= 0.9, $inputTotal === 0 ? 1.0 : $inputLabeled / max(1, $inputTotal), 'label ' . $inputLabeled . '/' . $inputTotal),
            'A05' => $this->r($emptyButtons === 0 && $emptyLinks === 0, ($emptyButtons + $emptyLinks) === 0 ? 1.0 : 0.0, '空按钮=' . $emptyButtons . ' 空链接=' . $emptyLinks),
            'A07' => $this->r($imgs === 0 || ($altOk / max(1, $imgs)) >= 0.9, $imgs === 0 ? 1.0 : $altOk / max(1, $imgs), 'alt ' . $altOk . '/' . $imgs),
            'A08' => $this->r($ariaState || preg_match('/<button\b/i', $html) === 0, $ariaState ? 1.0 : 0.5, 'ARIA 状态=' . ($ariaState ? '有' : '无')),
            'A09' => $this->r($alert, $alert ? 1.0 : 0.3, 'role=alert/aria-live=' . ($alert ? '有' : '无')),
            'A10' => $this->r($viewport !== '' && stripos($viewport, 'user-scalable=no') === false && preg_match('/maximum-scale\s*=\s*["\']?1(?:\.0)?["\']?/i', $viewport) !== 1, 1.0, '缩放设置'),
            'G01' => $this->r($cta, $cta ? 1.0 : 0.0, 'CTA=' . ($cta ? '有' : '无')),
            'G02' => $this->r($price && $terms, $price && $terms ? 1.0 : 0.3, '价格=' . ($price ? '有' : '无') . ' 条款=' . ($terms ? '有' : '无')),
            'G03' => $this->r($inputTotal <= 8, $inputTotal <= 8 ? 1.0 : 0.4, '可见输入=' . $inputTotal),
            'G04' => $this->r($login, $login ? 1.0 : 0.4, '登录入口=' . ($login ? '有' : '无')),
            'G05' => $this->r($trust, $trust ? 1.0 : 0.2, '信任信息=' . ($trust ? '有' : '无')),
            'G07' => $this->r(preg_match('/收藏|对比|询价|加入清单/u', $html) === 1, preg_match('/收藏|对比|询价|加入清单/u', $html) === 1 ? 1.0 : 0.3, '收藏/对比/询价'),
            'G08' => $this->r(preg_match('/分享|邀请|协作/u', $html) === 1, preg_match('/分享|邀请|协作/u', $html) === 1 ? 1.0 : 0.3, '分享/协作'),
            'G09' => $this->r($analytics, $analytics ? 1.0 : 0.2, '分析脚本=' . ($analytics ? '有' : '无')),
            'G10' => $this->r($sec >= 2, $sec / 4, '安全头=' . $sec . '/4'),
        ];
    }

    private function r(bool $pass, float $score, string $detail): array
    {
        return ['pass' => $pass, 'score' => round(max(0.0, min(1.0, $score)), 4), 'detail' => $detail];
    }

    private function band(int $value, int $min, int $max): float
    {
        if ($value >= $min && $value <= $max) {
            return 1.0;
        }
        $dist = $value < $min ? $min - $value : $value - $max;
        return max(0.0, 1 - $dist / max(1, $max));
    }

    private function first(string $pattern, string $html): string
    {
        return preg_match($pattern, $html, $m) === 1 ? trim(strip_tags($m[1] ?? '')) : '';
    }

    private function metaContent(string $html, string $name): string
    {
        if (preg_match('/<meta[^>]+name=["\']' . preg_quote($name, '/') . '["\'][^>]*>/i', $html, $m) !== 1) {
            return '';
        }
        return preg_match('/content=["\']([^"\']*)["\']/i', $m[0], $c) === 1 ? trim($c[1]) : '';
    }

    /** @return array<int,string> */
    private function elements(string $html, string $tag): array
    {
        preg_match_all('/<' . preg_quote($tag, '/') . '\b[^>]*>.*?<\/' . preg_quote($tag, '/') . '>/is', $html, $m);
        return $m[0] ?? [];
    }

    /** @return array<int,string> */
    private function tags(string $html, string $tag): array
    {
        preg_match_all('/<' . preg_quote($tag, '/') . '\b[^>]*>/i', $html, $m);
        return $m[0] ?? [];
    }

    private function inner(string $tag, string $name): string
    {
        if (preg_match('/<' . preg_quote($name, '/') . '\b[^>]*>(.*?)<\/' . preg_quote($name, '/') . '>/is', $tag, $m) === 1) {
            return $m[1];
        }
        return '';
    }
}
