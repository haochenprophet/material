<?php
declare(strict_types=1);
$tokens = Database::configured() ? (new ApiTokenRepository(Database::pdo()))->all() : [];
$plain = Cui::flash('api_token_plain');
$ok = Cui::flash('api_result');
$err = Cui::flash('api_error');
echo CuiBreadcrumb::render([['label' => '运营后台', 'href' => '/admin/orders'], ['label' => 'API Token']]);
echo CuiPageHeader::render(['title' => 'API Token / 限流', 'subtitle' => 'scope、每分钟额度、吊销；明文仅创建时显示一次。']);
echo CuiSectionSearch::render('tokens', '', '搜索客户端名称 / scope');
if ($plain !== null) { echo '<div class="alert alert-ok"><b>新 token（只显示一次）：</b><code>' . CuiHtml::e($plain) . '</code></div>'; }
if ($ok !== null) { echo '<div class="alert alert-ok">' . CuiHtml::e($ok) . '</div>'; }
if ($err !== null) { echo '<div class="alert alert-error">' . CuiHtml::e($err) . '</div>'; }
echo '<div class="callout warn"><b>默认关闭：</b>本地演示不强制 token；设置 <code>API_REQUIRE_TOKEN=1</code> 后除 <code>/api/v1/health</code> 外均要求 Bearer token。</div>';

echo '<form method="post" action="' . Cui::url('/admin/api-tokens/create') . '">' . Cui::csrfField();
echo CuiCard::render(CuiCard::header('创建 token', 'scope + 额度') . '<div class="form2">'
    . CuiField::render(['label' => '客户端名称', 'name' => 'client_name', 'value' => 'demo-client'])
    . CuiField::render(['label' => '每分钟额度', 'name' => 'rate_limit', 'value' => '60'])
    . '</div><div class="row"><label><input type="checkbox" name="scopes[]" value="read" checked> read</label><label><input type="checkbox" name="scopes[]" value="write"> write</label><label><input type="checkbox" name="scopes[]" value="admin"> admin</label></div>'
    . CuiButton::render(['label' => '创建', 'variant' => 'primary', 'type' => 'submit']));
echo '</form>';

$rows = [];
$activeCount = 0; $highPrivilege = 0;
foreach ($tokens as $t) {
    $scopes = (array) (json_decode((string) $t['scopes_json'], true) ?: []);
    if ((string) $t['status'] === 'active') { $activeCount++; }
    if (in_array('admin', $scopes, true)) { $highPrivilege++; }
    $lastUsed = (string) ($t['last_used_at'] ?? '');
    $risk = in_array('admin', $scopes, true) ? '高权限' : ($lastUsed === '' || strtotime($lastUsed) < time() - 86400 * 30 ? '长期未用/需轮换' : '正常');
    $rows[] = [
        '#' . (int) $t['id'],
        CuiHtml::e((string) $t['client_name']),
        CuiHtml::e(implode(',', $scopes)),
        (int) $t['rate_limit'] . ' / 分',
        '<span class="badge badge-' . ($t['status'] === 'active' ? 'ok' : '') . '">' . CuiHtml::e((string) $t['status']) . '</span>',
        CuiHtml::e($lastUsed !== '' ? $lastUsed : '—'),
        CuiHtml::e($risk),
        $t['status'] === 'active' ? '<form method="post" action="' . Cui::url('/admin/api-tokens/' . (int) $t['id'] . '/revoke') . '" style="display:inline">' . Cui::csrfField() . '<button class="btn btn-sm" type="submit">吊销</button></form>' : '—',
    ];
}
echo '<div class="kpis"><div class="kpi"><b>' . count($tokens) . '</b><span>Token</span><em>全部</em></div><div class="kpi"><b>' . $activeCount . '</b><span>有效</span><em>active</em></div><div class="kpi"><b>' . $highPrivilege . '</b><span>高权限</span><em>admin scope</em></div></div>';
if ($highPrivilege > 0) { echo '<div class="callout warn"><b>最小权限提示：</b>有 ' . $highPrivilege . ' 个 token 含 admin scope；生产接入建议只给 read/write，并定期轮换。</div>'; }
echo CuiCard::render(CuiCard::header('Token', count($tokens) . ' 个') . ($tokens === [] ? '<div class="notice">暂无 token。</div>' : CuiTable::render(['ID', '客户端', 'scope', '额度', '状态', '最后使用', '风险', '操作'], $rows)));
echo '<p class="small muted">token 只存 SHA-256；吊销后立即失效。计数固定窗口 60 秒，生产建议 Redis 滑动窗口。</p>';
