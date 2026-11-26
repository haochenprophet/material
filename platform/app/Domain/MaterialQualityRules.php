<?php
declare(strict_types=1);

/**
 * 物料主数据质量规则：料号/名称/封装/数据手册/单位/去重键。
 * 输出 issue 列表（rule_code/severity/detail），由 PdoMaterialScaleRepository 记账；
 * 规则只报告问题，不修改数据、不删除物料。
 */
final class MaterialQualityRules
{
    public const RULES = [
        'part_number_required' => '料号必填',
        'part_number_format' => '料号字符集与长度',
        'name_required' => '物料名称必填',
        'name_duplicate_spaces' => '名称含多余空白',
        'package_required' => '封装必填',
        'datasheet_url_scheme' => '数据手册链接协议',
        'uom_required' => '计量单位必填',
        'dedup_key_required' => '去重键可计算',
        'lifecycle_status_valid' => '生命周期状态合法',
    ];

    private const LIFECYCLE = ['active', 'draft', 'eol', 'obsolete', 'pending'];

    /**
     * @param array<string,mixed> $row
     * @return array<int,array{rule_code:string,severity:string,detail:string}>
     */
    public static function check(array $row): array
    {
        $issues = [];
        $add = static function (string $code, string $severity, string $detail) use (&$issues): void {
            $issues[] = ['rule_code' => $code, 'severity' => $severity, 'detail' => $detail];
        };
        $pn = trim((string) ($row['part_number'] ?? ''));
        if ($pn === '') {
            $add('part_number_required', 'error', 'part_number 为空');
        } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-\/]{2,63}$/', $pn)) {
            $add('part_number_format', 'warn', 'part_number 含非常规字符或长度超出 3–64：' . mb_substr($pn, 0, 40));
        }
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            $add('name_required', 'error', 'name 为空');
        } elseif (preg_match('/\s{2,}/', $name)) {
            $add('name_duplicate_spaces', 'info', 'name 含连续空格');
        }
        $pkg = trim((string) ($row['package'] ?? ($row['package_type'] ?? '')));
        if ($pkg === '') {
            $add('package_required', 'warn', '封装为空，影响 BOM 匹配与库存计量');
        }
        $url = trim((string) ($row['datasheet_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            $add('datasheet_url_scheme', 'warn', '数据手册不是 http(s) 链接');
        }
        $uom = trim((string) ($row['uom'] ?? ''));
        if ($uom === '') {
            $add('uom_required', 'warn', '计量单位为空');
        }
        try {
            MaterialDedupKey::key(['part_number' => $pn, 'brand' => (string) ($row['brand'] ?? ''), 'package' => $pkg]);
        } catch (Throwable) {
            $add('dedup_key_required', 'error', '无法计算去重键');
        }
        $status = (string) ($row['lifecycle_status'] ?? ($row['status'] ?? ''));
        if ($status !== '' && !in_array($status, self::LIFECYCLE, true)) {
            $add('lifecycle_status_valid', 'warn', '未知生命周期状态：' . $status);
        }
        return $issues;
    }

    /**
     * 批量检查，返回按严重度汇总与样本。
     * @param array<int,array<string,mixed>> $rows
     * @return array{checked:int,issues:int,by_severity:array<string,int>,by_rule:array<string,int>,samples:array<int,array<string,mixed>>}
     */
    public static function checkBatch(array $rows, int $sampleLimit = 20): array
    {
        $out = ['checked' => 0, 'issues' => 0, 'by_severity' => [], 'by_rule' => [], 'samples' => []];
        foreach ($rows as $row) {
            $out['checked']++;
            foreach (self::check($row) as $issue) {
                $out['issues']++;
                $out['by_severity'][$issue['severity']] = ($out['by_severity'][$issue['severity']] ?? 0) + 1;
                $out['by_rule'][$issue['rule_code']] = ($out['by_rule'][$issue['rule_code']] ?? 0) + 1;
                if (count($out['samples']) < $sampleLimit) {
                    $out['samples'][] = $issue + ['material_id' => (int) ($row['id'] ?? 0)];
                }
            }
        }
        return $out;
    }
}
