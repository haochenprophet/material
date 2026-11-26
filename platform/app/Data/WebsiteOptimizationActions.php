<?php
declare(strict_types=1);

/**
 * 网站优化 10 个动作模式：诊断/简化/澄清/加速/个性化/信任/转化/留存/度量/护栏。
 * fit 表示动作与检查主题的适配度，用于优先级与“不适用”过滤。
 * 纯数据，不访问数据库。
 */
final class WebsiteOptimizationActions
{
    /** @return array<int,array<string,mixed>> */
    public static function data(): array
    {
        return [
            self::a('diagnose', '诊断', 'diagnose',
                '对{surface}（{route}）的「{check}」建立基线：采样「{metric}」，输出差距 Top3、影响面与修复优先级。',
                '基线差距数/优先级准确率', '不改变线上行为；只读采样；隐私最小化', 'S', [
                    'content' => 0.90, 'seo' => 0.90, 'perf' => 0.90, 'a11y' => 0.90, 'growth' => 1.00,
                ], 'ops'),
            self::a('simplify', '简化', 'simplify',
                '在{surface}上简化「{check}」：按“{hint}”删减低价值元素/步骤/字段，保留主路径，验证「{metric}」不下降。',
                '主路径完成率', '不删关键信息/合规信息；保留回退；A/B 验证', 'M', [
                    'content' => 0.90, 'seo' => 0.30, 'perf' => 0.90, 'a11y' => 0.80, 'growth' => 0.60,
                ], 'frontend'),
            self::a('clarify', '澄清', 'clarify',
                '在{surface}上澄清「{check}」：按“{hint}”统一术语、补说明、强化层级，提升「{metric}」。',
                '理解率/任务完成率', '不夸大、不误导；术语表一致；文案可审', 'S', [
                    'content' => 1.00, 'seo' => 0.80, 'perf' => 0.20, 'a11y' => 0.80, 'growth' => 0.70,
                ], 'content'),
            self::a('accelerate', '加速', 'accelerate',
                '在{surface}上加速「{check}」：按“{hint}”压缩资源、缓存、懒加载、并行，守住「{guardrail}」。',
                'LCP/INP/资源体积', '不牺牲正确性/安全；有降级；弱网可用', 'M', [
                    'content' => 0.20, 'seo' => 0.60, 'perf' => 1.00, 'a11y' => 0.40, 'growth' => 0.50,
                ], 'frontend'),
            self::a('personalize', '个性化', 'personalize',
                '在{surface}上按人群/场景差异化「{check}」：按“{hint}”配置新人/老客/企业/卖家视图，观察「{metric}」。',
                '分群转化/留存', '不杀熟、不歧视；可关闭；隐私最小化', 'M', [
                    'content' => 0.70, 'seo' => 0.30, 'perf' => 0.10, 'a11y' => 0.20, 'growth' => 0.90,
                ], 'backend'),
            self::a('reassure', '信任', 'reassure',
                '在{surface}上为「{check}」补信任证据：按“{hint}”展示认证/质检/案例/售后/价格口径。',
                '信任转化率/询价率', '不伪造认证/案例；可追溯；可申诉', 'S', [
                    'content' => 0.80, 'seo' => 0.30, 'perf' => 0.10, 'a11y' => 0.20, 'growth' => 0.90,
                ], 'content'),
            self::a('convert', '转化', 'convert',
                '在{surface}上把「{check}」接到下一步：按“{hint}”优化 CTA/表单/报价/结算，减少一步。',
                '转化率/询价率', '不诱导；价格/库存真实；可撤回', 'M', [
                    'content' => 0.80, 'seo' => 0.40, 'perf' => 0.20, 'a11y' => 0.30, 'growth' => 1.00,
                ], 'frontend'),
            self::a('retain', '留存', 'retain',
                '在{surface}上把「{check}」用于留存：按“{hint}”做收藏、订阅、复购、回访、提醒。',
                '复购率/留存率', '频控；退订优先；不骚扰', 'M', [
                    'content' => 0.60, 'seo' => 0.20, 'perf' => 0.10, 'a11y' => 0.10, 'growth' => 0.90,
                ], 'backend'),
            self::a('measure', '度量', 'measure',
                '在{surface}上为「{check}」埋点与实验：曝光/点击/转化/归因；主指标「{metric}」。',
                '埋点覆盖率/实验胜率', '不采集 PII；样本量/显著性；护栏优先', 'S', [
                    'content' => 0.50, 'seo' => 0.80, 'perf' => 0.80, 'a11y' => 0.70, 'growth' => 1.00,
                ], 'ops'),
            self::a('guardrail', '护栏', 'guardrail',
                '在{surface}上为「{check}」加护栏：按“{hint}”做合规/隐私/安全/降级/回滚，守住「{guardrail}」。',
                '合规通过率/故障恢复时间', '一票否决不可绕过；可回滚；审计留痕', 'S', [
                    'content' => 0.60, 'seo' => 0.70, 'perf' => 0.60, 'a11y' => 0.80, 'growth' => 0.90,
                ], 'security'),
        ];
    }

    public static function count(): int
    {
        return count(self::data());
    }

    /** @return array<string,array<string,mixed>> */
    public static function byCode(): array
    {
        $out = [];
        foreach (self::data() as $action) {
            $out[$action['code']] = $action;
        }
        return $out;
    }

    /** @param array<string,float> $fit */
    private static function a(string $code, string $label, string $verb, string $template, string $metric, string $guardrail, string $effort, array $fit, string $owner): array
    {
        return [
            'code' => $code,
            'label' => $label,
            'verb' => $verb,
            'template' => $template,
            'metric' => $metric,
            'guardrail' => $guardrail,
            'effort' => $effort,
            'fit' => $fit,
            'owner' => $owner,
        ];
    }
}
