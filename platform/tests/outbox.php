<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0; $fail = 0;
function ob_check(string $label, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; } else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; } }
echo '分布式 outbox tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE integration_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, event_key TEXT UNIQUE NOT NULL, aggregate_type TEXT NOT NULL, aggregate_id TEXT NOT NULL, event_type TEXT NOT NULL, payload TEXT NOT NULL, status TEXT DEFAULT 'pending', attempts INTEGER DEFAULT 0, available_at TEXT NOT NULL, last_error TEXT, created_at TEXT, published_at TEXT)");
$repo = new OutboxRepository($pdo);
$id = $repo->enqueue('ord-1-paid', 'order', '1', 'order.paid', ['order_id' => 1, 'total' => 100]);
$same = $repo->enqueue('ord-1-paid', 'order', '1', 'order.paid', ['order_id' => 1, 'total' => 100]);
ob_check('事件入队', $id > 0);
ob_check('event_key 幂等', $same === $id && $repo->statusCounts()['pending'] === 1);
$claimed = $repo->claim(2);
ob_check('claim 一条', count($claimed) === 1 && $claimed[0]['status'] === 'processing');
ob_check('claim 后不再 pending', $repo->statusCounts()['pending'] === 0 && $repo->statusCounts()['processing'] === 1);
$repo->markPublished($id);
ob_check('发布成功', $repo->statusCounts()['published'] === 1);
$id2 = $repo->enqueue('ord-2-paid', 'order', '2', 'order.paid', ['order_id' => 2]);
$claimed2 = $repo->claim(1);
$repo->markFailed($id2, 'broker timeout', 5);
ob_check('失败可重试', $repo->statusCounts()['failed'] === 1 && count($claimed2) === 1);
$pdo->exec("UPDATE integration_outbox SET available_at='2000-01-01 00:00:00' WHERE id=" . (int) $id2);
$retry = $repo->claim(1);
ob_check('失败事件可重新领取', count($retry) === 1 && (int) $retry[0]['id'] === $id2);
ob_check('失败带错误', (string) $pdo->query('SELECT last_error FROM integration_outbox WHERE id=' . (int) $id2)->fetchColumn() === 'broker timeout');
$bad = false; try { $repo->enqueue('', 'x', '1', 'x', []); } catch (InvalidArgumentException) { $bad = true; }
ob_check('空 event_key 拒绝', $bad);
echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
