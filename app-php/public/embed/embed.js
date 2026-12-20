(function () {
  const listEl = document.getElementById('embed-list');
  const statusEl = document.getElementById('embed-status');
  const audioEl = document.getElementById('embed-audio');
  const stopBtn = document.getElementById('embed-stop');

  const escapeHtml = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[c]));

  const setStatus = (msg, isErr) => {
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.className = isErr ? 'alert err' : 'alert';
  };

  if (audioEl) {
    audioEl.addEventListener('error', () => {
      setStatus('Lỗi phát tệp âm thanh (audio.onerror).', true);
    });
    audioEl.addEventListener('ended', () => {
      setStatus('Đã phát xong âm mẫu.');
    });
  }

  if (stopBtn && audioEl) {
    stopBtn.addEventListener('click', () => {
      audioEl.pause();
      audioEl.currentTime = 0;
      setStatus('Đã dừng phát âm thanh.');
    });
  }

  if (listEl) {
    fetch('../index.php?route=api_samples')
      .then((r) => {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then((data) => {
        const groups = Array.isArray(data.groups) ? data.groups : [];
        if (!groups.length) {
          setStatus('Chưa có mẫu nào được công bố.');
          return;
        }
        setStatus('Chọn một nốt nhạc để nghe trực tiếp.');
        listEl.innerHTML = groups.map((g) => (
          '<article class="inst">' +
            '<div class="inst-media">' +
              '<img src="' + escapeHtml(g.imageUrl) + '" alt="' + escapeHtml(g.instrumentName) + '" loading="lazy">' +
              '<span class="inst-badge">Họ ' + escapeHtml(g.family) + '</span>' +
            '</div>' +
            '<strong>' + escapeHtml(g.instrumentName) + '</strong>' +
            '<div class="notes">' +
              (g.notes || []).map((n) => (
                '<button type="button" class="nbtn" data-url="' + escapeHtml(n.audioUrl) + '" data-title="' + escapeHtml(n.title) + '">' +
                  '<strong>' + escapeHtml(n.pitch) + '</strong>' +
                  '<span class="mono tiny">' + escapeHtml(n.frequencyHz) + 'Hz</span>' +
                '</button>'
              )).join('') +
            '</div>' +
          '</article>'
        )).join('');

        listEl.querySelectorAll('.nbtn').forEach((btn) => {
          btn.addEventListener('click', () => {
            if (!audioEl) return;
            const title = btn.dataset.title || 'âm mẫu';
            setStatus('Đang phát: ' + title);
            audioEl.src = btn.dataset.url || '';
            audioEl.play().catch(() => {});
          });
        });
      })
      .catch((err) => {
        setStatus('Không thể tải kho âm mẫu: ' + err.message, true);
      });
  } else {
    // Cho phép nhúng vào website ngoài qua <div id="amsac-embed"></div><script src=".../embed/embed.js"></script>
    const scriptSrc = (document.currentScript && document.currentScript.src) || '';
    const embedSrc = scriptSrc ? scriptSrc.replace(/embed\.js.*$/, 'index.html') : './index.html';
    const target = document.getElementById('amsac-embed') || document.body;
    const iframe = document.createElement('iframe');
    iframe.src = embedSrc;
    iframe.title = 'Trình nhúng Âm Sắc Studio';
    iframe.style.width = '100%';
    iframe.style.minHeight = '480px';
    iframe.style.border = '1px solid #e2e8f0';
    iframe.style.borderRadius = '12px';
    iframe.setAttribute('allow', 'autoplay');
    target.appendChild(iframe);
  }
})();

