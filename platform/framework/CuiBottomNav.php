<?php
declare(strict_types=1);

final class CuiBottomNav
{
    /**
     * label 为多语言键，render() 时翻译。
     *
     * @return array<int, array{label:string, href:string, icon:string, key:string}>
     */
    public static function items(string $variant = 'buyer'): array
    {
        if ($variant === 'seller') {
            return [
                ['label' => 'bottom.workbench', 'href' => '/seller', 'icon' => 'home', 'key' => 'seller'],
                ['label' => 'bottom.upload', 'href' => '/seller/listings/new', 'icon' => 'upload', 'key' => 'seller-new'],
                ['label' => 'bottom.goods', 'href' => '/seller/listings', 'icon' => 'box', 'key' => 'seller-listings'],
                ['label' => 'bottom.orders', 'href' => '/admin/orders', 'icon' => 'list', 'key' => 'seller-orders'],
                ['label' => 'bottom.mine', 'href' => '/ui', 'icon' => 'user', 'key' => 'seller-account'],
            ];
        }
        if ($variant === 'admin') {
            return [
                ['label' => 'bottom.workbench', 'href' => '/admin/orders', 'icon' => 'home', 'key' => 'admin'],
                ['label' => 'bottom.review', 'href' => '/admin/listings', 'icon' => 'check', 'key' => 'admin-review'],
                ['label' => 'bottom.credit', 'href' => '/admin/credits', 'icon' => 'card', 'key' => 'admin-credits'],
                ['label' => 'bottom.orders', 'href' => '/admin/orders', 'icon' => 'list', 'key' => 'admin-orders'],
                ['label' => 'bottom.mine', 'href' => '/ui', 'icon' => 'user', 'key' => 'admin-account'],
            ];
        }
        if ($variant === 'ops') {
            return [
                ['label' => 'bottom.qc_pending', 'href' => '/qc/QC-20261124-018', 'icon' => 'check', 'key' => 'qc'],
                ['label' => 'bottom.records', 'href' => '/ui', 'icon' => 'list', 'key' => 'qc-records'],
                ['label' => 'bottom.batch', 'href' => '/ops/pick/P-1024', 'icon' => 'box', 'key' => 'qc-batch'],
                ['label' => 'bottom.mine', 'href' => '/ui', 'icon' => 'user', 'key' => 'qc-account'],
            ];
        }
        return [
            ['label' => 'bottom.home', 'href' => '/', 'icon' => 'home', 'key' => 'home'],
            ['label' => 'bottom.search', 'href' => '/search', 'icon' => 'search', 'key' => 'search'],
            ['label' => 'bottom.bom', 'href' => '/bom', 'icon' => 'upload', 'key' => 'bom'],
            ['label' => 'bottom.demands', 'href' => '/demands', 'icon' => 'list', 'key' => 'demands'],
            ['label' => 'bottom.orders', 'href' => '/orders/SO-20261124-0081', 'icon' => 'list', 'key' => 'orders'],
            ['label' => 'bottom.mine', 'href' => '/account', 'icon' => 'user', 'key' => 'buyer'],
        ];
    }

    public static function render(string $active, string $variant = 'buyer'): string
    {
        $items = self::items($variant);
        $html = '<nav class="bottom-nav" aria-label="' . te('bottom.nav') . '">';
        foreach ($items as $item) {
            $cls = Cui::isActive($active, $item['key']) ? 'active' : '';
            $html .= '<a class="' . $cls . '" href="' . Cui::url($item['href']) . '"' . (Cui::isActive($active, $item['key']) ? ' aria-current="page"' : '') . '>';
            $html .= Cui::icon($item['icon']) . '<span>' . te($item['label']) . '</span></a>';
        }
        return $html . '</nav>';
    }
}
