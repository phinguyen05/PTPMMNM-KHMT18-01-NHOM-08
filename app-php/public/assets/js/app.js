document.addEventListener('DOMContentLoaded', () => {
  const player = document.getElementById('player');
  const statusEl = document.getElementById('audio-status');
  const errorEl = document.getElementById('audio-error');

  let activeName = '';
  let queue = [];
  let activeQueryId = 0;
  let activeQueryToken = '';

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
    player.pause();
    player.src = url;
    const playPromise = player.play();
    if (playPromise !== undefined) {
      playPromise.catch((err) => {
        if (err && err.name === 'AbortError') return;
        showError(`Không phát được tệp "${name}" (${url}).`);
      });
    }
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

  // --- Browse & Compare ---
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
  const compareDetail = document.getElementById('compare-detail');

  async function syncCompareState() {
    if (!slotA || !slotB) return;
    const hasA = Boolean(slotA.dataset.url);
    const hasB = Boolean(slotB.dataset.url);
    btnPlayA.disabled = !hasA;
    btnPlayB.disabled = !hasB;
    btnSeq.disabled = !(hasA && hasB);

    if (hasA && hasB && compareDetail && slotA.dataset.id && slotB.dataset.id) {
      try {
        const res = await fetch(`/api/samples/compare?ids=${encodeURIComponent(slotA.dataset.id)},${encodeURIComponent(slotB.dataset.id)}`);
        const data = await res.json();
        if (res.ok && Array.isArray(data.samples) && data.samples.length === 2) {
          const [s1, s2] = data.samples;
          compareDetail.innerHTML = `
            <strong>Đối chiếu thông số:</strong>
            Mẫu A (<code>${s1.sample_code}</code>: họ <b>${s1.instrument_family}</b>, MIDI ${s1.pitch})
            vs.
            Mẫu B (<code>${s2.sample_code}</code>: họ <b>${s2.instrument_family}</b>, MIDI ${s2.pitch}).
          `;
          compareDetail.classList.remove('hidden');
        }
      } catch (_) {}
    } else if (compareDetail) {
      compareDetail.classList.add('hidden');
      compareDetail.innerHTML = '';
    }
  }

  document.querySelectorAll('.btn-pick').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.dataset.slot === 'A' ? slotA : slotB;
      target.value = btn.dataset.name;
      target.dataset.url = btn.dataset.url;
      target.dataset.id = btn.dataset.id || '';
      syncCompareState();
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
      [slotA, slotB].forEach((el) => { el.value = ''; el.dataset.url = ''; el.dataset.id = ''; });
      syncCompareState();
    });
  }

  // --- Search & Recognition ---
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

  async function runRecognition(formData, retryToken = '') {
    setSearchState('loading');
    resultBox.classList.add('hidden');
    if (retryToken) {
      formData.set('query_token', retryToken);
    }

    try {
      const res = await fetch('/api/analyze', { method: 'POST', body: formData });
      const data = await res.json();
      if (data.query_id) activeQueryId = Number(data.query_id);
      if (data.query_token) {
        activeQueryToken = data.query_token;
        if (btnRetry) btnRetry.dataset.queryToken = activeQueryToken;
      }

      if (!res.ok || !data.ok) {
        setSearchState('error', data.message || 'Lỗi xử lý từ máy chủ phân tích.');
        return;
      }

      const analysis = data.analysis || {};
      setSearchState('none');
      document.getElementById('res-family').textContent = analysis.predicted_family || '-';
      document.getElementById('res-conf').textContent = `${Math.round((analysis.confidence || 0) * 100)}%`;
      document.getElementById('res-qid').textContent = `#${activeQueryId}`;

      const probsEl = document.getElementById('res-probs');
      if (probsEl && analysis.probabilities) {
        const parts = Object.entries(analysis.probabilities)
          .map(([fam, p]) => `${fam}: ${(Number(p) * 100).toFixed(1)}%`);
        probsEl.textContent = `Xác suất các họ: ${parts.join(' | ')}`;
      }

      const listEl = document.getElementById('nearest-list');
      const fbSel = document.getElementById('fb-sample');
      listEl.innerHTML = '';
      fbSel.innerHTML = '<option value="">-- Không chọn mẫu cụ thể --</option>';

      (analysis.similar_samples || []).forEach((s) => {
        const title = s.sample_code || `Sample #${s.sample_id}`;
        const simPct = `${(Number(s.similarity_score || 0) * 100).toFixed(1)}%`;
        const div = document.createElement('div');
        div.className = 'panel item-head';
        div.dataset.family = s.instrument_family;
        div.innerHTML = `
          <div>
            <strong>${title}</strong>
            <div class="muted">
              Họ: <b>${s.instrument_family}</b> | Cao độ MIDI: ${s.pitch ?? '-'}
              | Độ tương đồng âm sắc: <b>${simPct}</b>
              | Nguồn: ${s.source_name || 'NSynth'} (${s.usage_license || 'CC BY 4.0'})
            </div>
          </div>
          <button type="button" class="btn btn-pri btn-play" data-name="${title}" data-url="${s.public_url || ''}">
            Phát mẫu
          </button>
        `;
        listEl.appendChild(div);

        const opt = document.createElement('option');
        opt.value = s.sample_id;
        opt.textContent = `${title} (${s.instrument_family}, MIDI ${s.pitch ?? '-'})`;
        fbSel.appendChild(opt);
      });

      resultBox.classList.remove('hidden');
    } catch (_) {
      setSearchState('error', 'Không kết nối được dịch vụ phân tích.');
    }
  }

  if (searchForm) {
    searchForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const fileInput = document.getElementById('note-file');
      if (!fileInput.files.length) return;
      activeQueryToken = '';
      const file = fileInput.files[0];
      const probe = document.createElement('audio');
      probe.src = URL.createObjectURL(file);
      probe.onloadedmetadata = () => {
        if (probe.duration > 5.0) {
          setSearchState('error', `Tệp dài ${probe.duration.toFixed(1)}s, vượt quá giới hạn <= 5 giây.`);
          return;
        }
        runRecognition(new FormData(searchForm), '');
      };
      probe.onerror = () => {
        // Để backend kiểm tra định dạng/tệp hỏng
        runRecognition(new FormData(searchForm), '');
      };
    });
  }

  if (btnRetry) {
    btnRetry.addEventListener('click', () => {
      const token = btnRetry.dataset.queryToken || activeQueryToken;
      const fd = token ? new FormData() : new FormData(searchForm);
      runRecognition(fd, token);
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
      const expectedFamily = document.getElementById('fb-expected').value;
      const comment = document.getElementById('fb-note').value;
      const res = await fetch('/api/feedback', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          query_id: activeQueryId,
          selected_sample_id: sampleId || null,
          expected_family: expectedFamily || null,
          comment,
        }),
      });
      const data = await res.json();
      const done = document.getElementById('fb-done');
      done.textContent = res.ok
        ? `Đã ghi nhận phản hồi #${data.feedback_id} cho Query #${activeQueryId}.`
        : (data.message || 'Không gửi được phản hồi.');
      done.classList.remove('hidden');
      if (res.ok) fbForm.reset();
    });
  }

  // --- Admin ---
  const syncBox = document.getElementById('admin-sync-status');
  function showAdminNotice(msg, isErr = false) {
    if (!syncBox) return;
    syncBox.textContent = msg;
    syncBox.className = `banner ${isErr ? 'banner-error' : 'banner-info'}`;
    syncBox.classList.remove('hidden');
  }

  const syncBtn = document.getElementById('btn-sync-index');
  if (syncBtn) {
    syncBtn.addEventListener('click', async () => {
      const res = await fetch('/api/index/rebuild', { method: 'POST' });
      const data = await res.json();
      if (res.ok) {
        showAdminNotice(`Đã đồng bộ chỉ mục Python: ${data.indexed_count} mẫu hoạt động (bỏ qua ${data.skipped_count}).`);
      } else {
        showAdminNotice(data.message || 'Đồng bộ chỉ mục thất bại.', true);
      }
    });
  }

  const addSampleForm = document.getElementById('add-sample-form');
  if (addSampleForm) {
    addSampleForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const res = await fetch('/api/samples', {
        method: 'POST',
        body: new FormData(addSampleForm),
      });
      const data = await res.json();
      if (res.ok) {
        showAdminNotice(`${data.message} (ID #${data.id}). Đang tải lại danh sách...`);
        setTimeout(() => window.location.reload(), 700);
      } else {
        showAdminNotice(data.message || 'Không thêm được mẫu mới.', true);
      }
    });
  }

  async function persistRowUpdate(row, newStatus) {
    const id = row.dataset.id;
    const pitch = row.dataset.pitch || 60;
    const family = row.querySelector('.adm-family-select').value;
    const res = await fetch(`/api/samples/${id}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ instrument_family: family, pitch: Number(pitch), status: newStatus }),
    });
    const data = await res.json();
    if (res.ok) {
      showAdminNotice(`Đã cập nhật mẫu #${id} (${family}, ${newStatus === 'published' ? 'Công bố' : 'Đã gỡ'}) và đồng bộ chỉ mục.`);
    } else {
      showAdminNotice(data.message || `Lỗi cập nhật mẫu #${id}.`, true);
    }
  }

  document.querySelectorAll('.adm-family-select').forEach((sel) => {
    sel.addEventListener('change', () => {
      const row = sel.closest('tr');
      const currentStatus = row.querySelector('.status-pill').dataset.status || 'published';
      persistRowUpdate(row, currentStatus);
    });
  });

document.querySelectorAll('.btn-toggle-pub').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (btn.disabled) return;
      const row = btn.closest('tr');
      const pill = row.querySelector('.status-pill');
      const nextStatus = pill.dataset.status === 'published' ? 'unpublished' : 'published';
      const prevText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Đang lưu...';
      try {
        await persistRowUpdate(row, nextStatus);
        pill.dataset.status = nextStatus;
        pill.textContent = nextStatus === 'published' ? 'Đã công bố' : 'Đã gỡ';
        pill.className = `${nextStatus === 'published' ? 'pill' : 'pill-off'} status-pill`;
        btn.textContent = nextStatus === 'published' ? 'Gỡ mẫu' : 'Công bố';
      } catch (_) {
        btn.textContent = prevText;
      } finally {
        btn.disabled = false;
      }
    });
  });
  });