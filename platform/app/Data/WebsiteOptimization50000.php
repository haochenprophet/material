<?php
declare(strict_types=1);

/**
 * 网站全面优化 50000 条方案：100 个落点 × 50 个检查点 × 10 个动作模式。
 *
 * 流式生成，不在内存中保存 50000 条；CSV/报告由 CLI 逐条输出。
 * 每条方案 = 落点 + 检查点 + 动作，含动作、公式/规则、指标、护栏、优先级、责任方、落地钩子、验收标准。
 * 纯领域引擎，不访问数据库、不修改线上流量。
 */
final class WebsiteOptimization50000
{
    public const RULE_VERSION = 'website-optimization-50000/v1';
    public const PER_SURFACE = 500;   // 50 checks × 10 actions
    public const PER_CHECK = 1000;    // 100 surfaces × 10 actions
    public const PER_ACTION = 5000;   // 100 surfaces × 50 checks

    /** @var array<string,array<string,string>>|null */
    private static ?array $surfaceIndex = null;

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $checkIndex = null;

    /** @var array<string,array<string,mixed>>|null */
    private static ?array $actionIndex = null;

    public static function count(): int
    {
        return WebsiteOptimizationSurfaces::count() * WebsiteOptimizationChecks::count() * WebsiteOptimizationActions::count();
    }

    /** @return Generator<int,array<string,mixed>> */
    public static function iterate(): Generator
    {
        $i = 0;
        foreach (WebsiteOptimizationSurfaces::data() as $surface) {
            foreach (WebsiteOptimizationChecks::data() as $check) {
                foreach (WebsiteOptimizationActions::data() as $action) {
                    $i++;
                    yield $i => self::buildRule($i, $surface, $check, $action);
                }
            }
        }
    }

    /** @return array<string,mixed>|null */
    public static function find(string $id): ?array
    {
        if (preg_match('/^WEB-(\d{5})$/', $id, $m) !== 1) {
            return null;
        }
        $n = (int) $m[1];
        if ($n < 1 || $n > self::count()) {
            return null;
        }
        $i = $n - 1;
        $surfaces = WebsiteOptimizationSurfaces::data();
        $checks = WebsiteOptimizationChecks::data();
        $actions = WebsiteOptimizationActions::data();
        $surface = $surfaces[intdiv($i, self::PER_SURFACE)];
        $rem = $i % self::PER_SURFACE;
        $check = $checks[intdiv($rem, 10)];
        $action = $actions[$rem % 10];
        return self::buildRule($n, $surface, $check, $action);
    }

    /** @return array<string,mixed> */
    public static function summary(): array
    {
        $surfaces = WebsiteOptimizationSurfaces::data();
        $checks = WebsiteOptimizationChecks::data();
        $actions = WebsiteOptimizationActions::data();
        $bySurface = [];
        foreach ($surfaces as $s) {
            $bySurface[$s['code']] = self::PER_SURFACE;
        }
        $byCheck = [];
        foreach ($checks as $c) {
            $byCheck[$c['code']] = self::PER_CHECK;
        }
        $byAction = [];
        foreach ($actions as $a) {
            $byAction[$a['code']] = self::PER_ACTION;
        }
        $byTheme = ['content' => 10000, 'seo' => 10000, 'perf' => 10000, 'a11y' => 10000, 'growth' => 10000];
        $byPriority = ['P0' => 0, 'P1' => 0, 'P2' => 0];
        $byEffort = ['S' => 0, 'M' => 0, 'L' => 0];
        $byOwner = [];
        foreach (self::iterate() as $rule) {
            $byPriority[$rule['priority']] = ($byPriority[$rule['priority']] ?? 0) + 1;
            $byEffort[$rule['effort']] = ($byEffort[$rule['effort']] ?? 0) + 1;
            $byOwner[$rule['owner']] = ($byOwner[$rule['owner']] ?? 0) + 1;
        }
        return [
            'total' => self::count(),
            'surfaces' => count($surfaces),
            'checks' => count($checks),
            'actions' => count($actions),
            'by_surface' => $bySurface,
            'by_check' => $byCheck,
            'by_action' => $byAction,
            'by_theme' => $byTheme,
            'by_priority' => $byPriority,
            'by_effort' => $byEffort,
            'by_owner' => $byOwner,
            'rule_version' => self::RULE_VERSION,
        ];
    }

