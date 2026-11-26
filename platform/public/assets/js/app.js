/* 格物致知 v0.1.0 · 无依赖渐进增强 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function toast(message) {
    var el = document.getElementById('toast');
    if (!el) return;
    el.textContent = message;
    el.classList.add('show');
    clearTimeout(el._timer);
    el._timer = setTimeout(function () { el.classList.remove('show'); }, 1800);
  }

  ready(function () {
    document.querySelectorAll('form.filter-bar, form.drop-form').forEach(function (form) {
      form.addEventListener('submit', function () {
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) return;
        btn.classList.add('is-loading');
        btn.setAttribute('aria-busy', 'true');
      });
    });

    // 侧边栏抽屉
    var sidebar = document.getElementById('appSidebar');
    var toggle = document.querySelector('[data-action="toggle-sidebar"]');
    if (toggle && sidebar) {
      toggle.addEventListener('click', function () {
        var open = sidebar.classList.toggle('open');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      sidebar.querySelectorAll('a').forEach(function (a) {
        a.addEventListener('click', function () {
          sidebar.classList.remove('open');
          toggle.setAttribute('aria-expanded', 'false');
        });
      });
      document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          sidebar.classList.remove('open');
          toggle.setAttribute('aria-expanded', 'false');
        }
      });
    }

    // 演示 toast
    document.querySelectorAll('[data-action="toast"]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        toast(btn.getAttribute('data-toast') || '操作成功');
      });
    });

    // 质检项 通过/不通过/N/A
    document.querySelectorAll('[data-qc]').forEach(function (item) {
      var buttons = item.querySelectorAll('[data-qc-state]');
      buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
          buttons.forEach(function (b) {
            b.classList.remove('on', 'bad');
            b.setAttribute('aria-pressed', 'false');
          });
          var state = btn.getAttribute('data-qc-state');
          btn.classList.add(state === 'fail' ? 'bad' : 'on');
          btn.setAttribute('aria-pressed', 'true');
          var note = item.querySelector('small');
          if (note && state === 'fail') {
            note.style.display = '';
          }
        });
      });
    });

    // 搜索快捷键
    document.addEventListener('keydown', function (e) {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        var input = document.querySelector('.app-search input');
        if (input) input.focus();
      }
    });

    // 文件选择提示（不上传，只做 UI 反馈）
    document.querySelectorAll('.uploader input[type="file"]').forEach(function (input) {
      input.addEventListener('change', function () {
        if (input.files && input.files.length) {
          toast('已选择 ' + input.files.length + ' 个文件（演示：不真正上传）');
        }
      });
    });
  });
})();

  // 开发诊断：?debug=1 输出布局宽度与越界元素（不启用任何业务逻辑）
  var params = new URLSearchParams(location.search);
  if (params.get('debug') === '1') {
    var cw = document.documentElement.clientWidth;
    var over = [];
    document.querySelectorAll('body *').forEach(function (el) {
      var r = el.getBoundingClientRect();
      if (r.right > cw + 1 && r.width > 0 && over.length < 8) {
        over.push((el.tagName + '.' + (el.className || '')).slice(0, 80) + ':' + Math.round(r.right));
      }
    });
    document.body.setAttribute('data-debug', JSON.stringify({
      clientWidth: cw,
      scrollWidth: document.documentElement.scrollWidth,
      bodyScrollWidth: document.body.scrollWidth,
      over: over
    }));
  }

/* M04 F04 搜索建议 combobox：键盘可达 + 四态 + 预留高度（渐进增强，无依赖） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function setSuggestState(box, state, message) {
    if (!box) return;
    box.setAttribute('data-suggest-state', state);
    var results = box.querySelector('[data-suggest-results]');
    var skeleton = box.querySelector('[data-suggest-skeleton]');
    var empty = box.querySelector('[data-suggest-empty]');
    var errorEl = box.querySelector('[data-suggest-error]');
    if (results) results.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
    if (skeleton) skeleton.hidden = state !== 'loading';
    if (errorEl) errorEl.hidden = state !== 'error';
    if (empty) {
      empty.hidden = state !== 'empty';
      var msg = empty.querySelector('[data-suggest-empty-text]');
      if (msg && message) msg.textContent = message;
    }
  }

  function clearSuggestList(list) {
    while (list && list.firstChild) list.removeChild(list.firstChild);
  }

  function suggestOptionId(index) {
    return 'suggest-option-' + index;
  }

  function setSuggestActive(input, list, next) {
    var options = list ? list.querySelectorAll('[data-suggest-option]') : [];
    for (var i = 0; i < options.length; i++) {
      var on = i === next;
      options[i].classList.toggle('is-active', on);
      options[i].setAttribute('aria-selected', on ? 'true' : 'false');
      if (on) options[i].setAttribute('data-active', 'true');
      else options[i].removeAttribute('data-active');
    }
    if (input) {
      if (next >= 0 && options[next]) {
        input.setAttribute('aria-activedescendant', options[next].id || suggestOptionId(next));
      } else {
        input.removeAttribute('aria-activedescendant');
      }
    }
    return next;
  }

  function renderSuggest(list, input, items, endpoint) {
    if (!list) return [];
    clearSuggestList(list);
    var rows = [];
    (items || []).forEach(function (item, index) {
      var li = document.createElement('li');
      var term = String(item.term || item.value || '');
      li.id = suggestOptionId(index);
      li.className = 'suggest-option';
      li.setAttribute('role', 'option');
      li.setAttribute('tabindex', '-1');
      li.setAttribute('aria-selected', 'false');
      li.setAttribute('data-suggest-option', '1');
      li.setAttribute('data-term', term);
      var link = document.createElement('a');
      link.className = 'suggest-option-main';
      link.href = '/search?q=' + encodeURIComponent(term);
      var span = document.createElement('span');
      span.className = 'suggest-term';
      span.textContent = term;
      var meta = document.createElement('span');
      meta.className = 'suggest-meta';
      meta.textContent = (item.type || 'prefix') + ' · ' + (item.hits || 1) + ' 次';
      link.appendChild(span);
      link.appendChild(meta);
      li.appendChild(link);
      list.appendChild(li);
      rows.push(li);
    });
    if (rows.length > 0) {
      setSuggestActive(input, list, 0);
      input.setAttribute('aria-expanded', 'true');
    } else {
      input.setAttribute('aria-expanded', 'false');
    }
    return rows;
  }

  function initSuggest() {
    var box = document.querySelector('[data-suggest-box]');
    if (!box) return;
    var input = box.querySelector('[data-suggest-input]');
    var list = box.querySelector('[data-suggest-list]');
    var endpoint = box.getAttribute('data-suggest-endpoint') || '/api/v1/search/suggest';
    if (!input) return;
    var timer = null;
    var active = -1;
    var pending = 0;

    function fetchSuggest(query) {
      var seq = ++pending;
      if (!query) {
        setSuggestState(box, 'empty', '输入关键词获取搜索建议');
        return;
      }
      setSuggestState(box, 'loading');
      if (typeof fetch !== 'function') {
        setSuggestState(box, 'ready');
        return;
      }
      fetch(endpoint + '?q=' + encodeURIComponent(query), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (json) {
          if (seq !== pending) return;
          var data = json && json.data ? json.data : null;
          if (!data) throw new Error('suggest unavailable');
          var rows = renderSuggest(list, input, data.items || [], endpoint);
          if (rows.length === 0) setSuggestState(box, 'empty', '没有匹配的建议词');
          else setSuggestState(box, 'ready');
        })
        .catch(function () {
          if (seq !== pending) return;
          setSuggestState(box, 'error', '建议服务暂时不可用，可直接搜索');
        });
    }

    input.addEventListener('input', function () {
      var q = input.value.trim();
      active = -1;
      clearTimeout(timer);
      if (q.length === 0) {
        fetchSuggest('');
        return;
      }
      timer = setTimeout(function () { fetchSuggest(q); }, 180);
    });

    input.addEventListener('keydown', function (e) {
      var options = list ? list.querySelectorAll('[data-suggest-option]') : [];
      var count = options.length;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Home' || e.key === 'End') {
        if (count === 0) return;
        e.preventDefault();
        if (e.key === 'ArrowDown') active = active < 0 ? 0 : Math.min(count - 1, active + 1);
        else if (e.key === 'ArrowUp') active = active < 0 ? count - 1 : Math.max(0, active - 1);
        else if (e.key === 'Home') active = 0;
        else active = count - 1;
        setSuggestActive(input, list, active);
      } else if (e.key === 'Enter' && active >= 0 && options[active]) {
        e.preventDefault();
        window.location.href = '/search?q=' + encodeURIComponent(options[active].getAttribute('data-term') || '');
      } else if (e.key === 'Tab' && active >= 0 && options[active]) {
        input.value = options[active].getAttribute('data-term') || input.value;
      } else if (e.key === 'Escape') {
        input.setAttribute('aria-expanded', 'false');
        active = -1;
        setSuggestActive(input, list, -1);
        setSuggestState(box, 'ready');
      }
    });

    if (list) {
      list.addEventListener('mousedown', function (e) {
        var option = e.target && e.target.closest ? e.target.closest('[data-suggest-option]') : null;
        if (option) input.value = option.getAttribute('data-term') || input.value;
      });
    }
  }

  ready(function () { initSuggest(); });
})();

/* M04 F05 企业名录：键盘可达 + 加载态（渐进增强，无依赖） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function initDirectory() {
    var root = document.querySelector('[data-directory]');
    if (!root) return;
    var form = root.querySelector('[data-directory-form]');
    var search = root.querySelector('[data-directory-search]');
    var results = root.querySelector('[data-directory-results]');
    var skeleton = root.querySelector('[data-directory-skeleton]');
    var rows = results ? results.querySelectorAll('tbody tr, [data-directory-row]') : [];
    var active = -1;

    function setLoading() {
      if (skeleton) skeleton.hidden = false;
      if (results) results.setAttribute('aria-busy', 'true');
      root.setAttribute('data-directory-state', 'loading');
    }

    function clearFilters() {
      if (!form) return;
      form.querySelectorAll('input,select').forEach(function (field) {
        if (field.type === 'hidden') return;
        if (field.tagName === 'SELECT') field.selectedIndex = 0;
        else field.value = '';
      });
      if (search) search.focus();
    }

    function focusRow(index) {
      if (!rows.length) return -1;
      var next = Math.max(0, Math.min(rows.length - 1, index));
      var link = rows[next].querySelector('a');
      if (link) link.focus();
      rows.forEach(function (row, i) {
        row.setAttribute('tabindex', i === next ? '0' : '-1');
      });
      active = next;
      return next;
    }

    rows.forEach(function (row) {
      row.setAttribute('tabindex', '-1');
      row.addEventListener('focus', function () {
        rows.forEach(function (other) { other.setAttribute('tabindex', '-1'); });
        row.setAttribute('tabindex', '0');
      });
    });

    if (form) {
      form.addEventListener('submit', function () { setLoading(); });
    }

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      if (e.key === '/' && !typing) {
        e.preventDefault();
        if (search) search.focus();
        return;
      }
      if (e.key === 'Escape') {
        if (typing && search) search.blur();
        clearFilters();
        return;
      }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Home' || e.key === 'End') {
        if (!rows.length) return;
        if (typing && e.target === search) {
          e.preventDefault();
          focusRow(e.key === 'ArrowUp' || e.key === 'End' ? rows.length - 1 : 0);
          return;
        }
        if (!typing) {
          e.preventDefault();
          if (e.key === 'ArrowDown') focusRow(active < 0 ? 0 : active + 1);
          else if (e.key === 'ArrowUp') focusRow(active < 0 ? rows.length - 1 : active - 1);
          else if (e.key === 'Home') focusRow(0);
          else focusRow(rows.length - 1);
        }
      }
      if (e.key === 'Enter' && active >= 0 && rows[active]) {
        var link = rows[active].querySelector('a');
        if (link && document.activeElement === link) {
          window.location.href = link.href;
        }
      }
    });
  }

  ready(function () { initDirectory(); });
})();

/* M04 F09 搜索埋点看板：Tab 键盘 / 行导航 / 异步翻页 / 加载态 / 播报（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function initSearchAnalytics() {
    var root = document.querySelector('[data-search-analytics]');
    if (!root) return;
    var form = root.querySelector('[data-analytics-filters]');
    var search = root.querySelector('[data-analytics-search]');
    var results = root.querySelector('[data-analytics-results]');
    var tbody = root.querySelector('[data-analytics-tbody]');
    var table = root.querySelector('[data-analytics-table]');
    var skeleton = root.querySelector('[data-analytics-skeleton]');
    var live = root.querySelector('[data-analytics-live]');
    var more = root.querySelector('[data-analytics-more]');
    var moreFallback = root.querySelector('[data-analytics-more-fallback]');
    var reset = root.querySelector('[data-analytics-reset]');
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-analytics-tab]'));
    var activeRow = -1;

    function rows() {
      return Array.prototype.slice.call(root.querySelectorAll('[data-analytics-row]'));
    }

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
      root.setAttribute('data-analytics-state', on ? 'loading' : (rows().length ? 'ready' : 'empty'));
      if (skeleton) skeleton.hidden = !on;
      if (table && on) table.hidden = true;
    }

    function setTableVisible() {
      if (!table) return;
      table.hidden = rows().length === 0;
    }

    function focusRow(index) {
      var list = rows();
      if (!list.length) return -1;
      var next = Math.max(0, Math.min(list.length - 1, index));
      list.forEach(function (row, i) {
        row.setAttribute('tabindex', i === next ? '0' : '-1');
      });
      var link = list[next].querySelector('[data-analytics-open]');
      if (link) link.focus();
      activeRow = next;
      return next;
    }

    function cell(label, text, code) {
      var td = document.createElement('td');
      td.setAttribute('data-label', label);
      if (code) {
        var c = document.createElement('code');
        c.textContent = text;
        td.appendChild(c);
      } else {
        td.textContent = text;
      }
      return td;
    }

    function makeRow(item) {
      var tr = document.createElement('tr');
      tr.setAttribute('data-analytics-row', '');
      tr.setAttribute('tabindex', '-1');
      tr.setAttribute('data-event', item.event_type || '');
      var time = document.createElement('td');
      time.setAttribute('data-label', '时间');
      var t = document.createElement('time');
      t.setAttribute('datetime', item.occurred_at || '');
      t.textContent = item.occurred_at || '';
      time.appendChild(t);
      tr.appendChild(time);
      var eventTd = document.createElement('td');
      eventTd.setAttribute('data-label', '事件');
      var badge = document.createElement('span');
      badge.className = 'badge';
      badge.textContent = item.event_label || item.event_type || '';
      eventTd.appendChild(badge);
      tr.appendChild(eventTd);
      var queryTd = document.createElement('td');
      queryTd.setAttribute('data-label', '查询词');
      var link = document.createElement('a');
      link.className = 'link';
      link.setAttribute('data-analytics-open', '');
      link.href = item.detail_url || '/admin/search-analytics';
      link.textContent = (item.query_text || '') !== '' ? item.query_text : '（空查询）';
      queryTd.appendChild(link);
      tr.appendChild(queryTd);
      tr.appendChild(cell('场景', item.surface || 'search', true));
      tr.appendChild(cell('点击位置', item.result_id > 0 ? item.result_id + '@' + (item.position || 0) : '—', false));
      tr.addEventListener('focus', function () {
        rows().forEach(function (row, i) {
          row.setAttribute('tabindex', row === tr ? '0' : '-1');
          if (row === tr) activeRow = i;
        });
      });
      return tr;
    }

    function tabUrl(tab) {
      var base = form ? form.getAttribute('action') : '/admin/search-analytics';
      var params = new URLSearchParams();
      var select = form ? form.querySelector('select[name="event"]') : null;
      var q = search ? search.value : '';
      if (q) params.set('q', q);
      var surface = form ? form.querySelector('select[name="surface"]') : null;
      if (surface && surface.value) params.set('surface', surface.value);
      var win = form ? form.querySelector('select[name="window"]') : null;
      if (win && win.value) params.set('window', win.value);
      if (select) select.value = tab.getAttribute('data-event') || '';
      var ev = select ? select.value : '';
      if (ev) params.set('event', ev);
      var qs = params.toString();
      return base + (qs ? '?' + qs : '');
    }

    function activateTab(tab, submit) {
      if (!tab) return;
      tabs.forEach(function (item) {
        var active = item === tab;
        item.setAttribute('aria-selected', active ? 'true' : 'false');
        item.setAttribute('tabindex', active ? '0' : '-1');
        item.classList.toggle('is-active', active);
      });
      if (submit && form) {
        var select = form.querySelector('select[name="event"]');
        if (select) select.value = tab.getAttribute('data-event') || '';
        setBusy(true);
        announce('正在加载「' + (tab.textContent || '').trim() + '」事件');
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else {
          form.submit();
        }
      }
    }

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function (e) {
        e.preventDefault();
        activateTab(tab, true);
      });
      tab.addEventListener('keydown', function (e) {
        var index = tabs.indexOf(tab);
        var next = -1;
        if (e.key === 'ArrowRight') next = (index + 1) % tabs.length;
        else if (e.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = tabs.length - 1;
        if (next >= 0) {
          e.preventDefault();
          tabs[next].focus();
          activateTab(tabs[next], true);
        }
      });
    });

    if (form) {
      form.addEventListener('submit', function () {
        setBusy(true);
        announce('正在按筛选条件加载搜索埋点');
      });
    }

    if (reset) {
      reset.addEventListener('click', function (e) {
        if (!form) return;
        e.preventDefault();
        form.querySelectorAll('input,select').forEach(function (field) {
          if (field.type === 'hidden') return;
          if (field.tagName === 'SELECT') field.selectedIndex = 0; else field.value = '';
        });
        if (search) search.focus();
        announce('已重置筛选条件');
      });
    }

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      if (e.key === '/' && !typing) {
        e.preventDefault();
        if (search) search.focus();
        return;
      }
      if (e.key === 'Escape') {
        if (typing && search) search.blur();
        announce('已退出事件表导航');
        return;
      }
      if (!typing && (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Home' || e.key === 'End')) {
        var list = rows();
        if (!list.length) return;
        e.preventDefault();
        if (e.key === 'ArrowDown') focusRow(activeRow < 0 ? 0 : activeRow + 1);
        else if (e.key === 'ArrowUp') focusRow(activeRow < 0 ? list.length - 1 : activeRow - 1);
        else if (e.key === 'Home') focusRow(0);
        else focusRow(list.length - 1);
      }
    });

    if (more) {
      more.addEventListener('click', function () {
        var endpoint = more.getAttribute('data-endpoint') || '';
        var nextUrl = moreFallback ? moreFallback.getAttribute('href') : '';
        var cursor = '';
        try {
          cursor = new URLSearchParams((nextUrl || '').split('?')[1] || '').get('cursor') || '';
        } catch (err) {
          cursor = '';
        }
        var params = new URLSearchParams();
        var q = search ? search.value : '';
        if (q) params.set('q', q);
        var ev = form ? form.querySelector('select[name="event"]') : null;
        if (ev && ev.value) params.set('event', ev.value);
        var surface = form ? form.querySelector('select[name="surface"]') : null;
        if (surface && surface.value) params.set('surface', surface.value);
        var win = form ? form.querySelector('select[name="window"]') : null;
        if (win && win.value) params.set('window', win.value);
        if (cursor) params.set('cursor', cursor);
        more.disabled = true;
        more.setAttribute('aria-busy', 'true');
        announce('正在加载更多事件');
        fetch(endpoint + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var items = (payload.data && payload.data.items) || [];
            if (tbody) items.forEach(function (item) { tbody.appendChild(makeRow(item)); });
            var next = payload.data && payload.data.next_cursor;
            if (moreFallback && next) {
              var url = new URL(moreFallback.getAttribute('href'), window.location.origin);
              url.searchParams.set('cursor', next);
              moreFallback.setAttribute('href', url.pathname + url.search);
              moreFallback.hidden = true;
            }
            if (!next) {
              more.hidden = true;
              var done = document.createElement('p');
              done.className = 'hint';
              done.setAttribute('data-analytics-done', '');
              done.textContent = '已加载全部事件。';
              more.parentNode.appendChild(done);
            }
            setTableVisible();
            more.disabled = false;
            more.removeAttribute('aria-busy');
            announce('已追加 ' + items.length + ' 条事件');
          })
          .catch(function (error) {
            if (moreFallback) moreFallback.hidden = false;
            more.disabled = false;
            more.removeAttribute('aria-busy');
            announce('加载更多失败：' + error.message + '，可点击降级链接');
          });
      });
    }
  }

  ready(function () { initSearchAnalytics(); });
})();

/* M04 F10 降级与兜底：模式 Tab 预览 / 刷新状态 / 异步加载快照 / 播报（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function initSearchDegradation() {
    var root = document.querySelector('[data-search-degradation]');
    if (!root) return;
    var banner = root.querySelector('[data-degradation-banner]');
    var label = root.querySelector('[data-degradation-mode-label]');
    var desc = root.querySelector('[data-degradation-mode-desc]');
    var notice = root.querySelector('[data-degradation-notice]');
    var live = root.querySelector('[data-degradation-live]');
    var refresh = root.querySelector('[data-degradation-refresh]');
    var clearPreview = root.querySelector('[data-degradation-clear-preview]');
    var results = root.querySelector('[data-degradation-results]');
    var skeleton = root.querySelector('[data-degradation-skeleton]');
    var tbody = root.querySelector('[data-degradation-snapshot-body]');
    var table = root.querySelector('[data-degradation-snapshots]');
    var more = root.querySelector('[data-degradation-more]');
    var moreFallback = root.querySelector('[data-degradation-more-fallback]');
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-degradation-mode-tab]'));
    var statusEndpoint = root.getAttribute('data-degradation-status-endpoint') || '/admin/search-degradation/status.json';
    var snapshotsEndpoint = root.getAttribute('data-degradation-snapshots-endpoint') || '/admin/search-degradation/snapshots.json';

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
      root.setAttribute('data-degradation-state', on ? 'loading' : (root.querySelectorAll('[data-degradation-row]').length ? 'ready' : 'empty'));
    }

    function updateBanner(data) {
      if (!banner || !data) return;
      banner.setAttribute('data-mode', data.mode || 'normal');
      if (label) label.textContent = data.mode_label || data.mode || '';
      if (desc) desc.textContent = (data.mode_description || '');
      if (notice) {
        notice.textContent = data.notice || '';
        notice.hidden = !data.notice;
      }
    }

    function tabHref(tab) {
      return tab.getAttribute('href') || '/admin/search-degradation';
    }

    function activateTab(tab, moveFocus) {
      if (!tab) return;
      tabs.forEach(function (item) {
        var active = item === tab;
        item.setAttribute('aria-selected', active ? 'true' : 'false');
        item.setAttribute('tabindex', active ? '0' : '-1');
        item.classList.toggle('is-active', active);
      });
      updateBanner({
        mode: tab.getAttribute('data-mode'),
        mode_label: tab.getAttribute('data-preview-label'),
        mode_description: tab.getAttribute('data-preview-desc'),
        notice: '预览模式：仅影响展示，不写入数据库'
      });
      if (clearPreview) clearPreview.hidden = false;
      try {
        window.history.replaceState(null, '', tabHref(tab));
      } catch (err) { /* 历史 API 不可用时忽略 */ }
      if (moveFocus) tab.focus();
      announce('已切换到「' + (tab.getAttribute('data-preview-label') || '') + '」降级模式预览');
    }

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function (e) {
        e.preventDefault();
        activateTab(tab, false);
      });
      tab.addEventListener('keydown', function (e) {
        var index = tabs.indexOf(tab);
        var next = -1;
        if (e.key === 'ArrowRight') next = (index + 1) % tabs.length;
        else if (e.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = tabs.length - 1;
        if (next >= 0) {
          e.preventDefault();
          activateTab(tabs[next], true);
        }
      });
    });

    if (clearPreview) {
      clearPreview.addEventListener('click', function (e) {
        e.preventDefault();
        tabs.forEach(function (item) {
          var normal = item.getAttribute('data-mode') === 'normal';
          item.classList.toggle('is-active', normal);
          item.setAttribute('aria-selected', normal ? 'true' : 'false');
          item.setAttribute('tabindex', normal ? '0' : '-1');
        });
        updateBanner({ mode: 'normal', mode_label: '正常', mode_description: '主搜索可用；全量关键词搜索。', notice: '' });
        clearPreview.hidden = true;
        announce('已清除降级预览');
      });
    }

    if (refresh) {
      refresh.addEventListener('click', function () {
        refresh.disabled = true;
        refresh.setAttribute('aria-busy', 'true');
        setBusy(true);
        announce('正在刷新降级状态');
        var params = new URLSearchParams();
        var selected = tabs.filter(function (tab) { return tab.getAttribute('aria-selected') === 'true'; })[0];
        if (selected) params.set('preview', selected.getAttribute('data-mode') || '');
        fetch(statusEndpoint + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            updateBanner({
              mode: data.mode,
              mode_label: data.mode_label,
              mode_description: '',
              notice: data.notice
            });
            announce('降级状态已刷新：' + (data.mode_label || data.mode || ''));
            setBusy(false);
            refresh.disabled = false;
            refresh.removeAttribute('aria-busy');
          })
          .catch(function (error) {
            announce('刷新降级状态失败：' + error.message);
            setBusy(false);
            refresh.disabled = false;
            refresh.removeAttribute('aria-busy');
          });
      });
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || (moreFallback ? moreFallback.getAttribute('href') : '');
        var cursor = '';
        try {
          cursor = new URLSearchParams((nextUrl || '').split('?')[1] || '').get('cursor') || '';
        } catch (err) {
          cursor = '';
        }
        var params = new URLSearchParams();
        if (cursor) params.set('cursor', cursor);
        more.disabled = true;
        more.setAttribute('aria-busy', 'true');
        announce('正在加载更多结果快照');
        fetch(snapshotsEndpoint + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var items = (payload.data && payload.data.items) || [];
            items.forEach(function (item) {
              if (!tbody) return;
              var tr = document.createElement('tr');
              tr.setAttribute('data-degradation-row', '');
              tr.setAttribute('tabindex', '-1');
              var keyTd = document.createElement('td');
              keyTd.setAttribute('data-label', '快照键');
              var code = document.createElement('code');
              code.textContent = (item.cache_key || '').slice(0, 6) + '…' + (item.cache_key || '').slice(-4);
              code.title = item.cache_key || '';
              keyTd.appendChild(code);
              tr.appendChild(keyTd);
              var queryTd = document.createElement('td');
              queryTd.setAttribute('data-label', '查询词');
              queryTd.textContent = item.query || '（空查询）';
              tr.appendChild(queryTd);
              var modeTd = document.createElement('td');
              modeTd.setAttribute('data-label', '模式');
              var badge = document.createElement('span');
              badge.className = 'badge';
              badge.textContent = item.mode || '';
              modeTd.appendChild(badge);
              tr.appendChild(modeTd);
              var countTd = document.createElement('td');
              countTd.setAttribute('data-label', '结果数');
              countTd.textContent = String(item.result_count || 0);
              tr.appendChild(countTd);
              var expiresTd = document.createElement('td');
              expiresTd.setAttribute('data-label', '过期时间');
              expiresTd.textContent = item.expires_at || '';
              tr.appendChild(expiresTd);
              tbody.appendChild(tr);
            });
            var next = payload.data && payload.data.next_cursor;
            if (moreFallback && next) {
              var url = new URL(moreFallback.getAttribute('href') || '/admin/search-degradation', window.location.origin);
              url.searchParams.set('cursor', next);
              moreFallback.setAttribute('href', url.pathname + url.search);
              moreFallback.hidden = true;
            }
            if (!next) more.hidden = true;
            if (table) table.hidden = false;
            more.disabled = false;
            more.removeAttribute('aria-busy');
            announce('已追加 ' + items.length + ' 个快照');
          })
          .catch(function (error) {
            if (moreFallback) moreFallback.hidden = false;
            more.disabled = false;
            more.removeAttribute('aria-busy');
            announce('加载更多快照失败：' + error.message);
          });
      });
    }

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      var key = e.key;
      if (key === 'Escape' && !typing && clearPreview && !clearPreview.hidden) {
        e.preventDefault();
        clearPreview.click();
        return;
      }
      if (key === 'r' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && refresh) {
        e.preventDefault();
        refresh.click();
      }
    });
  }

  ready(function () { initSearchDegradation(); });
})();

