<?php
declare(strict_types=1);
/**
 * 需求总账试算/期间结账/AR-AP 对账。
 *   php platform/bin/demand-gl-close.php --period=2026-11 --buyer=7
 *   php platform/bin/demand-gl-close.php --period=2026-11 --execute
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
if (!Database::configured()) { fwrite(STDERR, "数据库未配置\n"); exit(2); }
$arg = static function (string $name, ?string $default = null) use ($argv): ?string {
    foreach ($argv as $item) { if (str_starts_with($item, '--' . $name . '=')) { return substr($item, strlen($name) + 3); } }
    return $default;
};
$period = (string) ($arg('period', date('Y-m')) ?? date('Y-m'));
$buyerId = (int) ($arg('buyer', '0') ?? 0);
$execute = in_array('--execute', $argv, true);
$gl = new DemandGlService(Database::pdo());
$trial = $gl->trialBalance($period);
echo 'period=' . $period . ' debit=' . $trial['debit'] . ' credit=' . $trial['credit'] . ' balanced=' . ($trial['balanced'] ? 'yes' : 'no') . PHP_EOL;
if ($buyerId > 0) {
    echo 'reconcile=' . json_encode($gl->reconcileArAp($buyerId), JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
if (!$execute) { echo "DRY-RUN：加 --execute 执行期间结账\n"; exit(0); }
$actor = ['id' => 1, 'role' => 'finance'];
$result = $gl->closePeriod($period, $actor);
echo 'close=' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit(0);
