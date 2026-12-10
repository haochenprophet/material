<?php
declare(strict_types=1);

/** 首页供给广告条：搜索框下方、全用户可见、三组价值指标 + 商家入驻 CTA。 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . ($detail !== '' ? ' (' . $detail . ')' : '') . PHP_EOL; }
};

$home = (string) file_get_contents(PLATFORM_PATH . '/views/pages/home.php');
$check('首页存在供给广告条', str_contains($home, 'class="supply-ad"') && str_contains($home, 'supply-ad-stats') && str_contains($home, 'supply-ad-cta'));
$check('广告条包含三组价值指标', str_contains($home, '120+') && str_contains($home, '1,200+') && str_contains($home, '100%') && str_contains($home, '源头工厂/机构') && str_contains($home, '活跃买家') && str_contains($home, '批次全检'));
$check('广告条提供商家入驻与用户注册入口', str_contains($home, "Cui::url('/merchant')") && str_contains($home, "Cui::url('/register')") && str_contains($home, '商家入驻') && str_contains($home, '用户注册'));
$check('注册按钮与入驻按钮同款并排在下方', str_contains($home, 'supply-ad-actions') && str_contains($home, 'flex-direction:column') && !str_contains($home, 'supply-ad-cta-secondary') && strpos($home, "Cui::url('/register')") > strpos($home, "Cui::url('/merchant')"));
$check('注册与入驻按钮箭头一致', str_contains($home, '用户注册 →') && str_contains($home, '商家入驻 →'));
$check('品类与规格默认折叠', preg_match('/<details class="home-fold" id="category-fold"(?![^>]*\bopen\b)/', $home) === 1 && preg_match('/<details class="home-fold" id="spec-fold"(?![^>]*\bopen\b)/', $home) === 1 && str_contains($home, 'home-fold-state') && str_contains($home, 'home-fold-summary'));
$check('品类与规格均可展开收起', str_contains($home, 'id="category-fold"') && str_contains($home, 'id="spec-fold"') && str_contains($home, '展开') && str_contains($home, '收起'));
$categoryStart = strpos($home, 'id="category-fold"');
$specStart = strpos($home, 'id="spec-fold"');
$categorySectionEnd = $categoryStart !== false ? strpos($home, '</section>', $categoryStart) : false;
$check('品类与规格在同一个 cat-hub 域内', $categoryStart !== false && $specStart !== false && $categorySectionEnd !== false && $specStart > $categoryStart && $specStart < $categorySectionEnd);
$check('广告条位于搜索框后、品类头前', strpos($home, "echo '<section class=\"supply-ad\"") > strpos($home, "echo '<form class=\"cat-hub-search") && strpos($home, "echo '<section class=\"supply-ad\"") < strpos($home, "echo '<details class=\"home-fold\" id=\"category-fold\""));
$check('广告条声明买卖双向', str_contains($home, '买家可卖、卖家可买'));
$check('原底部统计卡保留', str_contains($home, "'class' => 'trust-card'") && str_contains($home, 'grid3'));
$check('为你推荐默认折叠且可点击展开', preg_match('/<details class="home-recommend" id="home-recommend"(?![^>]*\bopen\b)/', $home) === 1 && str_contains($home, 'home-recommend-head') && str_contains($home, 'home-recommend-chevron') && str_contains($home, '查看全部 →'));
$check('底部三个统计可点击并接入业务页面', str_contains($home, 'trust-link') && str_contains($home, "Cui::url('/sources')") && str_contains($home, "Cui::url('/active-buyers')") && str_contains($home, "Cui::url('/trade/insights')") && str_contains($home, '查看名录 →') && str_contains($home, '查看买家 →') && str_contains($home, '成交 / 物料统计 →'));

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