    /**
     * @param array<string,mixed> $criteria surface/check/action/theme/priority/owner/effort/q/limit
     * @return Generator<int,array<string,mixed>>
     */
    public static function filter(array $criteria): Generator
    {
        $limit = isset($criteria['limit']) ? max(1, (int) $criteria['limit']) : 0;
        $n = 0;
        foreach (self::iterate() as $rule) {
            if (isset($criteria['surface']) && (string) $criteria['surface'] !== '' && $rule['surface'] !== (string) $criteria['surface']) {
                continue;
            }
            if (isset($criteria['check']) && (string) $criteria['check'] !== '' && $rule['check'] !== (string) $criteria['check']) {
                continue;
            }
            if (isset($criteria['action']) && (string) $criteria['action'] !== '' && $rule['action'] !== (string) $criteria['action']) {
                continue;
            }
            if (isset($criteria['theme']) && (string) $criteria['theme'] !== '' && $rule['check_theme'] !== (string) $criteria['theme']) {
                continue;
            }
            if (isset($criteria['priority']) && (string) $criteria['priority'] !== '' && $rule['priority'] !== (string) $criteria['priority']) {
                continue;
            }
            if (isset($criteria['owner']) && (string) $criteria['owner'] !== '' && $rule['owner'] !== (string) $criteria['owner']) {
                continue;
            }
            if (isset($criteria['effort']) && (string) $criteria['effort'] !== '' && $rule['effort'] !== (string) $criteria['effort']) {
                continue;
            }
            if (isset($criteria['q']) && (string) $criteria['q'] !== '') {
                $haystack = mb_strtolower($rule['plan'] . ' ' . $rule['check_label'] . ' ' . $rule['surface_label'] . ' ' . $rule['id']);
                if (mb_stripos($haystack, mb_strtolower((string) $criteria['q'])) === false) {
                    continue;
                }
            }
            yield $rule;
            $n++;
            if ($limit > 0 && $n >= $limit) {
                return;
            }
        }
    }