/* M04 F08 搜索缓存运维：Tab 键盘 / 预热与失效异步提交 / 统计刷新 / 播报（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function initSearchCache() {
    var root = document.querySelector('[data-search-cache]');
    if (!root) return;
    var live = root.querySelector('[data-cache-live]');
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-cache-tab]'));
    var panels = {
      entries: document.getElementById('cache-panel-entries'),
      policy: document.getElementById('cache-panel-policy')
    };
    var prewarm = root.querySelector('[data-cache-prewarm]');
    var prewarmStatus = root.querySelector('[data-cache-prewarm-status]');
    var invalidate = root.querySelector('[data-cache-invalidate]');
    var invalidateStatus = root.querySelector('[data-cache-invalidate-status]');
    var refresh = root.querySelector('[data-cache-refresh]');
    var reset = root.querySelector('[data-cache-reset]');
    var statsEndpoint = root.getAttribute('data-cache-stats-endpoint') || '/admin/search-cache/stats.json';
    var skeletons = root.querySelector('[data-cache-skeleton]');
    var results = root.querySelector('[data-cache-results]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setStatus(node, message) {
      if (node) node.textContent = message;
    }

    function setBusy(on) {
      if (skeletons) skeletons.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
      root.setAttribute('data-cache-state', on ? 'loading' : root.getAttribute('data-cache-state'));
    }

    function activateTab(tab, moveFocus) {
      if (!tab) return;
      var target = tab.getAttribute('data-tab');
      tabs.forEach(function (item) {
        var active = item === tab;
        item.setAttribute('aria-selected', active ? 'true' : 'false');
        item.setAttribute('tabindex', active ? '0' : '-1');
        item.classList.toggle('is-active', active);
      });
      Object.keys(panels).forEach(function (name) {
        if (panels[name]) panels[name].hidden = name !== target;
      });
      try {
        window.history.replaceState(null, '', tab.getAttribute('href') || '/admin/search-cache');
      } catch (err) { /* 忽略 */ }
      if (moveFocus) tab.focus();
      announce('已切换到「' + (tab.textContent || '').trim() + '」');
    }

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function (e) {
        e.preventDefault();
        activateTab(tab, false);
      });
      tab.addEventListener('keydown', function (e) {
        var index = tabs.indexOf(tab);
        var next = -1;
        if (e.key === 'ArrowRight') next = (index + 1) % tabs.length;
        else if (e.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = tabs.length - 1;
        if (next >= 0) {
          e.preventDefault();
          activateTab(tabs[next], true);
        }
      });
    });

    function submitForm(form, statusNode, busyMessage, successPrefix) {
      var button = form.querySelector('button[type="submit"]');
      var data = new FormData(form);
      if (button) {
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
      }
      setStatus(statusNode, busyMessage);
      setBusy(true);
      announce(busyMessage);
      fetch(form.getAttribute('action'), {
        method: 'POST',
        body: data,
        headers: { Accept: 'application/json' },
        credentials: 'same-origin'
      })
        .then(function (response) { return response.json(); })
        .then(function (payload) {
          if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '操作失败');
          var message = (payload.data && payload.data.message) || successPrefix;
          setStatus(statusNode, message);
          announce(message);
          setBusy(false);
          if (button) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
          }
          if (refresh) refresh.click();
        })
        .catch(function (error) {
          setStatus(statusNode, '失败：' + error.message);
          announce('缓存操作失败：' + error.message);
          setBusy(false);
          if (button) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
          }
        });
    }

    if (prewarm) {
      prewarm.addEventListener('submit', function (e) {
        e.preventDefault();
        submitForm(prewarm, prewarmStatus, '正在预热缓存…', '预热完成');
      });
    }
    if (invalidate) {
      invalidate.addEventListener('submit', function (e) {
        e.preventDefault();
        submitForm(invalidate, invalidateStatus, '正在写入失效墓碑…', '失效完成');
      });
    }
    if (reset) {
      reset.addEventListener('click', function (e) {
        e.preventDefault();
        [prewarm, invalidate].forEach(function (form) {
          if (!form) return;
          form.querySelectorAll('input[type="search"]').forEach(function (input) { input.value = ''; });
          form.querySelectorAll('select').forEach(function (select) { select.selectedIndex = 0; });
        });
        setStatus(prewarmStatus, '');
        setStatus(invalidateStatus, '');
        announce('已重置缓存表单');
      });
    }

    function renderEntries(entries) {
      var tbody = root.querySelector('[data-cache-body]');
      var table = root.querySelector('[data-cache-entries]');
      if (!tbody || !table) return;
      tbody.innerHTML = '';
      (entries || []).forEach(function (entry) {
        var state = entry.invalidated ? 'invalidated' : (entry.expired ? 'expired' : 'active');
        var tr = document.createElement('tr');
        tr.setAttribute('data-cache-row', '');
        tr.setAttribute('data-cache-state', state);
        tr.setAttribute('tabindex', '-1');
        var keyTd = document.createElement('td');
        keyTd.setAttribute('data-label', '缓存键');
        var code = document.createElement('code');
        code.title = entry.key || '';
        code.textContent = (entry.key || '').slice(0, 10) + '…' + (entry.key || '').slice(-4);
        keyTd.appendChild(code);
        tr.appendChild(keyTd);
        [['TTL', (entry.ttl || 0) + 's'], ['已存活', (entry.age || 0) + 's'], ['剩余', (entry.expires_in || 0) + 's'], ['大小', String(entry.bytes || 0) + ' B']].forEach(function (pair) {
          var td = document.createElement('td');
          td.setAttribute('data-label', pair[0]);
          td.textContent = pair[1];
          tr.appendChild(td);
        });
        var stateTd = document.createElement('td');
        stateTd.setAttribute('data-label', '状态');
        var badge = document.createElement('span');
        badge.className = 'badge' + (state === 'active' ? '' : ' is-warn');
        badge.textContent = ({ active: '可用', expired: '已过期', invalidated: '已失效' })[state];
        stateTd.appendChild(badge);
        tr.appendChild(stateTd);
        tbody.appendChild(tr);
      });
      table.hidden = (entries || []).length === 0;
    }

    function updateKpis(stats) {
      if (!stats) return;
      var mapping = {
        entries: stats.entries,
        active: stats.active,
        expired: stats.expired,
        bytes: stats.bytes
      };
      root.querySelectorAll('[data-cache-kpis] [data-kpi]').forEach(function (node) {
        var key = node.getAttribute('data-kpi');
        var b = node.querySelector('b');
        if (!b || !(key in mapping)) return;
        if (key === 'bytes') {
          var bytes = mapping[key] || 0;
          b.textContent = bytes < 1024 ? bytes + ' B' : (bytes < 1048576 ? (Math.round(bytes / 102.4) / 10) + ' KB' : (Math.round(bytes / 10485.76) / 100) + ' MB');
        } else {
          b.textContent = String(mapping[key] || 0);
        }
      });
    }

    if (refresh) {
      refresh.addEventListener('click', function () {
        refresh.disabled = true;
        refresh.setAttribute('aria-busy', 'true');
        setBusy(true);
        announce('正在刷新缓存统计');
        fetch(statsEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            updateKpis(payload.data && payload.data.stats);
            renderEntries((payload.data && payload.data.entries) || []);
            announce('缓存统计已刷新：' + ((payload.data && payload.data.stats && payload.data.stats.entries) || 0) + ' 个条目');
            setBusy(false);
            refresh.disabled = false;
            refresh.removeAttribute('aria-busy');
          })
          .catch(function (error) {
            announce('刷新缓存统计失败：' + error.message);
            setBusy(false);
            refresh.disabled = false;
            refresh.removeAttribute('aria-busy');
          });
      });
    }

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      if (e.key === 'Escape') {
        if (typing && document.activeElement) document.activeElement.blur();
        if (reset) reset.click();
        return;
      }
      if (e.key === 'r' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey && refresh) {
        e.preventDefault();
        refresh.click();
      }
    });
  }

  ready(function () { initSearchCache(); });
})();

