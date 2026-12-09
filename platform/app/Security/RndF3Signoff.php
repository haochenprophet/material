<?php
declare(strict_types=1);

/** F3 可见性决策签字门禁：文件未全部 approved 时，成员管理/rd own 能力保持关闭。 */
final class RndF3Signoff
{
    /** @return list<array{id:string,question:string,status:string,approver:string}> */
    public static function decisions(): array
    {
        $file = PLATFORM_PATH . '/docs/RND-F3-DECISIONS.json';
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        if (!is_array($decoded) || !is_array($decoded['decisions'] ?? null)) {
            return [];
        }
        $out = [];
        foreach ($decoded['decisions'] as $decision) {
            if (!is_array($decision)) {
                continue;
            }
            $out[] = [
                'id' => (string) ($decision['id'] ?? ''),
                'question' => (string) ($decision['question'] ?? ''),
                'status' => (string) ($decision['status'] ?? 'pending'),
                'approver' => (string) ($decision['approver'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array{approved:int,pending:int,invalid:bool,signed:bool} */
    public static function state(): array
    {
        $decisions = self::decisions();
        if ($decisions === []) {
            return ['approved' => 0, 'pending' => 0, 'invalid' => true, 'signed' => false];
        }
        $approved = 0;
        $pending = 0;
        foreach ($decisions as $decision) {
            if ($decision['status'] === 'approved') {
                $approved++;
            } else {
                $pending++;
            }
        }
        return [
            'approved' => $approved,
            'pending' => $pending,
            'invalid' => false,
            'signed' => $approved > 0 && $pending === 0,
        ];
    }

    public static function signed(): bool
    {
        return self::state()['signed'] === true;
    }
}
