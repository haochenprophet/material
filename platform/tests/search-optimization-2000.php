<?php
declare(strict_types=1);

/**
 * 搜索优化 2000 条测试（纯内存，无数据库）。
 * 用法：php material/platform/tests/search-optimization-2000.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function sop_check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo '  PASS  ' . $label . PHP_EOL;
    } else {
        $fail++;
        echo '  FAIL  ' . $label . ($detail !== '' ? '  (' . $detail . ')' : '') . PHP_EOL;
    }
}
echo '搜索优化 2000 条 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$all = SearchOptimization2000::all();
$summary = SearchOptimization2000::summary();

sop_check('总数 2000', count($all) === 2000, (string) count($all));
sop_check('summary.total=2000', (int) $summary['total'] === 2000);
sop_check('10 个搜索域', count($summary['by_domain']) === 10);
sop_check('每域 200 条', count(array_filter($summary['by_domain'], static fn(int $n): bool => $n === 200)) === 10);
sop_check('10 个搜索场景', (int) $summary['surfaces'] === 10);
sop_check('每场景 200 条', count(array_filter($summary['by_surface'], static fn(int $n): bool => $n === 200)) === 10);
sop_check('20 个优化杠杆', (int) $summary['levers'] === 20);
sop_check('每杠杆 100 条', count(array_filter($summary['by_lever'], static fn(int $n): bool => $n === 100)) === 20);
sop_check('优先级合计 2000', array_sum($summary['by_priority']) === 2000);

$ids = array_column($all, 'id');
sop_check('ID 唯一', count(array_unique($ids)) === 2000, (string) count(array_unique($ids)));
$idPattern = '/^(SQ|ST|SI|SR|SK|SF|SP|SS|SE|SO)-\d{4}$/';
$badIds = array_filter($ids, static fn(string $id): bool => preg_match($idPattern, $id) !== 1);
sop_check('ID 格式正确', $badIds === [], implode(',', array_slice($badIds, 0, 3)));

$domains = array_values(array_unique(array_column($all, 'domain')));
sort($domains);
sop_check('域覆盖完整', $domains === ['eval', 'filter', 'index', 'ops', 'page', 'query', 'rank', 'recall', 'suggest', 'token']);

$required = ['id', 'domain', 'surface', 'entity', 'lever', 'action', 'formula', 'metric', 'guardrail', 'priority', 'op', 'hook', 'target'];
$missing = 0;
foreach ($all as $rule) {
    foreach ($required as $key) {
        if (!isset($rule[$key]) || trim((string) $rule[$key]) === '') {
            $missing++;
            break;
        }
    }
}
sop_check('必填字段完整', $missing === 0, (string) $missing);
sop_check('动作唯一', count(array_unique(array_column($all, 'action'))) === 2000);
sop_check('find 可定位', SearchOptimization2000::find('SK-0001') !== null);
sop_check('filter 域过滤', count(SearchOptimization2000::filter(['domain' => 'rank'])) === 200);
sop_check('filter 场景过滤', count(SearchOptimization2000::filter(['surface' => '全站搜索'])) === 200);
sop_check('filter 杠杆过滤', count(SearchOptimization2000::filter(['lever' => 'bm25'])) === 100);
sop_check('filter 优先级', array_sum(array_map(static fn(array $r): int => $r['priority'] === 'P0' ? 1 : 0, SearchOptimization2000::filter(['priority' => 'P0']))) === count(SearchOptimization2000::filter(['priority' => 'P0'])));

$md = SearchOptimization2000::renderMarkdown();
sop_check('Markdown 含标题', str_contains($md, '# 搜索功能优化方案 2000 条'));
sop_check('Markdown 含研究引用', str_contains($md, 'dev.mysql.com') && str_contains($md, 'BM25'));
sop_check('Markdown 含明细行', str_contains($md, '| SQ-0001 |') && str_contains($md, '| SO-0200 |'));
sop_check('Markdown 规模合理', strlen($md) > 500000, (string) strlen($md));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
