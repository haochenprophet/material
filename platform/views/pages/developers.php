<?php
declare(strict_types=1);

echo '<div class="dev-page">';
echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '技术资源']]);
echo CuiPageHeader::render([
    'title' => '技术资源',
    'subtitle' => '把物料数据、品类目录与 API 接到你的采购、ERP 与选型工具里。',
    'actions' => [
        CuiButton::render(['label' => 'API 健康检查', 'icon' => 'scan', 'href' => '/api/v1/health']),
        CuiButton::render(['label' => '组件库', 'icon' => 'card', 'href' => '/ui', 'attrs' => ['class' => 'btn-bom']]),
    ],
]);
echo CuiSectionSearch::render('help', '', '搜索 API / Webhook / 错误码 / 沙箱');

echo '<section class="dev-hero"><div><span class="pill">DEVELOPER RESOURCES</span><h2>一套数据，多种接入方式</h2><p>REST API、CSV 导出与页面直达；品类、料号、参数与演示报价同源。</p></div>';
echo '<div class="dev-metrics"><div><b>21</b><small>品类</small></div><div><b>25,267</b><small>旧库料号</small></div><div><b>v1</b><small>API 版本</small></div></div></section>';

echo '<div class="dev-grid">';
$cards = [
    ['REST API', '按品类分页查询料号，Bearer Token 鉴权', 'API v1', 'scan', '/api/v1/categories'],
    ['数据字典', 'Greatwall CIS 字段、类型与旧库映射', '25,267 行', 'file', '/category/resistor/parts'],
    ['组件库', 'Cui 组件、Apple 风格令牌与多端断点', 'UI system', 'card', '/ui'],
    ['版本 / 运维', 'release、commit、健康检查与回溯', 'Trace', 'settings', '/trace'],
];
foreach ($cards as [$title, $desc, $tag, $icon, $href]) {
    echo '<a class="dev-card" href="' . Cui::url($href) . '"><span class="dev-icon">' . Cui::icon($icon) . '</span><span class="dev-tag">' . CuiHtml::e($tag) . '</span><h3>' . CuiHtml::e($title) . '</h3><p>' . CuiHtml::e($desc) . '</p><i>打开 →</i></a>';
}
echo '</div>';

echo '<div class="dev-columns">';
echo '<section class="dev-panel"><div class="section-head"><h3>快速开始</h3><span>3 步接入</span></div><ol class="dev-steps"><li><b>获取 Token</b><span>在运营后台创建 API Token；演示环境可用测试 Token。</span></li><li><b>读取品类</b><code>GET /api/v1/categories</code></li><li><b>分页取料</b><code>GET /api/v1/categories/{slug}/parts?page=1</code></li></ol></section>';
echo '<section class="dev-panel"><div class="section-head"><h3>示例</h3><span>curl</span></div><pre class="dev-code">curl -H "Authorization: Bearer $API_TOKEN" \
  https://material.example.com/api/v1/categories</pre><p class="hint">演示域名不代表生产地址；生产接入需合同与域名配置。</p></section>';
echo '</div>';

echo '<section class="dev-panel"><div class="section-head"><h3>数据与边界</h3><span>透明说明</span></div><div class="dev-notes">';
$notes = [
    ['数据来源', '旧库 Greatwall CIS / TMPPRTS；25,267 条有效料号，原始 25,270 行中 3 行缺料号/名称。'],
    ['演示数据', '报价、库存、交期与商家为演示参考，不构成正式供货承诺。'],
    ['API 鉴权', 'Bearer Token；无 token 返回 401；写接口默认不开放。'],
    ['更新策略', '旧库重导入按唯一 source_key 幂等 upsert，不删除历史数据。'],
];
foreach ($notes as [$k, $v]) { echo '<div><b>' . CuiHtml::e($k) . '</b><p>' . CuiHtml::e($v) . '</p></div>'; }
echo '</div></section>';

echo '<section class="dev-panel"><div class="section-head"><h3>错误码与沙箱</h3><span>接入排错</span></div>';
echo CuiTable::render(['HTTP', '含义', '处理'], [
    ['200', '成功', '按响应 JSON 解析'],
    ['401', '缺少/无效 Bearer Token', '检查 Authorization 与 token 状态'],
    ['403', '权限不足或写接口未开放', '申请对应 scope，勿给 admin'],
    ['404', '品类或料号不存在', '先查 /api/v1/categories'],
    ['429', '超过每分钟额度', '退避重试，检查 rate_limit'],
]);
echo '<p class="hint">演示环境域名 <code>material.example.com</code> 不代表生产地址；沙箱数据与正式报价隔离。</p></section>';

echo '<div class="dev-footer-links"><a href="/api/v1/health">GET /api/v1/health</a><a href="/api/v1/categories">GET /api/v1/categories</a><a href="/sitemap.xml">sitemap.xml</a><a href="/service">需要接入支持？</a></div>';

echo '</div>';
