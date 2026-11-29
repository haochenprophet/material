<?php
declare(strict_types=1);

/** AI 需求解析适配器：真实大模型与本地规则模拟共用同一输入输出。 */
interface RequirementAiProviderInterface
{
    public function code(): string;

    public function label(): string;

    /** @return array<string,mixed> */
    public function parse(string $text): array;
}
