<?php
declare(strict_types=1);

/**
 * 网站优化 50 个检查点：内容/SEO/性能/无障碍/增长 各 10 条。
 * audit=auto 可由 WebsiteAuditEngine 自动检查；hybrid 半自动；manual 需人工/实验。
 * 纯数据，不访问数据库。
 */
final class WebsiteOptimizationChecks
{
    /** @return array<int,array<string,mixed>> */
    public static function data(): array
    {
        return [
            // 内容与信息架构
            self::c('C01', 'content', 'H1 唯一清晰', 'h1 唯一率', 'auto', 4, '标题不得误导或堆词', '每页 1 个 h1；h2/h3 分层；标题包含品类/料号/场景'),
            self::c('C02', 'content', '首屏价值主张', '首屏 5 秒理解率', 'hybrid', 5, '不夸大、不虚假承诺', '首屏写清“为谁、解决什么、下一步”；主标题+副标题+CTA'),
            self::c('C03', 'content', '信息层级与扫描路径', '扫描路径完成率', 'hybrid', 3, '不隐藏价格/MOQ/交期等关键信息', '主信息 > 辅助信息 > 操作；层级不超过 3 层'),
            self::c('C04', 'content', '术语与口径一致', '术语一致率', 'hybrid', 3, '不混淆物料/商品/店铺/卖家/企业', '统一“物料/商品/店铺/卖家/企业/项目”口径并写进文案规范'),
            self::c('C05', 'content', '空状态与错误状态', '空状态行动率', 'hybrid', 3, '不空白、不甩锅', '空状态给原因+下一步；错误给可恢复动作和联系方式'),
            self::c('C06', 'content', '价格/时效口径', '价格口径一致率', 'hybrid', 4, '含税/运费/币种/交期口径一致', '价格、MOQ、交期、运费口径统一且可追溯'),
            self::c('C07', 'content', '信任信息前置', '信任信息可见率', 'hybrid', 5, '不伪造认证/案例/评价', '认证、质检、信用、案例、售后政策前置到决策路径'),
            self::c('C08', 'content', '下一步行动明确', 'CTA 点击率', 'hybrid', 4, '不诱导、不误导', '每屏一个主 CTA；文案具体（询价/拿样/联系/对比）'),
            self::c('C09', 'content', '移动端可读性', '移动端可读率', 'auto', 3, '不横向滚动、不遮挡', '375/390 宽；字号/行高/触摸目标 44px；底部栏不遮挡'),
            self::c('C10', 'content', '内容时效', '过期内容占比', 'manual', 2, '不展示过期价格/政策/活动', '价格/库存/活动/政策标注更新时间；过期自动下架'),

            // SEO / 可发现性
            self::c('S01', 'seo', 'Title 合规', 'title 合规率', 'auto', 4, '不堆词、不重复', '15–60 字；核心词+场景+品牌；每页唯一'),
            self::c('S02', 'seo', 'Meta Description', 'desc 合规率', 'auto', 3, '不虚假、不堆词', '50–160 字；含场景、差异、行动；每页唯一'),
            self::c('S03', 'seo', 'Canonical', 'canonical 覆盖率', 'auto', 4, '不自指错误、不重复收录', '每页唯一 canonical；分页/筛选/排序参数规范化'),
            self::c('S04', 'seo', '标题层级', '标题层级合规率', 'auto', 3, '不跳级、不空标题', 'h1→h2→h3 不跳级；每页 1 个 h1'),
            self::c('S05', 'seo', '结构化数据', '结构化数据覆盖率', 'auto', 3, '不伪造评分/价格', 'Organization/Product/BreadcrumbList/FAQ 按页面类型输出'),
            self::c('S06', 'seo', '内链与面包屑', '内链覆盖/点击', 'hybrid', 3, '不死链、不堆链接', '面包屑+上下级+相关链接；锚文本具体'),
            self::c('S07', 'seo', '图片 Alt', 'alt 覆盖率', 'auto', 4, '不堆关键词', '信息图 alt 描述内容；装饰图 alt=""；不重复'),
            self::c('S08', 'seo', 'URL 语义', 'URL 可读率', 'manual', 2, '不暴露敏感参数', '语义化 slug；参数白名单；私有页不可猜'),
            self::c('S09', 'seo', 'Sitemap/Robots', '索引覆盖率', 'auto', 3, '不索引私有页', 'sitemap 分片；私有/后台 noindex；robots 正确'),
            self::c('S10', 'seo', 'Open Graph/分享卡片', '分享卡片完整率', 'auto', 3, '不误导、不盗图', 'og:title/desc/image/url；微信/企微/钉钉卡片'),

            // 性能
            self::c('P01', 'perf', 'TTFB/服务端耗时', 'TTFB', 'hybrid', 4, '不牺牲正确性', '缓存、索引、减少远程调用；目标 <500ms'),
            self::c('P02', 'perf', 'CSS/JS 预算', '资源体积', 'auto', 4, '不破坏功能', 'CSS ≤64KB；JS 按需/延迟；去重第三方'),
            self::c('P03', 'perf', '图片优化', '图片优化率', 'auto', 4, '不模糊、不拉伸', '尺寸匹配、WebP/AVIF、懒加载、占位图'),
            self::c('P04', 'perf', '字体加载', '字体阻塞', 'auto', 3, '不 FOIT/不闪动', 'font-display:swap；预加载关键字体；子集化'),
            self::c('P05', 'perf', '关键渲染路径', 'LCP', 'hybrid', 3, '不阻塞首屏', '关键 CSS 内联；非关键 JS 延迟；首屏优先'),
            self::c('P06', 'perf', '缓存与 CDN', '缓存命中率', 'auto', 3, '不缓存私有数据', '静态长缓存；HTML 短缓存；CDN 回源策略'),
            self::c('P07', 'perf', '查询 N+1', '查询数/页', 'manual', 4, '不拖垮数据库', '批量/预加载/索引；列表页禁止逐条查询'),
            self::c('P08', 'perf', '接口延迟', 'API P95', 'manual', 4, '不超时', '缓存、分页、异步、超时与降级'),
            self::c('P09', 'perf', '分页/加载更多', '翻页成功率', 'hybrid', 3, '不重复/不丢数据', '游标分页；保留筛选状态；失败可重试'),
            self::c('P10', 'perf', '弱网/低端机', '弱网可用率', 'manual', 3, '不白屏', '骨架屏、重试、离线提示、PWA 缓存'),

            // 无障碍
            self::c('A01', 'a11y', 'Lang/Viewport', 'lang/viewport 合规', 'auto', 4, '不禁用缩放', 'lang=zh-CN；viewport 不禁 user-scalable'),
            self::c('A02', 'a11y', '键盘可达', '键盘完成率', 'hybrid', 4, '无键盘陷阱', 'Tab 顺序合理；Enter/Space/Esc 可用'),
            self::c('A03', 'a11y', '焦点可见', '焦点可见率', 'hybrid', 4, '不隐藏焦点', 'focus-visible 样式；禁止 outline:none 无替代'),
            self::c('A04', 'a11y', '表单 Label', 'label 覆盖率', 'auto', 4, '不用 placeholder 代替 label', '每个输入有 label/aria-label；错误关联'),
            self::c('A05', 'a11y', '可访问名称', '可访问名称覆盖率', 'auto', 4, '不空按钮/链接', '按钮/链接有文本或 aria-label；图标按钮必须命名'),
            self::c('A06', 'a11y', '对比度', '对比度', 'manual', 4, '不低对比', '文本 4.5:1；大文本 3:1；状态不只靠颜色'),
            self::c('A07', 'a11y', '图片替代文本', 'alt 覆盖率', 'auto', 3, '不重复/不堆词', '同 S07；复杂图给长描述'),
            self::c('A08', 'a11y', 'ARIA/状态', '状态可访问率', 'auto', 3, '不滥用 ARIA', 'aria-pressed/expanded/live；原生控件优先'),
            self::c('A09', 'a11y', '错误提示/读屏', '错误可读率', 'hybrid', 4, '不只靠颜色', 'role=alert；错误关联字段；aria-live 播报'),
            self::c('A10', 'a11y', '动效/缩放', '减弱动效/缩放', 'auto', 3, '不眩晕', 'prefers-reduced-motion；200% 缩放不横向滚动'),

            // 增长/信任/运营
            self::c('G01', 'growth', '主 CTA', '主 CTA 点击率', 'hybrid', 5, '不诱导', '一屏一主 CTA；文案具体；位置固定'),
            self::c('G02', 'growth', '价格/运费/交期透明', '价格透明率', 'hybrid', 5, '不隐藏费用', '价格、MOQ、交期、运费、含税一次说清'),
            self::c('G03', 'growth', '表单摩擦', '表单完成率', 'hybrid', 4, '不强制不必要字段', '字段最少、分步、自动填充、错误即时'),
            self::c('G04', 'growth', '登录/权限拦截', '登录转化率', 'auto', 4, '不丢 return_to', '未登录拦截+回跳；游客可读；登录后恢复动作'),
            self::c('G05', 'growth', '信任/售后', '信任转化率', 'hybrid', 5, '不虚假承诺', '认证、质检、售后、退款、发票政策可见'),
            self::c('G06', 'growth', '个性化/推荐', '推荐点击/转化', 'manual', 4, '不杀熟、不信息茧房', '分群/场景/多样性；可关闭'),
            self::c('G07', 'growth', '收藏/对比/询价', '收藏/询价转化', 'hybrid', 4, '不骚扰', '收藏、对比、询价、清单路径短；可导出'),
            self::c('G08', 'growth', '分享/协作', '分享/协作率', 'hybrid', 3, '不泄露隐私', '分享、邀请同事、企业协作、权限控制'),
            self::c('G09', 'growth', '埋点/归因', '埋点覆盖率', 'auto', 3, '不采集 PII', '曝光/点击/转化/归因；事件命名规范'),
            self::c('G10', 'growth', '隐私/安全/合规', '合规通过率', 'auto', 5, '不违反法规/平台规则', 'CSP/CSRF/隐私/广告法/资质/数据最小化'),
        ];
    }

    public static function count(): int
    {
        return count(self::data());
    }

    /** @return array<string,array<string,mixed>> */
    public static function byCode(): array
    {
        $out = [];
        foreach (self::data() as $check) {
            $out[$check['code']] = $check;
        }
        return $out;
    }

    private static function c(string $code, string $theme, string $label, string $metric, string $audit, int $weight, string $guardrail, string $hint): array
    {
        return [
            'code' => $code,
            'theme' => $theme,
            'label' => $label,
            'metric' => $metric,
            'audit' => $audit,
            'weight' => $weight,
            'guardrail' => $guardrail,
            'hint' => $hint,
        ];
    }
}
