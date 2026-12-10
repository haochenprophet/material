(function () {
  'use strict';
  if (window.__richEditorBound) { return; }
  window.__richEditorBound = true;

  function each(root, selector) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }
  function setStatus(root, text, isError) {
    var el = root.querySelector('[data-rich-status]');
    if (!el) { return; }
    el.textContent = text || '';
    el.className = 'rich-status' + (isError ? ' is-error' : '');
  }
  function sync(root) {
    var canvas = root.querySelector('[data-rich-canvas]');
    var input = root.querySelector('[data-rich-input]');
    if (!canvas || !input) { return; }
    input.value = canvas.innerHTML.trim() === '<br>' ? '' : canvas.innerHTML;
  }
  function insertHtml(root, html) {
    var canvas = root.querySelector('[data-rich-canvas]');
    if (!canvas) { return; }
    canvas.focus();
    var sel = window.getSelection();
    var range;
    if (sel && sel.rangeCount) { range = sel.getRangeAt(0); }
    if (!range || !canvas.contains(range.commonAncestorContainer)) {
      range = document.createRange();
      range.selectNodeContents(canvas);
      range.collapse(false);
      if (sel) { sel.removeAllRanges(); sel.addRange(range); }
    }
    range.deleteContents();
    var fragment = range.createContextualFragment(html);
    var last = fragment.lastChild;
    range.insertNode(fragment);
    if (last) {
      range.setStartAfter(last);
      range.collapse(true);
      if (sel) { sel.removeAllRanges(); sel.addRange(range); }
    }
    sync(root);
  }
  function insertResource(root, data) {
    var url = String(data.url || '');
    var title = String(data.title || '资源').replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
    var safeUrl = url.replace(/"/g, '&quot;');
    if (data.media_type === 'image') {
      insertHtml(root, '<img src="' + safeUrl + '" alt="' + title + '" style="max-width:100%;height:auto">');
    } else if (data.media_type === 'video') {
      insertHtml(root, '<video controls preload="metadata" src="' + safeUrl + '" style="max-width:100%;height:auto"></video>');
    } else if (data.media_type === 'audio') {
      insertHtml(root, '<audio controls preload="metadata" src="' + safeUrl + '"></audio>');
    } else {
      insertHtml(root, '<a href="' + safeUrl + '" target="_blank" rel="noopener noreferrer">' + title + '</a>');
    }
  }
  function upload(root, file) {
    if (!file) { return; }
    var issueId = root.getAttribute('data-issue-id') || '0';
    var fieldKey = root.getAttribute('data-field-key') || '';
    var taskKey = root.getAttribute('data-task-key') || '';
    var ownerType = root.getAttribute('data-owner-type') || '';
    var ownerId = root.getAttribute('data-owner-id') || '';
    if (Number(issueId) < 1 && taskKey === '' && (ownerType === '' || ownerId === '')) {
      setStatus(root, '请先保存后可插入资源', true);
      return;
    }
    var url = root.getAttribute('data-upload-url') || '/issues/media/upload';
    var csrf = root.getAttribute('data-csrf') || '';
    var form = new FormData();
    if (taskKey !== '') {
      form.append('task_key', taskKey);
    } else if (Number(issueId) < 1 && ownerType !== '' && ownerId !== '') {
      form.append('owner_type', ownerType);
      form.append('owner_id', ownerId);
    } else {
      form.append('issue_id', issueId);
    }
    form.append('field_key', fieldKey);
    form.append('_csrf', csrf);
    form.append('file', file);
    setStatus(root, '正在上传 ' + file.name + ' …', false);
    fetch(url, { method: 'POST', body: form, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (response) { return response.json().then(function (body) { return { ok: response.ok, body: body }; }); })
      .then(function (result) {
        if (!result.ok || !result.body || result.body.ok !== true) {
          throw new Error((result.body && (result.body.error || result.body.message)) || '上传失败');
        }
        insertResource(root, result.body.data || result.body);
        setStatus(root, '已插入：' + file.name, false);
      })
      .catch(function (error) {
        setStatus(root, '资源上传失败：' + (error.message || '请稍后重试'), true);
      });
  }

  function initEditor(root) {
    if (root.getAttribute('data-rich-ready') === '1') { return; }
    root.setAttribute('data-rich-ready', '1');
    var canvas = root.querySelector('[data-rich-canvas]');
    var input = root.querySelector('[data-rich-input]');
    if (!canvas || !input) { return; }
    if (document.execCommand) {
      try { document.execCommand('styleWithCSS', false, false); } catch (e) { /* ignore */ }
    }
    var form = root.closest('form');
    if (form) {
      form.addEventListener('submit', function () { sync(root); });
      Array.prototype.forEach.call(form.querySelectorAll('[data-rich-editor]'), function (other) { sync(other); });
    }
    canvas.addEventListener('input', function () { sync(root); });
    canvas.addEventListener('keydown', function (event) {
      if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
        if (form) { form.requestSubmit ? form.requestSubmit() : form.submit(); }
      }
    });
    each(root, '[data-rich-cmd]').forEach(function (button) {
      button.addEventListener('click', function () {
        var command = button.getAttribute('data-rich-cmd') || '';
        if (!command) { return; }
        canvas.focus();
        document.execCommand(command, false, button.getAttribute('data-rich-value') || null);
        sync(root);
      });
    });
    var commandBtn = root.querySelector('[data-rich-command]');
    if (commandBtn) {
      commandBtn.addEventListener('click', function () {
        canvas.focus();
        document.execCommand(commandBtn.getAttribute('data-rich-command') || 'removeFormat', false, null);
        sync(root);
      });
    }
    var font = root.querySelector('[data-rich-font]');
    if (font) {
      font.addEventListener('change', function () {
        if (!font.value) { return; }
        canvas.focus();
        document.execCommand('fontName', false, font.value);
        sync(root);
        font.value = '';
      });
    }
    var size = root.querySelector('[data-rich-size]');
    if (size) {
      size.addEventListener('change', function () {
        if (!size.value) { return; }
        canvas.focus();
        document.execCommand('fontSize', false, size.value);
        sync(root);
        size.value = '';
      });
    }
    var color = root.querySelector('[data-rich-color]');
    if (color) {
      color.addEventListener('input', function () {
        canvas.focus();
        document.execCommand('foreColor', false, color.value);
        sync(root);
      });
    }
    var link = root.querySelector('[data-rich-link]');
    if (link) {
      link.addEventListener('click', function () {
        var href = window.prompt('输入 http(s) 超级链接');
        if (!href) { return; }
        href = href.trim();
        if (!/^https?:\/\//i.test(href)) { setStatus(root, '只支持 http(s) 链接', true); return; }
        var sel = window.getSelection();
        if (!sel || !sel.rangeCount || sel.isCollapsed) {
          insertHtml(root, '<a href="' + href.replace(/"/g, '&quot;') + '" target="_blank" rel="nofollow ugc noopener noreferrer">' + href.replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }) + '</a>');
        } else {
          canvas.focus();
          document.execCommand('createLink', false, href);
          sync(root);
        }
        setStatus(root, '链接已插入', false);
      });
    }
    var uploadInput = root.querySelector('[data-rich-upload]');
    if (uploadInput) {
      uploadInput.addEventListener('change', function () {
        if (uploadInput.files && uploadInput.files[0]) { upload(root, uploadInput.files[0]); }
        uploadInput.value = '';
      });
    }
    sync(root);
  }
  window.initRichEditors = function (scope) {
    each(scope || document, '[data-rich-editor]').forEach(initEditor);
  };
  window.initRichEditors(document);
})();
