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
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    const uploadId = Array.from(bytes).map((x) => x.toString(16).padStart(2, '0')).join('');
    const total = Math.ceil(file.size / chunkSize);
    button.disabled = true;
    progress.textContent = '0 / ' + total;
    try {
      for (let i = 0; i < total; i++) {
        const blob = file.slice(i * chunkSize, (i + 1) * chunkSize);
        const params = new URLSearchParams({
          upload_id: uploadId,
          index: String(i),
          total: String(total),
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
        progress.textContent = (i + 1) + ' / ' + total;
        if (data.complete) {
          window.location.href = redirect + '?tab=mine&job_id=' + (data.job_ids && data.job_ids[0] ? data.job_ids[0] : '') + '#import-job';
          return;
        }
      }
    } catch (error) {
      progress.textContent = '失败：' + (error instanceof Error ? error.message : String(error));
    } finally {
      button.disabled = false;
    }
  });
})();
