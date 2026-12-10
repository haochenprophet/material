# 统一事件时间线 · 设计说明

> 版本：v3.72.0 · 2026-12-10
> 目标：把零散的 trace、audit、lifecycle 事件统一成可读、可复用、可测试的时间线 UI。

## 1. 视觉基准

参考 `ai/red-arrows-tls-incident/report.html` 的“事件时间线”：

- 左侧时间；
- 中间竖向连线与状态节点；
- 右侧事件标题、说明、责任人与元信息；
- 状态颜色：
  - 绿：恢复/完成；
  - 红：故障/失败；
  - 黄：风险/待处理；
  - 蓝：普通进展；
  - 灰：作废/取消。

本项目将其产品化：

- 时间列固定宽度，移动端收窄；
- 事件卡使用轻边框，不抢正文；
- 日期分组；
- 可访问的 `<time datetime>`；
- 空态；
- 打印样式。

## 2. 组件

```text
framework/components/CuiTimeline.php
app/Data/TimelineEvent.php
```

### 2.1 CuiTimeline

```php
CuiTimeline::render(array $events, array $options = []): string
```

选项：

| 选项 | 默认 | 说明 |
|---|---|---|
| `label` | 事件时间线 | aria-label |
| `order` | asc | asc / desc |
| `group_by_day` | true | 是否显示日期分组 |
| `density` | comfortable | comfortable / compact |
| `empty_text` | 暂无事件 | 空态 |
| `class` | — | 附加 class |
| `show_actor` | true | 是否显示 actor |
| `limit` | 0 | 最多显示条数 |
| `time_format` | H:i | 时间列格式 |

事件字段（别名兼容）：

```php
[
  'at' => '2026-12-10 11:16:00',   // occurred_at/created_at/timeline_at 也可
  'title' => '严格验证与续期演练',
  'description' => 'Chrome 200；renew --dry-run 成功',
  'actor' => 'ops',
  'type' => 'fix',                 // badge
  'tone' => 'ok',                 // ok/warn/danger/info/muted
  'is_key' => true,
  'voided' => false,
  'href' => '/issues/1/trace',
  'meta' => ['P1', '阶段 验证'],
]
```

组件只做展示，不连接数据库、不写业务数据。

### 2.2 TimelineEvent 适配器

| 方法 | 来源 |
|---|---|
| `fromIssueTrace` | 问题 Trace 行 |
| `fromTaskTrace` | 任务中心 Trace 行 |
| `fromLifecycle` | order/payment/after-sales/contract/settlement/credit/requirement/release |
| `fromShipment` | 物流轨迹 shipment_event |
| `fromComment` | 评论/回复 |
| `fromAudit` | 审计事件 |
| `make` | 已规范化事件透传 |

适配器只做字段映射，保留原始状态与 actor。

## 3. 集成方式

```php
$events = array_map([TimelineEvent::class, 'fromLifecycle'], $detail['events']);
echo CuiTimeline::render($events, [
    'label' => '订单事件时间线',
    'order' => 'asc',
    'density' => 'compact',
]);
```

问题/任务等已有复杂编辑表格的页面：

- 保留可编辑表格作为“详细记录/编辑”；
- 在其上方增加只读时间线作为“快速理解”。

## 4. 状态色调

| tone | 场景 | 节点 |
|---|---|---|
| ok | done / paid / resolved / approved | 绿 |
| warn | pending / blocked / overdue / reviewing | 黄 |
| danger | failed / rejected / refunded / cancelled | 红 |
| info | created / shipped / normal progression | 蓝 |
| muted | void / draft / disabled | 灰 |

## 5. 响应式

- 桌面：时间 64px + 节点 18px + 内容；
- 紧凑：时间 50px；
- ≤640px：时间 50px，内容左移，时间可换行；
- 不横向滚动；
- 打印：事件卡不拆分。

## 6. 测试

```text
tests/timeline.php
```

覆盖：

- 渲染/空态；
- 正序/倒序；
- 日期分组；
- 状态色调；
- HTML 转义；
- 问题/任务/生命周期适配器。

## 7. 边界

- 不替代原始事件表；
- 不改变状态机；
- 不写数据库；
- 不删除任何事件；
- 复杂证据（图片/视频/文件）仍由原详情组件承载，时间线负责阅读摘要。

## 8. 导出

问题 Trace 支持只读 CSV：

```text
GET /issues/{id}/trace.csv
```

字段：时间、状态、类型、追踪项、Why、How、负责人、目标时间、阶段、级别、关键项、备注、作废时间。按当前用户可见问题范围校验，UTF-8 BOM。

