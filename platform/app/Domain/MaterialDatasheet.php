<?php
declare(strict_types=1);

/**
 * 物料规格书（datasheet）领域逻辑。
 *
 * 优先顺序（由 Router 落地）：文件中心已上传规格书 → 历史 material_attachment → 历史 datasheet_url →
 * 基于物料数据库字段实时生成。
 *
 * 生成版原则：只展示数据库已有字段；缺失字段明确标注「未提供」，不推断、不补造、不外部抓取。
 * HTML 规格书（上传的 .html/.htm）只做转义源码预览或强制下载，绝不在同源内联执行。
 */
final class MaterialDatasheet
{
    public const GENERATOR = 'material-datasheet/1.0';
    public const MISSING = '未提供';

    /** 历史附件可安全内联打开的扩展名（PDF/图片/纯文本），其余一律强制下载。 */
    private const INLINE_LEGACY_EXT = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv'];

    /**
     * 规格书字段：只取数据库/上下文已有值，缺失一律标记 provided=false。
     *
     * @param array<string,mixed> $material
     * @param array<string,mixed> $context
     * @return array<int,array{label:string,value:string,provided:bool}>
     */
    public static function fields(array $material, array $context = []): array
    {
        $rows = [];
        $push = static function (string $label, mixed $value, string $suffix = '') use (&$rows): void {
            if (is_array($value)) {
                $value = implode('、', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $value));
            }
            $text = is_scalar($value) ? trim((string) $value) : '';
            $provided = $text !== '';
            $rows[] = ['label' => $label, 'value' => $provided ? $text . $suffix : self::MISSING, 'provided' => $provided];
        };

        $push('物料名称', $material['name'] ?? '');
        $push('商品标题', $context['title'] ?? '');
        $push('型号 / MPN', $material['part_number'] ?? '');
        $push('物料编码', $material['code'] ?? '');
        $push('品牌', $context['brand_name'] ?? '');
        $push('生命周期状态', $material['lifecycle_status'] ?? '');
        $push('规格书状态', self::statusLabel((string) ($material['datasheet_status'] ?? '')));

        $rohs = self::enumLabel((string) ($material['rohs'] ?? ''), ['yes' => '符合', 'no' => '不符合', 'unknown' => '未知']);
        $push('RoHS', $rohs);
        $reach = self::enumLabel((string) ($material['reach'] ?? ''), ['yes' => '符合', 'no' => '不符合', 'unknown' => '未知']);
        $push('REACH', $reach);
        $push('重量', $material['weight_g'] ?? '', ' g');
        $push('尺寸', $material['dimensions'] ?? '');
        $push('物料描述', $material['description'] ?? '');

        $attributes = self::attributeLines($material['attributes_summary'] ?? null);
        $rows[] = ['label' => '属性摘要', 'value' => $attributes !== [] ? implode('；', $attributes) : self::MISSING, 'provided' => $attributes !== []];

        $datasheetUrl = self::externalUrl($material);
        $push('数据手册链接', $datasheetUrl);

        $push('物料 ID', $material['id'] ?? '');
        $push('创建时间', $material['created_at'] ?? '');
        $push('更新时间', $material['updated_at'] ?? '');