/* M10 F07 发布流水线：行键盘导航 / 详情抽屉焦点陷阱 / 异步刷新 / 灰度提交 / 快捷帮助（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function initReleasePipeline() {
    var root = document.querySelector('[data-release-pipeline]');
    if (!root) return;
    var live = document.querySelector('[data-release-live]');
    var tbody = root.querySelector('[data-release-run-body]');
    var rows = Array.prototype.slice.call(root.querySelectorAll('[data-release-run]'));
    var filterForm = root.querySelector('[data-release-filter]');
    var qInput = root.querySelector('[data-release-q]');
    var resetBtn = root.querySelector('[data-release-reset]');
    var canaryForm = root.querySelector('[data-release-canary]');
    var canaryStatus = root.querySelector('[data-release-canary-status]');
    var percentSelect = root.querySelector('[data-release-percent]');
    var percentKpi = root.querySelector('[data-kpi="canary"] b');
    var help = root.querySelector('[data-release-help]');
    var drawer = document.querySelector('[data-release-drawer]');
    var drawerClose = drawer ? drawer.querySelector('[data-release-drawer-close]') : null;
    var advanceForm = drawer ? drawer.querySelector('[data-release-drawer-advance]') : null;
    var rollbackForm = drawer ? drawer.querySelector('[data-release-drawer-rollback]') : null;
    var statusEndpoint = root.getAttribute('data-release-status-endpoint') || '/admin/release-pipeline/status.json';
    var runsEndpoint = root.getAttribute('data-release-runs-endpoint') || '/admin/release-pipeline/runs.json';
    var actionEndpoint = root.getAttribute('data-release-action-endpoint') || '/admin/release-pipeline/actions';
    var refreshLink = document.querySelector('[data-release-refresh-link]');
    var trigger = null;

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setStatus(message) {
      if (canaryStatus) canaryStatus.textContent = message;
    }

    function focusRow(index) {
      if (!rows.length) return;
      var next = Math.max(0, Math.min(rows.length - 1, index));
      rows.forEach(function (row, i) {
        row.setAttribute('tabindex', i === next ? '0' : '-1');
      });
      rows[next].focus();
    }

    function rowIndex(row) {
      return rows.indexOf(row);
    }

    // 1/2/3：↑/↓、Home/End、Enter
    if (tbody) {
      tbody.addEventListener('keydown', function (e) {
        var row = e.target && e.target.closest ? e.target.closest('[data-release-run]') : null;
        if (!row) return;
        var index = rowIndex(row);
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          focusRow(index + 1);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          focusRow(index - 1);
        } else if (e.key === 'Home') {
          e.preventDefault();
          focusRow(0);
        } else if (e.key === 'End') {
          e.preventDefault();
          focusRow(rows.length - 1);
        } else if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) {
          e.preventDefault();
          openDrawer(row);
        }
      });
    }

    function fillDrawer(row) {
      if (!drawer) return;
      var map = {
        'data-drawer-run-key': 'runKey',
        'data-drawer-version': 'version',
        'data-drawer-environment': 'environment',
        'data-drawer-stage': 'stageLabel',
        'data-drawer-status': 'statusLabel',
        'data-drawer-canary': 'canary'
      };
      Object.keys(map).forEach(function (selector) {
        var el = drawer.querySelector('[' + selector + ']');
        if (!el) return;
        var value = row.getAttribute('data-' + map[selector].replace(/[A-Z]/g, function (m) { return '-' + m.toLowerCase(); }));
        if (map[selector] === 'canary') value = (value || '0') + '%';
        el.textContent = value || '—';
      });
      var runKey = row.getAttribute('data-run-key') || '';
      [advanceForm, rollbackForm].forEach(function (form) {
        if (!form) return;
        var input = form.querySelector('input[name="run_key"]');
        if (input) input.value = runKey;
      });
    }

    function focusableInDrawer() {
      if (!drawer) return [];
      return Array.prototype.slice.call(drawer.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(function (el) { return !el.disabled && el.offsetParent !== null; });
    }

    // 3：打开详情抽屉
    function openDrawer(row) {
      if (!drawer) {
        window.location.href = (row.querySelector('[data-release-open]') || {}).href || '/admin/release-pipeline';
        return;
      }
      fillDrawer(row);
      trigger = row;
      if (typeof drawer.showModal === 'function') {
        drawer.showModal();
      } else {
        drawer.setAttribute('open', 'open');
      }
      if (drawerClose) drawerClose.focus();
      announce('已打开批次 ' + (row.getAttribute('data-run-key') || '') + ' 详情');
    }

    function closeDrawer() {
      if (!drawer) return;
      if (typeof drawer.close === 'function') {
        drawer.close();
      } else {
        drawer.removeAttribute('open');
      }
      if (trigger && trigger.focus) trigger.focus();
      trigger = null;
    }

    if (drawerClose) {
      drawerClose.addEventListener('click', function () { closeDrawer(); });
    }

    // 10：抽屉内 Tab/Shift+Tab 焦点陷阱 + Esc 关闭
    if (drawer) {
      drawer.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          e.preventDefault();
          closeDrawer();
          return;
        }
        if (e.key !== 'Tab') return;
        var focusable = focusableInDrawer();
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      });
    }

    rows.forEach(function (row) {
      var opener = row.querySelector('[data-release-open]');
      if (opener) {
        opener.addEventListener('click', function (e) {
          e.preventDefault();
          openDrawer(row);
        });
      }
      var button = row.querySelector('[data-release-open-btn]');
      if (button) {
        button.addEventListener('click', function () { openDrawer(row); });
      }
    });

    // 4：r 或刷新按钮异步刷新状态
    function applyStatus(data) {
      if (!data) return;
      var banner = root.querySelector('[data-release-banner]');
      if (banner) banner.setAttribute('data-mode', data.mode || 'empty');
      var label = root.querySelector('[data-release-mode-label]');
      if (label) label.textContent = data.mode_label || data.mode || '';
      var notice = root.querySelector('[data-release-notice]');
      if (notice) {
        notice.textContent = data.notice || '';
        notice.hidden = !data.notice;
      }
      var updated = root.querySelector('[data-release-updated]');
      if (updated) {
        updated.textContent = data.generated_at || '';
        updated.setAttribute('datetime', data.generated_at || '');
      }
      if (data.kpis) {
        Object.keys(data.kpis).forEach(function (key) {
          var el = root.querySelector('[data-kpi="' + key + '"] b');
          if (el) el.textContent = data.kpis[key];
        });
      }
      announce('发布状态已刷新：' + (data.mode_label || data.mode || ''));
    }

    function refreshStatus() {
      if (refreshLink) refreshLink.setAttribute('aria-busy', 'true');
      announce('正在刷新发布状态');
      return fetch(statusEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (response) { return response.json(); })
        .then(function (payload) {
          if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
          applyStatus(payload.data || {});
          if (refreshLink) refreshLink.removeAttribute('aria-busy');
        })
        .catch(function (error) {
          if (refreshLink) refreshLink.removeAttribute('aria-busy');
          announce('刷新发布状态失败：' + error.message + '（保留当前数据，可重试）');
        });
    }

    if (refreshLink) {
      refreshLink.addEventListener('click', function (e) {
        e.preventDefault();
        refreshStatus();
      });
    }

    function submitAction(form) {
      var body = new FormData(form);
      return fetch(actionEndpoint, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        body: body
      }).then(function (response) { return response.json(); });
    }

    // 6：灰度提交（异步；失败回退原生表单）
    if (canaryForm) {
      canaryForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var button = canaryForm.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        setStatus('正在应用灰度比例…');
        submitAction(canaryForm)
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '灰度应用失败');
            var data = payload.data || {};
            if (percentSelect && typeof data.percent !== 'undefined') percentSelect.value = String(data.percent);
            if (percentKpi) percentKpi.textContent = (data.percent || 0) + '%';
            setStatus(data.evaluation && data.evaluation.ok
              ? '灰度已更新为 ' + (data.percent || 0) + '%，指标正常'
              : '灰度被阻塞：' + ((data.evaluation && data.evaluation.reasons || []).join('; ') || '指标超阈值'));
            announce('灰度比例已更新：' + (data.percent || 0) + '%');
          })
          .catch(function (error) {
            setStatus('灰度应用失败：' + error.message + '（已降级为表单提交）');
            announce('灰度应用失败：' + error.message);
            if (button) button.disabled = false;
            canaryForm.submit();
          });
      });
    }

    [advanceForm, rollbackForm].forEach(function (form) {
      if (!form) return;
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var reason = form.querySelector('input[name="reason"]');
        if (reason && reason.value.trim() === '') {
          announce('请填写回滚原因');
          reason.focus();
          return;
        }
        var button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        announce('正在提交发布操作…');
        submitAction(form)
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '操作失败');
            announce('发布操作成功');
            closeDrawer();
            window.setTimeout(function () { window.location.reload(); }, 400);
          })
          .catch(function (error) {
            announce('发布操作失败：' + error.message);
            if (button) button.disabled = false;
            form.submit();
          });
      });
    });

    // 5/6：/ 聚焦筛选、Esc 关闭抽屉或清筛选
    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      if (e.key === 'Escape' && !typing) {
        if (drawer && (drawer.open || drawer.hasAttribute('open'))) {
          e.preventDefault();
          closeDrawer();
          return;
        }
        if (filterForm && (filterForm.q.value !== '' || filterForm.status.value !== '' || filterForm.stage.value !== '')) {
          e.preventDefault();
          if (resetBtn) resetBtn.click();
          announce('已清除批次筛选');
        }
        return;
      }
      // 9：? 打开键盘帮助
      if (e.key === '?' && !typing) {
        e.preventDefault();
        if (help) {
          help.open = !help.open;
          announce(help.open ? '已打开键盘快捷键帮助' : '已关闭键盘快捷键帮助');
        }
        return;
      }
      // 7：g 跳转质量门禁
      if ((e.key === 'g' || e.key === 'G') && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        var gatesHeading = root.querySelector('#release-gates-heading');
        if (gatesHeading) {
          e.preventDefault();
          gatesHeading.setAttribute('tabindex', '-1');
          gatesHeading.focus();
          gatesHeading.scrollIntoView({ block: 'start', behavior: 'smooth' });
          announce('已定位到质量门禁');
        }
        return;
      }
      // 8：c 聚焦灰度比例
      if ((e.key === 'c' || e.key === 'C') && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        if (percentSelect) {
          e.preventDefault();
          percentSelect.focus();
          announce('已聚焦灰度比例选择器');
        }
        return;
      }
      // 5：/ 聚焦筛选输入
      if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        if (qInput) {
          e.preventDefault();
          qInput.focus();
          announce('已聚焦批次筛选');
        }
      }
    });

    // 分页兜底：无脚本时链接可用，有脚本时异步追加
    var more = root.querySelector('[data-release-more]');
    if (more && tbody) {
      more.addEventListener('click', function (e) {
        e.preventDefault();
        announce('正在加载更多批次…');
        fetch(runsEndpoint + '?' + (more.getAttribute('href') || '').split('?')[1], {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error('加载失败');
            var items = (payload.data && payload.data.items) || [];
            items.forEach(function (item) {
              var tr = document.createElement('tr');
              tr.setAttribute('data-release-run', '');
              tr.setAttribute('data-run-key', item.run_key || '');
              tr.setAttribute('tabindex', '-1');
              ['run_key', 'version', 'environment', 'stage_label', 'status_label'].forEach(function (key) {
                var td = document.createElement('td');
                td.setAttribute('data-label', key);
                td.textContent = item[key] || '';
                tr.appendChild(td);
              });
              tbody.appendChild(tr);
              rows.push(tr);
            });
            var next = payload.data && payload.data.next_cursor;
            if (!next) more.hidden = true;
            announce('已追加 ' + items.length + ' 个批次');
          })
          .catch(function (error) {
            announce('加载更多批次失败：' + error.message + '（可点击链接重试）');
            more.hidden = false;
          });
      });
    }
  }

  ready(function () { initReleasePipeline(); });
})();

/* M10 F08 回滚演练：行键盘导航 / 详情抽屉焦点陷阱 / 异步刷新与推进 / 校验点提交（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function initRollbackDrill() {
    var root = document.querySelector('[data-rollback-drill]');
    if (!root) return;
    var live = document.querySelector('[data-drill-live]');
    var tbody = root.querySelector('[data-drill-run-body]');
    var rows = Array.prototype.slice.call(root.querySelectorAll('[data-drill-run]'));
    var filterForm = root.querySelector('[data-drill-filter]');
    var qInput = root.querySelector('[data-drill-q]');
    var resetBtn = root.querySelector('[data-drill-reset]');
    var advanceForm = root.querySelector('[data-drill-advance]');
    var stepSelect = root.querySelector('[data-drill-step-select]');
    var checkForm = root.querySelector('[data-drill-checkpoint]');
    var checkStatus = root.querySelector('[data-drill-check-status]');
    var metricSelect = root.querySelector('[data-drill-metric]');
    var help = root.querySelector('[data-drill-help]');
    var verdict = root.querySelector('[data-drill-verdict]');
    var drawer = document.querySelector('[data-drill-drawer]');
    var drawerClose = drawer ? drawer.querySelector('[data-drill-drawer-close]') : null;
    var startForm = drawer ? drawer.querySelector('[data-drill-drawer-start]') : null;
    var abortForm = drawer ? drawer.querySelector('[data-drill-drawer-abort]') : null;
    var statusEndpoint = root.getAttribute('data-drill-status-endpoint') || '/admin/rollback-drill/status.json';
    var listEndpoint = root.getAttribute('data-drill-list-endpoint') || '/admin/rollback-drill/drills.json';
    var actionEndpoint = root.getAttribute('data-drill-action-endpoint') || '/admin/rollback-drill/actions';
    var refreshLink = document.querySelector('[data-drill-refresh-link]');
    var trigger = null;

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setCheckStatus(message) {
      if (checkStatus) checkStatus.textContent = message;
    }

    function focusRow(index) {
      if (!rows.length) return;
      var next = Math.max(0, Math.min(rows.length - 1, index));
      rows.forEach(function (row, i) {
        row.setAttribute('tabindex', i === next ? '0' : '-1');
      });
      rows[next].focus();
    }

    function rowIndex(row) {
      return rows.indexOf(row);
    }

    // 1/2/3：↑/↓、Home/End、Enter
    if (tbody) {
      tbody.addEventListener('keydown', function (e) {
        var row = e.target && e.target.closest ? e.target.closest('[data-drill-run]') : null;
        if (!row) return;
        var index = rowIndex(row);
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          focusRow(index + 1);
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          focusRow(index - 1);
        } else if (e.key === 'Home') {
          e.preventDefault();
          focusRow(0);
        } else if (e.key === 'End') {
          e.preventDefault();
          focusRow(rows.length - 1);
        } else if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey) {
          e.preventDefault();
          openDrawer(row);
        }
      });
    }

    function fillDrawer(row) {
      if (!drawer) return;
      var map = {
        'data-drawer-key': 'drillKey',
        'data-drawer-service': 'service',
        'data-drawer-target': 'targetVersion',
        'data-drawer-rollback': 'rollbackVersion',
        'data-drawer-status': 'statusLabel',
        'data-drawer-progress': 'progress'
      };
      Object.keys(map).forEach(function (selector) {
        var el = drawer.querySelector('[' + selector + ']');
        if (!el) return;
        var value = row.getAttribute('data-' + map[selector].replace(/[A-Z]/g, function (m) { return '-' + m.toLowerCase(); }));
        el.textContent = value || '—';
      });
      var drillKey = row.getAttribute('data-drill-key') || '';
      [startForm, abortForm].forEach(function (form) {
        if (!form) return;
        var input = form.querySelector('input[name="run_key"]');
        if (input) input.value = drillKey;
      });
    }

    function focusableInDrawer() {
      if (!drawer) return [];
      return Array.prototype.slice.call(drawer.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter(function (el) { return !el.disabled && el.offsetParent !== null; });
    }

    // 3：详情抽屉
    function openDrawer(row) {
      if (!drawer) {
        window.location.href = (row.querySelector('[data-drill-open]') || {}).href || '/admin/rollback-drill';
        return;
      }
      fillDrawer(row);
      trigger = row;
      if (typeof drawer.showModal === 'function') {
        drawer.showModal();
      } else {
        drawer.setAttribute('open', 'open');
      }
      if (drawerClose) drawerClose.focus();
      announce('已打开演练 ' + (row.getAttribute('data-drill-key') || '') + ' 详情');
    }

    function closeDrawer() {
      if (!drawer) return;
      if (typeof drawer.close === 'function') {
        drawer.close();
      } else {
        drawer.removeAttribute('open');
      }
      if (trigger && trigger.focus) trigger.focus();
      trigger = null;
    }

    if (drawerClose) {
      drawerClose.addEventListener('click', function () { closeDrawer(); });
    }

    // 10：抽屉焦点陷阱 + Esc 关闭
    if (drawer) {
      drawer.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
          e.preventDefault();
          closeDrawer();
          return;
        }
        if (e.key !== 'Tab') return;
        var focusable = focusableInDrawer();
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      });
    }

    rows.forEach(function (row) {
      var opener = row.querySelector('[data-drill-open]');
      if (opener) {
        opener.addEventListener('click', function (e) {
          e.preventDefault();
          openDrawer(row);
        });
      }
      var button = row.querySelector('[data-drill-open-btn]');
      if (button) {
        button.addEventListener('click', function () { openDrawer(row); });
      }
    });

    // 4：异步刷新看板
    function applyStatus(data) {
      if (!data) return;
      var latestKey = root.querySelector('[data-drill-latest-key]');
      if (latestKey) latestKey.textContent = (data.latest && data.latest.drill_key) || '暂无';
      var latestStatus = root.querySelector('[data-drill-latest-status]');
      if (latestStatus) {
        latestStatus.textContent = (data.latest && (data.latest.status_label || data.latest.status)) || '';
      }
      var notice = root.querySelector('[data-drill-notice]');
      if (notice) {
        notice.textContent = data.notice || '';
        notice.hidden = !data.notice;
      }
      var updated = root.querySelector('[data-drill-updated]');
      if (updated) {
        updated.textContent = data.generated_at || '';
        updated.setAttribute('datetime', data.generated_at || '');
      }
      if (data.kpis) {
        Object.keys(data.kpis).forEach(function (key) {
          var el = root.querySelector('[data-kpi="' + key + '"] b');
          if (el) el.textContent = data.kpis[key];
        });
      }
      if (verdict && data.verdict) {
        verdict.setAttribute('data-verdict', data.verdict);
        var label = verdict.querySelector('b');
        if (label) label.textContent = data.verdict_label || data.verdict;
      }
      announce('演练看板已刷新');
    }

    function refreshStatus() {
      if (refreshLink) refreshLink.setAttribute('aria-busy', 'true');
      announce('正在刷新演练看板');
      return fetch(statusEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (response) { return response.json(); })
        .then(function (payload) {
          if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
          applyStatus(payload.data || {});
          if (refreshLink) refreshLink.removeAttribute('aria-busy');
        })
        .catch(function (error) {
          if (refreshLink) refreshLink.removeAttribute('aria-busy');
          announce('刷新演练看板失败：' + error.message + '（保留当前数据，可重试）');
        });
    }

    if (refreshLink) {
      refreshLink.addEventListener('click', function (e) {
        e.preventDefault();
        refreshStatus();
      });
    }

    function submitAction(form) {
      return fetch(actionEndpoint, {
        method: 'POST',
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        body: new FormData(form)
      }).then(function (response) { return response.json(); });
    }

    // 7/8：推进步骤 + 校验点提交（异步，失败回退原生表单）
    if (advanceForm) {
      advanceForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var button = advanceForm.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        announce('正在推进演练步骤…');
        submitAction(advanceForm)
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '推进失败');
            announce('步骤已推进：' + ((payload.data && payload.data.step && payload.data.step.name) || ''));
            window.setTimeout(function () { window.location.reload(); }, 300);
          })
          .catch(function (error) {
            announce('推进步骤失败：' + error.message);
            if (button) button.disabled = false;
            advanceForm.submit();
          });
      });
    }

    if (checkForm) {
      checkForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var button = checkForm.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        setCheckStatus('正在记录校验点…');
        submitAction(checkForm)
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '记录失败');
            var blocked = payload.data && payload.data.blocked;
            setCheckStatus(blocked ? '校验点未通过，演练已阻塞' : '校验点通过');
            announce(blocked ? '校验点未通过，演练已阻塞' : '校验点已记录并通过');
            if (button) button.disabled = false;
            window.setTimeout(function () { window.location.reload(); }, 400);
          })
          .catch(function (error) {
            setCheckStatus('记录校验点失败：' + error.message + '（改为表单提交）');
            announce('记录校验点失败：' + error.message);
            if (button) button.disabled = false;
            checkForm.submit();
          });
      });
    }

    [startForm, abortForm].forEach(function (form) {
      if (!form) return;
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var reason = form.querySelector('input[name="reason"]');
        if (reason && reason.value.trim() === '') {
          announce('请填写中止原因');
          reason.focus();
          return;
        }
        var button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        announce('正在提交演练操作…');
        submitAction(form)
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '操作失败');
            announce('演练操作成功');
            closeDrawer();
            window.setTimeout(function () { window.location.reload(); }, 400);
          })
          .catch(function (error) {
            announce('演练操作失败：' + error.message);
            if (button) button.disabled = false;
            form.submit();
          });
      });
    });

    // 5/6/7/8/9：/ 聚焦筛选、Esc、s 推进、k 校验、? 帮助
    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      if (e.key === 'Escape' && !typing) {
        if (drawer && (drawer.open || drawer.hasAttribute('open'))) {
          e.preventDefault();
          closeDrawer();
          return;
        }
        if (filterForm && (filterForm.q.value !== '' || filterForm.status.value !== '' || filterForm.service.value !== '')) {
          e.preventDefault();
          if (resetBtn) resetBtn.click();
          announce('已清除演练筛选');
        }
        return;
      }
      if (e.key === '?' && !typing) {
        e.preventDefault();
        if (help) {
          help.open = !help.open;
          announce(help.open ? '已打开键盘快捷键帮助' : '已关闭键盘快捷键帮助');
        }
        return;
      }
      if ((e.key === 's' || e.key === 'S') && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        if (stepSelect) {
          e.preventDefault();
          stepSelect.focus();
          announce('已聚焦步骤推进表单');
        }
        return;
      }
      if ((e.key === 'k' || e.key === 'K') && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        if (metricSelect) {
          e.preventDefault();
          metricSelect.focus();
          announce('已聚焦校验点表单');
        }
        return;
      }
      if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) {
        if (qInput) {
          e.preventDefault();
          qInput.focus();
          announce('已聚焦演练筛选');
        }
      }
    });

    var more = root.querySelector('[data-drill-more]');
    if (more && tbody) {
      more.addEventListener('click', function (e) {
        e.preventDefault();
        announce('正在加载更多演练…');
        fetch(listEndpoint + '?' + (more.getAttribute('href') || '').split('?')[1], {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error('加载失败');
            var items = (payload.data && payload.data.items) || [];
            items.forEach(function (item) {
              var tr = document.createElement('tr');
              tr.setAttribute('data-drill-run', '');
              tr.setAttribute('data-drill-key', item.drill_key || '');
              tr.setAttribute('tabindex', '-1');
              ['drill_key', 'service', 'status_label'].forEach(function (key) {
                var td = document.createElement('td');
                td.setAttribute('data-label', key);
                td.textContent = item[key] || '';
                tr.appendChild(td);
              });
              tbody.appendChild(tr);
              rows.push(tr);
            });
            if (!(payload.data && payload.data.next_cursor)) more.hidden = true;
            announce('已追加 ' + items.length + ' 条演练记录');
          })
          .catch(function (error) {
            announce('加载更多演练失败：' + error.message + '（可点击链接重试）');
            more.hidden = false;
          });
      });
    }
  }

  ready(function () { initRollbackDrill(); });
})();



/* M04 F10 降级状态自动刷新：退避轮询 / A 开关 / T 立即重试 / 离线与后台暂停（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  var MODE_MULTIPLIER = { normal: 2, cache_only: 1, db_fallback: 1, filters_only: 1 };

  function initDegradationAutoRefresh() {
    var root = document.querySelector('[data-search-degradation]');
    if (!root) return;
    var wrap = root.querySelector('[data-degradation-autorefresh]');
    if (!wrap) return;
    var banner = root.querySelector('[data-degradation-banner]');
    var live = root.querySelector('[data-degradation-live]');
    var statusEl = wrap.querySelector('[data-degradation-auto-status]');
    var toggle = wrap.querySelector('[data-degradation-auto-toggle]');
    var retry = wrap.querySelector('[data-degradation-retry]');
    var offline = root.querySelector('[data-degradation-offline]');
    var statusEndpoint = root.getAttribute('data-degradation-status-endpoint') || '/admin/search-degradation/status.json';

    function intAttr(el, name, fallback) {
      var raw = el ? el.getAttribute(name) : '';
      var value = parseInt(raw || '', 10);
      return isNaN(value) ? fallback : value;
    }

    var backoff = (wrap.getAttribute('data-degradation-backoff') || '15,30,60,120,300')
      .split(',')
      .map(function (item) { return parseInt(item, 10); })
      .filter(function (item) { return !isNaN(item) && item > 0; });
    if (!backoff.length) backoff = [15, 30, 60, 120, 300];
    var maxAttempts = intAttr(wrap, 'data-degradation-max-attempts', 6);
    var minDelay = intAttr(wrap, 'data-degradation-min-delay', 10);
    var maxDelay = intAttr(wrap, 'data-degradation-max-delay', 300);

    var state = {
      enabled: true,
      attempt: 0,
      timer: null,
      mode: 'normal',
      online: navigator.onLine !== false,
      inflight: false
    };

    function announce(message) {
      if (live) live.textContent = message;
    }

    function delayFor(mode, attempt) {
      var index = Math.max(0, Math.min(backoff.length - 1, attempt));
      var multiplier = MODE_MULTIPLIER[mode] || 1;
      var delay = backoff[index] * multiplier;
      return Math.max(minDelay, Math.min(maxDelay, delay));
    }

    // 与 DegradationRefreshPolicy::plan() 同构：离线 / 手动暂停 / 后台 / 重试耗尽都停止轮询
    function plan() {
      if (!state.online) {
        return { poll: false, delay: 0, reason: 'offline', text: '网络已断开：已暂停自动刷新，恢复联网后会自动继续' };
      }
      if (!state.enabled) {
        return { poll: false, delay: 0, reason: 'auto_disabled', text: '自动刷新已暂停：按 A 重新开启或 T 立即刷新' };
      }
      if (document.hidden) {
        return { poll: false, delay: 0, reason: 'document_hidden', text: '页面在后台：已暂停自动刷新，回到前台后继续' };
      }
      if (state.attempt >= maxAttempts) {
        return { poll: false, delay: 0, reason: 'attempts_exhausted', text: '自动刷新已重试 ' + maxAttempts + ' 次仍失败：请手动刷新或查看探针历史' };
      }
      var delay = delayFor(state.mode, state.attempt);
      var label = state.mode === 'normal' ? '正常模式' : '降级模式（' + state.mode + '）';
      return { poll: true, delay: delay, reason: 'polling', text: label + '：' + delay + ' 秒后自动刷新状态' };
    }

    function syncUi(current) {
      if (toggle) {
        toggle.setAttribute('aria-pressed', state.enabled ? 'true' : 'false');
        toggle.textContent = state.enabled ? '暂停自动刷新' : '开启自动刷新';
      }
      if (statusEl) statusEl.textContent = state.enabled ? '自动刷新已开启' : '自动刷新已暂停';
      if (offline) offline.hidden = state.online;
      if (wrap) wrap.setAttribute('data-auto-state', current.reason);
    }

    function clearTimer() {
      if (state.timer) {
        window.clearTimeout(state.timer);
        state.timer = null;
      }
    }

    function schedule() {
      clearTimer();
      var current = plan();
      syncUi(current);
      announce(current.text);
      if (!current.poll) return;
      state.timer = window.setTimeout(function () { refresh(false); }, current.delay * 1000);
    }

    function applyMode(data) {
      var previous = state.mode;
      state.mode = data.mode || 'normal';
      if (banner) {
        banner.setAttribute('data-mode', state.mode);
        var label = banner.querySelector('[data-degradation-mode-label]');
        if (label) label.textContent = data.mode_label || state.mode;
      }
      if (previous !== state.mode) {
        return '降级模式已变化：' + previous + ' → ' + (data.mode_label || state.mode);
      }
      return '降级状态已刷新：' + (data.mode_label || state.mode);
    }

    function refresh(manual) {
      clearTimer();
      if (state.inflight) return;
      state.inflight = true;
      if (manual) announce('正在立即刷新降级状态');
      fetch(statusEndpoint + '?auto=1', { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then(function (response) { return response.json(); })
        .then(function (payload) {
          state.inflight = false;
          if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
          state.attempt = 0;
          announce(applyMode(payload.data || {}));
          schedule();
        })
        .catch(function (error) {
          state.inflight = false;
          state.attempt += 1;
          announce('自动刷新失败：' + error.message + '（第 ' + state.attempt + '/' + maxAttempts + ' 次）');
          schedule();
        });
    }

    if (toggle) {
      toggle.addEventListener('click', function () {
        state.enabled = !state.enabled;
        if (state.enabled) {
          state.attempt = 0;
          refresh(false);
        } else {
          clearTimer();
          var current = plan();
          syncUi(current);
          announce(current.text);
        }
      });
    }

    if (retry) {
      retry.addEventListener('click', function () {
        state.attempt = 0;
        state.enabled = true;
        refresh(true);
      });
    }

    window.addEventListener('online', function () {
      state.online = true;
      announce('网络已恢复：继续自动刷新降级状态');
      refresh(false);
    });
    window.addEventListener('offline', function () {
      state.online = false;
      clearTimer();
      syncUi(plan());
      announce('网络已断开：已暂停自动刷新，恢复联网后会自动继续');
    });
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        clearTimer();
      } else {
        schedule();
      }
    });
    document.addEventListener('keydown', function (e) {
      if (!root.isConnected) return;
      var tag = (e.target && e.target.tagName ? e.target.tagName : '').toLowerCase();
      var typing = tag === 'input' || tag === 'select' || tag === 'textarea' || (e.target && e.target.isContentEditable);
      if (typing || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'a' && toggle) {
        e.preventDefault();
        toggle.click();
      } else if (e.key === 't' && retry) {
        e.preventDefault();
        retry.click();
      }
    });

    schedule();
  }

  ready(function () { initDegradationAutoRefresh(); });
})();

/* M05 F01/F02 采购需求与 RFQ 页面交互：状态 Tab 键盘 / 异步加载更多 / 表单异步提交 / 播报（渐进增强） */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function cell(label, text, className) {
    var td = document.createElement('td');
    td.setAttribute('data-label', label);
    if (className) td.className = className;
    td.textContent = text;
    return td;
  }

  function codeCell(label, text) {
    var td = document.createElement('td');
    td.setAttribute('data-label', label);
    var code = document.createElement('code');
    code.textContent = text;
    td.appendChild(code);
    return td;
  }

  function linkCell(label, href, text) {
    var td = document.createElement('td');
    td.setAttribute('data-label', label);
    var a = document.createElement('a');
    a.className = 'link';
    a.href = href;
    a.textContent = text;
    td.appendChild(a);
    return td;
  }

  function isTyping(target) {
    if (!target) return false;
    var tag = (target.tagName || '').toLowerCase();
    return tag === 'input' || tag === 'select' || tag === 'textarea' || target.isContentEditable === true;
  }

  function cursorOf(url) {
    try {
      return new URLSearchParams((url || '').split('?')[1] || '').get('cursor') || '';
    } catch (err) {
      return '';
    }
  }

  // 通用：状态 Tab 键盘导航（←/→/Home/End 直接切换筛选）
  function initStatusTabs(tabSelector, listUrl) {
    var tabs = Array.prototype.slice.call(document.querySelectorAll(tabSelector));
    if (!tabs.length) return;
    function go(index) {
      var next = (index + tabs.length) % tabs.length;
      var href = tabs[next].getAttribute('href') || listUrl;
      window.location.href = href;
    }
    tabs.forEach(function (tab, index) {
      tab.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowRight') { e.preventDefault(); go(index + 1); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); go(index - 1); }
        else if (e.key === 'Home') { e.preventDefault(); go(0); }
        else if (e.key === 'End') { e.preventDefault(); go(tabs.length - 1); }
      });
    });
  }

  // 通用：新建表单聚焦（n 键）
  function initCreateShortcut(formSelector) {
    document.addEventListener('keydown', function (e) {
      if (isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key !== 'n') return;
      var form = document.querySelector(formSelector);
      if (!form) return;
      e.preventDefault();
      if (form.scrollIntoView) form.scrollIntoView({ block: 'start', behavior: 'smooth' });
      var first = form.querySelector('input:not([type="hidden"]), textarea, select');
      if (first) first.focus();
    });
  }

  // 通用：异步表单提交（接受 JSON 时 fetch，失败保留原生提交能力）
  function initAsyncForms(formSelector, errorSelector, live) {
    var forms = Array.prototype.slice.call(document.querySelectorAll(formSelector));
    forms.forEach(function (form) {
      form.addEventListener('submit', function (e) {
        if (!window.fetch || !window.URLSearchParams) return;
        e.preventDefault();
        var submitter = form.querySelector('button[type="submit"]');
        var previousLabel = submitter ? submitter.textContent : '';
        if (submitter) { submitter.disabled = true; submitter.textContent = '提交中…'; }
        if (live) live.textContent = '正在提交，请稍候…';
        var body = new URLSearchParams(new FormData(form));
        fetch(form.getAttribute('action') || window.location.pathname, {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
          credentials: 'same-origin',
          body: body.toString()
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (payload && payload.ok === true && payload.data && payload.data.redirect) {
              window.location.href = payload.data.redirect;
              return;
            }
            throw new Error((payload && payload.error && payload.error.message) || '提交失败');
          })
          .catch(function (error) {
            if (submitter) { submitter.disabled = false; submitter.textContent = previousLabel; }
            var box = document.querySelector(errorSelector);
            if (box) {
              box.textContent = error.message;
              box.hidden = false;
            }
            if (live) live.textContent = '提交失败：' + error.message;
          });
      });
    });
  }

  function initPurchaseRequirements() {
    var root = document.querySelector('[data-purchase-requirements]');
    if (!root) return;
    var live = document.querySelector('[data-requirement-live]');
    var tbody = root.querySelector('[data-requirement-body]');
    var table = root.querySelector('[data-requirement-table]');
    var more = root.querySelector('[data-requirement-more]');
    var moreFallback = root.querySelector('[data-requirement-more-fallback]');
    var refresh = root.querySelector('[data-requirement-refresh]');
    var rowsEndpoint = root.getAttribute('data-requirement-rows-endpoint') || '/buyer/requirements/rows.json';
    var summaryEndpoint = root.getAttribute('data-requirement-summary-endpoint') || '/buyer/requirements/summary.json';
    var results = root.querySelector('[data-requirement-results]');
    var skeleton = root.querySelector('[data-requirement-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-requirement-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('需求编号', item.req_no || ''));
        tr.appendChild(linkCell('标题', item.detail_url || ('/buyer/requirements?req_no=' + encodeURIComponent(item.req_no || '')), item.title || ''));
        tr.appendChild(cell('类目', item.category || '未分类'));
        tr.appendChild(cell('数量', (item.qty_display || '') + ' ' + (item.unit || '')));
        tr.appendChild(cell('预算', item.budget_display || '¥0.00'));
        tr.appendChild(cell('优先级', item.priority_label || '普通'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('截止', item.deadline_display || '—'));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多采购需求');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/requirements';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 条需求，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部采购需求');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refresh) {
      refresh.addEventListener('click', function () {
        refresh.disabled = true;
        announce('正在刷新采购需求汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refresh.disabled = false;
            announce('采购需求汇总已刷新');
          })
          .catch(function (error) {
            refresh.disabled = false;
            announce('刷新汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-requirement-status-tab]', '/buyer/requirements');
    initCreateShortcut('[data-requirement-create-form]');
    initAsyncForms('[data-requirement-create-form], [data-requirement-actions] form', '[data-requirement-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target)) return;
      if (e.key === 'Escape' && document.querySelector('[data-requirement-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/requirements';
      }
    });
  }

  function initRfqQuotes() {
    var root = document.querySelector('[data-rfq-quotes]');
    if (!root) return;
    var live = document.querySelector('[data-rfq-live]');
    var tbody = root.querySelector('[data-rfq-body]');
    var table = root.querySelector('[data-rfq-table]');
    var more = root.querySelector('[data-rfq-more]');
    var moreFallback = root.querySelector('[data-rfq-more-fallback]');
    var refresh = root.querySelector('[data-rfq-refresh]');
    var rowsEndpoint = root.getAttribute('data-rfq-rows-endpoint') || '/buyer/rfqs/rows.json';
    var summaryEndpoint = root.getAttribute('data-rfq-summary-endpoint') || '/buyer/rfqs/summary.json';
    var results = root.querySelector('[data-rfq-results]');
    var skeleton = root.querySelector('[data-rfq-skeleton]');
    var addLine = document.querySelector('[data-rfq-add-line]');
    var createForm = document.querySelector('[data-rfq-create-form]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-rfq-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('RFQ 编号', item.rfq_no || ''));
        tr.appendChild(linkCell('标题', item.detail_url || ('/buyer/rfqs?rfq_no=' + encodeURIComponent(item.rfq_no || '')), item.title || ''));
        tr.appendChild(cell('来源需求', item.requirement_no || '—'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('邀请', String(item.invited_count || 0) + ' 家'));
        tr.appendChild(cell('报价', item.quote_count_display || '0 份'));
        tr.appendChild(cell('截止', item.deadline_display || '—'));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多 RFQ');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/rfqs';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 个 RFQ，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部 RFQ');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refresh) {
      refresh.addEventListener('click', function () {
        refresh.disabled = true;
        announce('正在刷新 RFQ 汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var scope = root.parentNode || document;
              var el = scope.querySelector('[data-kpi="' + kpi.key + '"] b');
              if (el) el.textContent = kpi.value;
            });
            refresh.disabled = false;
            announce('RFQ 汇总已刷新');
          })
          .catch(function (error) {
            refresh.disabled = false;
            announce('刷新 RFQ 汇总失败：' + error.message);
          });
      });
    }

    if (addLine && createForm) {
      addLine.addEventListener('click', function () {
        var textarea = createForm.querySelector('textarea[name="lines"]');
        if (!textarea) return;
        var n = (textarea.value.match(/\n/g) || []).length + 1;
        var sample = n + '|R-0603-100K|50000|0.0115|5|5000';
        textarea.value = textarea.value.trim() === '' ? sample : textarea.value.replace(/\s+$/, '') + '\n' + sample;
        textarea.focus();
        announce('已追加一行需求示例，请按实际物料修改');
      });
    }

    initStatusTabs('[data-rfq-status-tab]', '/buyer/rfqs');
    initCreateShortcut('[data-rfq-create-form]');
    initAsyncForms('[data-rfq-create-form], [data-rfq-quote-form], [data-rfq-actions] form', '[data-rfq-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'c') {
        var compareForm = document.querySelector('[data-rfq-form="compare"]');
        if (compareForm) {
          e.preventDefault();
          compareForm.requestSubmit ? compareForm.requestSubmit() : compareForm.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-rfq-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/rfqs';
      }
    });
  }

  function initBuyerComparisons() {
    var root = document.querySelector('[data-comparisons]');
    if (!root) return;
    var live = document.querySelector('[data-comparison-live]');
    var tbody = root.querySelector('[data-comparison-body]');
    var table = root.querySelector('[data-comparison-table]');
    var more = root.querySelector('[data-comparison-more]');
    var moreFallback = root.querySelector('[data-comparison-more-fallback]');
    var refreshBtn = root.querySelector('[data-comparison-refresh]');
    var rowsEndpoint = root.getAttribute('data-comparison-rows-endpoint') || '/buyer/comparisons/rows.json';
    var summaryEndpoint = root.getAttribute('data-comparison-summary-endpoint') || '/buyer/comparisons/summary.json';
    var results = root.querySelector('[data-comparison-results]');
    var skeleton = root.querySelector('[data-comparison-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-comparison-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('RFQ 编号', item.rfq_no || ''));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('模式', item.award_mode_label || ''));
        tr.appendChild(cell('有效报价', String(item.eligible_count || 0) + ' / ' + String(item.quote_count || 0)));
        tr.appendChild(cell('最优供应商', item.best_supplier_code || '—'));
        tr.appendChild(cell('最低总价', item.lowest_total_display || '¥0.00'));
        tr.appendChild(cell('授标金额', item.awarded_total_display || '¥0.00'));
        tr.appendChild(cell('节省', item.savings_display || '¥0.00'));
        tr.appendChild(cell('时间', item.created_at || ''));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多比价快照');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/comparisons';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 条快照，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部比价快照');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新比价汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('比价汇总已刷新');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-comparison-status-tab]', '/buyer/comparisons');
    initAsyncForms('[data-comparison-actions] form', '[data-comparison-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 'r') {
        var recompare = document.querySelector('[data-comparison-form="recompare"]');
        if (recompare) {
          e.preventDefault();
          recompare.requestSubmit ? recompare.requestSubmit() : recompare.submit();
        }
      } else if (e.key === 'a') {
        var award = document.querySelector('[data-comparison-form="award"]');
        if (award) {
          e.preventDefault();
          award.requestSubmit ? award.requestSubmit() : award.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-comparison-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/comparisons';
      }
    });
  }

  function initContracts() {
    var root = document.querySelector('[data-contracts]');
    if (!root) return;
    var live = document.querySelector('[data-contract-live]');
    var tbody = root.querySelector('[data-contract-body]');
    var table = root.querySelector('[data-contract-table]');
    var more = root.querySelector('[data-contract-more]');
    var moreFallback = root.querySelector('[data-contract-more-fallback]');
    var refreshBtn = root.querySelector('[data-contract-refresh]');
    var rowsEndpoint = root.getAttribute('data-contract-rows-endpoint') || '/buyer/contracts/rows.json';
    var summaryEndpoint = root.getAttribute('data-contract-summary-endpoint') || '/buyer/contracts/summary.json';
    var results = root.querySelector('[data-contract-results]');
    var skeleton = root.querySelector('[data-contract-skeleton]');

    function announce(message) {
      if (live) live.textContent = message;
    }

    function setBusy(on) {
      if (skeleton) skeleton.hidden = !on;
      if (results) results.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function appendRows(items) {
      if (!tbody) return;
      items.forEach(function (item) {
        var tr = document.createElement('tr');
        tr.setAttribute('data-contract-row', '');
        tr.setAttribute('tabindex', '-1');
        tr.appendChild(codeCell('合同编号', item.contract_no || ''));
        tr.appendChild(linkCell('标题', item.detail_url || ('/buyer/contracts?contract_no=' + encodeURIComponent(item.contract_no || '')), item.title || ''));
        tr.appendChild(cell('供应商', item.seller_name || ''));
        tr.appendChild(cell('金额', item.amount_display || '¥0.00'));
        tr.appendChild(cell('状态', item.status_label || ''));
        tr.appendChild(cell('签署', item.sign_mode_label || ''));
        tr.appendChild(cell('来源', item.source_no || item.source_label || '—'));
        tr.appendChild(cell('有效期', (item.start_date || '') + ' ~ ' + (item.end_date || '')));
        tr.appendChild(linkCell('操作', item.detail_url || '#', '查看'));
        tbody.appendChild(tr);
      });
      if (table) table.hidden = false;
    }

    if (more) {
      more.addEventListener('click', function () {
        var nextUrl = more.getAttribute('data-next-url') || '';
        var cursor = cursorOf(nextUrl);
        more.disabled = true;
        setBusy(true);
        announce('正在加载更多合同');
        fetch(rowsEndpoint + (cursor ? '?cursor=' + encodeURIComponent(cursor) : '?limit=20'), {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin'
        })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '加载失败');
            var data = payload.data || {};
            appendRows(data.items || []);
            var next = data.next_cursor || '';
            setBusy(false);
            more.disabled = false;
            if (next) {
              var base = nextUrl.split('?')[0] || '/buyer/contracts';
              more.setAttribute('data-next-url', base + '?cursor=' + encodeURIComponent(next));
              announce('已加载 ' + (data.items || []).length + ' 份合同，仍有更多');
            } else {
              more.hidden = true;
              announce('已加载全部合同');
            }
          })
          .catch(function (error) {
            setBusy(false);
            more.disabled = false;
            if (moreFallback) moreFallback.hidden = false;
            announce('加载更多失败：' + error.message + '（可点击无脚本链接重试）');
          });
      });
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        refreshBtn.disabled = true;
        announce('正在刷新合同汇总');
        fetch(summaryEndpoint, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (payload) {
            if (!payload || payload.ok !== true) throw new Error((payload && payload.error && payload.error.message) || '刷新失败');
            var data = payload.data || {};
            (data.kpis || []).forEach(function (kpi) {
              var el = root.parentNode ? root.parentNode.querySelector('[data-kpi="' + kpi.key + '"] b') : null;
              if (el) el.textContent = kpi.value;
            });
            refreshBtn.disabled = false;
            announce('合同汇总已刷新');
          })
          .catch(function (error) {
            refreshBtn.disabled = false;
            announce('刷新合同汇总失败：' + error.message);
          });
      });
    }

    initStatusTabs('[data-contract-status-tab]', '/buyer/contracts');
    initCreateShortcut('[data-contract-create-form]');
    initAsyncForms('[data-contract-create-form], [data-contract-actions] form', '[data-contract-form-error]', live);

    document.addEventListener('keydown', function (e) {
      if (!root.isConnected || isTyping(e.target) || e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.key === 's') {
        var submitSign = document.querySelector('[data-contract-form="submit_sign"]');
        if (submitSign) {
          e.preventDefault();
          submitSign.requestSubmit ? submitSign.requestSubmit() : submitSign.submit();
        }
      } else if (e.key === 'Escape' && document.querySelector('[data-contract-detail]')) {
        e.preventDefault();
        window.location.href = '/buyer/contracts';
      }
    });
  }

  ready(function () {
    initPurchaseRequirements();
    initRfqQuotes();
    initBuyerComparisons();
    initContracts();
  });
})();
