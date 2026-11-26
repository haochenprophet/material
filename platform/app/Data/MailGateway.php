<?php
declare(strict_types=1);

/**
 * 邮件/短信/站内网关抽象：transport 注入，默认 dry-run（不发真实请求）。
 * 返回统一结构供 NotificationWorker 消费。
 */
final class MailGateway
{
    /** @var callable(string $channel,string $to,string $subject,string $body):array{ok:bool,status?:int,error?:string,message_id?:string} */
    private $transport;

    public function __construct(callable|null $transport = null, private readonly string $from = 'no-reply@local.invalid')
    {
        $this->transport = $transport ?? static function (string $channel, string $to, string $subject, string $body): array {
            return ['ok' => true, 'status' => 0, 'message_id' => 'dry-run-' . substr(hash('sha256', $to . $body), 0, 12)];
        };
    }

    /**
     * @param array<string,mixed> $row sc_notification_outbox 行
     * @return array{ok:bool,status?:int,error?:string,message_id?:string,channel:string}
     */
    public function send(array $row): array
    {
        $channel = (string) ($row['channel'] ?? '');
        if (!in_array($channel, NotificationTemplate::CHANNELS, true)) {
            return ['ok' => false, 'error' => 'unsupported_channel:' . $channel, 'channel' => $channel];
        }
        $to = (string) ($row['recipient'] ?? '');
        if ($to === '') {
            return ['ok' => false, 'error' => 'recipient_missing', 'channel' => $channel];
        }
        $body = (string) ($row['body'] ?? '');
        if ($body === '') {
            return ['ok' => false, 'error' => 'body_missing', 'channel' => $channel];
        }
        $subject = (string) ($row['subject'] ?? NotificationTemplate::templates()[0] ?? 'notification');
        try {
            $res = ($this->transport)($channel, $to, $subject, $body);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'channel' => $channel];
        }
        return ['ok' => (bool) ($res['ok'] ?? false), 'status' => (int) ($res['status'] ?? 0), 'error' => (string) ($res['error'] ?? ''), 'message_id' => (string) ($res['message_id'] ?? ''), 'channel' => $channel];
    }

    public function from(): string
    {
        return $this->from;
    }

    public static function channels(): array
    {
        return ['email' => 'SMTP/API', 'sms' => '短信网关', 'inapp' => '站内信'];
    }

    public static function rules(): array
    {
        return [
            'transport 必须显式注入，默认 dry-run（不发真实消息）',
            '收件人/正文缺失直接失败，不进入无限重试',
            '渠道白名单 email/sms/inapp',
            '发送结果只回传状态，不记录明文收件人到日志',
        ];
    }
}
