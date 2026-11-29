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

    /** @return array<string,mixed> */
    public function config(): array
    {
        $file = PLATFORM_PATH . '/config/ai.php';
        return is_file($file) ? (array) require $file : ['mode' => 'mock', 'live' => []];
    }
}
