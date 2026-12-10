(function () {
  'use strict';
  var form = document.getElementById('issueNewForm');
  if (!form) { return; }
  var input = form.querySelector('[data-media-files]');
  var drop = form.querySelector('[data-media-drop]');
  var selected = form.querySelector('[data-media-selected]');
  var errorBox = form.querySelector('[data-media-error]');
  var recordBtn = form.querySelector('[data-media-record]');
  var recordState = form.querySelector('[data-media-record-state]');
  var links = form.querySelector('[data-media-links]');
  var addLink = form.querySelector('[data-media-add-link]');
  if (!input || !selected) { return; }
  var maxFiles = 9;
  var maxTotal = 104857600;
  var files = [];
  var urls = [];
  var recorder = null;
  var stream = null;
  var chunks = [];

  function showError(message) {
    if (!errorBox) { return; }
    errorBox.textContent = message || '';
    errorBox.hidden = message === '';
  }
  function humanSize(bytes) {
    bytes = Number(bytes) || 0;
    if (bytes >= 1048576) { return (bytes / 1048576).toFixed(1) + ' MB'; }
    if (bytes >= 1024) { return Math.round(bytes / 1024) + ' KB'; }
    return bytes + ' B';
  }
  function fileType(file) {
    var type = String(file.type || '').toLowerCase();
    if (type.indexOf('image/') === 0) { return 'image'; }
    if (type.indexOf('audio/') === 0) { return 'audio'; }
    if (type.indexOf('video/') === 0) { return 'video'; }
    var ext = String(file.name || '').split('.').pop().toLowerCase();
    if (['mp3', 'wav', 'm4a', 'ogg', 'aac'].indexOf(ext) >= 0) { return 'audio'; }
    if (['mp4', 'webm'].indexOf(ext) >= 0 && type.indexOf('audio') === 0) { return 'audio'; }
    return 'file';
  }
  function syncInput() {
    try {
      var dt = new DataTransfer();
      files.forEach(function (file) { dt.items.add(file); });
      input.files = dt.files;
    } catch (e) { /* 旧浏览器保留原 input，服务端仍会校验 */ }
  }
  function render() {
    selected.innerHTML = '';
    urls.forEach(function (url) { try { URL.revokeObjectURL(url); } catch (e) {} });
    urls = [];
    files.forEach(function (file, index) {
      var kind = fileType(file);
      var item = document.createElement('div');
      item.className = 'issue-media-item is-' + kind;
      item.setAttribute('data-media-item', String(index));
      var preview = document.createElement('div');
      preview.className = 'issue-media-item-preview';
      var url = URL.createObjectURL(file);
      urls.push(url);
      if (kind === 'image') {
        var img = document.createElement('img');
        img.src = url; img.alt = file.name;
        preview.appendChild(img);
      } else if (kind === 'audio') {
        var audio = document.createElement('audio');
        audio.controls = true; audio.preload = 'metadata'; audio.src = url;
        preview.appendChild(audio);
      } else if (kind === 'video') {
        var video = document.createElement('video');
        video.controls = true; video.preload = 'metadata'; video.src = url;
        preview.appendChild(video);
      } else {
        preview.textContent = '文件';
      }
      var meta = document.createElement('div');
      meta.className = 'issue-media-item-meta';
      var name = document.createElement('b'); name.textContent = file.name;
      var size = document.createElement('small'); size.textContent = humanSize(file.size) + ' · ' + kind;
      meta.appendChild(name); meta.appendChild(size);
      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'issue-media-item-remove';
      remove.setAttribute('aria-label', '移除 ' + file.name);
      remove.textContent = '×';
      remove.addEventListener('click', function () {
        files.splice(index, 1);
        syncInput(); render();
      });
      item.appendChild(preview); item.appendChild(meta); item.appendChild(remove);
      selected.appendChild(item);
    });
    if (files.length === 0) {
      var hint = document.createElement('p');
      hint.className = 'issue-media-selected-empty';
      hint.textContent = '尚未添加多媒体；仍可只提交文字。';
      selected.appendChild(hint);
    }
  }
  function addFiles(list) {
    showError('');
    var next = Array.prototype.slice.call(list || []).filter(function (file) { return file && file.size > 0; });
    if (files.length + next.length > maxFiles) { showError('最多添加 ' + maxFiles + ' 个媒体文件'); return; }
    var total = files.reduce(function (sum, file) { return sum + file.size; }, 0);
    for (var i = 0; i < next.length; i++) {
      total += next[i].size;
      if (total > maxTotal) { showError('多媒体总大小不得超过 100MB'); return; }
      files.push(next[i]);
    }
    syncInput(); render();
  }
  input.addEventListener('change', function () {
    addFiles(input.files);
  });
  if (drop) {
    ['dragenter', 'dragover'].forEach(function (name) {
      drop.addEventListener(name, function (event) { event.preventDefault(); drop.classList.add('is-dragover'); });
    });
    ['dragleave', 'drop'].forEach(function (name) {
      drop.addEventListener(name, function (event) { event.preventDefault(); drop.classList.remove('is-dragover'); });
    });
    drop.addEventListener('drop', function (event) {
      if (event.dataTransfer && event.dataTransfer.files) { addFiles(event.dataTransfer.files); }
    });
  }

  if (recordBtn && navigator.mediaDevices && window.MediaRecorder) {
    recordBtn.addEventListener('click', function () {
      if (recorder && recorder.state === 'recording') {
        recorder.stop();
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (mediaStream) {
        stream = mediaStream;
        chunks = [];
        var mime = '';
        ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4'].some(function (candidate) {
          if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(candidate)) { mime = candidate; return true; }
          return false;
        });
        recorder = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
        recorder.addEventListener('dataavailable', function (event) {
          if (event.data && event.data.size > 0) { chunks.push(event.data); }
        });
        recorder.addEventListener('stop', function () {
          var blob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });
          var ext = (blob.type.indexOf('mp4') >= 0) ? 'm4a' : 'webm';
          var recorded = new File([blob], 'voice-' + Date.now() + '.' + ext, { type: blob.type || 'audio/webm' });
          addFiles([recorded]);
          if (stream) { stream.getTracks().forEach(function (track) { track.stop(); }); }
          stream = null; recorder = null;
          recordBtn.classList.remove('is-recording');
          recordBtn.setAttribute('aria-pressed', 'false');
          recordBtn.textContent = '● 录制声音';
          if (recordState) { recordState.textContent = '录音已添加，可继续录制或提交'; }
        });
        recorder.start();
        recordBtn.classList.add('is-recording');
        recordBtn.setAttribute('aria-pressed', 'true');
        recordBtn.textContent = '■ 停止录音';
        if (recordState) { recordState.textContent = '正在录音…再次点击停止'; }
      }).catch(function () {
        showError('无法访问麦克风；请检查浏览器权限，或直接上传音频文件。');
        if (recordState) { recordState.textContent = '录音不可用，可直接上传音频文件'; }
      });
    });
  } else if (recordBtn) {
    recordBtn.disabled = true;
    if (recordState) { recordState.textContent = '当前浏览器不支持录音，请上传音频文件'; }
  }

  if (links && addLink) {
    addLink.addEventListener('click', function () {
      var rows = links.querySelectorAll('.issue-media-link-row');
      if (rows.length >= 5) { showError('最多添加 5 个链接'); return; }
      var template = rows[0];
      if (!template) { return; }
      var row = template.cloneNode(true);
      row.querySelectorAll('input').forEach(function (field) { field.value = ''; });
      links.appendChild(row);
      var first = row.querySelector('input');
      if (first) { first.focus(); }
    });
    links.addEventListener('click', function (event) {
      var btn = event.target.closest('[data-media-link-remove]');
      if (!btn) { return; }
      var row = btn.closest('.issue-media-link-row');
      if (!row) { return; }
      var rows = links.querySelectorAll('.issue-media-link-row');
      if (rows.length <= 1) {
        row.querySelectorAll('input').forEach(function (field) { field.value = ''; });
        return;
      }
      row.remove();
    });
  }
  render();
})();
