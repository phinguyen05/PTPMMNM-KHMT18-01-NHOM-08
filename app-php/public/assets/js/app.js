(function () {
  const audio = document.getElementById('ga');
  const statusEl = document.getElementById('ps');
  const stopBtn = document.getElementById('pstop');
  const brokenBtn = document.getElementById('pbrk');
  const csrf = document.body ? (document.body.dataset.csrf || '') : '';
  let currentTitle = '';
  let queue = [];

  const setStatus = (msg, kind) => {
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.className = kind === 'err' ? 'pstatus err' : (kind === 'ok' ? 'pstatus ok' : 'pstatus');
  };

  const playAudio = (url, title) => {
    if (!audio || !url) return;
    currentTitle = title || 'mẫu âm thanh';
    setStatus('Đang phát: ' + currentTitle, 'ok');
    audio.src = url;
    audio.play().catch(() => {});
  };

  if (audio) {
    audio.addEventListener('ended', () => {
      if (queue.length > 0) {
        const next = queue.shift();
        setTimeout(() => playAudio(next.url, next.title), 320);
        return;
      }
      setStatus('Đã phát xong: ' + currentTitle, '');
    });
    audio.addEventListener('error', () => {
      queue = [];
      setStatus('Lỗi phát tệp âm thanh (audio.onerror): không thể tải hoặc giải mã "' + currentTitle + '".', 'err');
    });
  }

  if (stopBtn && audio) {
    stopBtn.addEventListener('click', () => {
      queue = [];
      audio.pause();
      audio.currentTime = 0;
      setStatus('Đã dừng phát âm thanh.', '');
    });
  }

  if (brokenBtn) {
    brokenBtn.addEventListener('click', () => {
      playAudio(brokenBtn.dataset.url || '', 'Mẫu kiểm tra lỗi #00');
    });
  }

  document.querySelectorAll('.play-note').forEach((btn) => {
    btn.addEventListener('click', () => {
      const card = btn.closest('.inst');
      const url = btn.dataset.url || '';
      const title = btn.dataset.title || '';
      const sampleId = btn.dataset.id || '';
      if (card) {
        card.querySelectorAll('.nbtn.on').forEach((x) => x.classList.remove('on'));
        btn.classList.add('on');
        const mainPlay = card.querySelector('.main-play-btn');
        if (mainPlay) {
          mainPlay.dataset.url = url;
          mainPlay.dataset.title = title;
          mainPlay.textContent = '▶ Phát: ' + title;
        }
        const dl = card.querySelector('.sample-dl-btn');
        if (dl && url) {
          dl.setAttribute('href', url + (url.includes('?') ? '&' : '?') + 'download=1');
        }
        const cmtSampleInput = card.querySelector('.cmt-sample-id');
        if (cmtSampleInput && sampleId) {
          cmtSampleInput.value = sampleId;
        }
      }
      playAudio(url, title);
    });
  });

  document.addEventListener('click', (ev) => {
    const target = ev.target && ev.target.closest ? ev.target.closest('.js-play') : null;
    if (!target) return;
    playAudio(target.dataset.url || '', target.dataset.title || 'âm mẫu');
  });

  document.querySelectorAll('.pw-tgl').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = btn.parentElement ? btn.parentElement.querySelector('input') : null;
      if (!input) return;
      const hidden = input.type === 'password';
      input.type = hidden ? 'text' : 'password';
      btn.textContent = hidden ? 'Ẩn' : 'Hiện';
    });
  });

  const pwReg = document.getElementById('pw-reg');
  const pwBar = document.getElementById('pw-bar');
  const pwTxt = document.getElementById('pw-txt');
  if (pwReg && pwBar && pwTxt) {
    pwReg.addEventListener('input', () => {
      const v = pwReg.value || '';
      let score = 0;
      if (v.length >= 6) score += 25;
      if (v.length >= 10) score += 25;
      if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score += 25;
      if (/\d|[^A-Za-z0-9]/.test(v)) score += 25;
      pwBar.style.width = score + '%';
      if (score <= 25) {
        pwBar.style.background = '#b91c1c';
        pwTxt.textContent = 'Độ mạnh: Yếu (cần tối thiểu 6 ký tự)';
      } else if (score <= 50) {
        pwBar.style.background = '#d97706';
        pwTxt.textContent = 'Độ mạnh: Trung bình';
      } else if (score <= 75) {
        pwBar.style.background = '#0284c7';
        pwTxt.textContent = 'Độ mạnh: Khá tốt';
      } else {
        pwBar.style.background = '#047857';
        pwTxt.textContent = 'Độ mạnh: Rất mạnh';
      }
    });
  }

  // So sánh A/B: hỗ trợ lấy tệp ngoài hoặc từ kho cho cả A và B
  const extUrl = { A: null, B: null };
  const extName = { A: '', B: '' };
  const modes = { A: 'upload', B: 'library' };

  document.querySelectorAll('[data-ab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const parts = (btn.dataset.ab || '').split(':');
      const slot = parts[0];
      const mode = parts[1];
      modes[slot] = mode;
      btn.parentElement.querySelectorAll('.sb').forEach((x) => x.classList.remove('on'));
      btn.classList.add('on');
      const up = document.getElementById('ab-up-' + slot);
      const lb = document.getElementById('ab-lb-' + slot);
      if (up) up.style.display = mode === 'upload' ? 'flex' : 'none';
      if (lb) lb.style.display = mode === 'library' ? 'flex' : 'none';
    });
  });

  const resolveSlot = (slot) => {
    if (modes[slot] === 'upload') {
      return extUrl[slot] ? { url: extUrl[slot], title: 'Tệp ngoài ' + slot + ': ' + extName[slot] } : null;
    }
    const sel = document.getElementById('ab-sel-' + slot);
    if (!sel || !sel.value) return null;
    const label = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : ('Mẫu ' + slot);
    return { url: sel.value, title: label };
  };

  ['A', 'B'].forEach((slot) => {
    const inp = document.getElementById('ab-f-' + slot);
    if (inp) {
      inp.addEventListener('change', () => {
        const f = inp.files && inp.files[0];
        if (!f) return;
        if (extUrl[slot]) URL.revokeObjectURL(extUrl[slot]);
        extUrl[slot] = URL.createObjectURL(f);
        extName[slot] = f.name;
      });
    }
    const sel = document.getElementById('ab-sel-' + slot);
    const prevImg = document.getElementById('ab-img-' + slot);
    if (sel && prevImg) {
      const syncImg = () => {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.dataset.img) prevImg.src = opt.dataset.img;
      };
      sel.addEventListener('change', syncImg);
      syncImg();
    }
    const playBtn = document.getElementById('ab-p-' + slot);
    if (playBtn) {
      playBtn.addEventListener('click', () => {
        const r = resolveSlot(slot);
        if (!r) {
          setStatus('Vui lòng chọn tệp ngoài hoặc mẫu trong kho cho Mẫu ' + slot + '.', 'err');
          return;
        }
        playAudio(r.url, r.title);
      });
    }
  });

  const seqBtn = document.getElementById('ab-seq');
  if (seqBtn) {
    seqBtn.addEventListener('click', () => {
      const a = resolveSlot('A');
      const b = resolveSlot('B');
      if (!a || !b) {
        setStatus('Cần chọn đủ cả Mẫu A và Mẫu B trước khi phát nối tiếp.', 'err');
        return;
      }
      queue = [b];
      playAudio(a.url, a.title);
    });
  }

  // Nhận diện AI: 3 trạng thái + Retry giữ query_id + Feedback
  const aiGo = document.getElementById('ai-go');
  const aiFile = document.getElementById('ai-f');
  const aiSt = document.getElementById('ai-st');
  const aiErrActions = document.getElementById('ai-err-actions');
  const aiRetry = document.getElementById('ai-retry');
  const aiResult = document.getElementById('ai-result');
  const aiMatches = document.getElementById('ai-matches');
  const aiFamFilter = document.getElementById('ai-fam-filter');
  const fbQuery = document.getElementById('fb-query');
  const fbSample = document.getElementById('fb-sample');
  const fbForm = document.getElementById('fb-form');
  const fbMsg = document.getElementById('fb-msg');
  let lastQueryId = '';
  let lastMatches = [];

  const escapeHtml = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[c]));

  const renderMatches = () => {
    if (!aiMatches) return;
    const fam = aiFamFilter ? aiFamFilter.value : 'Tất cả';
    const list = fam === 'Tất cả' ? lastMatches : lastMatches.filter((m) => m.family === fam);
    if (!list.length) {
      aiMatches.innerHTML = '<div class="alert">Chưa có kết quả phù hợp với bộ lọc hiện tại.</div>';
      return;
    }
    aiMatches.innerHTML = list.map((m) => (
      '<article class="cmt meta">' +
        '<div class="thumb-row">' +
          (m.imageUrl ? '<img src="' + escapeHtml(m.imageUrl) + '" alt="' + escapeHtml(m.instrumentName || m.title) + '" class="thumb-sm" loading="lazy">' : '') +
          '<div>' +
            '<strong>' + escapeHtml(m.title) + '</strong>' +
            '<div class="tiny">Họ ' + escapeHtml(m.family) + ' · Cao độ ' + escapeHtml(m.pitch) + ' (' + escapeHtml(m.frequencyHz) + ' Hz) · Nguồn: ' + escapeHtml(m.source) + '</div>' +
          '</div>' +
        '</div>' +
        '<div class="row">' +
          '<button type="button" class="btn btn-dark btn-sm js-play" data-url="' + escapeHtml(m.audioUrl) + '" data-title="' + escapeHtml(m.title) + '">▶ Phát: ' + escapeHtml(m.pitch) + '</button>' +
        '</div>' +
      '</article>'
    )).join('');
  };

  if (aiFamFilter) aiFamFilter.addEventListener('change', renderMatches);

  const handleAiResponse = (ok, body) => {
    if (body && body.queryId) {
      lastQueryId = body.queryId;
      if (fbQuery) fbQuery.value = lastQueryId;
    }
    if (!ok) {
      if (aiSt) {
        aiSt.className = 'alert err';
        aiSt.textContent = 'Có lỗi: ' + ((body && body.error) || 'Không thể xử lý tệp âm thanh.');
      }
      if (aiErrActions) aiErrActions.style.display = lastQueryId ? 'flex' : 'none';
      if (aiResult) aiResult.style.display = 'none';
      return;
    }
    if (aiErrActions) aiErrActions.style.display = 'none';
    if (aiSt) {
      aiSt.className = 'alert ok';
      aiSt.textContent = 'Hoàn tất phân tích (query_id: ' + lastQueryId + ').';
    }
    const summary = document.getElementById('ai-summary');
    if (summary) {
      summary.innerHTML =
        '<strong>Nhạc cụ dự đoán: ' + escapeHtml(body.predictedInstrument) + '</strong>' +
        ' · <span class="badge pub">Họ ' + escapeHtml(body.predictedFamily) + '</span>' +
        ' · Cao độ: <strong>' + escapeHtml(body.detectedPitch) + '</strong>' +
        ' · Độ tin cậy: <strong>' + escapeHtml(body.confidence) + '%</strong>' +
        (body.timbreSummary ? '<p class="small muted" style="margin:6px 0 0">' + escapeHtml(body.timbreSummary) + '</p>' : '');
    }
    lastMatches = Array.isArray(body.matches) ? body.matches : [];
    renderMatches();
    if (fbSample) {
      fbSample.innerHTML = lastMatches.map((m) => (
        '<option value="' + escapeHtml(m.id) + '">' + escapeHtml(m.title) + ' (' + escapeHtml(m.family) + ')</option>'
      )).join('');
    }
    if (aiResult) aiResult.style.display = 'flex';
  };

  if (aiGo && aiFile) {
    aiGo.addEventListener('click', () => {
      const f = aiFile.files && aiFile.files[0];
      if (!f) {
        if (aiSt) {
          aiSt.style.display = 'block';
          aiSt.className = 'alert err';
          aiSt.textContent = 'Chưa có kết quả: Vui lòng chọn tệp âm thanh trước khi phân tích.';
        }
        return;
      }
      if (aiSt) {
        aiSt.style.display = 'block';
        aiSt.className = 'alert';
        aiSt.textContent = 'Đang xử lý tệp "' + f.name + '"...';
      }
      if (aiErrActions) aiErrActions.style.display = 'none';
      if (aiResult) aiResult.style.display = 'none';

      const readAndSend = (durationSec) => {
        const rd = new FileReader();
        rd.onload = () => {
          fetch(aiGo.dataset.api || '', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({
              audioBase64: rd.result,
              mimeType: f.type || 'audio/wav',
              fileName: f.name,
              durationSec: durationSec || 0,
              csrf_token: csrf
            })
          })
            .then((r) => r.json().then((body) => ({ ok: r.ok, body })))
            .then((res) => handleAiResponse(res.ok, res.body))
            .catch((err) => handleAiResponse(false, { error: err.message || 'Lỗi mạng', queryId: lastQueryId }));
        };
        rd.readAsDataURL(f);
      };

      const tmpAudio = document.createElement('audio');
      const objUrl = URL.createObjectURL(f);
      tmpAudio.preload = 'metadata';
      tmpAudio.onloadedmetadata = () => {
        const d = Number.isFinite(tmpAudio.duration) ? tmpAudio.duration : 0;
        URL.revokeObjectURL(objUrl);
        readAndSend(d);
      };
      tmpAudio.onerror = () => {
        URL.revokeObjectURL(objUrl);
        readAndSend(0);
      };
      tmpAudio.src = objUrl;
    });
  }

  if (aiRetry) {
    aiRetry.addEventListener('click', () => {
      if (!lastQueryId) return;
      if (aiSt) {
        aiSt.style.display = 'block';
        aiSt.className = 'alert';
        aiSt.textContent = 'Đang thử lại truy vấn đã lưu (' + lastQueryId + ')...';
      }
      fetch(aiRetry.dataset.api || '', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ query_id: lastQueryId, csrf_token: csrf })
      })
        .then((r) => r.json().then((body) => ({ ok: r.ok, body })))
        .then((res) => handleAiResponse(res.ok, res.body))
        .catch((err) => handleAiResponse(false, { error: err.message || 'Lỗi kết nối', queryId: lastQueryId }));
    });
  }

  if (fbForm) {
    fbForm.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const qid = fbQuery ? fbQuery.value : lastQueryId;
      const sid = fbSample ? fbSample.value : '';
      const reasonEl = document.getElementById('fb-reason');
      const noteEl = document.getElementById('fb-note');
      if (!qid || !sid) {
        if (fbMsg) {
          fbMsg.style.display = 'block';
          fbMsg.className = 'alert err';
          fbMsg.textContent = 'Thiếu query_id hoặc mẫu để gửi phản hồi.';
        }
        return;
      }
      fetch(fbForm.dataset.api || '', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({
          query_id: qid,
          sample_id: sid,
          reason: reasonEl ? reasonEl.value : '',
          note: noteEl ? noteEl.value : '',
          csrf_token: csrf
        })
      })
        .then((r) => r.json().then((body) => ({ ok: r.ok, body })))
        .then((res) => {
          if (!fbMsg) return;
          fbMsg.style.display = 'block';
          if (res.ok) {
            fbMsg.className = 'alert ok';
            fbMsg.textContent = 'Đã ghi nhận phản hồi cho truy vấn ' + qid + ' (mẫu ' + sid + ').';
            if (noteEl) noteEl.value = '';
          } else {
            fbMsg.className = 'alert err';
            fbMsg.textContent = (res.body && res.body.error) || 'Không thể gửi phản hồi.';
          }
        })
        .catch((err) => {
          if (!fbMsg) return;
          fbMsg.style.display = 'block';
          fbMsg.className = 'alert err';
          fbMsg.textContent = 'Lỗi gửi phản hồi: ' + err.message;
        });
    });
  }

  // --- Thu âm trực tiếp từ Micro (Web Audio API -> PCM 16kHz WAV -> POST api_ai_recognize) ---
  const micBtn = document.getElementById('ai-mic-btn');
  const micTimer = document.getElementById('ai-mic-timer');
  const encodePcmWavBase64 = (chunks, inputSr, targetSr) => {
    let totalLen = 0;
    for (let i = 0; i < chunks.length; i++) totalLen += chunks[i].length;
    const merged = new Float32Array(totalLen);
    let offset = 0;
    for (let i = 0; i < chunks.length; i++) {
      merged.set(chunks[i], offset);
      offset += chunks[i].length;
    }
    const ratio = inputSr / targetSr;
    const outLen = Math.max(1, Math.floor(merged.length / ratio));
    const resampled = new Float32Array(outLen);
    for (let i = 0; i < outLen; i++) {
      const idx = Math.min(merged.length - 1, Math.floor(i * ratio));
      resampled[i] = merged[idx];
    }
    const buf = new ArrayBuffer(44 + outLen * 2);
    const view = new DataView(buf);
    const writeStr = (pos, str) => { for (let i = 0; i < str.length; i++) view.setUint8(pos + i, str.charCodeAt(i)); };
    writeStr(0, 'RIFF');
    view.setUint32(4, 36 + outLen * 2, true);
    writeStr(8, 'WAVE');
    writeStr(12, 'fmt ');
    view.setUint32(16, 16, true);
    view.setUint16(20, 1, true);
    view.setUint16(22, 1, true);
    view.setUint32(24, targetSr, true);
    view.setUint32(28, targetSr * 2, true);
    view.setUint16(32, 2, true);
    view.setUint16(34, 16, true);
    writeStr(36, 'data');
    view.setUint32(40, outLen * 2, true);
    for (let i = 0; i < outLen; i++) {
      const s = Math.max(-1, Math.min(1, resampled[i]));
      view.setInt16(44 + i * 2, s < 0 ? s * 0x8000 : s * 0x7fff, true);
    }
    const bytes = new Uint8Array(buf);
    let bin = '';
    const step = 0x8000;
    for (let i = 0; i < bytes.length; i += step) {
      bin += String.fromCharCode.apply(null, bytes.subarray(i, i + step));
    }
    return { base64: 'data:audio/wav;base64,' + btoa(bin), durationSec: outLen / targetSr };
  };

  if (micBtn) {
    let micState = null;
    const stopAndAnalyzeMic = () => {
      if (!micState) return;
      const st = micState;
      micState = null;
      clearInterval(st.tick);
      clearTimeout(st.autoStop);
      try { st.proc.disconnect(); st.src.disconnect(); st.ctx.close(); } catch (_) {}
      try { st.stream.getTracks().forEach((t) => t.stop()); } catch (_) {}
      micBtn.textContent = '🎙 Bắt đầu thu Micro';
      if (!st.chunks.length) {
        if (micTimer) micTimer.textContent = 'Không thu được dữ liệu âm thanh.';
        return;
      }
      const wav = encodePcmWavBase64(st.chunks, st.sampleRate, 16000);
      if (micTimer) micTimer.textContent = 'Đã thu ' + wav.durationSec.toFixed(2) + 's — đang gửi AI phân tích...';
      if (aiSt) {
        aiSt.style.display = 'block';
        aiSt.className = 'alert';
        aiSt.textContent = 'Đang lọc nhiễu micro & nhận dạng âm sắc (' + wav.durationSec.toFixed(2) + 's)...';
      }
      if (aiErrActions) aiErrActions.style.display = 'none';
      if (aiResult) aiResult.style.display = 'none';
      fetch(micBtn.dataset.api || '', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({
          audioBase64: wav.base64,
          mimeType: 'audio/wav',
          fileName: 'mic_recording.wav',
          durationSec: Math.min(4.9, wav.durationSec),
          csrf_token: csrf
        })
      })
        .then((r) => r.json().then((body) => ({ ok: r.ok, body })))
        .then((res) => {
          if (micTimer) micTimer.textContent = res.ok ? 'Hoàn tất phân tích từ micro.' : 'Phân tích thất bại.';
          handleAiResponse(res.ok, res.body);
        })
        .catch((err) => handleAiResponse(false, { error: err.message || 'Lỗi kết nối', queryId: lastQueryId }));
    };

    micBtn.addEventListener('click', () => {
      if (micState) {
        stopAndAnalyzeMic();
        return;
      }
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        if (aiSt) {
          aiSt.className = 'alert err';
          aiSt.textContent = 'Trình duyệt không hỗ trợ thu micro (hãy mở bằng http://localhost hoặc HTTPS).';
        }
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true }).then((stream) => {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        const ctx = new AudioCtx();
        const src = ctx.createMediaStreamSource(stream);
        const proc = ctx.createScriptProcessor(4096, 1, 1);
        const chunks = [];
        proc.onaudioprocess = (e) => {
          chunks.push(new Float32Array(e.inputBuffer.getChannelData(0)));
        };
        src.connect(proc);
        proc.connect(ctx.destination);
        const startedAt = Date.now();
        micBtn.textContent = '⏹ Dừng & Phân tích ngay';
        const tick = setInterval(() => {
          const sec = ((Date.now() - startedAt) / 1000).toFixed(1);
          if (micTimer) micTimer.textContent = 'Đang thu âm... ' + sec + 's / 4.5s';
        }, 100);
        const autoStop = setTimeout(stopAndAnalyzeMic, 4500);
        micState = { stream, ctx, src, proc, chunks, sampleRate: ctx.sampleRate || 44100, tick, autoStop };
      }).catch((err) => {
        if (aiSt) {
          aiSt.className = 'alert err';
          aiSt.textContent = 'Không thể truy cập micro: ' + (err.message || 'Người dùng từ chối quyền micro.');
        }
      });
    });
  }

  // --- Chuyển giai điệu sang họ nhạc cụ khác (POST api_ai_convert -> Python POST /convert) ---
  const convGo = document.getElementById('conv-go');
  const convFile = document.getElementById('conv-file');
  const convFamily = document.getElementById('conv-family');
  const convSt = document.getElementById('conv-st');
  const convResult = document.getElementById('conv-result');
  const convSummary = document.getElementById('conv-summary');
  const convAudio = document.getElementById('conv-audio');
  const convDownload = document.getElementById('conv-download');

  if (convGo && convFile) {
    convGo.addEventListener('click', () => {
      const f = convFile.files && convFile.files[0];
      if (!f) {
        if (convSt) {
          convSt.style.display = 'block';
          convSt.className = 'alert err';
          convSt.textContent = 'Vui lòng chọn tệp giai điệu trước khi chuyển đổi.';
        }
        return;
      }
      const targetFam = convFamily ? convFamily.value : 'guitar';
      if (convSt) {
        convSt.style.display = 'block';
        convSt.className = 'alert';
        convSt.textContent = 'Đang tách chuỗi nốt (pYIN) và tổng hợp sang họ ' + targetFam + '...';
      }
      if (convResult) convResult.style.display = 'none';

      const rd = new FileReader();
      rd.onload = () => {
        fetch(convGo.dataset.api || '', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({
            audioBase64: rd.result,
            mimeType: f.type || 'audio/wav',
            fileName: f.name,
            targetFamily: targetFam,
            csrf_token: csrf
          })
        })
          .then((r) => r.json().then((body) => ({ ok: r.ok, body })))
          .then((res) => {
            if (!res.ok) {
              if (convSt) {
                convSt.className = 'alert err';
                convSt.textContent = 'Có lỗi: ' + ((res.body && res.body.error) || 'Không thể chuyển đổi giai điệu.');
              }
              return;
            }
            const b = res.body;
            const noteSeq = Array.isArray(b.notes) ? b.notes.map((n) => n.note_name).join(' → ') : '';
            if (convSt) {
              convSt.className = 'alert ok';
              convSt.textContent = 'Chuyển đổi thành công sang ' + (b.targetLabel || targetFam) + ' (' + (b.noteCount || 0) + ' nốt)!';
            }
            if (convSummary) {
              convSummary.innerHTML =
                '<strong>Nhạc cụ đích: ' + escapeHtml(b.targetLabel || targetFam) + '</strong>' +
                ' · Số nốt tách được: <strong>' + escapeHtml(b.noteCount) + '</strong>' +
                ' · Thời lượng: <strong>' + escapeHtml(b.outputDurationSeconds) + 's</strong>' +
                (noteSeq ? '<p class="small muted" style="margin:6px 0 0">Chuỗi nốt MIDI: <code>' + escapeHtml(noteSeq) + '</code></p>' : '');
            }
            const dataUrl = 'data:' + (b.audioMimeType || 'audio/wav') + ';base64,' + (b.audioBase64 || '');
            if (convAudio) {
              convAudio.src = dataUrl;
              convAudio.load();
            }
            if (convDownload) {
              convDownload.href = dataUrl;
              convDownload.download = 'converted_' + targetFam + '.wav';
            }
            if (convResult) convResult.style.display = 'flex';
          })
          .catch((err) => {
            if (convSt) {
              convSt.className = 'alert err';
              convSt.textContent = 'Lỗi kết nối: ' + err.message;
            }
          });
      };
      rd.readAsDataURL(f);
    });
  }
})();

/**
 * Shared client helper for standalone public pages & embed widget (public/assets/js/app.js).
 */
window.AmSacApp = {
  setStatus: function (el, message, isError) {
    if (!el) return;
    el.textContent = message;
    el.className = isError ? 'status error' : 'status';
  },

  formatSampleSummary: function (sample) {
    return sample.title + ' (' + sample.instrumentName + ' · ' + sample.pitch + ')';
  },
};
