<?php
declare(strict_types=1);

/**
 * 内联 SVG 图标。不依赖外部图标库/字体，离线可用。
 */
final class CuiIcon
{
    /** @var array<string, string> */
    private const PATHS = [
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'upload'   => '<path d="M12 16V4"/><path d="M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>',
        'box'      => '<path d="M3 7l9-4 9 4-9 4-9-4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/>',
        'list'     => '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
        'check'    => '<path d="M4 12l5 5L20 6"/>',
        'back'     => '<path d="M15 5l-7 7 7 7"/>',
        'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 10.6l6.8-4.2M8.6 13.4l6.8 4.2"/>',
        'camera'   => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
        'file'     => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h5"/>',
        'truck'    => '<path d="M3 6h11v11H3z"/><path d="M14 10h4l3 3v4h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
        'card'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1l2-1.6-2-3.4-2.4 1a7 7 0 0 0-1.7-1L14.5 3h-5l-.4 2.9a7 7 0 0 0-1.7 1l-2.4-1-2 3.4 2 1.6a7 7 0 0 0 0 2l-2 1.6 2 3.4 2.4-1a7 7 0 0 0 1.7 1L9.5 21h5l.4-2.9a7 7 0 0 0 1.7-1l2.4 1 2-3.4-2-1.6c.1-.3.1-.7.1-1z"/>',
        'scan'     => '<path d="M4 8V5h3M20 8V5h-3M4 16v3h3M20 16v3h-3"/><path d="M7 12h10"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
        'chevron'  => '<path d="M9 5l7 7-7 7"/>',
        'filter'   => '<path d="M4 5h16l-6 8v6l-4 2v-8z"/>',
        'alert'    => '<path d="M12 3l9 17H3z"/><path d="M12 9v5M12 17h.01"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'resistor' => '<path d="M3 12h4l1.5-4 3 8 2-4H21"/><path d="M4 7v10M20 7v10"/>',
        'capacitor'=> '<path d="M4 12h6M14 12h6"/><path d="M10 7v10M14 7v10"/>',
        'inductor' => '<path d="M3 14c2-6 4-6 6 0s4 6 6 0 4-6 6 0"/><path d="M3 18h18"/>',
        'connector'=> '<path d="M4 7h16v10H4z"/><path d="M8 7V4M12 7V4M16 7V4M8 17v3M12 17v3M16 17v3"/>',
        'discrete' => '<path d="M4 12h5l3-6 4 12 2-6h2"/><circle cx="5" cy="18" r="1"/>',
        'chip'     => '<rect x="7" y="7" width="10" height="10" rx="2"/><path d="M9 3v4M12 3v4M15 3v4M9 17v4M12 17v4M15 17v4M3 9h4M3 12h4M3 15h4M17 9h4M17 12h4M17 15h4"/>',
        'cpu'      => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M15 9h-6v6"/><path d="M8 4v2M12 4v2M16 4v2M8 18v2M12 18v2M16 18v2M4 8h2M4 12h2M4 16h2M18 8h2M18 12h2M18 16h2"/>',
        'power'    => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
        'memory'   => '<rect x="3" y="8" width="18" height="8" rx="1"/><path d="M7 16v3M11 16v3M15 16v3M18 16v3"/><rect x="7" y="10" width="3" height="4"/><rect x="12" y="10" width="3" height="4"/>',
        'programmable' => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M8 8h2v2H8zM14 8h2v2h-2zM8 14h2v2H8zM14 14h2v2h-2z"/>',
        'wireless' => '<path d="M5 12a7 7 0 0 1 14 0"/><path d="M8 15a4 4 0 0 1 8 0"/><circle cx="12" cy="19" r="1"/><path d="M2 9a10 10 0 0 1 20 0"/>',
        'motor'    => '<circle cx="12" cy="12" r="6"/><path d="M12 6V3M12 21v-3M6 12H3M21 12h-3M7.8 7.8L5.6 5.6M18.4 18.4l-2.2-2.2"/>',
        'mechanical' => '<path d="M12 3l7 4v10l-7 4-7-4V7z"/><circle cx="12" cy="12" r="3.5"/>',
        'opto' => '<path d="M4 12h5l4-5v10l-4-5H4z"/><path d="M16 9l4-3M16 15l4 3"/>',
        'phone' => '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M10 5h4M11 19h2"/>',
        'car' => '<path d="M4 16l1.5-5h13L20 16"/><path d="M3 16h18v4H3z"/><circle cx="7" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/>',
        'robot' => '<rect x="5" y="7" width="14" height="12" rx="3"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><path d="M12 3v4M8 19v2M16 19v2M3 12h2M19 12h2"/>',
        'appliance' => '<rect x="5" y="3" width="14" height="18" rx="2"/><circle cx="12" cy="13" r="4"/><path d="M8 6h.01M16 6h.01"/>',
        'iot' => '<circle cx="12" cy="12" r="2"/><circle cx="5" cy="5" r="2"/><circle cx="19" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="19" cy="19" r="2"/><path d="M6.5 6.5L10 10M17.5 6.5L14 10M6.5 17.5L10 14M17.5 17.5L14 14"/>',
        'battery' => '<rect x="4" y="7" width="15" height="10" rx="2"/><path d="M19 10h2v4h-2M7 10v4M11 10v4"/>',
        'sensor' => '<circle cx="12" cy="6" r="3"/><path d="M12 9v12M8 21h8M5 13h4M15 13h4M5 17h4M15 17h4"/>',
        'display' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
        'antenna' => '<path d="M12 21V8"/><path d="M8 8a5 5 0 0 1 8 0"/><path d="M5 5a9 9 0 0 1 14 0"/><circle cx="12" cy="21" r="1"/>',
        'cable' => '<path d="M4 7h8a4 4 0 0 1 4 4v2a3 3 0 0 0 3 3h1"/><path d="M4 4v6M7 4v6M18 12v6M21 12v6"/>',
    ];

    public static function exists(string $name): bool
    {
        return isset(self::PATHS[$name]);
    }

    public static function render(string $name, string $class = 'ic'): string
    {
        $id = preg_match('/^[a-z0-9-]+$/', $name) === 1 ? $name : 'box';
        return '<svg class="' . CuiHtml::e($class) . '" aria-hidden="true" focusable="false"><use href="#i-' . $id . '"/></svg>';
    }

    public static function sprite(): string
    {
        $symbols = '';
        foreach (self::PATHS as $name => $path) {
            $symbols .= '<symbol id="i-' . $name . '" viewBox="0 0 24 24">' . $path . '</symbol>';
        }
        return '<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>' . $symbols . '</defs></svg>';
    }
}