        foreach ((array) ($context['extra'] ?? []) as $extra) {
            if (!is_array($extra) || count($extra) < 2) {
                continue;
            }
            $extraValue = is_scalar($extra[1]) ? trim((string) $extra[1]) : '';
            if ($extraValue === '') {
                continue;
            }
            $rows[] = ['label' => (string) $extra[0], 'value' => $extraValue, 'provided' => true];
        }
        return $rows;
    }

    /** @param array<string,mixed> $material @param array<string,mixed> $context */
    public static function displayTitle(array $material, array $context = []): string
    {
        $candidates = [
            (string) ($context['title'] ?? ''),
            (string) ($material['name'] ?? ''),
            (string) ($material['part_number'] ?? ''),
        ];
        foreach ($candidates as $candidate) {
            $candidate = trim($candidate);
            if ($candidate !== '') {
                return $candidate;
            }
        }
        return '物料规格书';
    }

    /** 生成版文件名：datasheet-<MPN|编码|id>.html（仅安全字符）。 */
    public static function filename(array $material): string
    {
        $base = trim((string) ($material['part_number'] ?? ''));
        if ($base === '') {
            $base = trim((string) ($material['code'] ?? ''));
        }
        if ($base === '') {
            $base = 'material-' . (int) ($material['id'] ?? 0);
        }
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?: 'material';
        $base = trim((string) $base, '.-_');
        if ($base === '') {
            $base = 'material';
        }
        if (mb_strlen($base) > 90) {
            $base = mb_substr($base, 0, 90);
        }
        return 'datasheet-' . $base . '.html';
    }

    /**
     * 生成独立可下载 HTML（自包含样式、无脚本、全部转义）。
     *
     * @param array<string,mixed> $material
     * @param array<string,mixed> $context
     */
    public static function standaloneHtml(array $material, array $context = [], string $generatedAt = ''): string
    {
        $title = self::displayTitle($material, $context);
        $generatedAt = $generatedAt !== '' ? $generatedAt : date('Y-m-d H:i:s');
        $rows = '';
        foreach (self::fields($material, $context) as $row) {
            $rows .= '<tr><th scope="row">' . CuiHtml::e($row['label']) . '</th><td'
                . ($row['provided'] ? '' : ' class="missing"') . '>' . CuiHtml::e((string) $row['value']) . '</td></tr>';
        }
        $demoNote = !empty($context['demo'])
            ? '<p class="note">本文件来自演示数据（DEMO_MODE），仅用于功能演示。</p>'
            : '';
        return '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="generator" content="' . CuiHtml::e(self::GENERATOR) . '">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>' . CuiHtml::e($title) . ' · 物料规格书</title>'
            . '<style>'
            . 'body{font:14px/1.7 "Microsoft YaHei",system-ui,sans-serif;color:#0f172a;max-width:900px;margin:0 auto;padding:32px 24px}'
            . 'h1{font-size:24px;margin:0 0 4px;letter-spacing:-.4px}'
            . '.meta{color:#64748b;font-size:12px;margin:0 0 18px}'
            . '.note{background:#fff8e1;border:1px solid #fde68a;color:#92400e;padding:8px 10px;border-radius:8px;font-size:12px}'
            . 'table{width:100%;border-collapse:collapse;margin:16px 0;font-size:13px}'
            . 'th,td{border:1px solid #e2e8f0;padding:8px 10px;text-align:left;vertical-align:top}'
            . 'th{background:#f8fafc;width:180px;color:#475569;font-weight:700}'
            . 'td.missing{color:#94a3b8}'
            . 'footer{margin-top:22px;border-top:1px solid #e2e8f0;padding-top:10px;color:#64748b;font-size:11.5px}'
            . '@media print{body{padding:0;max-width:none}.note{border-color:#e2e8f0;background:#fff}}'
            . '</style></head><body>'
            . '<h1>' . CuiHtml::e($title) . ' · 物料规格书</h1>'
            . '<p class="meta">系统实时生成 · ' . CuiHtml::e(self::GENERATOR) . ' · 生成时间 ' . CuiHtml::e($generatedAt) . '</p>'
            . $demoNote
            . '<table><tbody>' . $rows . '</tbody></table>'
            . '<footer>数据来源：平台物料数据库已有字段。缺失字段显示「' . CuiHtml::e(self::MISSING)
            . '」，系统不做推断、不补造、不外部抓取；如需权威参数请联系供应商提供正式规格书。</footer>'
            . '</body></html>';
    }

    /**
     * 规格书面板数据：优先文件中心上传，兼容历史附件/外链，其余提供生成版。
     *
     * @param array<string,mixed> $material
     * @param array<int,array<string,mixed>> $materialFiles
     * @param array<int,array<string,mixed>> $listingFiles
     * @param array<int,array<string,mixed>> $legacy
     * @return array{material_id:int,listing_id:int,title:string,uploaded:array<int,array<string,mixed>>,legacy:array<int,array<string,mixed>>,external:string,has_uploaded:bool,generated:bool,compat:bool,status:string}
     */
    public static function panelData(array $material, int $materialId, int $listingId, array $materialFiles, array $listingFiles, array $legacy, string $title, string $brandName = ''): array
    {
        $uploaded = [];
        foreach ([['material', $materialFiles], ['listing', $listingFiles]] as [$source, $files]) {
            foreach ($files as $file) {
                if (!is_array($file) || (string) ($file['link_role'] ?? '') !== 'datasheet') {
                    continue;
                }
                $fileKey = trim((string) ($file['file_key'] ?? ''));
                if ($fileKey === '' || isset($uploaded[$fileKey])) {
                    continue;
                }
                $uploaded[$fileKey] = [
                    'file_key' => $fileKey,
                    'name' => (string) ($file['original_name'] ?? '规格书'),
                    'mime' => (string) ($file['mime_type'] ?? ''),
                    'size' => (int) ($file['size_bytes'] ?? 0),
                    'source' => $source,
                ];
            }
        }

        $legacyOut = [];
        foreach ($legacy as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }
            $path = trim((string) ($attachment['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $legacyOut[] = [
                'id' => (int) ($attachment['id'] ?? 0),
                'name' => self::legacyFileName($attachment),
                'path' => $path,
                'mime' => (string) ($attachment['mime'] ?? ''),
                'size' => (int) ($attachment['size'] ?? 0),
                'inline' => self::legacyInline($attachment),
                'external' => preg_match('#^https?://#i', $path) === 1,
            ];
        }

        $external = self::externalUrl($material);
        $hasUploaded = $uploaded !== [];

        return [
            'material_id' => $materialId,
            'listing_id' => $listingId,
            'title' => $title !== '' ? $title : self::displayTitle($material),
            'brand_name' => $brandName,
            'uploaded' => array_values($uploaded),
            'legacy' => $legacyOut,
            'external' => $external,
            'has_uploaded' => $hasUploaded,
            'generated' => !$hasUploaded,
            'compat' => $legacyOut !== [] || $external !== '',
            'status' => (string) ($material['datasheet_status'] ?? ''),
            'datasheet_url' => (string) ($material['datasheet_url'] ?? ''),
        ];
    }

    /** 历史外链 datasheet_url 只接受 http(s)，拒绝 javascript:/data:/相对路径。 */
    public static function externalUrl(array $material): string
    {
        $url = trim((string) ($material['datasheet_url'] ?? ''));
        if ($url === '' || strlen($url) > 500) {
            return '';
        }
        if (preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) {
            return '';
        }
        return preg_match('#^https?://#i', $url) === 1 ? $url : '';
    }

    /** 历史本地附件路径解析：必须在 public/uploads 内且通过 realpath 校验。 */
    public static function localLegacyPath(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '' || str_contains($path, '..') || !str_starts_with($path, '/uploads/')) {
            return null;
        }
        $root = realpath(PUBLIC_PATH . '/uploads');
        $file = realpath(PUBLIC_PATH . $path);
        if ($root === false || $file === false || !is_file($file)) {
            return null;
        }
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return str_starts_with($file, $prefix) ? $file : null;
    }

    /** 历史附件是否可安全内联（PDF/图片/纯文本）；HTML/Office/ZIP 一律强制下载。 */
    public static function legacyInline(array $attachment): bool
    {
        $path = trim((string) ($attachment['path'] ?? ''));
        $ext = strtolower((string) pathinfo(str_replace('\\', '/', parse_url($path, PHP_URL_PATH) ?: $path), PATHINFO_EXTENSION));
        if (!in_array($ext, self::INLINE_LEGACY_EXT, true)) {
            return false;
        }
        $mime = strtolower(trim((string) ($attachment['mime'] ?? '')));
        if ($mime === '') {
            return true;
        }
        return str_starts_with($mime, 'image/') || in_array($mime, ['application/pdf', 'text/plain', 'text/csv'], true);
    }

    public static function legacyFileName(array $attachment): string
    {
        $path = trim((string) ($attachment['path'] ?? ''));
        $name = basename(str_replace('\\', '/', parse_url($path, PHP_URL_PATH) ?: $path));
        return $name !== '' ? $name : '历史规格书';
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'available' => '已提供',
            'missing' => '缺失',
            'path_only' => '仅路径',
            'unknown' => '未知',
            default => $status,
        };
    }

    /** @param array<int,string> $map */
    private static function enumLabel(string $value, array $map): string
    {
        $value = strtolower(trim($value));
        return $map[$value] ?? $value;
    }

    /** attributes_summary JSON → ["key: value"]；非结构化时原样展示，不编造。 */
    private static function attributeLines(mixed $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                return ['原始值（非结构化）：' . mb_substr(trim($raw), 0, 500)];
            }
        }
        if (!is_array($raw)) {
            return [];
        }
        $lines = [];
        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $value = implode('、', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $value));
            }
            $text = is_scalar($value) ? trim((string) $value) : '';
            if ($text === '') {
                continue;
            }
            $lines[] = (is_string($key) ? $key . ': ' : '') . $text;
        }
        return $lines;
    }

    /**
     * 演示模式数据（来自 DemoData，仅演示用途，页面会明确标注）。
     * @return array{material:array<string,mixed>,context:array<string,mixed>}
     */
    public static function demoData(array $detail): array
    {
        $material = [
            'name' => (string) ($detail['title'] ?? '演示物料'),
            'part_number' => '',
            'description' => '',
            'lifecycle_status' => '',
        ];
        $extra = [];
        foreach ([
            '封装' => $detail['package'] ?? '',
            '卖家' => $detail['seller'] ?? '',
            '库存' => $detail['stock'] ?? '',
            '价格' => $detail['price'] ?? '',
            '交期' => $detail['lead'] ?? '',
            '质保' => $detail['warranty'] ?? '',
        ] as $label => $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                $extra[] = [$label, (string) $value];
            }
        }
        foreach ((array) ($detail['specs'] ?? []) as $spec) {
            if (is_array($spec) && isset($spec[0], $spec[1]) && is_scalar($spec[1]) && trim((string) $spec[1]) !== '') {
                $extra[] = ['规格 · ' . (string) $spec[0], (string) $spec[1]];
            }
        }
        return [
            'material' => $material,
            'context' => ['title' => (string) ($detail['title'] ?? '演示物料'), 'demo' => true, 'extra' => $extra],
        ];
    }
}
