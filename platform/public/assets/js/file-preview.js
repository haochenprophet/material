/**
 * 文件预览页「关闭预览」逻辑（CSP 安全：外置脚本，不使用内联脚本/内联事件）。
 *
 * 目标：关闭预览后回到「进入预览前的画面」：
 * 1) 同源、非预览页、且来源路径与返回目标一致（直接点击进入）→ history.back()，
 *    浏览器 bfcache 会恢复上一页滚动位置/表单状态，即原画面；
 * 2) 来源是重定向中间页（如 /p/{id}/datasheet → /files/view）或非预览来源 → location.replace(return)，
 *    使用服务端校验过的 return，并避免在历史上留下预览页（不会再次回弹到预览）；
 * 3) 新标签页打开 → 尝试 window.close()，失败再回退 return；
 * 4) 无任何上下文 → 回退 /files。
 *
 * 安全：return 由服务端二次校验（同源站内路径、排除 /files/view、/login 等），
 * 客户端也会再次校验，绝不跳转外站；不使用 eval/innerHTML。
 */
(function () {
  'use strict';

  var FALLBACK = '/files';
  var PREVIEW_PREFIX = '/files/view';
  var closing = false;

  function safeInternal(value) {
    if (typeof value !== 'string' || value === '') { return ''; }
    if (value.charAt(0) !== '/') { return ''; }
    if (value.slice(0, 2) === '//') { return ''; }
    if (value.indexOf('\\') !== -1) { return ''; }
    if (/[\u0000-\u001F\u007F]/.test(value)) { return ''; }
    return value;
  }

  function pathOf(url) {
    return String(url || '').split('#')[0].split('?')[0];
  }

  function isPreviewPath(pathname) {
    return pathname === PREVIEW_PREFIX || pathname.indexOf(PREVIEW_PREFIX + '/') === 0;
  }

  function isBlockedReturn(pathname) {
    var blocked = ['/files/view', '/files/raw', '/files/edit', '/files/download', '/login', '/logout'];
    for (var i = 0; i < blocked.length; i++) {
      if (pathname === blocked[i] || pathname.indexOf(blocked[i] + '/') === 0) { return true; }
    }
    return false;
  }

  function readReturn(trigger) {
    var explicit = trigger ? (trigger.getAttribute('data-return') || '') : '';
    if (explicit === '') {
      try {
        explicit = new URLSearchParams(window.location.search).get('return') || '';
      } catch (err) {
        explicit = '';
      }
    }
    var safe = safeInternal(String(explicit).trim());
    if (safe === '' || isBlockedReturn(pathOf(safe))) { return ''; }
    return safe;
  }

  function referrerTarget() {
    try {
      if (!document.referrer) { return ''; }
      var ref = new URL(document.referrer);
      if (ref.origin !== window.location.origin) { return ''; }
      if (isPreviewPath(ref.pathname) || isBlockedReturn(ref.pathname)) { return ''; }
      return safeInternal(ref.pathname + ref.search + ref.hash);
    } catch (err) {
      return '';
    }
  }

  function resolveTarget(trigger) {
    var explicit = readReturn(trigger);
    if (explicit !== '') { return explicit; }
    var ref = referrerTarget();
    if (ref !== '') { return ref; }
    return FALLBACK;
  }

  function samePath(a, b) {
    try {
      var ua = new URL(a, window.location.origin);
      var ub = new URL(b, window.location.origin);
      return ua.pathname === ub.pathname && ua.search === ub.search;
    } catch (err) {
      return false;
    }
  }

  /**
   * 只有「直接进入」才用 history.back()：
   * 来源必须是同源非预览页，且来源路径（忽略 hash）与返回目标一致。
   * 重定向中间页（/p/{id}/datasheet）路径不同 → 退回 replace(return)，避免瞬间又弹回预览。
   */
  function canGoBack(target) {
    if (window.history.length <= 1) { return false; }
    var ref = '';
    try {
      if (!document.referrer) { return false; }
      var parsed = new URL(document.referrer);
      if (parsed.origin !== window.location.origin) { return false; }
      if (isPreviewPath(parsed.pathname) || isBlockedReturn(parsed.pathname)) { return false; }
      ref = parsed.pathname + parsed.search;
    } catch (err) {
      return false;
    }
    var targetPath = target.split('#')[0];
    return samePath(ref, targetPath);
  }

  function closePreview() {
    if (closing) { return; }
    closing = true;
    var trigger = document.querySelector('[data-preview-close]');
    var target = resolveTarget(trigger);

    if (window.opener && !window.opener.closed) {
      try { window.close(); } catch (err) { /* 继续走页面内返回 */ }
    }

    var before = window.location.href;
    if (canGoBack(target)) {
      window.history.back();
      // 部分浏览器/场景（无 bfcache、历史被替换）back 不生效：600ms 后仍在预览页则显式 replace。
      window.setTimeout(function () {
        if (window.location.href === before) {
          window.location.replace(target);
        }
      }, 600);
      return;
    }
    window.location.replace(target);
  }

  function bind() {
    var buttons = document.querySelectorAll('[data-preview-close]');
    for (var i = 0; i < buttons.length; i++) {
      buttons[i].addEventListener('click', function (event) {
        // 保留 Ctrl/⌘/Shift/中键的「新标签打开」默认行为。
        if (event && (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) {
          return;
        }
        if (event) { event.preventDefault(); }
        closePreview();
      });
    }
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' || event.key === 'Esc') {
        event.preventDefault();
        closePreview();
      }
    });
    // 从 bfcache 恢复后允许再次关闭（否则 closing 标记会残留）。
    window.addEventListener('pageshow', function () {
      closing = false;
    });
    window.__dshFilePreviewReady = true;
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind);
  } else {
    bind();
  }
})();
