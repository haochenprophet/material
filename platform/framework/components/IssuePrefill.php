<?php
declare(strict_types=1);

/**
 * 问题提报表单的预填文案（标题 / 描述）。
 *
 * 反馈入口把标题、描述放进链接参数；表单里它们是 input value 与 textarea 文本，
 * 输出层正文翻译不会碰 value（表单值不能被翻），所以这里显式处理：
 *
 *   1. 生成：反馈入口按当前语言生成链接参数（IssueFeedbackFab 调用 title()/description()）；
 *   2. 还原：旧链接、分享链接里的中文参数，进入表单时按模板翻成当前语言；
 *   3. 兜底：只识别"已知模板 + 受控页面标签"，其余原样保留——避免把用户内容
 *      或业务数据（订单号、项目名、评论正文）翻成半中半英。
 *
 * 文案键见 i18n/locales/*.php 的 issue.feedback.* / issue.prefill.*。
 */
final class IssuePrefill
{
    /** 反馈入口的默认页签：未命中任何路由规则时使用 */
    public const DEFAULT_LABEL = '页面反馈';

    /** 中文标题模板：正则 => [文案键, 捕获组对应的占位符] */
    private const TITLE_TEMPLATES = [
        ['~^订单\s+(\S+)\s+问题$~u', 'issue.prefill.order_issue', ['no']],
        ['~^质检\s+#?(\d+)\s+问题$~u', 'issue.prefill.qc_issue', ['id']],
        ['~^项目\s+(.+?)\s+问题$~u', 'issue.prefill.project_issue', ['name']],
        ['~^质量缺陷\s+(.+)$~u', 'issue.prefill.quality_defect', ['defect']],
        ['~^对账差异\s+(.+)$~u', 'issue.prefill.reconciliation_diff', ['order']],
        ['~^消息会话\s+#?(\d+)\s+升级问题$~u', 'issue.prefill.message_escalation', ['id']],
    ];

    /** 中文描述模板：正则 => [文案键, 捕获组对应的占位符] */
    private const DESCRIPTION_TEMPLATES = [
        ['~^来自页面\s+(\S+)\s*的问题反馈[。.]?$~u', 'issue.feedback.description', ['path']],
        ['~^来自消息中心会话\s+#?(\d+)\s+的问题[，,]\s*请结合上下文跟进[。.]?$~u', 'issue.prefill.message_description', ['id']],
    ];

    /** 固定中文标题 => 文案键（无变量） */
    private const TITLE_EXACT = [
        '库存异常' => 'issue.prefill.inventory_exception',
        '结算问题' => 'issue.prefill.settlement_issue',
        '结算对账异议' => 'issue.prefill.settlement_dispute',
        '售后问题' => 'issue.prefill.after_sales_issue',
        'BOM 配单问题' => 'issue.prefill.bom_issue',
        '风控问题' => 'issue.prefill.risk_issue',
        '页面问题反馈' => 'issue.feedback.title_generic',
    ];

    /** 页面标签（中文）=> 当前语言；受控短词，精确匹配，未收录时保持中文。 */
    public static function label(string $label): string
    {
        return PhraseTranslator::exact($label);
    }

    /** 反馈入口标题：中文源句 => 当前语言。 */
    public static function title(string $label): string
    {
        if ($label === self::DEFAULT_LABEL) {
            return t('issue.feedback.title_generic');
        }
        return t('issue.feedback.title', ['label' => self::label($label)]);
    }

    /** 反馈入口描述：中文源句 => 当前语言。 */
    public static function description(string $path): string
    {
        return t('issue.feedback.description', ['path' => $path]);
    }

    /** 链接里的中文标题 => 当前语言；只识别已知模板，其余原样返回。 */
    public static function localizeTitle(string $title): string
    {
        $title = trim($title);
        if ($title === '' || !PhraseTranslator::enabled()) {
            return $title;
        }
        if (preg_match('~^页面问题反馈[：:]\s*(.+)$~u', $title, $m) === 1) {
            return self::title(trim($m[1]));
        }
        if (isset(self::TITLE_EXACT[$title])) {
            return t(self::TITLE_EXACT[$title]);
        }
        foreach (self::TITLE_TEMPLATES as [$pattern, $key, $names]) {
            if (preg_match($pattern, $title, $m) !== 1) {
                continue;
            }
            $args = [];
            foreach ($names as $i => $name) {
                $args[$name] = $name === 'defect' ? self::label($m[$i + 1]) : $m[$i + 1];
            }
            return t($key, $args);
        }
        // 评论标题由"系统前缀 + 用户正文"组成：只翻前缀，正文保持原样（用户内容不翻译）。
        if (preg_match('~^评论问题[：:]\s*(.+)$~su', $title, $m) === 1) {
            return t('comment.issue_prefix') . $m[1];
        }
        return $title;
    }

    /** 链接里的中文描述 => 当前语言；只识别已知模板，其余原样返回。 */
    public static function localizeDescription(string $description): string
    {
        $description = trim($description);
        if ($description === '' || !PhraseTranslator::enabled()) {
            return $description;
        }
        foreach (self::DESCRIPTION_TEMPLATES as [$pattern, $key, $names]) {
            if (preg_match($pattern, $description, $m) !== 1) {
                continue;
            }
            $args = [];
            foreach ($names as $i => $name) {
                $args[$name] = $m[$i + 1];
            }
            return t($key, $args);
        }
        return $description;
    }
}
