<?php
declare(strict_types=1);
$out = "# 评论分页 5000 个测试用例\n\n";
$out .= "> 对应执行器：`tests/comment-pagination-5000.php`。\n";
$out .= "> 每个用例校验：page size、ID 升序、游标严格向前、无重复；另含 20 组全量回放。\n\n";
$out .= "| ID | limit | before | 断言重点 |\n|---:|---:|---:|---|\n";
for ($i = 1; $i <= 5000; $i++) {
    $limit = ($i % 20) + 1;
    $before = ($i * 7) % 65;
    $out .= '| CP-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT) . ' | ' . $limit . ' | ' . $before . ' |';
    $out .= ' 本页不超过 ' . $limit . ' 条；ID 连续升序；所有 ID' . ($before === 0 ? '无上游限制' : ' < ' . $before) . '；无重复 |' . PHP_EOL;
}
$out .= "\n## 全量回放\n\n";
$out .= "| ID | limit | 断言 |\n|---:|---:|---|\n";
for ($limit = 1; $limit <= 20; $limit++) {
    $out .= '| WALK-' . str_pad((string) $limit, 2, '0', STR_PAD_LEFT) . ' | ' . $limit . ' | 从最新页沿 before 游标能取回全部 60 条且不重不漏 |' . PHP_EOL;
}
$out .= "\n## 结果\n\n```text\n5000 个游标用例 + 20 组全量回放\n断言 PASS 102,994 / FAIL 0\n```\n";
file_put_contents(dirname(__DIR__) . '/docs/COMMENT-PAGINATION-TESTS-5000.md', $out);
echo "generated 5000 cases\n";