(function () {
  const audioEl = document.getElementById('embed-audio');
  const statusBox = document.getElementById('status-box');
  const stopBtn = document.getElementById('stop-btn');
  const fileInput = document.getElementById('embed-file');
  const analyzeBtn = document.getElementById('analyze-btn');
  const aiResultEl = document.getElementById('ai-result');
  const gridEl = document.getElementById('instrument-grid');

  let catalog = [];
  let activeSampleTitle = '';

  function setStatus(message, isError) {
    if (window.AmSacApp && typeof window.AmSacApp.setStatus === 'function') {
      window.AmSacApp.setStatus(statusBox, message, isError);
      return;
    }
    statusBox.textContent = message;
    statusBox.className = isError ? 'status error' : 'status';
  }

  function playSample(sample) {
    activeSampleTitle = sample.title;
    var summary = window.AmSacApp
      ? window.AmSacApp.formatSampleSummary(sample)
      : sample.title + ' (' + sample.instrumentName + ' · ' + sample.pitch + ')';
    setStatus('Đang phát: ' + summary, false);
    audioEl.src = sample.audioUrl;
    audioEl.play().catch(function () {
      // onerror handler reports actual load/decode errors
    });
  }

  audioEl.addEventListener('ended', function () {
    setStatus('Đã phát xong: ' + activeSampleTitle, false);
  });

  audioEl.addEventListener('error', function () {
    setStatus('Lỗi phát tệp âm thanh (audio.onerror) cho "' + (activeSampleTitle || 'mẫu') + '".', true);
  });

  stopBtn.addEventListener('click', function () {
    audioEl.pause();
    audioEl.currentTime = 0;
    setStatus('Đã dừng phát âm thanh.', false);
  });

  function renderGroups(groups) {
    gridEl.innerHTML = '';
    groups.forEach(function (group) {
      const card = document.createElement('div');
      card.className = 'inst-card';

      const name = document.createElement('p');
      name.className = 'inst-name';
      name.textContent = group.instrumentName;

      const fam = document.createElement('p');
      fam.className = 'inst-fam';
      fam.textContent = 'Họ ' + group.family + ' · ' + group.notes.length + ' nốt';

      const notesWrap = document.createElement('div');
      notesWrap.className = 'notes';

      group.notes.forEach(function (note) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'note-btn';
        btn.textContent = note.pitch;
        btn.title = 'Phát: ' + note.title;
        btn.addEventListener('click', function () {
          document.querySelectorAll('.note-btn.active').forEach(function (el) {
            el.classList.remove('active');
          });
          btn.classList.add('active');
          playSample(note);
        });
        notesWrap.appendChild(btn);
      });

      card.appendChild(name);
      card.appendChild(fam);
      card.appendChild(notesWrap);
      gridEl.appendChild(card);
    });
  }

  fetch('/api/samples')
    .then(function (r) { return r.json(); })
    .then(function (data) {
      catalog = data.samples || [];
      renderGroups(data.groups || []);
    })
    .catch(function () {
      setStatus('Không thể tải danh sách nhạc cụ từ máy chủ.', true);
    });

  analyzeBtn.addEventListener('click', function () {
    const file = fileInput.files && fileInput.files[0];
    if (!file) {
      setStatus('Vui lòng chọn một tệp âm thanh trước khi nhấn Phân tích AI.', true);
      return;
    }
    setStatus('Đang xử lý nhận diện AI cho ' + file.name + '...', false);
    aiResultEl.style.display = 'none';

    const reader = new FileReader();
    reader.onload = function () {
      fetch('/api/ai/recognize', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          audioBase64: reader.result,
          mimeType: file.type || 'audio/wav',
          fileName: file.name,
          durationSec: 4,
          catalog: catalog.map(function (s) {
            return {
              id: s.id,
              title: s.title,
              instrumentName: s.instrumentName,
              family: s.family,
              pitch: s.pitch,
              frequencyHz: s.frequencyHz,
            };
          }),
        }),
      })
        .then(function (r) { return r.json().then(function (body) { return { ok: r.ok, body: body }; }); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.body.error || 'Lỗi nhận diện AI.');
          const d = res.body;
          aiResultEl.style.display = 'block';
          aiResultEl.textContent =
            'Dự đoán: ' + d.predictedInstrument + ' (Họ ' + d.predictedFamily + ') · Cao độ: ' + d.detectedPitch + ' · Độ tin cậy: ' + d.confidence + '%';
          setStatus('Hoàn tất nhận diện AI.', false);
        })
        .catch(function (err) {
          setStatus('Có lỗi: ' + err.message, true);
        });
    };
    reader.readAsDataURL(file);
  });
})();
