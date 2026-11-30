<?php
declare(strict_types=1);

/**
 * AI 需求解析入口。默认 mock（离线规则），配置 AI_MODE=live 后走大模型。
 * 解析结果只作为草稿，必须用户确认后才能发布。
 */
final class DemandAiParseService
{
    /** @return array<string,mixed> */
    public function parse(string $text): array
    {
        $config = $this->config();
        $mode = (string) ($config['mode'] ?? 'mock');
        if ($mode === 'live') {
            $provider = new LiveRequirementAiProvider((array) ($config['live'] ?? []));
        } else {
            $provider = new MockRequirementAiProvider();
        }
        $result = $provider->parse($text);
        $result['mode'] = $mode;
        $result['provider_label'] = $provider->label();
        $result['parsed_at'] = date('Y-m-d H:i:s');
        return $result;
    }

    /**
     * 文档草稿：把 DemandImportService::parse() 的结构化结果转成与 parse() 同构的 AI 草稿，
     * 供“AI 需求解析”面板预览与批量发布复用（纯数组转换，不读文件、不写库）。
     *
     * @param array{groups?:array<int,array<string,mixed>>,errors?:array<int,string>,rows?:int,merged?:int,headers?:array<int,string>} $importParsed
     * @return array<string,mixed>
     */
    public function parseDocument(array $importParsed, string $filename): array
    {
        $filename = trim($filename) !== '' ? trim($filename) : '需求文档';
        $groups = array_values(array_filter((array) ($importParsed['groups'] ?? []), 'is_array'));
        $errors = array_values(array_filter((array) ($importParsed['errors'] ?? []), 'is_string'));

        $lines = [];
        foreach ($groups as $group) {
            $groupTitle = (string) ($group['title'] ?? '');
            foreach ((array) ($group['lines'] ?? []) as $line) {
                if (!is_array($line)) {
                    continue;
                }
                $part = trim((string) ($line['material_part'] ?? ''));
                if ($part === '') {
                    continue;
                }
                $line['material_part'] = $part;
                $line['group_title'] = $groupTitle;
                $lines[] = $line;
                if (count($lines) >= DemandImportService::MAX_ROWS) {
                    break 2;
                }
            }
        }

        $rows = (int) ($importParsed['rows'] ?? count($lines));
        $invalid = max(0, $rows - count($lines)) + count($errors);
        $confidence = $rows > 0 ? (int) round(100 * max(0, $rows - $invalid) / $rows) : 0;
        $confidence = $rows > 0 ? max(30, min(99, $confidence)) : 0;

        $first = $groups[0] ?? [];
        $title = trim((string) ($first['title'] ?? ''));
        if ($title === '') {
            $title = mb_substr(pathinfo($filename, PATHINFO_FILENAME), 0, 60) ?: '文档批量需求';
        }
        $deadline = '';
        foreach ($groups as $group) {
            if ((string) ($group['deadline'] ?? '') !== '') {
                $deadline = (string) $group['deadline'];
                break;
            }
        }

        return [
            'title' => mb_substr($title, 0, 200),
            'category_key' => (string) ($first['category_key'] ?? ''),
            'deadline' => $deadline,
            'lines' => $lines,
            'groups' => count($groups),
            'rows' => $rows,
            'merged' => (int) ($importParsed['merged'] ?? 0),
            'errors' => $errors,
            'warnings' => $errors,
            'confidence' => $confidence,
            'mode' => 'document',
            'provider_label' => '文档规则解析',
            'source' => 'document',
            'filename' => mb_substr($filename, 0, 160),
            'parsed_at' => date('Y-m-d H:i:s'),
        ];
    }

    /** @return array<string,mixed> */
    public function config(): array
    {
        $file = PLATFORM_PATH . '/config/ai.php';
        return is_file($file) ? (array) require $file : ['mode' => 'mock', 'live' => []];
    }
}
