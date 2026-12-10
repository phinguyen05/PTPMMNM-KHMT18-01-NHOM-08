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
    fd.append('file', fileEl.files[0]);

    try {
      const res = await fetch('/api/analyze', { method: 'POST', body: fd });
      const data = await res.json();
      if (!res.ok || !data.ok) {
        statusEl.textContent = `Lỗi: ${data.message || 'Không thể phân tích mẫu âm thanh.'}`;
        return;
      }

      const analysis = data.analysis || {};
      const confPct = Math.round((analysis.confidence || 0) * 100);
      statusEl.textContent = `Kết quả: ${analysis.predicted_family} (${confPct}%) — Query #${data.query_id}`;

      (analysis.similar_samples || []).forEach((s) => {
        const title = s.sample_code || `Sample #${s.sample_id}`;
        const row = document.createElement('div');
        row.className = 'res-row';
        row.innerHTML = `<span>${title} (${s.instrument_family}, MIDI ${s.pitch ?? '-'})</span><button type="button">Phát mẫu</button>`;
        row.querySelector('button').addEventListener('click', () => {
          statusEl.textContent = `Đang phát: ${title}`;
          audio.src = s.public_url;
          audio.play().catch(() => { statusEl.textContent = `Lỗi phát: ${title}`; });
        });
        listEl.appendChild(row);
      });
    } catch (_) {
      statusEl.textContent = 'Lỗi: Không kết nối được máy chủ phân tích.';
    }
  });
});