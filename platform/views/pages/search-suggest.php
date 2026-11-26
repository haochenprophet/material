<?php
declare(strict_types=1);
/**
 * M04 F04 搜索建议页。
 * 四态（ready/loading/empty/error）+ 键盘 combobox + 390px 移动端预留高度。
 * 数据由 SearchSuggestionPageData 组织，前端由 app.js 渐进增强（/api/v1/search/suggest）。
 */
$prefix = (string) ($_GET['q'] ?? '');
$terms = [];
$source = 'index_terms';
$serviceError = '';
$state = [];
if ($prefix !== '' && Database::configured()) {
    try {
        $repo = new PdoSearchIndexRepository(Database::pdo());
        foreach ($repo->suggest($prefix, SearchSuggestionPageData::MAX_ITEMS) as $term) {
            $terms[] = ['term' => (string) $term, 'hits' => 1, 'type' => 'index'];
        }
        $source = 'search_index';
    } catch (Throwable) {
        $state['mode'] = SearchSuggestionPageData::STATE_ERROR;
        $state['error'] = '建议服务暂时不可用，可稍后重试';
        $serviceError = (string) $state['error'];
    }
}
if ($terms === [] && $state === []) {
    $terms = SearchSuggestionPageData::defaultTerms();
    $source = 'demo_terms';
}
$model = SearchSuggestionPageData::build($terms, $prefix, ['source' => $source] + $state);
$layout = $model['layout'];

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '寻料 / 搜索', 'href' => '/search'], ['label' => '搜索建议']]);
echo CuiPageHeader::render([
    'title' => '搜索建议',
    'subtitle' => '前缀补全 + 热度排序；键盘可完整操作，输入即检索，390px 移动端不抖动。',
    'actions' => [CuiButton::render(['label' => '返回搜索', 'icon' => 'search', 'href' => '/search'])],
]);

echo '<section class="suggest-panel" data-suggest-box data-suggest-endpoint="' . CuiHtml::e($model['endpoint']) . '" data-suggest-state="' . CuiHtml::e($model['mode']) . '" aria-labelledby="suggest-heading">';
echo '<div class="section-head"><h2 id="suggest-heading">输入关键词</h2><span>数据源：<code>' . CuiHtml::e($model['source']) . '</code> · 最多 ' . SearchSuggestionPageData::MAX_ITEMS . ' 条 · 支持中文/型号/料号</span></div>';
echo '<form class="suggest-form" role="search" action="' . Cui::url('/search') . '" method="get">';
echo '<label class="sr-only" for="suggest-input">搜索关键词</label>';
echo '<input id="suggest-input" data-suggest-input class="input suggest-input" type="search" name="q" value="' . CuiHtml::e($model['prefix']) . '" placeholder="如：电阻 0603 / TE 连接器"'
    . ' role="combobox" aria-autocomplete="list" aria-expanded="' . CuiHtml::e($model['aria']['expanded']) . '"'
    . ' aria-controls="' . CuiHtml::e($model['listbox_id']) . '"'
    . ($model['active_descendant'] !== null ? ' aria-activedescendant="' . CuiHtml::e((string) $model['active_descendant']) . '"' : '')
    . ' autocomplete="off" spellcheck="false">';
echo CuiButton::render(['label' => '搜索', 'variant' => 'primary', 'type' => 'submit']);
echo '</form>';
echo '<p class="suggest-hint small muted" id="suggest-keyboard-hint">键盘：↑/↓ 选择 · Home/End 首尾 · Enter 打开 · Tab 填入 · Esc 关闭</p>';

// 错误态：结构化提示 + 重试入口
if ($model['mode'] === SearchSuggestionPageData::STATE_ERROR) {
    echo '<div class="alert alert-warn suggest-state suggest-state-error" data-suggest-error role="alert">'
        . CuiHtml::e((string) $model['error'])
        . ' <a class="link" href="' . Cui::url('/search/suggest?q=' . rawurlencode($model['prefix'])) . '">重试</a></div>';
}

// 加载态：保留高度骨架，避免布局抖动
echo '<div class="suggest-results" data-suggest-results aria-busy="' . ($model['loading'] ? 'true' : 'false') . '" style="min-height:' . (int) $layout['reserved_height_px'] . 'px">';
echo '<div class="suggest-skeleton" data-suggest-skeleton aria-hidden="true"' . ($model['loading'] ? '' : ' hidden') . '>';
for ($i = 0; $i < 3; $i++) {
    echo '<div class="suggest-skeleton-row"></div>';
}
echo '</div>';

// 列表容器始终存在（空态时为空），保证键盘/异步渲染有稳定挂载点，不引起布局抖动
echo '<ul class="suggest-list" id="' . CuiHtml::e($model['listbox_id']) . '" role="listbox" aria-label="搜索建议" data-suggest-list>';
if ($model['mode'] === SearchSuggestionPageData::STATE_READY) {
    foreach ($model['items'] as $index => $item) {
        $optionId = 'suggest-option-' . $index;
        $active = $index === 0;
        echo '<li id="' . $optionId . '" class="suggest-option' . ($active ? ' is-active' : '') . '" role="option" tabindex="-1" aria-selected="' . ($active ? 'true' : 'false') . '"'
            . ' data-suggest-option data-term="' . CuiHtml::e((string) $item['term']) . '">'
            . '<a class="suggest-option-main" href="' . Cui::url('/search?q=' . rawurlencode((string) $item['term'])) . '">'
            . '<span class="suggest-term">' . CuiHtml::e((string) $item['term']) . '</span>'
            . '<span class="suggest-meta">' . CuiHtml::e((string) ($item['type'] ?? 'prefix')) . ' · ' . (int) $item['hits'] . ' 次</span>'
            . '</a></li>';
    }
}
echo '</ul>';

echo '<div class="suggest-empty" data-suggest-empty' . ($model['mode'] === SearchSuggestionPageData::STATE_EMPTY ? '' : ' hidden') . ' role="status">'
    . '<p class="hint" data-suggest-empty-text>' . CuiHtml::e((string) $model['notice']) . '</p>'
    . CuiButton::render(['label' => '浏览全部物料', 'href' => '/search'])
    . '</div>';

if ($model['mode'] === SearchSuggestionPageData::STATE_READY && $model['items'] !== []) {
    echo '<p class="suggest-fallback small muted">没有找到？<a class="link" href="' . Cui::url('/search?q=' . rawurlencode($model['prefix'])) . '">直接搜索 “' . CuiHtml::e($model['prefix']) . '”</a></p>';
}
echo '</div></section>';

echo '<section class="service-panel">';
echo '<div class="section-head"><h3>建议能力边界</h3><span>数据源：搜索索引小词表 / 演示词表降级</span></div>';
echo '<ul class="bullet-list">';
foreach (SearchSuggestionPageData::rules() as $rule) {
    echo '<li>' . CuiHtml::e($rule) . '</li>';
}
echo '</ul></section>';
