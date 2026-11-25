<?php
declare(strict_types=1);

/** Rule-based customer support assistant: intent, FAQ retrieval, sentiment, escalation. */
final class SupportAssistantEngine
{
    /** @param array<int,array{intent:string,keywords:array<int,string>,answer:string}> $faq */
    public function __construct(private readonly array $faq)
    {
        if ($faq === []) { throw new InvalidArgumentException('知识库为空'); }
    }

    /** @return array{intent:string,score:int,answer:string,confidence:float,escalate:bool,sentiment:string,suggestions:array<int,string>} */
    public function reply(string $message): array
    {
        $text = mb_strtolower(trim($message));
        if ($text === '') { throw new InvalidArgumentException('消息不能为空'); }
        $best = null; $bestScore = 0;
        foreach ($this->faq as $item) {
            $score = 0;
            foreach ($item['keywords'] as $kw) { if ($kw !== '' && mb_stripos($text, (string) $kw) !== false) { $score += 2; } }
            if ($score > $bestScore) { $bestScore = $score; $best = $item; }
        }
        $sentiment = $this->sentiment($text);
        $intent = $best['intent'] ?? 'unknown';
        $confidence = $bestScore >= 4 ? 0.9 : ($bestScore > 0 ? 0.6 : 0.3);
        $escalate = $sentiment === 'negative' || $intent === 'unknown' || $confidence < 0.5;
        $suggestions = ['转人工客服', '查看帮助中心', '提交工单'];
        return ['intent' => $intent, 'score' => $bestScore, 'answer' => $best['answer'] ?? '已记录您的问题，将转人工处理。', 'confidence' => $confidence, 'escalate' => $escalate, 'sentiment' => $sentiment, 'suggestions' => $suggestions];
    }

    public function sentiment(string $text): string
    {
        $negative = ['差', '慢', '骗', '投诉', '退款', '生气', '垃圾', '不满', 'broken', 'angry'];
        $positive = ['好', '谢谢', '满意', '快', '赞', 'thanks'];
        foreach ($negative as $w) { if (mb_stripos($text, $w) !== false) { return 'negative'; } }
        foreach ($positive as $w) { if (mb_stripos($text, $w) !== false) { return 'positive'; } }
        return 'neutral';
    }
}