    /**
     * 为一个落点推荐 TopN 方案；signals: checkCode => 0..1（1=问题严重）。
     * @param array<string,float|int> $signals
     * @return array<int,array<string,mixed>>
     */
    public static function evaluateSurface(string $surfaceCode, array $signals = [], int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $surface = self::surfaceIndex()[$surfaceCode] ?? null;
        if ($surface === null) {
            throw new InvalidArgumentException('未知网站落点: ' . $surfaceCode);
        }
        $scored = [];
        $surfaces = WebsiteOptimizationSurfaces::data();
        $surfaceIndex = 0;
        foreach ($surfaces as $i => $item) {
            if ($item['code'] === $surfaceCode) {
                $surfaceIndex = $i;
                break;
            }
        }
        foreach (WebsiteOptimizationChecks::data() as $checkIndex => $check) {
            $signal = isset($signals[$check['code']]) ? max(0.0, min(1.0, (float) $signals[$check['code']])) : 0.5;
            foreach (WebsiteOptimizationActions::data() as $actionIndex => $action) {
                $n = $surfaceIndex * self::PER_SURFACE + $checkIndex * 10 + $actionIndex + 1;
                $rule = self::buildRule($n, $surface, $check, $action);
                $fit = (float) $rule['fit'];
                $weight = ((int) $check['weight']) / 5;
                $priority = self::priorityWeight($rule['priority']);
                $score = 0.35 * $fit + 0.20 * $weight + 0.20 * $priority + 0.25 * $signal;
                $rule['score'] = round(max(0.0, min(1.0, $score)), 4);
                $rule['signal'] = round($signal, 4);
                $rule['why'] = 'fit=' . $fit . ' / weight=' . $check['weight'] . ' / priority=' . $rule['priority'];
                $scored[] = $rule;
            }
        }
        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($a['id'], $b['id']));
        return array_slice($scored, 0, $limit);
    }

    /**
     * 把一次页面审计结果映射为落地方案（按失败检查点）。
     * @param array<string,mixed> $audit WebsiteAuditEngine::audit() 的结果
     * @return array<string,mixed>
     */
    public static function planForAudit(string $surfaceCode, array $audit): array
    {
        $failed = array_values(array_filter((array) ($audit['failed'] ?? []), static fn($v): bool => is_string($v)));
        $plans = [];
        foreach ($failed as $checkCode) {
            $plans[$checkCode] = self::evaluateSurface($surfaceCode, [$checkCode => 1.0], 5);
        }
        return [
            'surface' => $surfaceCode,
            'score' => $audit['score'] ?? null,
            'failed' => $failed,
            'plans' => $plans,
        ];
    }

    /** @return array<int,string> */
    public static function csvHeader(): array
    {
        return ['id', 'surface', 'surface_label', 'surface_kind', 'surface_route', 'audience', 'stage', 'check', 'theme', 'check_label', 'check_metric', 'action', 'action_label', 'plan', 'metric', 'guardrail', 'priority', 'fit', 'effort', 'owner', 'phase', 'hook', 'acceptance'];
    }

    /** @param array<string,mixed> $rule @return array<int,string|int|float> */
    public static function csvRow(array $rule): array
    {
        return [
            $rule['id'], $rule['surface'], $rule['surface_label'], $rule['surface_kind'], $rule['surface_route'],
            $rule['audience'], $rule['stage'], $rule['check'], $rule['check_theme'], $rule['check_label'],
            $rule['check_metric'], $rule['action'], $rule['action_label'], $rule['plan'], $rule['metric'],
            $rule['guardrail'], $rule['priority'], $rule['fit'], $rule['effort'], $rule['owner'],
            $rule['phase'], $rule['hook'], $rule['acceptance'],
        ];
    }

    public static function renderSummaryMarkdown(): string
    {
        $summary = self::summary();
        $md = self::introMarkdown();
        $md .= "\n\n## 3. 50000 条矩阵总览\n\n";
        $md .= "| 维度 | 数量 | 说明 |\n|---|---:|---|\n";
        $md .= "| 网站落点 | " . (int) $summary['surfaces'] . " | 60 个页面 + 40 个组件/跨切面 |\n";
        $md .= "| 检查点 | " . (int) $summary['checks'] . " | 内容/SEO/性能/无障碍/增长各 10 条 |\n";
        $md .= "| 动作模式 | " . (int) $summary['actions'] . " | 诊断/简化/澄清/加速/个性化/信任/转化/留存/度量/护栏 |\n";
        $md .= "| 方案总数 | **" . (int) $summary['total'] . "** | 100 × 50 × 10 |\n\n";
        $md .= "优先级：P0 " . (int) ($summary['by_priority']['P0'] ?? 0) . " 条，P1 " . (int) ($summary['by_priority']['P1'] ?? 0) . " 条，P2 " . (int) ($summary['by_priority']['P2'] ?? 0) . " 条。\n\n";
        $md .= "工作量：S " . (int) ($summary['by_effort']['S'] ?? 0) . " 条，M " . (int) ($summary['by_effort']['M'] ?? 0) . " 条，L " . (int) ($summary['by_effort']['L'] ?? 0) . " 条。\n\n";
        $md .= "> 完整 50000 条明细：`storage/website-optimization-50000.csv`（由 CLI 生成，可用 Excel/BI 打开；本 Markdown 只放矩阵、索引和每个落点 Top3 示例）。\n\n";

        $md .= "## 4. 100 个网站落点\n\n| # | 落点 | 类型 | 路由/组件 | 受众 | 阶段 | 优先级 |\n|---:|---|---|---|---|---|---|\n";
        foreach (WebsiteOptimizationSurfaces::data() as $i => $s) {
            $md .= '| ' . ($i + 1) . ' | ' . self::cell($s['label']) . ' | ' . self::cell($s['kind']) . ' | ' . self::cell($s['route']) . ' | ' . self::cell($s['audience']) . ' | ' . self::cell($s['stage']) . ' | ' . self::cell($s['priority']) . " |\n";
        }

        $md .= "\n## 5. 50 个检查点\n\n| # | 检查 | 主题 | 指标 | 审计方式 | 权重 |\n|---:|---|---|---|---|---:|\n";
        foreach (WebsiteOptimizationChecks::data() as $i => $c) {
            $md .= '| ' . ($i + 1) . ' | ' . self::cell($c['label']) . ' | ' . self::cell($c['theme']) . ' | ' . self::cell($c['metric']) . ' | ' . self::cell($c['audit']) . ' | ' . (int) $c['weight'] . " |\n";
        }

        $md .= "\n## 6. 10 个动作模式\n\n| 动作 | 说明 | 工作量 | 适用主题 |\n|---|---|---|---|\n";
        foreach (WebsiteOptimizationActions::data() as $a) {
            $fits = [];
            foreach ($a['fit'] as $theme => $fit) {
                if ((float) $fit >= 0.6) {
                    $fits[] = $theme . ':' . $fit;
                }
            }
            $md .= '| ' . self::cell($a['label']) . ' | ' . self::cell($a['template']) . ' | ' . self::cell($a['effort']) . ' | ' . self::cell(implode(' / ', $fits)) . " |\n";
        }

        $md .= "\n## 7. 代码实现与运行\n\n";
        $md .= "实现文件：`app/Data/WebsiteOptimizationSurfaces.php`（100 落点）、`app/Data/WebsiteOptimizationChecks.php`（50 检查）、`app/Data/WebsiteOptimizationActions.php`（10 动作）、`app/Data/WebsiteOptimization50000.php`（流式目录/评估）、`app/Data/WebsiteAuditEngine.php`（HTML 审计）、`bin/website-optimization.php`（CLI）、`tests/website-optimization-50000.php`（测试）。\n\n";
        $md .= "```text\n# 统计\nphp material/platform/bin/website-optimization.php --summary\n\n# 导出 50000 条 CSV\nphp material/platform/bin/website-optimization.php --csv\n\n# 查询某落点 Top20\nphp material/platform/bin/website-optimization.php --eval=material-detail --limit=20\n\n# 审计一个 HTML 文件并映射方案\nphp material/platform/bin/website-optimization.php --audit-file=storage/sample.html --surface=home\n\n# 测试\nphp material/platform/tests/website-optimization-50000.php\n```\n\n";
        $md .= "审计引擎覆盖约 25 个可自动检查项（title/meta/canonical/h1/alt/label/button/OG/JSON-LD/缓存头/安全头/图片懒加载等），其余为 hybrid/manual；审计只读、不改页面。落地顺序：先 P0 落点 + P0 检查（性能/SEO/无障碍/转化），影子审计 → 小流量 → 全量。\n\n";

        $md .= "## 8. 每个落点 Top3 示例（完整 50000 条见 CSV）\n\n";
        foreach (WebsiteOptimizationSurfaces::data() as $surface) {
            $top = self::evaluateSurface($surface['code'], [], 3);
            $md .= "### " . self::cell($surface['label']) . "（" . self::cell($surface['route']) . "）\n\n";
            $md .= "| ID | 检查 | 动作 | 方案 | 指标 | 优先级 |\n|---|---|---|---|---|---|\n";
            foreach ($top as $rule) {
                $md .= '| ' . self::cell($rule['id']) . ' | ' . self::cell($rule['check_label']) . ' | ' . self::cell($rule['action_label']) . ' | ' . self::cell($rule['plan']) . ' | ' . self::cell($rule['metric']) . ' | ' . self::cell($rule['priority']) . " |\n";
            }
            $md .= "\n";
        }

        $md .= "## 9. 验收指标\n\n";
        $md .= "| 维度 | 指标 | 目标 | 护栏 |\n|---|---|---|---|\n";
        $md .= "| 体验 | LCP / INP / CLS | LCP≤2.5s、INP≤200ms、CLS≤0.1 | 不牺牲功能/正确性 |\n";
        $md .= "| 可访问性 | WCAG 2.1 AA | 关键页 0 严重问题 | 不隐藏内容/不禁用缩放 |\n";
        $md .= "| SEO | 收录/点击/结构化数据 | 索引覆盖≥90%，CTR 提升 | 不黑帽/不误导 |\n";
        $md .= "| 转化 | 询价/收藏/下单转化 | 分页面提升≥10% | 不诱导/价格真实 |\n";
        $md .= "| 留存 | 7/30 日留存、复购 | 分群提升 | 不骚扰/可退订 |\n";
        $md .= "| 信任 | 认证/质检/售后可见 | 关键页 100% | 不伪造 |\n";
        $md .= "| 运营 | 审计通过率/修复周期 | P0 7 天内修复 | 可回滚/留痕 |\n\n";

        $md .= "## 10. 参考\n\n";
        $md .= "1. web.dev Core Web Vitals：https://web.dev/articles/vitals\n";
        $md .= "2. WCAG 2.1：https://www.w3.org/TR/WCAG21/\n";
        $md .= "3. Google SEO Starter Guide：https://developers.google.com/search/docs/fundamentals/seo-starter-guide\n";
        $md .= "4. web.dev Learn Performance：https://web.dev/learn/performance\n";
        $md .= "5. Nielsen Norman Group B2B UX：https://www.nngroup.com/articles/b2b-ux/\n";
        $md .= "6. 抖音电商商家体验分规范：https://school.jinritemai.com/doudian/web/articlev0/103956\n";
        $md .= "7. 抖音算法公开课：https://95152.douyin.com/understand-algorithm\n";
        return $md;
    }

    /** @param array<string,mixed> $surface @param array<string,mixed> $check @param array<string,mixed> $action @return array<string,mixed> */
    private static function buildRule(int $n, array $surface, array $check, array $action): array
    {
        $fit = (float) ($action['fit'][$check['theme']] ?? 0.5);
        $priority = self::combinePriority($surface['priority'], (int) $check['weight'], $fit);
        $vars = [
            '{surface}' => $surface['label'],
            '{route}' => $surface['route'],
            '{check}' => $check['label'],
            '{hint}' => $check['hint'],
            '{metric}' => $check['metric'],
            '{guardrail}' => $check['guardrail'],
            '{action}' => $action['label'],
        ];
        $plan = strtr((string) $action['template'], $vars);
        return [
            'id' => 'WEB-' . str_pad((string) max(1, $n), 5, '0', STR_PAD_LEFT),
            'surface' => $surface['code'],
            'surface_label' => $surface['label'],
            'surface_kind' => $surface['kind'],
            'surface_route' => $surface['route'],
            'audience' => $surface['audience'],
            'stage' => $surface['stage'],
            'check' => $check['code'],
            'check_theme' => $check['theme'],
            'check_label' => $check['label'],
            'check_metric' => $check['metric'],
            'check_audit' => $check['audit'],
            'check_weight' => (int) $check['weight'],
            'action' => $action['code'],
            'action_label' => $action['label'],
            'plan' => $plan,
            'metric' => $check['metric'],
            'guardrail' => $check['guardrail'] . '；' . $action['guardrail'],
            'priority' => $priority,
            'fit' => round($fit, 2),
            'effort' => $action['effort'],
            'owner' => $action['owner'],
            'phase' => $priority === 'P0' ? 0 : ($priority === 'P1' ? 1 : 2),
            'hook' => self::hook($surface),
            'acceptance' => $check['metric'] . ' 提升 ≥10% 或达标；' . $check['guardrail'] . ' 不退化',
            'rule_version' => self::RULE_VERSION,
        ];
    }

    private static function combinePriority(string $surface, int $weight, float $fit): string
    {
        $surfaceRank = ['P0' => 0, 'P1' => 1, 'P2' => 2][$surface] ?? 1;
        $weightRank = $weight >= 5 ? 0 : ($weight === 4 ? 1 : 2);
        $fitRank = $fit >= 0.90 ? 0 : ($fit >= 0.70 ? 1 : 2);
        $rank = max($surfaceRank, $weightRank, $fitRank);
        return ['P0', 'P1', 'P2'][$rank];
    }

    private static function priorityWeight(string $priority): float
    {
        return ['P0' => 1.0, 'P1' => 0.7, 'P2' => 0.4][$priority] ?? 0.5;
    }

    /** @param array<string,mixed> $surface */
    private static function hook(array $surface): string
    {
        if ($surface['kind'] === 'page') {
            return 'views/pages/' . $surface['code'] . '.php';
        }
        if ($surface['kind'] === 'component') {
            return 'views/components/' . $surface['code'] . '.php';
        }
        return 'framework/CuiLayout.php';
    }

    private static function surfaceIndex(): array
    {
        if (self::$surfaceIndex === null) {
            self::$surfaceIndex = WebsiteOptimizationSurfaces::byCode();
        }
        return self::$surfaceIndex;
    }

    private static function cell(string $text): string
    {
        $text = str_replace(['|', "\r", "\n"], ['／', ' ', ' '], trim($text));
        return $text === '' ? '-' : $text;
    }

    private static function introMarkdown(): string
    {
        return <<<'MD'
# 网站全面优化 50000 条：100 个落点 × 50 个检查点 × 10 个动作

> 版本：v1.0  
> 日期：2026-11-26  
> 范围：`material/platform` 网站全站  
> 结构：100 个网站落点 × 50 个检查点 × 10 个动作模式 = **50000 条**  
> 代码：`WebsiteOptimizationSurfaces` / `WebsiteOptimizationChecks` / `WebsiteOptimizationActions` / `WebsiteOptimization50000` / `WebsiteAuditEngine` + CLI + 测试  
> 性质：可执行规则库 + 页面审计工具；不直接改线上流量、不写数据库、不做未确认删除。

## 0. 摘要

网站优化不能只靠“改文案/换按钮”。本方案把全站拆成 **100 个可落地落点**（首页、搜索、详情、BOM、店铺、卖家、买家、企业、后台、组件、跨切面），用 **50 个检查点**（内容、SEO、性能、无障碍、增长）和 **10 个动作模式**（诊断、简化、澄清、加速、个性化、信任、转化、留存、度量、护栏）组合出 **50000 条**可执行方案。

核心目标：

1. **体验**：更快（LCP/INP/CLS）、更清晰、更可访问。
2. **转化**：询价、收藏、下单、复购路径更短更可信。
3. **信任**：认证、质检、售后、价格口径前置。
4. **运营**：每个落点有 owner、优先级、指标、护栏、验收标准。
5. **可持续**：规则可筛选、可实验、可回滚；审计只读，修复有证据。

## 1. 方法与研究

- **性能**：Core Web Vitals（LCP/INP/CLS）+ 资源预算 + 缓存/CDN + 弱网降级；先测 TTFB/关键路径，再谈视觉。
- **SEO**：title/description/canonical/heading/结构化数据/内链/sitemap；公开页可索引、私有页 noindex。
- **无障碍**：WCAG 2.1 AA；键盘、焦点、label、名称、对比度、错误播报、减少动效、200% 缩放。
- **转化/信任**：B2B 决策链长，价格/MOQ/交期/认证/售后必须前置；CTA 要具体，表单要少字段。
- **内容/信息架构**：一屏一个主任务；术语统一；空状态/错误状态给下一步。
- **运营**：每个落点有 owner 和指标；P0 先修，P1 做实验，P2 长期；审计→修复→复测闭环。

## 2. 设计原则

1. **先诊断后优化**：每条方案都从基线/差距开始，不做无依据改版。
2. **先主路径后边缘**：P0 落点（首页/搜索/详情/BOM/下单/登录/卖家/后台）优先。
3. **先可信后花哨**：认证/质检/价格/售后优先于动效和装饰。
4. **先移动后桌面**：375/390 宽优先；触摸目标 44px。
5. **先护栏后增长**：合规/隐私/安全/降级不通过，不做增长实验。
6. **可度量**：每条方案有指标与验收；无指标不上线。
MD;
    }
}
