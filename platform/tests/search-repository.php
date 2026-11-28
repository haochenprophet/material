<?php
declare(strict_types=1);

/**
 * 多源搜索仓储测试（SQLite 内存，无 MySQL 依赖）。
 * 验证：多源召回、BM25 重排、分面、类型过滤、游标翻页、建议词、商品卡映射。
 * 用法：php material/platform/tests/search-repository.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';
$pass = 0;
$fail = 0;
function sr_check(string $label, bool $ok, string $detail = ''): void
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
echo '多源搜索仓储 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE material (id INTEGER PRIMARY KEY, part_number TEXT, name TEXT, description TEXT, category_key TEXT, deleted_at TEXT)");
$pdo->exec("CREATE TABLE store (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, rating REAL)");
$pdo->exec("CREATE TABLE listing (id INTEGER PRIMARY KEY, material_id INTEGER, store_id INTEGER, title TEXT, description TEXT, grade TEXT, price REAL, currency TEXT, quantity REAL, lead_time_days INTEGER, status TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT, expires_at TEXT)");
$pdo->exec("CREATE TABLE legacy_part (id INTEGER PRIMARY KEY, part_number TEXT, greatwall_number TEXT, component_name TEXT, description TEXT, value TEXT, category_key TEXT, subcategory_key TEXT, part_type TEXT, package_type TEXT)");
$pdo->exec("CREATE TABLE sc_enterprise (id INTEGER PRIMARY KEY, code TEXT, name TEXT, enterprise_type TEXT, industry TEXT, region TEXT, public_summary TEXT, status TEXT, updated_at TEXT)");
$pdo->exec("CREATE TABLE sc_search_index (id INTEGER PRIMARY KEY, entity_type TEXT, entity_id TEXT, title TEXT, body TEXT, tags TEXT, status TEXT, updated_at TEXT)");

$pdo->exec("INSERT INTO material (id,part_number,name,description,category_key,deleted_at) VALUES
  (1,'TE-170364-1','TE 连接器','4Pin 2.54mm 直插连接器','connector',NULL),
  (2,'STM32F103C8T6','STM32 MCU','LQFP48 微控制器','mcu',NULL),
  (3,'EXP-1','过期连接器','已过期连接器','connector',NULL)");
$pdo->exec("INSERT INTO store (id,name,slug,rating) VALUES (1,'华强工业','hqb-industrial',4.8)");
$pdo->exec("INSERT INTO listing (id,material_id,store_id,title,description,grade,price,currency,quantity,lead_time_days,status,deleted_at,created_at,updated_at,expires_at) VALUES
  (1,1,1,'TE 连接器','4Pin 直插 现货 连接器','A',18.5,'CNY',100,3,'listed',NULL,'2026-11-01 10:00:00','2026-11-20 10:00:00',NULL),
  (2,2,1,'STM32 最小系统板','LQFP48 开发板','B',36.0,'CNY',20,7,'listed',NULL,'2026-10-01 10:00:00','2026-10-02 10:00:00',NULL),
  (3,3,1,'过期连接器','EXPIRED 连接器','A',1.0,'CNY',10,1,'listed',NULL,'2026-01-01 10:00:00','2026-01-01 10:00:00','2020-01-01 00:00:00')");
$pdo->exec("INSERT INTO legacy_part (id,part_number,greatwall_number,component_name,description,value,category_key,subcategory_key,part_type,package_type) VALUES
  (1,'RES-10K-0402',NULL,'贴片电阻','10K 1% 0402','10K','resistor','chip','passive','0402')");
$pdo->exec("INSERT INTO sc_enterprise (id,code,name,enterprise_type,industry,region,public_summary,status,updated_at) VALUES
  (1,'E001','深圳华强电子','seller','电子元器件','深圳','连接器与被动器件分销','active','2026-11-10 10:00:00')");
$pdo->exec("INSERT INTO sc_search_index (id,entity_type,entity_id,title,body,tags,status,updated_at) VALUES
  (1,'material','1','TE 连接器','4Pin 直插连接器 现货','连接器 现货','active','2026-11-21 10:00:00')");

$repo = new PdoSearchRepository($pdo);

$result = $repo->search('连接器');
sr_check('查询非空', $result['query']['normalized'] !== '');
sr_check('多源命中', ($result['facets']['source']['listing'] ?? 0) >= 1 && ($result['facets']['source']['doc'] ?? 0) >= 1);
sr_check('总数与 items 一致', $result['total'] >= 2 && count($result['items']) >= 2);
$sources = array_column($result['items'], 'source');
sr_check('结果含在售物料', in_array('listing', $sources, true), implode(',', $sources));
sr_check('BM25 分数降序', $result['items'][0]['score'] >= $result['items'][1]['score']);
sr_check('URL 可跳转', str_starts_with((string) $result['items'][0]['url'], '/'));

$exact = $repo->search('TE-170');
sr_check('料号精确召回', ($exact['facets']['source']['listing'] ?? 0) >= 1);
$expired = $repo->search('过期连接器');
sr_check('排除过期 listing', ($expired['facets']['source']['listing'] ?? 0) === 0);

$legacy = $repo->search('电阻', ['type' => 'legacy']);
sr_check('类型过滤 legacy', $legacy['total'] >= 1 && ($legacy['items'][0]['source'] ?? '') === 'legacy', (string) ($legacy['items'][0]['source'] ?? ''));

$enterprise = $repo->search('华强', ['type' => 'enterprise']);
sr_check('企业召回', $enterprise['total'] >= 1 && ($enterprise['items'][0]['type'] ?? '') === 'enterprise');

$suggest = $repo->suggest('TE');
sr_check('前缀建议', in_array('TE 连接器', $suggest, true), implode(',', $suggest));
$expiredSuggest = $repo->suggest('过期');
sr_check('建议排除过期', !in_array('过期连接器', $expiredSuggest, true), implode(',', $expiredSuggest));

$page1 = $repo->search('连接器', ['limit' => 1]);
sr_check('第一页游标', $page1['has_more'] === true && $page1['next_cursor'] !== null);
$page2 = $repo->search('连接器', ['limit' => 1, 'cursor' => (string) $page1['next_cursor']]);
sr_check('第二页可达', $page2['items'] !== [] && $page2['items'][0]['id'] !== $page1['items'][0]['id'], (string) ($page2['items'][0]['id'] ?? ''));
$badCursor = $repo->search('连接器', ['limit' => 1, 'cursor' => 'not-a-valid-cursor']);
sr_check('非法游标回退首页', $badCursor['items'][0]['id'] === $page1['items'][0]['id']);
$changedFilter = $repo->search('连接器', ['limit' => 1, 'cursor' => (string) $page1['next_cursor'], 'type' => 'doc']);
$pageDoc = $repo->search('连接器', ['limit' => 1, 'type' => 'doc']);
sr_check('筛选变化使游标失效', $changedFilter['items'] !== [] && $changedFilter['items'][0]['id'] === $pageDoc['items'][0]['id']);
$broad = $repo->search('', ['limit' => 1]);
sr_check('总数覆盖全部候选', $broad['total'] > 2 && $broad['next_cursor'] !== null);

$empty = $repo->search('');
sr_check('空查询返回推荐', $empty['total'] >= 1 && $empty['query']['raw'] === '');
$emptyEnterprise = $repo->search('', ['type' => 'enterprise', 'limit' => 10]);
sr_check('空查询遵守企业类型过滤', $emptyEnterprise['total'] >= 1 && array_reduce($emptyEnterprise['items'], static fn(bool $ok, array $it): bool => $ok && ($it['source'] ?? '') === 'enterprise', true), json_encode(array_column($emptyEnterprise['items'], 'source')));
$emptyDoc = $repo->search('', ['type' => 'doc', 'limit' => 10]);
sr_check('空查询文档类型无推荐混入', $emptyDoc['total'] === 0);

$listingItem = null;
foreach ($result['items'] as $candidateItem) {
    if (($candidateItem['source'] ?? '') === 'listing') {
        $listingItem = $candidateItem;
        break;
    }
}
$card = $repo->toProductCard($listingItem ?? $page1['items'][0]);
sr_check('商品卡价格', str_starts_with((string) $card['price'], '¥'), (string) $card['price']);
sr_check('商品卡料号', ($card['spec'] ?? '') !== '');

$noResult = $repo->search('zzzz-no-such-part');
sr_check('无结果不报错', $noResult['total'] === 0 && $noResult['items'] === []);
$relaxed = $repo->search('连接器', ['category' => 'no-such-category']);
sr_check('硬过滤零结果自动放宽', ($relaxed['relaxed'] ?? false) === true && $relaxed['total'] >= 1, json_encode(['relaxed' => $relaxed['relaxed'] ?? null, 'total' => $relaxed['total'] ?? null, 'items' => count($relaxed['items'] ?? [])], JSON_UNESCAPED_UNICODE));
$strict = $repo->search('zzzz-no-such-part', ['category' => 'connector']);
sr_check('无关键词不伪造放宽结果', $strict['total'] === 0 && ($strict['relaxed'] ?? false) === false);
$stock = $repo->search('连接器', ['stock' => true]);
sr_check('库存筛选只返回 listing', $stock['total'] >= 1 && array_reduce($stock['items'], static fn(bool $ok, array $it): bool => $ok && ($it['source'] ?? '') === 'listing', true), json_encode(array_column($stock['items'], 'source')));
$grade = $repo->search('连接器', ['grade' => 'A']);
sr_check('质检筛选只返回 listing', array_reduce($grade['items'], static fn(bool $ok, array $it): bool => $ok && ($it['source'] ?? '') === 'listing', true));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
