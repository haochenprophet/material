<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/app/bootstrap.php';

/**
 * 并发竞争注入：让仓储的首个 SELECT 全部返回 false 一次，模拟另一连接已写入同 program_id。
 * 仅用于 UPSERT 并发冲突重试测试。
 */
final class RerRaceStatement extends PDOStatement
{
    public static int $skipSelectOnce = 0;

    public function fetchColumn(int $column = 0): mixed
    {
        if (self::$skipSelectOnce > 0) {
            self::$skipSelectOnce--;
            return false;
        }
        return parent::fetchColumn($column);
    }
}

$pass = 0;
$fail = 0;
function rer_check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo '  PASS  ' . $label . PHP_EOL; }
    else { $fail++; echo '  FAIL  ' . $label . PHP_EOL; }
}
function rer_throws(callable $fn, string $class): bool
{
    try {
        $fn();
    } catch (Throwable $e) {
        return $e instanceof $class;
    }
    return false;
}
/** @param array<int,array<string,mixed>> $rows @return array<string,mixed> */
function rer_find(array $rows, string $key, mixed $value): array
{
    foreach ($rows as $row) {
        if ((string) ($row[$key] ?? '') === (string) $value) { return $row; }
    }
    return [];
}
/** 与 database/131_rnd_excellence.sql 字段一致的 SQLite 内存 schema。 */
function rer_schema(PDO $pdo, bool $constrainedAssessment = false, bool $withEventTable = true): void
{
    $assessmentCheck = $constrainedAssessment ? ', CHECK (program_id <> 2)' : '';
    $pdo->exec("CREATE TABLE sc_rnd_excellence_assessment (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        vision_json TEXT NOT NULL,
        team_json TEXT NOT NULL,
        craft_json TEXT NOT NULL,
        demo_json TEXT NOT NULL,
        ship_json TEXT NOT NULL,
        review_json TEXT NOT NULL,
        secrecy TEXT NOT NULL DEFAULT 'internal',
        redlines_json TEXT NOT NULL,
        claims_json TEXT NOT NULL,
        dri_json TEXT NOT NULL,
        hardware_json TEXT NOT NULL DEFAULT '',
        updated_by TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        UNIQUE(program_id){$assessmentCheck}
    )");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_focus (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NULL,
        action TEXT NOT NULL,
        title TEXT NOT NULL,
        reason TEXT NOT NULL,
        revisit_condition TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'active',
        created_by TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE sc_rnd_excellence_review (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        program_id INTEGER NOT NULL,
        stage_code TEXT NOT NULL DEFAULT '',
        review_type TEXT NOT NULL DEFAULT 'product_review',
        status TEXT NOT NULL DEFAULT 'planned',
        scheduled_at TEXT NOT NULL,
        attendees_json TEXT NOT NULL,
        note TEXT NOT NULL,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    if ($withEventTable) {
        $pdo->exec("CREATE TABLE sc_rnd_excellence_event (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            program_id INTEGER NOT NULL DEFAULT 0,
            entity_type TEXT NOT NULL DEFAULT '',
            entity_id INTEGER NOT NULL DEFAULT 0,
            action TEXT NOT NULL DEFAULT '',
            actor TEXT NOT NULL DEFAULT '',
            payload_json TEXT NOT NULL,
            prev_hash TEXT NOT NULL DEFAULT '',
            row_hash TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL
        )");
    }
}
function rer_count(PDO $pdo, string $table): int
{
    $allowed = ['sc_rnd_excellence_assessment', 'sc_rnd_excellence_focus', 'sc_rnd_excellence_review', 'sc_rnd_excellence_event'];
    if (!in_array($table, $allowed, true)) { return -1; }
    return (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}
/** 标准评估夹具（可覆盖 vision/craft/secrecy 等）。 */
function rer_assessment(array $overrides = []): array
{
    return array_merge([
        'vision' => [
            'user' => '创意专业人士',
            'pain' => '移动办公性能与续航不可兼得',
            'north_star' => '开盖即用、全天续航、零噪音',
            'not_doing' => '不做游戏本堆料',
            'mission' => '让专业创作者在任何地方完成最好作品',
            'success_metric' => 'NPS ≥ 60 且续航 ≥ 18h',
            'dri' => '陈工',
        ],
        'team' => ['size' => 24, 'a_players' => 8, 'key_roles' => ['ME 负责人', 'EE 负责人'], 'committee_risk' => false],
        'craft' => ['simplicity' => 4, 'design' => 5, 'integration' => 4, 'quality' => 5, 'experience' => 4],
        'demo' => ['evidence_type' => 'live_demo', 'evidence_ref' => 'demo/x1-2026-11-20.mp4', 'reviewed_at' => '2026-11-20', 'executives' => ['CEO', 'CTO']],
        'ship' => ['milestone_committed' => '2026-12-01', 'milestone_actual' => '2026-12-03', 'delay_reason' => '认证复测', 'tradeoffs' => ['推迟颜色版本']],
        'review' => ['cadence' => 'weekly', 'last_review' => '2026-11-27', 'next_review' => '2026-12-04', 'attendees' => ['陈工', '王工']],
        'secrecy' => 'confidential',
        'redlines' => ['电池安全'],
        'claims' => [
            ['claim' => '全天续航 20 小时', 'evidence' => 'battery-report-v3', 'verified' => true],
            ['claim' => '零噪音', 'evidence' => 'acoustic-report-v1', 'verified' => false],
        ],
        'dri_scopes' => [
            'stage' => '陈工（门禁 DRI）',
            'checks' => '王工（检查项 DRI）',
            'tasks' => '李工（任务 DRI）',
            'risks' => '赵工（风险 DRI）',
            'decisions' => '周工（决策 DRI）',
        ],
    ], $overrides);
}

echo 'Jobs 卓越 迭代2 仓储 tests · v' . APP_VERSION . PHP_EOL . PHP_EOL;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rer_schema($pdo);
$repo = new PdoRndExcellenceRepository($pdo);

// ---------- 评估 upsert：新增 ----------
$repo->saveAssessment(1, rer_assessment(), '陈工');
$row = $repo->assessment(1);
rer_check('saveAssessment 新增评估', $row !== null && (int) $row['id'] > 0 && (int) $row['program_id'] === 1);
rer_check('评估 JSON 往返（Vision）', ($row['vision']['user'] ?? '') === '创意专业人士'
    && ($row['vision']['north_star'] ?? '') === '开盖即用、全天续航、零噪音'
    && ($row['vision']['dri'] ?? '') === '陈工');
rer_check('评估 JSON 往返（Team/Craft）', (int) ($row['team']['size'] ?? 0) === 24 && (int) ($row['team']['a_players'] ?? 0) === 8
    && ($row['team']['key_roles'] ?? []) === ['ME 负责人', 'EE 负责人'] && ($row['team']['committee_risk'] ?? true) === false
    && (float) ($row['craft']['design'] ?? 0) === 5.0 && (float) ($row['craft']['experience'] ?? 0) === 4.0);
rer_check('评估 JSON 往返（Demo/Ship/Review）', ($row['demo']['evidence_type'] ?? '') === 'live_demo'
    && ($row['demo']['reviewed_at'] ?? '') === '2026-11-20' && ($row['ship']['tradeoffs'] ?? []) === ['推迟颜色版本']
    && ($row['review']['cadence'] ?? '') === 'weekly' && ($row['review']['attendees'] ?? []) === ['陈工', '王工']);
rer_check('评估密级/红线/claims', ($row['secrecy'] ?? '') === 'confidential' && ($row['redlines'] ?? []) === ['电池安全']
    && count($row['claims'] ?? []) === 2 && ($row['claims'][0]['id'] ?? '') === 'ACL-1-1'
    && ($row['claims'][0]['verified'] ?? false) === true && ($row['claims'][1]['verified'] ?? true) === false);
rer_check('DRI 深度往返（五范围）', ($row['dri_scopes']['stage'] ?? '') === '陈工（门禁 DRI）'
    && ($row['dri_scopes']['checks'] ?? '') === '王工（检查项 DRI）' && ($row['dri_scopes']['tasks'] ?? '') === '李工（任务 DRI）'
    && ($row['dri_scopes']['risks'] ?? '') === '赵工（风险 DRI）' && ($row['dri_scopes']['decisions'] ?? '') === '周工（决策 DRI）'
    && array_keys($row['dri_scopes']) === ['stage', 'checks', 'tasks', 'risks', 'decisions']);
rer_check('评估 actor/时间戳', ($row['updated_by'] ?? '') === '陈工' && ($row['created_at'] ?? '') !== '' && ($row['updated_at'] ?? '') !== '');
$saveEvents = $repo->events();
rer_check('saveAssessment 写入 assessment_saved 事件', count($saveEvents) === 1
    && ($saveEvents[0]['action'] ?? '') === 'assessment_saved' && ($saveEvents[0]['entity_type'] ?? '') === 'assessment'
    && (int) ($saveEvents[0]['entity_id'] ?? 0) === (int) $row['id'] && ($saveEvents[0]['actor'] ?? '') === '陈工'
    && (int) ($saveEvents[0]['program_id'] ?? 0) === 1);
rer_check('事件 payload 为摘要且已解码', is_array($saveEvents[0]['payload'] ?? null)
    && ($saveEvents[0]['payload']['program_id'] ?? 0) === 1 && ($saveEvents[0]['payload']['claims'] ?? 0) === 2
    && !array_key_exists('vision', $saveEvents[0]['payload']) && is_string($saveEvents[0]['payload_json'] ?? null));
rer_check('assessments 列表 JSON 已解码', count($repo->assessments()) === 1 && is_array($repo->assessments()[0]['vision'] ?? null)
    && is_array($repo->assessments()[0]['claims'] ?? null));
rer_check('assessments 列表含 DRI 深度', is_array($repo->assessments()[0]['dri_scopes'] ?? null)
    && array_keys($repo->assessments()[0]['dri_scopes']) === ['stage', 'checks', 'tasks', 'risks', 'decisions']);
rer_check('assessment 不存在返回 null', $repo->assessment(99999) === null && $repo->assessment(0) === null);
rer_check('程序 ID 非法拒绝', rer_throws(static fn () => $repo->saveAssessment(0, []), InvalidArgumentException::class));

// ---------- 评估 upsert：更新 / 幂等 ----------
$firstId = (int) $row['id'];
$updated = rer_assessment();
$updated['vision']['mission'] = '让创作不受地点限制';
$updated['craft']['simplicity'] = 5;
$updated['dri_scopes']['stage'] = '新门禁 DRI';
$updated['hardware'] = ['prototype_rounds' => 3, 'new_sku' => false, 'thermal' => ['validated' => true, 'max_surface_c' => 42]];
$repo->saveAssessment(1, $updated, '李工');
$row = $repo->assessment(1);
rer_check('upsert 更新不新增行', count($repo->assessments()) === 1 && (int) $row['id'] === $firstId
    && ($row['vision']['mission'] ?? '') === '让创作不受地点限制' && (float) ($row['craft']['simplicity'] ?? 0) === 5.0
    && ($row['updated_by'] ?? '') === '李工' && ($row['dri_scopes']['stage'] ?? '') === '新门禁 DRI'
    && ($row['dri_scopes']['checks'] ?? '') === '王工（检查项 DRI）'
    && ($row['hardware']['prototype_rounds'] ?? 0) === 3 && ($row['hardware']['thermal']['max_surface_c'] ?? 0) === 42);
$repo->saveAssessment(1, $updated, '李工');
rer_check('upsert 幂等（重复保存仍 1 行）', count($repo->assessments()) === 1 && (int) $repo->assessment(1)['id'] === $firstId);

// ---------- 评估：最小数据 / 结构校验 ----------
$repo->saveAssessment(2, [], '系统');
$minimal = $repo->assessment(2);
rer_check('空评估使用默认结构', $minimal !== null && ($minimal['vision']['user'] ?? 'x') === ''
    && array_keys($minimal['vision']) === ['user', 'pain', 'north_star', 'not_doing', 'mission', 'success_metric', 'dri']
    && (float) ($minimal['craft']['simplicity'] ?? -1) === 0.0 && ($minimal['secrecy'] ?? '') === 'internal'
    && ($minimal['redlines'] ?? ['x']) === [] && ($minimal['claims'] ?? ['x']) === []);
rer_check('DRI 缺省为空结构', ($minimal['dri_scopes'] ?? null) === ['stage' => '', 'checks' => '', 'tasks' => '', 'risks' => '', 'decisions' => '']);
$repo->saveAssessment(2, ['dri_scopes' => ['stage' => '陈工（门禁）']], '系统');
$partialDri = $repo->assessment(2)['dri_scopes'];
rer_check('DRI 部分填写补默认空', ($partialDri['stage'] ?? '') === '陈工（门禁）'
    && ($partialDri['checks'] ?? 'x') === '' && ($partialDri['tasks'] ?? 'x') === ''
    && ($partialDri['risks'] ?? 'x') === '' && ($partialDri['decisions'] ?? 'x') === '');
$repo->saveAssessment(2, ['dri_scopes' => ['stage' => str_repeat('陈', 120), 'checks' => str_repeat('王', 120)]], '系统');
$boundaryDri = $repo->assessment(2)['dri_scopes'];
rer_check('DRI 120 字边界通过', mb_strlen((string) ($boundaryDri['stage'] ?? ''), 'UTF-8') === 120
    && mb_strlen((string) ($boundaryDri['checks'] ?? ''), 'UTF-8') === 120 && ($boundaryDri['tasks'] ?? 'x') === '');
$repo->saveAssessment(2, ['dri_scopes' => ['stage' => '陈工', 'unknown_scope' => 'x']], '系统');
$unknownDri = $repo->assessment(2)['dri_scopes'];
rer_check('DRI 未知键忽略且仅五键', array_keys($unknownDri) === ['stage', 'checks', 'tasks', 'risks', 'decisions']
    && array_key_exists('unknown_scope', $unknownDri) === false);
rer_check('DRI 非法结构拒绝', rer_throws(static fn () => $repo->saveAssessment(3, ['dri_scopes' => 'stage:陈工']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, ['dri_scopes' => ['stage' => ['陈工']]]), InvalidArgumentException::class));
rer_check('DRI 超长拒绝', rer_throws(static fn () => $repo->saveAssessment(3, ['dri_scopes' => ['checks' => str_repeat('王', 121)]]), InvalidArgumentException::class));
rer_check('craft 越界/非数字拒绝', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['craft' => ['simplicity' => 5.1]])), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['craft' => ['design' => -1]])), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['craft' => ['quality' => 'abc']])), InvalidArgumentException::class)
    && count($repo->assessments()) === 2);
