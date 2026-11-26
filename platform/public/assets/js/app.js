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

