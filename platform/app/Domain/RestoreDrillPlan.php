<?php
declare(strict_types=1);

/**
 * 备份恢复演练计划：把"备份 → 恢复到演练库 → 校验 → 结论"固化为可执行步骤与判定。
 * 只生成步骤与判定，不执行 mysqldump/mysql（执行由运维人工确认后进行）。
 */
final class RestoreDrillPlan
{
    public const TARGET_RPO_MINUTES = 15;
    public const TARGET_RTO_MINUTES = 60;

    /**
     * @param array{backup_path:string,backup_ts:string,target_db:string,checksum_ok:bool,row_counts:array<string,int>} $ctx
     * @return array{steps:array<int,array{step:string,command:string,expected:string}>,verdict:array{ok:bool,reasons:array<int,string>}}
     */
    public static function plan(array $ctx): array
    {
        $backup = (string) ($ctx['backup_path'] ?? '');
        $target = (string) ($ctx['target_db'] ?? '');
        $reasons = [];
        if ($backup === '') {
            $reasons[] = 'backup_path_missing';
        }
        if (!preg_match('/^mats_platform_(drill|rebuild|learning)_/i', $target)) {
            $reasons[] = 'target_must_be_scratch_db';
        }
        if (($ctx['checksum_ok'] ?? false) !== true) {
            $reasons[] = 'backup_checksum_failed';
        }
        $ageMinutes = self::ageMinutes((string) ($ctx['backup_ts'] ?? ''));
        if ($ageMinutes > self::TARGET_RPO_MINUTES) {
            $reasons[] = 'backup_older_than_rpo:' . $ageMinutes . 'm';
        }
        $steps = [
            ['step' => '1 备份校验', 'command' => 'sha256sum -c ' . $backup . '.sha256', 'expected' => 'OK'],
            ['step' => '2 恢复演练库', 'command' => 'mysql ' . $target . ' < ' . $backup, 'expected' => '无错误退出'],
            ['step' => '3 行数比对', 'command' => '为关键表执行 COUNT(*) 并与源库快照比对', 'expected' => '差异=0（或已登记）'],
            ['step' => '4 完整性检查', 'command' => 'CHECKSUM TABLE 关键表', 'expected' => '与源库一致'],
            ['step' => '5 服务验证', 'command' => '在演练库跑 verify.php + 关键测试', 'expected' => '0 FAIL'],
            ['step' => '6 结论', 'command' => '记录 RPO/RTO 与问题清单', 'expected' => 'RPO≤' . self::TARGET_RPO_MINUTES . 'm，RTO≤' . self::TARGET_RTO_MINUTES . 'm'],
        ];
        return ['steps' => $steps, 'verdict' => ['ok' => $reasons === [], 'reasons' => $reasons]];
    }

    public static function ageMinutes(string $backupTs): int
    {
        $ts = strtotime($backupTs);
        if ($ts === false) {
            throw new InvalidArgumentException('备份时间格式非法：' . $backupTs);
        }
        return (int) max(0, floor((time() - $ts) / 60));
    }

    /** 恢复演练禁止触碰生产库 */
    public static function rules(): array
    {
        return [
            '只在 mats_platform_* 演练库恢复，禁止恢复到生产库',
            '备份必须通过 sha256 校验，否则停止演练',
            'RPO ≤ 15 分钟，RTO ≤ 60 分钟，超标需登记改进项',
            '演练过程不删除任何生产数据；清理演练库需人工确认',
        ];
    }
}