rer_check('secrecy 枚举校验', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['secrecy' => 'top_secret'])), InvalidArgumentException::class));
rer_check('demo evidence_type 枚举校验', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['demo' => ['evidence_type' => 'ppt']])), InvalidArgumentException::class));
rer_check('review cadence 枚举校验', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['review' => ['cadence' => 'daily']])), InvalidArgumentException::class));
rer_check('日期字段格式校验', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['demo' => ['reviewed_at' => '2026/11/20']])), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['ship' => ['milestone_committed' => '2026-13-01']])), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['review' => ['next_review' => '后天']])), InvalidArgumentException::class));
rer_check('team 规模负数拒绝', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['team' => ['size' => -3]])), InvalidArgumentException::class));
rer_check('vision/claims 结构校验', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['vision' => 'not-an-array'])), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['claims' => 'claim'])), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['claims' => [['claim' => '  ']]])), InvalidArgumentException::class));
rer_check('claim 重复 ID/布尔归一', rer_throws(static fn () => $repo->saveAssessment(3, rer_assessment(['claims' => [
    ['id' => 'C1', 'claim' => 'a'], ['id' => 'C1', 'claim' => 'b'],
]])), InvalidArgumentException::class)
    && ($minimal['team']['committee_risk'] ?? true) === false);

