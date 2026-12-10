<?php
declare(strict_types=1);

/**
 * 文件管理页：我的文件 / 共享给我 / 回收站 / 配额 / 上传。
 *
 * 约定：
 * - 未登录 → 登录引导；已登录但无 DB 账号（演示会话）→ 明确提示，不渲染不可用的上传表单；
 * - 只有所有者能看到分享/移入回收站/恢复等写操作，避免对他人公开文件做无效操作；
 * - 回收站为软删除，不物理删除文件；配额按 active + trashed 计算。
 */
$uid = Auth::id();
$notice = Cui::flash('file_notice');
$error = Cui::flash('file_error');

echo CuiBreadcrumb::render([['label' => '首页', 'href' => '/'], ['label' => '文件管理']]);
echo CuiPageHeader::render([
    'title' => '文件管理',
    'subtitle' => '上传、下载、分类、可见性、分享、回收站与配额；文件内容按 SHA-256 内容寻址存储。',
    'actions' => [CuiButton::render(['label' => '消息中心', 'href' => '/messages'])],
]);
echo CuiSectionSearch::render('files', '', '搜索文件名 / 类型 / 分类');
if ($notice !== null) { echo '<div class="alert alert-ok" role="status">' . CuiHtml::e($notice) . '</div>'; }
if ($error !== null) { echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($error) . '</div>'; }

if (!Auth::check()) {
    echo '<section class="service-panel"><p class="hint">请先登录后管理文件。<a href="' . Cui::url('/login?next=/files') . '">去登录</a></p></section>';
    return;
}

if (!Auth::hasDatabaseIdentity()) {
    echo '<section class="service-panel"><div class="section-head"><h3>文件空间未启用</h3><span>演示会话</span></div>';
    echo '<p class="hint">当前为演示账号（无数据库用户 ID），文件管理需要绑定数据库账号后才能使用。请使用平台数据库账号登录，或在配置 <code>DB_USER</code> 后重试。</p>';
    echo '</section>';
    return;
}

$files = [];
$shared = [];
$trashed = [];
$summary = ['active_files' => 0, 'trashed_files' => 0, 'active_bytes' => 0, 'trashed_bytes' => 0];
$used = 0;
$quota = FilePolicy::DEFAULT_QUOTA_BYTES;
$enterpriseId = null;
$dbError = null;
if (!Database::configured()) {
    $dbError = '数据库未配置，暂时无法读写文件元数据。';
} else {
    try {
        $repo = new PdoFileRepository(Database::pdo());
        $enterpriseId = $repo->enterpriseIdForUser($uid);
        $files = $repo->listForOwner($uid);
        $shared = $repo->listSharedWithUser($uid, $enterpriseId);
        $trashed = $repo->listTrashed($uid);
        $summary = $repo->summary($uid);
        $fileLinks = [];
        foreach (array_merge($files, $shared) as $linkedFile) {
            try {
                $objects = $repo->objectsForFile((int) ($linkedFile['id'] ?? 0));
                if ($objects !== []) { $fileLinks[(int) $linkedFile['id']] = $objects; }
            } catch (Throwable) {}
        }
        $used = (int) $summary['active_bytes'] + (int) $summary['trashed_bytes'];
        $quota = $repo->quotaBytes();
    } catch (Throwable $e) {
        AppLog::error(__FILE__, $e);
        $dbError = '文件数据读取失败，请稍后重试。';
    }
}
if ($dbError !== null) {
    echo '<div class="alert alert-error" role="alert">' . CuiHtml::e($dbError) . '</div>';
}

$fmt = static fn (int $bytes): string => FilePolicy::formatBytes($bytes);
$pct = $quota > 0 ? min(100, (int) round($used / $quota * 100)) : 0;
$names = static fn (array $f): string => CuiHtml::e((string) ($f['original_name'] ?? '文件'));
$download = static fn (array $f): string => Cui::url('/files/download?key=' . rawurlencode((string) ($f['file_key'] ?? '')));

echo '<div class="kpis">';
echo '<div class="kpi"><b>' . (int) $summary['active_files'] . '</b><span>我的文件</span><em>active</em></div>';
echo '<div class="kpi"><b>' . $fmt($used) . '</b><span>已用空间</span><em>含回收站 · 配额 ' . $fmt($quota) . '</em></div>';
echo '<div class="kpi"><b>' . $pct . '%</b><span>配额使用</span><em>超限拒绝上传</em></div>';
echo '<div class="kpi"><b>' . (int) $summary['trashed_files'] . '</b><span>回收站</span><em>' . $fmt((int) $summary['trashed_bytes']) . ' · 软删除</em></div>';
echo '</div>';

