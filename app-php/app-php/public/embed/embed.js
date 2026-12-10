document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('emb-form');
  const fileEl = document.getElementById('emb-file');
  const statusEl = document.getElementById('emb-status');
  const listEl = document.getElementById('emb-list');
  const audio = document.getElementById('emb-audio');

  audio.addEventListener('error', () => {
    statusEl.textContent = 'Lỗi: Không thể phát tệp âm thanh kết quả.';
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!fileEl.files.length) return;
    statusEl.textContent = 'Đang gửi mẫu...';
    listEl.innerHTML = '';

    const fd = new FormData();
    fd.append('audio_file', fileEl.files[0]);

    const res = await fetch('/?page=api-recognize', { method: 'POST', body: fd });
    const data = await res.json();
    statusEl.textContent = `Kết quả: ${data.predicted_family} (Query: ${data.query_id})`;

    (data.nearest_samples || []).forEach((s) => {
      const row = document.createElement('div');
      row.className = 'res-row';
      row.innerHTML = `<span>${s.name} (${s.pitch})</span><button type="button">Phát: ${s.name}</button>`;
      row.querySelector('button').addEventListener('click', () => {
        statusEl.textContent = `Đang phát: ${s.name}`;
        audio.src = s.url;
        audio.play().catch(() => { statusEl.textContent = `Lỗi phát: ${s.name}`; });
      });
      listEl.appendChild(row);
    });
  });
});