// ---------- 组合专注：新增 / 归档 / 筛选 ----------
$killId = $repo->addFocusItem([
    'program_id' => 1, 'action' => 'kill', 'title' => '停止游戏本 X2 项目',
    'reason' => '与专注战略冲突，资源转向旗舰', 'revisit_condition' => '2027 年重新评估',
], '陈工');
$killRow = rer_find($repo->focusItems(), 'id', $killId);
rer_check('addFocusItem kill 新增', $killId > 0 && ($killRow['action'] ?? '') === 'kill'
    && ($killRow['title'] ?? '') === '停止游戏本 X2 项目' && ($killRow['status'] ?? '') === 'active'
    && (int) ($killRow['program_id'] ?? 0) === 1 && ($killRow['created_by'] ?? '') === '陈工'
    && ($killRow['revisit_condition'] ?? '') === '2027 年重新评估');
$focusEvent = $repo->events(1)[0] ?? [];
rer_check('addFocusItem 写入 focus_added 事件', ($focusEvent['action'] ?? '') === 'focus_added'
    && ($focusEvent['entity_type'] ?? '') === 'focus' && (int) ($focusEvent['entity_id'] ?? 0) === $killId
    && ($focusEvent['payload']['action'] ?? '') === 'kill' && ($focusEvent['payload']['title'] ?? '') === '停止游戏本 X2 项目');
