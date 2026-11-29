<?php
declare(strict_types=1);

/**
 * 通知模板：邀请邮件/短信/KYC 结果的多渠道渲染（占位符、脱敏、长度限制、禁用字段）。
 * 只渲染文本，不发送；发送由通知服务/队列执行。
 */
final class NotificationTemplate
{
    public const CHANNELS = ['email', 'sms', 'inapp', 'im'];

    /** @var array<string,array{email:string,sms:string,inapp:string}> */
    private const TEMPLATES = [
        'party_invitation' => [
            'email' => '【格物致知】{inviter} 邀请你加入「{enterprise}」，角色：{role}。链接：{link}（{ttl} 小时内有效）',
            'sms' => '【格物致知】{inviter}邀请你加入{enterprise}，角色{role}，{ttl}小时内有效：{link}',
            'inapp' => '{inviter} 邀请你加入「{enterprise}」（{role}），有效期 {ttl} 小时',
        ],
        'kyc_verified' => [
            'email' => '【格物致知】「{enterprise}」实名认证已通过，可开通卖家/商家角色。',
            'sms' => '【格物致知】{enterprise}实名认证已通过。',
            'inapp' => '「{enterprise}」实名认证已通过',
        ],
        'kyc_rejected' => [
            'email' => '【格物致知】「{enterprise}」实名认证未通过：{reason}。请补充材料后重新提交。',
            'sms' => '【格物致知】{enterprise}实名认证未通过：{reason}',
            'inapp' => '「{enterprise}」实名认证未通过：{reason}',
        ],
        'scale_alert' => [
            'email' => '【格物致知·运维】[{level}] {message}（{at}）',
            'sms' => '【运维】{level}:{message}',
            'inapp' => '[{level}] {message}',
        ],
        'issue_assigned' => [
            'email' => '【格物致知·问题中心】{issue_no} 已分派给你：{title}。处理链接：{link}',
            'sms' => '【问题】{issue_no} 已分派：{title}',
            'inapp' => '{issue_no} 已分派给你：{title}',
        ],
        'issue_updated' => [
            'email' => '【格物致知·问题中心】{issue_no} 有更新：{title}。详情：{link}',
            'sms' => '【问题】{issue_no} 有更新',
            'inapp' => '{issue_no} 有更新：{title}',
        ],
        'listing_reviewed' => [
            'email' => '【格物致知·提报审核】{listing_title} 审核结果：{status}。{reason} 查看：{link}',
            'sms' => '【提报】{listing_title}：{status}',
            'inapp' => '{listing_title} 审核结果：{status}',
        ],
        'demand_notice' => [
            'email' => '【格物致知·需求中心】{title}：{message} 查看：{link}',
            'sms' => '【需求中心】{title}：{message}',
            'inapp' => '{title}：{message}',
            'im' => '【需求中心】{title}：{message} 查看：{link}',
        ],
    ];

    /**
     * @param array<string,string|int> $vars
     */
    public static function render(string $template, string $channel, array $vars = []): array
    {
        if (!isset(self::TEMPLATES[$template])) {
            throw new InvalidArgumentException('未知通知模板：' . $template);
        }
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new InvalidArgumentException('未知渠道：' . $channel);
        }
        $text = self::TEMPLATES[$template][$channel] ?? self::TEMPLATES[$template]['inapp'];
        foreach ($vars as $k => $v) {
            $text = str_replace('{' . $k . '}', self::sanitize((string) $v), $text);
        }
        // 未替换占位符直接拒绝，避免把 {link} 发给用户
        if (preg_match('/\{[a-z_]+\}/', $text)) {
            return ['ok' => false, 'text' => '', 'missing' => self::missingVars($text)];
        }
        $limit = $channel === 'sms' ? 200 : 2000;
        if (mb_strlen($text) > $limit) {
            $text = mb_substr($text, 0, $limit - 1) . '…';
        }
        return ['ok' => true, 'text' => $text, 'missing' => []];
    }

    /** @return array<int,string> */
    private static function missingVars(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);
        return array_values(array_unique($m[1] ?? []));
    }

    /** 去掉换行/控制字符/超长内容，防止模板注入 */
    public static function sanitize(string $value): string
    {
        $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $v = preg_replace('/\s+/', ' ', $v) ?? $v;
        return trim(mb_substr($v, 0, 120));
    }

    public static function templates(): array
    {
        return array_keys(self::TEMPLATES);
    }
}
