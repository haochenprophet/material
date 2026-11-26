<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/** Batch #7：M02 风险冻结 / M03 类目替代料 / M03 归档搜索文档 验收。 */
$pass = 0;
$fail = 0;
function b7(string $l, bool $ok): void { global $pass, $fail; if ($ok) { $pass++; echo "  PASS  $l\n"; } else { $fail++; echo "  FAIL  $l\n"; } }
echo 'Batch7 M02/M03 服务 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

// -------------------------------------------------- M02 风险与冻结
$risk = new MemberRiskService();
$risk->addFlag(1, '工商异常', 'medium');
b7('风险等级中等', $risk->levelOf(1) === 'medium' && $risk->freezeDecision(1)['freeze'] === false);
$risk->addFlag(1, '失信被执行', 'blocked');
b7('风险升级阻断', $risk->levelOf(1) === 'blocked' && $risk->freezeDecision(1)['freeze'] === true);
b7('冻结通知双渠道', $risk->freezeDecision(1)['channels'] === ['inapp', 'email']);
b7('风险标记可追溯', count($risk->flags(1)) === 2);
b7('非法等级拒绝', (static function () use ($risk): bool { try { $risk->addFlag(2, 'x', 'bad'); } catch (InvalidArgumentException) { return true; } return false; })());
b7('风控规则 4 条', count(MemberRiskService::rules()) === 4);

// -------------------------------------------------- M03 类目与替代料
$cat = new MaterialCatalogService();
$cat->addCategory(1, 'RES', '电阻');
$cat->addCategory(11, 'CHIP', '贴片电阻', 1);
b7('类目路径', count($cat->path(11)) === 2 && $cat->path(11)[0]['code'] === 'RES');
$b1 = $cat->addBrand('  Yageo  ');
$b2 = $cat->addBrand('yageo');
b7('品牌归一稳定', $b1 === $b2);
b7('父类目校验', (static function () use ($cat): bool { try { $cat->addCategory(99, 'X', 'X', 123); } catch (InvalidArgumentException) { return true; } return false; })());
b7('替代料双向', $cat->linkAlternative(100, 200) === true && $cat->linkAlternative(100, 200) === false);
b7('替代料查询', count($cat->alternativesOf(200)) === 1);
$desc = $cat->describe(100, 11, 'Yageo', 300);
b7('物料描述', count($desc['category_path']) === 2 && $desc['alternatives'] === 2);
b7('类目规则 4 条', count(MaterialCatalogService::rules()) === 4);

// -------------------------------------------------- M03 归档与搜索文档
$arch = new MaterialArchiveService();
b7('默认 hot', $arch->statusOf(7) === 'hot');
b7('降温到 warm', $arch->archive(7, 'warm')['changed'] === true && $arch->statusOf(7) === 'warm');
b7('降到 cold', $arch->archive(7, 'cold')['changed'] === true);
b7('禁止升温', (static function () use ($arch): bool { try { $arch->archive(7, 'hot'); } catch (DomainException) { return true; } return false; })());
$doc = $arch->searchDoc(['id' => 7, 'name' => '电阻', 'part_number' => 'RC0603', 'lifecycle_status' => 'active'], [['attr_code' => 'package', 'value_text' => '0603']]);
b7('搜索文档带归档态', $doc['archive_status'] === 'cold' && $doc['id'] === 7);
b7('文档 hash 稳定', strlen($doc['hash']) === 64 && $doc['hash'] === SearchDocBuilder::hash(array_diff_key($doc, ['hash' => 1])));
b7('归档汇总', $arch->summary()['cold'] === 1);
b7('归档规则 4 条', count(MaterialArchiveService::rules()) === 4);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
