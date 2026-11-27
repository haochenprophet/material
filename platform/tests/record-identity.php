<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** 记录身份（uuid/datetime）约定验收：SQL 片段 + 应用侧 UUID + hex 转换。 */
$pass = 0;
$fail = 0;
function ri(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'RecordIdentity tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

ri('uuid 列 SQL 含 BINARY(16) 与默认表达式', str_contains(RecordIdentity::uuidColumnSql(), 'BINARY(16)') && str_contains(RecordIdentity::uuidColumnSql(), 'UUID_TO_BIN(UUID(),1)'));
ri('created_at 用 DATETIME(3) 默认 CURRENT_TIMESTAMP(3)', str_contains(RecordIdentity::createdAtSql(), 'DATETIME(3)') && str_contains(RecordIdentity::createdAtSql(), 'CURRENT_TIMESTAMP(3)'));
ri('updated_at 自动刷新', str_contains(RecordIdentity::updatedAtSql(), 'ON UPDATE CURRENT_TIMESTAMP(3)'));
ri('非法列名拒绝', (static function (): bool { try { RecordIdentity::uuidColumnSql('bad name'); } catch (InvalidArgumentException) { return true; } return false; })());
$u = RecordIdentity::v4();
ri('v4 格式合法', RecordIdentity::isValid($u) && strlen($u) === 36);
ri('v4 版本位为 4', $u[14] === '4');
ri('v4 变体位合法', in_array($u[19], ['8', '9', 'a', 'b'], true));
$set = [];
for ($i = 0; $i < 500; $i++) { $set[RecordIdentity::v4()] = true; }
ri('500 个 UUID 不重复', count($set) === 500);
$hex = RecordIdentity::toBinHex($u);
ri('UUID→hex 32 位', strlen($hex) === 32 && $hex === str_replace('-', '', $u));
ri('hex→UUID 往返一致', RecordIdentity::fromBinHex($hex) === strtolower($u));
ri('非法 hex 拒绝', (static function (): bool { try { RecordIdentity::fromBinHex('zz'); } catch (InvalidArgumentException) { return true; } return false; })());
ri('非法 UUID 拒绝', !RecordIdentity::isValid('not-a-uuid'));
ri('取 uuid SQL', str_contains(RecordIdentity::selectUuidSql('material'), 'HEX(`uuid`)') && str_contains(RecordIdentity::selectUuidSql('material'), 'WHERE `id` = ?'));
ri('规则 5 条', count(RecordIdentity::rules()) === 5);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
