<?php
declare(strict_types=1);

/** 子菜单级搜索框：提交到全站搜索并限定 scope。 */
final class CuiSectionSearch
{
    public static function render(string $scope, string $q = '', string $placeholder = '', string $action = '/search/all'): string
    {
        $q = trim($q);
        $placeholder = $placeholder !== '' ? $placeholder : '在当前栏目搜索';
        $html = '<form class="section-search" action="' . Cui::url($action) . '" method="get" role="search">';
        $html .= Cui::icon('search');
        $html .= '<input type="hidden" name="scope" value="' . CuiHtml::e($scope) . '">';
        $html .= '<input type="search" class="input" name="q" value="' . CuiHtml::e($q) . '" placeholder="' . CuiHtml::e($placeholder) . '" aria-label="' . CuiHtml::e($placeholder) . '">';
        $html .= '<button class="btn btn-sm" type="submit">搜索</button>';
        return $html . '</form>';
    }
}