$deferId = $repo->addFocusItem(['program_id' => 0, 'action' => 'defer', 'title' => '延后折叠屏预研', 'reason' => '等待平台成熟'], '李工');
$deferRow = rer_find($repo->focusItems(), 'id', $deferId);
rer_check('addFocusItem defer 无程序引用归一 NULL', $deferId > 0 && $deferRow !== []
    && array_key_exists('program_id', $deferRow) && $deferRow['program_id'] === null
    && ($deferRow['revisit_condition'] ?? 'x') === '');
rer_check('专注动作非法参数拒绝', rer_throws(static fn () => $repo->addFocusItem(['action' => 'hold', 'title' => 'x', 'reason' => 'y']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->addFocusItem(['action' => 'kill', 'title' => '  ', 'reason' => 'y']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->addFocusItem(['action' => 'kill', 'title' => 'x', 'reason' => '']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->focusItems('deleted'), InvalidArgumentException::class));
rer_check('专注动作新增与筛选', count($repo->focusItems()) === 2 && count($repo->focusItems('active')) === 2
    && count($repo->focusItems('archived')) === 0);
$repo->archiveFocusItem($killId, '王工');
$archived = rer_find($repo->focusItems('archived'), 'id', $killId);
rer_check('archiveFocusItem 仅归档不删除', ($archived['status'] ?? '') === 'archived' && count($repo->focusItems()) === 2
    && count($repo->focusItems('active')) === 1 && count($repo->focusItems('archived')) === 1);
$archiveEvent = $repo->events(1)[0] ?? [];
rer_check('archiveFocusItem 写入 focus_archived 事件', ($archiveEvent['action'] ?? '') === 'focus_archived'
    && (int) ($archiveEvent['entity_id'] ?? 0) === $killId && ($archiveEvent['payload']['status'] ?? '') === 'archived');
$repo->archiveFocusItem($killId, '王工');
rer_check('重复归档幂等', count($repo->focusItems('archived')) === 1);
rer_check('归档不存在/非法 ID 拒绝', rer_throws(static fn () => $repo->archiveFocusItem(99999), RuntimeException::class)
    && rer_throws(static fn () => $repo->archiveFocusItem(0), InvalidArgumentException::class));

// ---------- 卓越评审日历 ----------
$reviewId = $repo->addReview([
    'program_id' => 1, 'stage_code' => 'dvt', 'review_type' => 'product_review',
    'status' => 'planned', 'scheduled_at' => '2026-12-15 14:00:00',
    'attendees' => ['陈工', '王工', 'CEO'], 'note' => 'DVT 门禁前产品评审',
]);
$reviewRow = rer_find($repo->reviews(), 'id', $reviewId);
rer_check('addReview 新增评审', $reviewId > 0 && (int) ($reviewRow['program_id'] ?? 0) === 1
    && ($reviewRow['review_type'] ?? '') === 'product_review' && ($reviewRow['status'] ?? '') === 'planned'
    && ($reviewRow['scheduled_at'] ?? '') === '2026-12-15 14:00:00'
    && ($reviewRow['attendees'] ?? []) === ['陈工', '王工', 'CEO'] && ($reviewRow['note'] ?? '') === 'DVT 门禁前产品评审');
rer_check('评审 attendees JSON 双形态', is_string($reviewRow['attendees_json'] ?? null)
    && json_decode((string) $reviewRow['attendees_json'], true) === ['陈工', '王工', 'CEO']);
$reviewEvent = $repo->events(1)[0] ?? [];
rer_check('addReview 写入 review_created 事件', ($reviewEvent['action'] ?? '') === 'review_created'
    && (int) ($reviewEvent['entity_id'] ?? 0) === $reviewId && ($reviewEvent['actor'] ?? '') === '系统'
    && ($reviewEvent['payload']['review_type'] ?? '') === 'product_review'
    && ($reviewEvent['payload']['attendees'] ?? 0) === 3);
$reviewId2 = $repo->addReview([
    'program_id' => 2, 'stage_code' => 'pvt', 'review_type' => 'deep_dive',
    'scheduled_at' => '2027-01-05', 'attendees' => 'CTO,质量负责人', 'note' => '',
]);
$reviewRow2 = rer_find($repo->reviews(), 'id', $reviewId2);
rer_check('addReview 日期归一与字符串参与人', ($reviewRow2['scheduled_at'] ?? '') === '2027-01-05 00:00:00'
    && ($reviewRow2['attendees'] ?? []) === ['CTO', '质量负责人'] && ($reviewRow2['status'] ?? '') === 'planned');
rer_check('addReview 参数校验', rer_throws(static fn () => $repo->addReview(['program_id' => 0, 'scheduled_at' => '2026-12-01']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->addReview(['program_id' => 1, 'scheduled_at' => '']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->addReview(['program_id' => 1, 'review_type' => 'bad', 'scheduled_at' => '2026-12-01']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->addReview(['program_id' => 1, 'status' => 'cancelled', 'scheduled_at' => '2026-12-01']), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->addReview(['program_id' => 1, 'scheduled_at' => '2026/12/01']), InvalidArgumentException::class));
rer_check('评审列表筛选/不存在', count($repo->reviews()) === 2 && count($repo->reviews(1)) === 1
    && count($repo->reviews(99999)) === 0);
$repo->updateReviewStatus($reviewId, 'done', '王工');
rer_check('updateReviewStatus 更新状态', (rer_find($repo->reviews(), 'id', $reviewId)['status'] ?? '') === 'done');
$reviewStatusEvent = $repo->events(1)[0] ?? [];
rer_check('updateReviewStatus 写入 review_status_updated 事件', ($reviewStatusEvent['action'] ?? '') === 'review_status_updated'
    && (int) ($reviewStatusEvent['entity_id'] ?? 0) === $reviewId && ($reviewStatusEvent['actor'] ?? '') === '王工'
    && ($reviewStatusEvent['payload']['previous'] ?? '') === 'planned' && ($reviewStatusEvent['payload']['status'] ?? '') === 'done');
$repo->updateReviewStatus($reviewId2, 'late', '王工');
rer_check('评审 late 状态允许', (rer_find($repo->reviews(), 'id', $reviewId2)['status'] ?? '') === 'late');
rer_check('评审状态非法/不存在拒绝', rer_throws(static fn () => $repo->updateReviewStatus($reviewId, 'overdue'), InvalidArgumentException::class)
    && rer_throws(static fn () => $repo->updateReviewStatus(99999, 'done'), RuntimeException::class)
    && rer_throws(static fn () => $repo->updateReviewStatus(0, 'done'), InvalidArgumentException::class));

// ---------- summary ----------
$summary = $repo->summary();
rer_check('summary 评估/专注计数', $summary['assessments'] === 2 && $summary['focus'] === 2
    && $summary['focus_active'] === 1 && $summary['focus_archived'] === 1
    && $summary['focus_kill'] === 1 && $summary['focus_defer'] === 1);
rer_check('summary 评审计数', $summary['reviews'] === 2 && $summary['reviews_planned'] === 0
    && $summary['reviews_done'] === 1 && $summary['reviews_late'] === 1);
rer_check('summary 返回 10 键', count($summary) === 10);

// ---------- 审计事件读取：倒序 / limit / 程序筛选 ----------
$allEvents = $repo->events();
rer_check('events 按 id 倒序返回', count($allEvents) > 5
    && (int) $allEvents[0]['id'] > (int) $allEvents[count($allEvents) - 1]['id']
    && ($allEvents[0]['action'] ?? '') === 'review_status_updated');
$limitedEvents = $repo->events(null, 3);
rer_check('events limit 生效', count($limitedEvents) === 3 && (int) $limitedEvents[0]['id'] === (int) $allEvents[0]['id']);
$program1Events = $repo->events(1);
$scopedEvents = true;
foreach ($program1Events as $eventRow) {
    if ((int) $eventRow['program_id'] !== 1) { $scopedEvents = false; break; }
}
rer_check('events 按程序筛选', count($program1Events) > 0 && $scopedEvents
    && count($repo->events(2)) > 0 && $repo->events(99999) === []);

// ---------- 审计事件：五类写操作留痕（独立库） ----------
$evtPdo = new PDO('sqlite::memory:');
$evtPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rer_schema($evtPdo);
$evtRepo = new PdoRndExcellenceRepository($evtPdo);
$evtRepo->saveAssessment(1, rer_assessment(), '陈工');
$evtRepo->saveAssessment(1, rer_assessment(['secrecy' => 'secret']), '李工');
$evtFocusId = $evtRepo->addFocusItem(['program_id' => 1, 'action' => 'defer', 'title' => '延后 A 项目', 'reason' => '资源不足'], '陈工');
$evtRepo->archiveFocusItem($evtFocusId, '陈工');
$evtReviewId = $evtRepo->addReview([
    'program_id' => 1, 'review_type' => 'product_review', 'scheduled_at' => '2026-12-20 10:00:00',
    'attendees' => ['A 工', 'B 工'], 'actor' => '王工',
]);
$evtRepo->updateReviewStatus($evtReviewId, 'done', '王工');
$evtEvents = $evtRepo->events();
$evtActions = array_map(static fn (array $eventRow): string => (string) $eventRow['action'], $evtEvents);
rer_check('五类写操作均留痕（6 条）', count($evtEvents) === 6);
rer_check('事件动作与倒序稳定', $evtActions === [
    'review_status_updated', 'review_created', 'focus_archived', 'focus_added', 'assessment_saved', 'assessment_saved',
]);
rer_check('独立库事件按程序过滤', count($evtRepo->events(1)) === 6 && $evtRepo->events(2) === []);

// ---------- 事件防篡改：SHA-256 哈希链写入 / 校验 / 篡改检测 ----------
$evtAscending = array_reverse($evtRepo->events());
$chainOk = count($evtAscending) === 6;
$expectedPrev = str_repeat('0', 64);
foreach ($evtAscending as $chainRow) {
    if (($chainRow['prev_hash'] ?? '') !== $expectedPrev
        || preg_match('/^[0-9a-f]{64}$/', (string) ($chainRow['row_hash'] ?? '')) !== 1) {
        $chainOk = false;
        break;
    }
    $expectedPrev = (string) $chainRow['row_hash'];
}
rer_check('审计事件 SHA-256 哈希链写入', $chainOk && ($evtAscending[0]['prev_hash'] ?? '') === str_repeat('0', 64));
$chainVerify = $evtRepo->verifyEventChain();
rer_check('verifyEventChain 通过', $chainVerify['valid'] === true && $chainVerify['checked'] === 6
    && $chainVerify['broken_id'] === null && $chainVerify['legacy_skipped'] === 0);
$tamperId = (int) ($evtAscending[2]['id'] ?? 0);
$originalPayload = (string) ($evtAscending[2]['payload_json'] ?? '');
$evtPdo->prepare('UPDATE sc_rnd_excellence_event SET payload_json=? WHERE id=?')->execute(['{"tampered":true}', $tamperId]);
$tamperedVerify = $evtRepo->verifyEventChain();
rer_check('篡改 payload 后 verify 失败', $tamperedVerify['valid'] === false
    && $tamperedVerify['broken_id'] === $tamperId && $tamperedVerify['checked'] === 6);
$evtPdo->prepare('UPDATE sc_rnd_excellence_event SET payload_json=? WHERE id=?')->execute([$originalPayload, $tamperId]);
rer_check('恢复 payload 后 verify 通过', $evtRepo->verifyEventChain()['valid'] === true);
$originalRowHash = (string) ($evtAscending[2]['row_hash'] ?? '');
$evtPdo->prepare('UPDATE sc_rnd_excellence_event SET row_hash=? WHERE id=?')->execute([str_repeat('f', 64), $tamperId]);
$tamperedHashVerify = $evtRepo->verifyEventChain();
rer_check('篡改 row_hash 后 verify 失败', $tamperedHashVerify['valid'] === false && $tamperedHashVerify['broken_id'] === $tamperId);
$evtPdo->prepare('UPDATE sc_rnd_excellence_event SET row_hash=? WHERE id=?')->execute([$originalRowHash, $tamperId]);
rer_check('恢复 row_hash 后 verify 重新通过', $evtRepo->verifyEventChain()['valid'] === true);

// ---------- 审计事件：event 表缺失降级（旧库向后兼容） ----------
$degPdo = new PDO('sqlite::memory:');
$degPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rer_schema($degPdo, false, false);
$degRepo = new PdoRndExcellenceRepository($degPdo);
$degThrew = false;
try {
    $degRepo->saveAssessment(1, rer_assessment(), '陈工');
    $degFocusId = $degRepo->addFocusItem(['program_id' => 1, 'action' => 'kill', 'title' => '停止 X', 'reason' => '聚焦'], '陈工');
    $degRepo->archiveFocusItem($degFocusId, '陈工');
    $degReviewId = $degRepo->addReview(['program_id' => 1, 'scheduled_at' => '2026-12-21 09:00:00']);
    $degRepo->updateReviewStatus($degReviewId, 'done', '王工');
} catch (Throwable) {
    $degThrew = true;
}
rer_check('event 表缺失写操作降级不阻断', !$degThrew && $degRepo->assessment(1) !== null
    && rer_count($degPdo, 'sc_rnd_excellence_assessment') === 1 && rer_count($degPdo, 'sc_rnd_excellence_focus') === 1
    && rer_count($degPdo, 'sc_rnd_excellence_review') === 1
    && (rer_find($degRepo->focusItems(), 'id', $degFocusId)['status'] ?? '') === 'archived');
rer_check('event 表缺失 events 读取为空', $degRepo->events() === []);
rer_check('event 表缺失 verifyEventChain 降级', $degRepo->verifyEventChain() === [
    'valid' => true, 'checked' => 0, 'broken_id' => null, 'legacy_skipped' => 0,
]);

// ---------- 哈希链：legacy 空哈希兼容与链重启 ----------
$legacyPdo = new PDO('sqlite::memory:');
$legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rer_schema($legacyPdo);
$legacyInsert = $legacyPdo->prepare('INSERT INTO sc_rnd_excellence_event (program_id,entity_type,entity_id,action,actor,payload_json,created_at) VALUES (?,?,?,?,?,?,?)');
$legacyInsert->execute([1, 'assessment', 1, 'assessment_saved', '旧系统', '{"legacy":1}', '2026-12-01 10:00:00']);
$legacyInsert->execute([1, 'focus', 1, 'focus_added', '旧系统', '{"legacy":2}', '2026-12-01 10:05:00']);
$legacyRepo = new PdoRndExcellenceRepository($legacyPdo);
$legacyRepo->saveAssessment(1, rer_assessment(), '陈工');
$legacyEvents = array_reverse($legacyRepo->events());
$legacyVerify = $legacyRepo->verifyEventChain();
rer_check('legacy 空哈希跳过且新事件以空 prev 续链', count($legacyEvents) === 3
    && ($legacyEvents[0]['row_hash'] ?? 'x') === '' && ($legacyEvents[1]['row_hash'] ?? 'x') === ''
    && ($legacyEvents[2]['prev_hash'] ?? 'x') === ''
    && preg_match('/^[0-9a-f]{64}$/', (string) ($legacyEvents[2]['row_hash'] ?? '')) === 1);
rer_check('legacy 数据 verify 通过（跳过 2 / 校验 1）', $legacyVerify['valid'] === true
    && $legacyVerify['checked'] === 1 && $legacyVerify['legacy_skipped'] === 2 && $legacyVerify['broken_id'] === null);

// ---------- upsert 并发冲突重试（UNIQUE 冲突 → 重试 UPDATE 一次） ----------
$racePdo = new PDO('sqlite::memory:');
$racePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$racePdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [RerRaceStatement::class]);
rer_schema($racePdo);
// 模拟另一连接已完成首写：程序 7 的行已存在，但仓储首个 SELECT 被注入为未命中。
$racePdo->prepare('INSERT INTO sc_rnd_excellence_assessment (program_id,vision_json,team_json,craft_json,demo_json,ship_json,review_json,secrecy,redlines_json,claims_json,dri_json,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([7, '{}', '{}', '{}', '{}', '{}', '{}', 'internal', '[]', '[]', '{}', 'race-existing', '2026-12-08 00:00:00', '2026-12-08 00:00:00']);
$raceRepo = new PdoRndExcellenceRepository($racePdo);
RerRaceStatement::$skipSelectOnce = 1;
$raceThrew = false;
try {
    $raceRepo->saveAssessment(7, rer_assessment(), '陈工');
} catch (Throwable) {
    $raceThrew = true;
} finally {
    RerRaceStatement::$skipSelectOnce = 0;
}
$raceRow = $raceRepo->assessment(7);
$raceEvents = $raceRepo->events(7);
rer_check('upsert 并发冲突重试 UPDATE 成功', !$raceThrew && $raceRow !== null && count($raceRepo->assessments()) === 1
    && ($raceRow['vision']['user'] ?? '') === '创意专业人士' && ($raceRow['updated_by'] ?? '') === '陈工');
rer_check('重试路径仍写审计事件', count($raceEvents) === 1 && ($raceEvents[0]['action'] ?? '') === 'assessment_saved');
$raceRepo->saveAssessment(7, rer_assessment(['secrecy' => 'secret']), '李工');
rer_check('重试后正常 upsert 更新', count($raceRepo->assessments()) === 1
    && ($raceRepo->assessment(7)['secrecy'] ?? '') === 'secret' && count($raceRepo->events(7)) === 2);

// ---------- 事务回滚 ----------
$txPdo = new PDO('sqlite::memory:');
$txPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
rer_schema($txPdo, true);
$txRepo = new PdoRndExcellenceRepository($txPdo);
$txThrew = false;
try {
    $txRepo->saveAssessment(2, rer_assessment(), '系统');
} catch (Throwable) {
    $txThrew = true;
}
rer_check('saveAssessment 事务失败回滚无残留', $txThrew && rer_count($txPdo, 'sc_rnd_excellence_assessment') === 0
    && rer_count($txPdo, 'sc_rnd_excellence_event') === 0);

// ---------- 静态安全检查（迁移只增表 / 仓储无删除） ----------
$forbidden = [
    'DE' . 'LETE\s+FROM',
    'TR' . 'UNCATE\s+TABLE',
    'DR' . 'OP\s+TABLE',
    'DR' . 'OP\s+DATABASE',
    'ALT' . 'ER\s+TABLE\b[^;]*\bDR' . 'OP',
    'FOREIGN\s+KEY',
    'REF' . 'ERENCES',
    'ON\s+DE' . 'LETE\s+CAS' . 'CADE',
];
$forbiddenPattern = '/\b(?:' . implode('|', $forbidden) . ')\b/i';
$migrationSql = (string) file_get_contents(PLATFORM_PATH . '/database/131_rnd_excellence.sql');
rer_check('migration 131 仅 4 张 CREATE TABLE IF NOT EXISTS', preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(sc_rnd_excellence_\w+)/i', $migrationSql, $m) === 4
    && count(array_unique($m[1] ?? [])) === 4);
rer_check('migration 131 无删除/外键/改表语句', preg_match($forbiddenPattern, $migrationSql) !== 1
    && substr_count(strtoupper($migrationSql), 'ENGINE=INNODB DEFAULT CHARSET=UTF8MB4 COLLATE=UTF8MB4_0900_AI_CI') === 4);
rer_check('migration 131 含第 4 张 event 表', str_contains($migrationSql, 'CREATE TABLE IF NOT EXISTS sc_rnd_excellence_event')
    && str_contains($migrationSql, 'payload_json TEXT NOT NULL')
    && str_contains($migrationSql, 'idx_rnd_excellence_event_program'));
rer_check('migration 131 含 dri_json 深度列', preg_match('/CREATE TABLE IF NOT EXISTS sc_rnd_excellence_assessment.*?dri_json TEXT NOT NULL.*?ENGINE=/s', $migrationSql) === 1
    && str_contains($migrationSql, 'dri_json TEXT NOT NULL'));
$repoSrc = (string) file_get_contents(PLATFORM_PATH . '/app/Repository/PdoRndExcellenceRepository.php');
rer_check('仓储无删除方法/无删除语句', preg_match('/function\s+del' . 'ete/i', $repoSrc) !== 1
    && preg_match($forbiddenPattern, $repoSrc) !== 1
    && !str_contains($repoSrc, '->query(') && str_contains($repoSrc, '->prepare('));

// ---------- 静态安全检查：哈希链列 / 升级 CLI / 仓储实现 ----------
rer_check('migration 131 事件表含哈希链列', str_contains($migrationSql, 'prev_hash CHAR(64) NOT NULL DEFAULT')
    && str_contains($migrationSql, 'row_hash CHAR(64) NOT NULL DEFAULT'));
$cliSrc = (string) file_get_contents(PLATFORM_PATH . '/bin/rnd-excellence-upgrade-dri.php');
rer_check('升级 CLI 幂等补哈希链列', str_contains($cliSrc, 'prev_hash') && str_contains($cliSrc, 'row_hash')
    && str_contains($cliSrc, 'ADD COLUMN') && str_contains($cliSrc, 'PRAGMA table_info(sc_rnd_excellence_event)'));
rer_check('仓储实现 SHA-256 哈希链与校验', str_contains($repoSrc, "hash('sha256'")
    && str_contains($repoSrc, 'verifyEventChain') && str_contains($repoSrc, 'GENESIS_HASH')
    && str_contains($repoSrc, 'canonicalTimestamp'));
rer_check('仓储暴露 appendEvent 复用哈希链', str_contains($repoSrc, 'public function appendEvent') && str_contains($repoSrc, '$this->event('));
rer_check('实体类型含职能矩阵/概念/财务', in_array('function_item', RndExcellenceEngine::ENTITY_TYPES, true)
    && in_array('concept_feature', RndExcellenceEngine::ENTITY_TYPES, true)
    && in_array('finance_snapshot', RndExcellenceEngine::ENTITY_TYPES, true));
$repo->appendEvent(1, 'assessment', 0, 'hardware_saved', 'QA', [
    'program_id' => 1,
    'token' => 'S3CRET-TOKEN',
    'password' => 'P@SS',
    'nested' => ['api_key' => 'KEY-123', 'note' => str_repeat('x', 600)],
    'gates_passed' => 5,
]);
$sanitized = null;
foreach ($repo->events(1, 10) as $eventRow) {
    if (($eventRow['action'] ?? '') === 'hardware_saved') {
        $sanitized = $eventRow;
        break;
    }
}
rer_check('appendEvent 脱敏敏感键', $sanitized !== null
    && ($sanitized['payload']['token'] ?? '') === '[redacted]'
    && ($sanitized['payload']['password'] ?? '') === '[redacted]'
    && ($sanitized['payload']['nested']['api_key'] ?? '') === '[redacted]'
    && ($sanitized['payload']['gates_passed'] ?? 0) === 5, json_encode($sanitized['payload'] ?? null, JSON_UNESCAPED_UNICODE));
rer_check('appendEvent 截断长文本且不落敏感值', $sanitized !== null
    && mb_strlen((string) ($sanitized['payload']['nested']['note'] ?? ''), 'UTF-8') <= 501
    && !str_contains((string) ($sanitized['payload_json'] ?? ''), 'S3CRET-TOKEN')
    && !str_contains((string) ($sanitized['payload_json'] ?? ''), 'KEY-123'));

$repo->saveAssessment(1, rer_assessment(['hardware' => ['prototype_rounds' => 3, 'new_sku' => false]]), '陈工');
$repo->saveAssessment(1, rer_assessment(), '陈工');
$mergedAssessment = $repo->assessment(1);
rer_check('保存评估未提交 hardware 时保留既有硬件证据', ($mergedAssessment['hardware']['prototype_rounds'] ?? 0) === 3);

echo PHP_EOL . '结果：PASS ' . $pass . ' / FAIL ' . $fail . PHP_EOL;
exit($fail === 0 ? 0 : 1);
