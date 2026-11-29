<?php
declare(strict_types=1);

/**
 * 真实大模型需求解析适配器（OpenAI 兼容 Chat Completions）。
 * 只有配置 AI_MODE=live 且提供 endpoint/key/model 才会发起网络请求。
 * 未配置时明确报错，不静默伪造结果。
 */
final class LiveRequirementAiProvider implements RequirementAiProviderInterface
{
    public function __construct(private readonly array $config)
    {
    }

    public function code(): string { return 'live'; }

    public function label(): string { return '大模型解析'; }

    public function parse(string $text): array
    {
        $endpoint = rtrim((string) ($this->config['endpoint'] ?? ''), '/');
        $key = (string) ($this->config['api_key'] ?? '');
        $model = (string) ($this->config['model'] ?? '');
        if ($endpoint === '' || $key === '' || $model === '') { throw new RuntimeException('AI 未配置：请设置 AI_ENDPOINT / AI_API_KEY / AI_MODEL'); }
        $prompt = "你是采购需求解析器。把用户描述解析为严格 JSON：\n"
            . "{\"title\":\"\",\"category_key\":\"connector|resistor|capacitor|ic|diode|sensor|pcb|relay|other\",\"deadline\":\"YYYY-MM-DD或空\",\"lines\":[{\"material_part\":\"\",\"material_name\":\"\",\"quantity\":1,\"unit\":\"个\",\"target_price\":0,\"need_date\":\"\"}],\"confidence\":0,\"warnings\":[]}\n"
            . "只输出 JSON，不要 Markdown。用户描述：" . $text;
        $payload = json_encode(['model' => $model, 'messages' => [['role' => 'user', 'content' => $prompt]], 'temperature' => 0.1], JSON_UNESCAPED_UNICODE);
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
            CURLOPT_POSTFIELDS => $payload,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $status >= 400) { throw new RuntimeException('AI 解析失败：' . ($error !== '' ? $error : 'HTTP ' . $status)); }
        $decoded = json_decode((string) $raw, true);
        $content = (string) ($decoded['choices'][0]['message']['content'] ?? '');
        $content = trim((string) preg_replace('/^```(?:json)?|```$/m', '', $content));
        $parsed = json_decode($content, true);
        if (!is_array($parsed)) { throw new RuntimeException('AI 返回不是合法 JSON'); }
        $lines = [];
        foreach ((array) ($parsed['lines'] ?? []) as $line) {
            if (!is_array($line)) { continue; }
            $lines[] = [
                'material_part' => mb_substr(trim((string) ($line['material_part'] ?? '')), 0, 80),
                'material_name' => mb_substr(trim((string) ($line['material_name'] ?? '')), 0, 120),
                'quantity' => max(0.0, (float) ($line['quantity'] ?? 0)),
                'unit' => mb_substr(trim((string) ($line['unit'] ?? '个')), 0, 12),
                'target_price' => max(0.0, (float) ($line['target_price'] ?? 0)),
                'need_date' => (string) ($line['need_date'] ?? ''),
            ];
        }
        return [
            'title' => mb_substr(trim((string) ($parsed['title'] ?? '')), 0, 160),
            'category_key' => (string) ($parsed['category_key'] ?? ''),
            'lines' => array_slice($lines, 0, 50),
            'deadline' => (string) ($parsed['deadline'] ?? ''),
            'confidence' => max(0, min(100, (int) ($parsed['confidence'] ?? 70))),
            'warnings' => array_values(array_map('strval', (array) ($parsed['warnings'] ?? []))),
            'provider' => 'live',
        ];
    }
}