if ($dbError === null) {
    echo '<section class="service-panel"><div class="section-head"><h3>上传文件</h3><span>单文件 ≤ ' . $fmt(FilePolicy::MAX_BYTES) . ' · 仅白名单类型</span></div>';
    echo '<form method="post" action="' . Cui::url('/files') . '" enctype="multipart/form-data" class="cat-filter">' . Cui::csrfField();
    echo '<input type="hidden" name="action" value="upload">';
    echo '<div class="filter-group"><label for="file-upload-input">文件</label><input class="input" id="file-upload-input" type="file" name="file" required accept="' . CuiHtml::e(FilePolicy::acceptAttribute()) . '" aria-describedby="file-upload-help"></div>';
    echo '<div class="filter-group"><label for="file-category">分类</label><select class="input" id="file-category" name="category">';
    foreach (FilePolicy::categories() as $category) {
        echo '<option value="' . CuiHtml::e($category) . '">' . CuiHtml::e(FilePolicy::categoryLabel($category)) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-group"><label for="file-visibility">可见性</label><select class="input" id="file-visibility" name="visibility">';
    foreach (FilePolicy::VISIBILITIES as $visibility) {
        echo '<option value="' . CuiHtml::e($visibility) . '">' . CuiHtml::e(FilePolicy::visibilityLabel($visibility)) . '</option>';
    }
    echo '</select></div>';
    echo '<div class="filter-actions">' . CuiButton::render(['label' => '上传', 'variant' => 'primary', 'type' => 'submit']) . '</div></form>';
    echo '<p id="file-upload-help" class="hint">支持 ' . CuiHtml::e(implode(' / ', FilePolicy::EXTENSIONS)) . '；相同内容秒传，不计重复配额；可见性「同企业」需要账号已加入企业。</p>';
    echo '</section>';
}

echo '<section class="service-panel"><div class="section-head"><h3>我的文件</h3><span>' . count($files) . ' 个 · 点击文件名预览</span></div>';
if ($files === []) {
    echo '<p class="hint">暂无文件。上传后在这里预览、下载、编辑、分享或移入回收站。</p>';
} else {
    $rows = [];
    foreach ($files as $f) {
        $key = (string) ($f['file_key'] ?? '');
        $viewUrl = Cui::url('/files/view?key=' . rawurlencode($key) . '&return=' . rawurlencode('/files'));
        $nameLink = '<a href="' . $viewUrl . '" aria-label="预览文件：' . $names($f) . '">' . $names($f) . '</a>';
        $editLink = FilePolicy::isEditable((string) ($f['original_name'] ?? ''), (string) ($f['mime_type'] ?? ''))
            ? '<a class="btn btn-sm" href="' . Cui::url('/files/edit?key=' . rawurlencode($key)) . '" aria-label="在线编辑：' . $names($f) . '">编辑</a>'
            : '';
        $shareForm = '<form method="post" action="' . Cui::url('/files') . '" style="display:inline">' . Cui::csrfField()
            . '<input type="hidden" name="action" value="share"><input type="hidden" name="file_key" value="' . CuiHtml::e($key) . '">'
            . '<button class="btn btn-sm" type="submit" aria-label="创建分享链接：' . $names($f) . '">分享</button></form>';
        $unshareForm = '<form method="post" action="' . Cui::url('/files') . '" style="display:inline">' . Cui::csrfField()
            . '<input type="hidden" name="action" value="unshare"><input type="hidden" name="file_key" value="' . CuiHtml::e($key) . '">'
            . '<button class="btn btn-sm" type="submit" aria-label="撤销分享链接：' . $names($f) . '">撤销分享</button></form>';
        $trashForm = '<form method="post" action="' . Cui::url('/files') . '" style="display:inline">' . Cui::csrfField()
            . '<input type="hidden" name="action" value="trash"><input type="hidden" name="file_key" value="' . CuiHtml::e($key) . '">'
            . '<button class="btn btn-sm" type="submit" aria-label="移入回收站：' . $names($f) . '">移入回收站</button></form>';
        $linkLabels = [];
        foreach ((array) ($fileLinks[(int) ($f['id'] ?? 0)] ?? []) as $link) {
            $label = (string) ($link['object_label'] ?? $link['object_id'] ?? '');
            $type = (string) ($link['object_type'] ?? '业务');
            if ($label !== '') { $linkLabels[] = $type . ' · ' . $label; }
        }
        $rows[] = [
            $nameLink,
            CuiHtml::e(FilePolicy::categoryLabel((string) ($f['category'] ?? 'general'))),
            $fmt((int) ($f['size_bytes'] ?? 0)),
            CuiHtml::e(FilePolicy::visibilityLabel((string) ($f['visibility'] ?? 'private'))),
            (int) ($f['download_count'] ?? 0),
            '<a class="btn btn-sm" href="' . $download($f) . '" aria-label="下载文件：' . $names($f) . '">下载</a>',
            $shareForm . ' ' . $unshareForm,
            $linkLabels !== [] ? CuiHtml::e(implode('；', array_slice($linkLabels, 0, 2))) : '—',
            $editLink . ($editLink !== '' ? ' ' : '') . $trashForm,
        ];
    }
    echo CuiTable::render(['文件名', '分类', '大小', '可见性', '下载次数', '下载', '分享', '关联业务', '操作'], $rows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>共享给我</h3><span>' . count($shared) . ' 个 · 只读</span></div>';
if ($shared === []) {
    echo '<p class="hint">暂无他人共享或公开的文件。同企业文件需文件所有者设为「同企业」可见。</p>';
} else {
    $rows = [];
    foreach ($shared as $f) {
        $nameLink = '<a href="' . Cui::url('/files/view?key=' . rawurlencode((string) ($f['file_key'] ?? '')) . '&return=' . rawurlencode('/files')) . '" aria-label="预览共享文件：' . $names($f) . '">' . $names($f) . '</a>';
        $rows[] = [
            $nameLink,
            CuiHtml::e(FilePolicy::categoryLabel((string) ($f['category'] ?? 'general'))),
            $fmt((int) ($f['size_bytes'] ?? 0)),
            CuiHtml::e(FilePolicy::visibilityLabel((string) ($f['visibility'] ?? 'private'))),
            '<a class="btn btn-sm" href="' . $download($f) . '" aria-label="下载共享文件：' . $names($f) . '">下载</a>',
        ];
    }
    echo CuiTable::render(['文件名', '分类', '大小', '可见性', '下载'], $rows);
}
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>回收站</h3><span>' . count($trashed) . ' 个 · 软删除</span></div>';
if ($trashed === []) {
    echo '<p class="hint">回收站为空。移入回收站只改状态，不删除磁盘文件与数据库记录。</p>';
} else {
    $rows = [];
    foreach ($trashed as $f) {
        $key = (string) ($f['file_key'] ?? '');
        $nameLink = '<a href="' . Cui::url('/files/view?key=' . rawurlencode($key) . '&return=' . rawurlencode('/files')) . '" aria-label="预览回收站文件：' . $names($f) . '">' . $names($f) . '</a>';
        $restoreForm = '<form method="post" action="' . Cui::url('/files') . '" style="display:inline">' . Cui::csrfField()
            . '<input type="hidden" name="action" value="restore"><input type="hidden" name="file_key" value="' . CuiHtml::e($key) . '">'
            . '<button class="btn btn-sm" type="submit" aria-label="从回收站恢复：' . $names($f) . '">恢复</button></form>';
        $rows[] = [
            $nameLink,
            CuiHtml::e(FilePolicy::categoryLabel((string) ($f['category'] ?? 'general'))),
            $fmt((int) ($f['size_bytes'] ?? 0)),
            CuiHtml::e((string) ($f['updated_at'] ?? '')),
            $restoreForm,
        ];
    }
    echo CuiTable::render(['文件名', '分类', '大小', '移入时间', '操作'], $rows);
}
echo '<p class="hint">回收站文件仍占用配额与磁盘空间；恢复后重新出现在「我的文件」。永久清理需按数据库删除策略人工确认，本页不提供物理删除。</p>';
echo '</section>';

echo '<section class="service-panel"><div class="section-head"><h3>安全说明</h3><span>' . ($enterpriseId !== null ? '企业 ID ' . (int) $enterpriseId : '未加入企业') . '</span></div>';
echo '<ul class="hint">';
echo '<li>点击文件名进入预览页；TXT / CSV 所有者可进入在线编辑器，保存自动生成新版本（含并发冲突检测）。</li>';
echo '<li>分享链接仅所有者可创建，默认 ' . FilePolicy::SHARE_TTL_HOURS . ' 小时有效，可随时撤销；分享不会把「仅自己」文件变成公开文件。</li>';
echo '<li>下载走鉴权：未登录只能通过分享令牌下载；公开文件需登录后按可见性访问。</li>';
echo '<li>每次下载写入审计表 sc_file_download，并累计文件/分享下载次数。</li>';
echo '<li>所有可见性、分类、大小限制与配额由 FilePolicy 统一约束，超限拒绝且不落元数据。</li>';
echo '</ul></section>';
?>
<script src="<?= CuiHtml::e(Cui::asset('js/file-preview.js')) ?>" defer></script>
