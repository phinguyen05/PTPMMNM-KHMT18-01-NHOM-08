document.addEventListener('DOMContentLoaded', () => {
  const player = document.getElementById('player');
  const statusEl = document.getElementById('audio-status');
  const errorEl = document.getElementById('audio-error');

  let activeName = '';
  let queue = [];
  let activeQueryId = '';

  function setStatus(msg) {
    if (statusEl) statusEl.textContent = `Trạng thái: ${msg}`;
  }

  function showError(msg) {
    if (!errorEl) return;
    errorEl.textContent = `Lỗi âm thanh: ${msg}`;
    errorEl.classList.remove('hidden');
    setStatus(`Gặp lỗi khi phát "${activeName || 'mẫu âm thanh'}".`);
  }

  function clearError() {
    if (!errorEl) return;
    errorEl.textContent = '';
    errorEl.classList.add('hidden');
  }

  function playAudio(name, url, keepQueue = false) {
    if (!keepQueue) queue = [];
    clearError();
    activeName = name;
    setStatus(`Đang phát "${name}"...`);
    player.src = url;
    player.play().catch(() => {
      showError(`Không phát được tệp "${name}" (${url}).`);
    });
  }

  if (player) {
    player.addEventListener('error', () => {
      queue = [];
      showError(`Tệp "${activeName}" bị lỗi hoặc không tồn tại.`);
    });

    player.addEventListener('ended', () => {
      if (queue.length > 0) {
        const next = queue.shift();
        playAudio(next.name, next.url, true);
      } else {
        setStatus(`Đã phát xong "${activeName}".`);
      }
    });
  }

  document.body.addEventListener('click', (e) => {
    const btn = e.target.closest('.btn-play');
    if (btn) playAudio(btn.dataset.name, btn.dataset.url);
  });

  // --- Browse & Compare (#12) ---
  const famSel = document.getElementById('browse-family');
  const pitchSel = document.getElementById('browse-pitch');
  function applyBrowseFilter() {
    const f = famSel ? famSel.value : '';
    const p = pitchSel ? pitchSel.value : '';
    document.querySelectorAll('#browse-list .item-card').forEach((card) => {
      const okF = !f || card.dataset.family === f;
      const okP = !p || card.dataset.pitch === p;
      card.classList.toggle('hidden', !(okF && okP));
    });
  }
  if (famSel) famSel.addEventListener('change', applyBrowseFilter);
  if (pitchSel) pitchSel.addEventListener('change', applyBrowseFilter);

  const slotA = document.getElementById('sample-a-label');
  const slotB = document.getElementById('sample-b-label');
  const btnPlayA = document.getElementById('play-sample-a');
  const btnPlayB = document.getElementById('play-sample-b');
  const btnSeq = document.getElementById('play-ab-seq');
  const btnClear = document.getElementById('clear-ab');

  function syncCompareButtons() {
    if (!slotA || !slotB) return;
    const hasA = Boolean(slotA.dataset.url);
    const hasB = Boolean(slotB.dataset.url);
    btnPlayA.disabled = !hasA;
    btnPlayB.disabled = !hasB;
    btnSeq.disabled = !(hasA && hasB);
  }

  document.querySelectorAll('.btn-pick').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.slot === 'A' ? slotA : slotB;
      target.value = btn.dataset.name;
      target.dataset.url = btn.dataset.url;
      syncCompareButtons();
    });
  });

  if (btnPlayA) btnPlayA.addEventListener('click', () => playAudio(slotA.value, slotA.dataset.url));
  if (btnPlayB) btnPlayB.addEventListener('click', () => playAudio(slotB.value, slotB.dataset.url));
  if (btnSeq) {
    btnSeq.addEventListener('click', () => {
      queue = [{ name: slotB.value, url: slotB.dataset.url }];
      playAudio(slotA.value, slotA.dataset.url, true);
    });
  }
  if (btnClear) {
    btnClear.addEventListener('click', () => {
      [slotA, slotB].forEach((el) => { el.value = ''; el.dataset.url = ''; });
      syncCompareButtons();
    });
  }

  // --- Search & Recognition (#13) ---
  const searchForm = document.getElementById('search-form');
  const stEmpty = document.getElementById('st-empty');
  const stLoading = document.getElementById('st-loading');
  const stError = document.getElementById('st-error');
  const stErrorText = document.getElementById('st-error-text');
  const btnRetry = document.getElementById('btn-retry');
  const resultBox = document.getElementById('result-box');

  function setSearchState(mode, errText = '') {
    [stEmpty, stLoading, stError].forEach((el) => el && el.classList.add('hidden'));
    if (mode === 'empty') stEmpty.classList.remove('hidden');
    if (mode === 'loading') stLoading.classList.remove('hidden');
    if (mode === 'error') {
      stErrorText.textContent = errText;
      stError.classList.remove('hidden');
    }
  }

  async function runRecognition(formData, retryQueryId = '') {
    setSearchState('loading');
    resultBox.classList.add('hidden');
    const url = retryQueryId
      ? `/?page=api-recognize&retry_query_id=${encodeURIComponent(retryQueryId)}`
      : '/?page=api-recognize';

    try {
      const res = await fetch(url, { method: 'POST', body: formData });
      const data = await res.json();
      activeQueryId = data.query_id || activeQueryId || ('qry_' + Date.now());
      btnRetry.dataset.queryId = activeQueryId;

      if (!res.ok || data.status === 'error') {
        setSearchState('error', data.message || 'Lỗi xử lý từ máy chủ Python.');
        return;
      }

      setSearchState('none');
      document.getElementById('res-family').textContent = data.predicted_family;
      document.getElementById('res-conf').textContent = `${Math.round((data.confidence || 0) * 100)}%`;
      document.getElementById('res-qid').textContent = activeQueryId;

      const listEl = document.getElementById('nearest-list');
      const fbSel = document.getElementById('fb-sample');
      listEl.innerHTML = '';
      fbSel.innerHTML = '<option value="">-- Chọn mẫu --</option>';

      (data.nearest_samples || []).forEach((s) => {
        const div = document.createElement('div');
        div.className = 'panel item-head';
        div.dataset.family = s.family;
        div.innerHTML = `
          <div>
            <strong>${s.name}</strong>
            <div class="muted">Họ: ${s.family} | Cao độ: ${s.pitch} | Nguồn: ${s.source}</div>
          </div>
          <button type="button" class="btn btn-pri btn-play" data-name="${s.name}" data-url="${s.url}">Phát: ${s.name}</button>
        `;
        listEl.appendChild(div);

        const opt = document.createElement('option');
        opt.value = s.id;
        opt.textContent = `${s.name} (${s.pitch})`;
        fbSel.appendChild(opt);
      });

      resultBox.classList.remove('hidden');
    } catch (_) {
      activeQueryId = activeQueryId || ('qry_' + Date.now());
      btnRetry.dataset.queryId = activeQueryId;
      setSearchState('error', 'Không kết nối được dịch vụ phân tích.');
    }
  }

  if (searchForm) {
    searchForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const fileInput = document.getElementById('note-file');
      if (!fileInput.files.length) return;
      const file = fileInput.files[0];
      const probe = document.createElement('audio');
      probe.src = URL.createObjectURL(file);
      probe.onloadedmetadata = () => {
        if (probe.duration > 5.0) {
          activeQueryId = activeQueryId || ('qry_' + Date.now());
          btnRetry.dataset.queryId = activeQueryId;
          setSearchState('error', `Tệp dài ${probe.duration.toFixed(1)}s, vượt quá giới hạn <= 5 giây.`);
          return;
        }
        runRecognition(new FormData(searchForm), '');
      };
    });
  }

  if (btnRetry) {
    btnRetry.addEventListener('click', () => {
      runRecognition(new FormData(searchForm), btnRetry.dataset.queryId || activeQueryId);
    });
  }

  const resFilter = document.getElementById('res-filter-family');
  if (resFilter) {
    resFilter.addEventListener('change', () => {
      const f = resFilter.value;
      document.querySelectorAll('#nearest-list > div').forEach((row) => {
        row.classList.toggle('hidden', Boolean(f) && row.dataset.family !== f);
      });
    });
  }

  const fbForm = document.getElementById('feedback-form');
  if (fbForm) {
    fbForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const sampleId = document.getElementById('fb-sample').value;
      const note = document.getElementById('fb-note').value;
      await fetch('/?page=api-feedback', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ query_id: activeQueryId, sample_id: sampleId, note }),
      });
      const done = document.getElementById('fb-done');
      done.textContent = `Đã ghi nhận phản hồi cho query_id=${activeQueryId}, sample_id=${sampleId}.`;
      done.classList.remove('hidden');
      fbForm.reset();
    });
  }

  // --- Admin (#14) ---
  const syncBtn = document.getElementById('btn-sync-index');
  if (syncBtn) {
    syncBtn.addEventListener('click', async () => {
      const box = document.getElementById('admin-sync-status');
      const res = await fetch('/?page=api-sync', { method: 'POST' });
      const data = await res.json();
      box.textContent = data.message;
      box.classList.remove('hidden');
    });
  }

  document.querySelectorAll('.btn-toggle-pub').forEach((btn) => {
    btn.addEventListener('click', () => {
      const pill = btn.closest('tr').querySelector('.pill, .pill-off');
      const isPub = btn.textContent.trim() === 'Gỡ mẫu';
      btn.textContent = isPub ? 'Công bố' : 'Gỡ mẫu';
      pill.textContent = isPub ? 'Đã gỡ' : 'Đã công bố';
      pill.className = isPub ? 'pill-off' : 'pill';
    });
  });
});