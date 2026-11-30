(() => {
  const input = document.getElementById('chunkFile');
  const button = document.getElementById('chunkUpload');
  const progress = document.getElementById('chunkProgress');
  const config = document.getElementById('chunkUploadConfig');
  if (!input || !button || !progress || !config) return;

  const endpoint = config.dataset.endpoint;
  const redirect = config.dataset.redirect;
  const csrf = config.dataset.csrf;
  const chunkSize = 1024 * 1024;

  button.addEventListener('click', async () => {
    const file = input.files && input.files[0];
    if (!file) { progress.textContent = '请选择文件'; return; }
    if (file.size > 50 * 1024 * 1024) { progress.textContent = '文件不能超过 50MB'; return; }
    const storageKey = 'dsh-chunk-upload';
    const total = Math.ceil(file.size / chunkSize);
    let uploadId = '';
    let start = 0;
    let totalChunks = total;
    try {
      const saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
      if (saved && saved.name === file.name && saved.size === file.size && saved.lastModified === file.lastModified) {
        uploadId = saved.upload_id;
        totalChunks = saved.total || total;
        const statusResponse = await fetch(endpoint + '/status?upload_id=' + encodeURIComponent(uploadId));
        const status = await statusResponse.json();
        if (status.ok) { start = status.received || 0; }
      }
    } catch { /* 本地续传信息不可用时从头开始 */ }
    if (!uploadId) {
      const bytes = new Uint8Array(16);
      crypto.getRandomValues(bytes);
      uploadId = Array.from(bytes).map((x) => x.toString(16).padStart(2, '0')).join('');
      start = 0;
      totalChunks = total;
    }
    try { localStorage.setItem(storageKey, JSON.stringify({ upload_id: uploadId, name: file.name, size: file.size, lastModified: file.lastModified, total: totalChunks })); } catch {}
    button.disabled = true;
    progress.textContent = start + ' / ' + totalChunks;
    try {
      for (let i = start; i < totalChunks; i++) {
        const blob = file.slice(i * chunkSize, (i + 1) * chunkSize);
        const params = new URLSearchParams({
          upload_id: uploadId,
          index: String(i),
          total: String(totalChunks),
          filename: file.name,
          draft: '0',
        });
        const response = await fetch(endpoint + '?' + params.toString(), {
          method: 'POST',
          headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/octet-stream' },
          body: blob,
        });
        const data = await response.json();
        if (!data.ok) throw new Error(data.error || '上传失败');
        progress.textContent = (i + 1) + ' / ' + totalChunks;
        if (data.complete) {
          try { localStorage.removeItem(storageKey); } catch {}
          window.location.href = redirect + '?tab=mine&job_id=' + (data.job_ids && data.job_ids[0] ? data.job_ids[0] : '') + '#import-job';
          return;
        }
      }
    } catch (error) {
      progress.textContent = '失败：' + (error instanceof Error ? error.message : String(error)) + '（可再次点击续传）';
    } finally {
      button.disabled = false;
    }
  });
})();
