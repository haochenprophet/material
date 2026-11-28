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
    var useBack = canGoBack(target);
    window.__dshPreviewLastClose = { target: target, canBack: useBack, at: Date.now() };

    if (window.opener && !window.opener.closed) {
      try { window.close(); } catch (err) { /* 继续走页面内返回 */ }
    }

    var before = window.location.href;
    if (useBack) {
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
    var previewMode = !!document.querySelector('[data-preview-close]');
    if (!previewMode) {
      bindSourcePage();
      return;
    }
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
    // 只读诊断入口：自动化测试/排障用，不改变任何行为。
    window.__dshPreviewCloseDebug = {
      resolve: function () {
        var trigger = document.querySelector('[data-preview-close]');
        var target = resolveTarget(trigger);
        return {
          ready: window.__dshFilePreviewReady === true,
          target: target,
          canBack: canGoBack(target),
          referrer: document.referrer || '',
          historyLength: window.history.length,
        };
      },
      state: function () {
        return {
          closing: closing,
          href: window.location.href,
          lastClose: window.__dshPreviewLastClose || null,
        };
      },
    };
  }

  /* ------------------------------------------------------------------
   * 来源页：记录“进入预览前的滚动位置”，关闭预览回来后精确还原。
   * 不依赖 bfcache（headless/部分浏览器会整页重载），也不改 URL。
   * ------------------------------------------------------------------ */
  var SCROLL_KEY = 'dshFilePreviewScroll';
  var restoring = false;

  function pageKey() {
    return window.location.pathname + window.location.search;
  }

  function rememberScroll() {
    try {
      window.sessionStorage.setItem(SCROLL_KEY, JSON.stringify({
        path: pageKey(),
        scrollY: window.scrollY || window.pageYOffset || 0,
        at: Date.now(),
      }));
    } catch (err) { /* 隐私模式/禁用存储时静默降级 */ }
  }

  function restoreScroll() {
    if (restoring) { return; }
    try {
      var raw = window.sessionStorage.getItem(SCROLL_KEY);
      if (!raw) { return; }
      var saved = JSON.parse(raw);
      if (!saved || typeof saved !== 'object') { window.sessionStorage.removeItem(SCROLL_KEY); return; }
      if (String(saved.path || '') !== pageKey()) { return; }
      if (Date.now() - Number(saved.at || 0) > 120000) { window.sessionStorage.removeItem(SCROLL_KEY); return; }
      // 带锚点返回时交给浏览器定位到锚点（如 /p/{id}#spec-sheet），不强行覆盖。
      if (window.location.hash) { window.sessionStorage.removeItem(SCROLL_KEY); return; }
      restoring = true;
      var target = Math.max(0, Number(saved.scrollY) || 0);
      var tries = 0;
      (function apply() {
        window.scrollTo(0, target);
        tries++;
        if (tries < 4) {
          // 浏览器可能在本轮事件后再恢复一次滚动，多次校正直到稳定。
          window.setTimeout(apply, 120);
        } else {
          try { window.sessionStorage.removeItem(SCROLL_KEY); } catch (err) { /* ignore */ }
          restoring = false;
        }
      })();
    } catch (err) { restoring = false; }
  }

  function scheduleRestore() {
    window.requestAnimationFrame(function () {
      window.setTimeout(restoreScroll, 0);
    });
  }

  function bindSourcePage() {
    // 捕获阶段记录点击时的滚动位置（不阻止默认导航）。
    document.addEventListener('click', function (event) {
      var target = event.target;
      if (!target || !target.closest) { return; }
      var link = target.closest('a[href]');
      if (!link) { return; }
      var href = link.getAttribute('href') || '';
      if (href.indexOf('/files/view') === -1) { return; }
      rememberScroll();
    }, true);
    // 同页 bfcache 恢复、正常加载、以及本函数绑定时都尝试还原。
    window.addEventListener('pageshow', scheduleRestore);
    window.addEventListener('load', scheduleRestore);
    scheduleRestore();
    window.__dshPreviewSourceReady = true;
    window.__dshPreviewSourceDebug = function () {
      var raw = null;
      try { raw = window.sessionStorage.getItem(SCROLL_KEY); } catch (err) { raw = null; }
      return { path: pageKey(), stored: raw, scrollY: window.scrollY || 0 };
    };
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind);
  } else {
    bind();
  }
})();
