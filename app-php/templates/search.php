<?php $aiBanner = AppHelper::asset('images/instrument_wind_1797564712568.jpg'); ?>
<section class="card stack">
  <div class="page-banner" style="background-image:linear-gradient(105deg,rgba(15,23,42,.92),rgba(15,23,42,.55)),url('<?= AppHelper::e($aiBanner) ?>')">
    <span class="eyebrow" style="color:#fbbf24">Python AI v2 · 6 họ nhạc cụ · Lọc nhiễu Micro</span>
    <h1>Tìm và nhận diện nhạc cụ từ một nốt đơn</h1>
    <p>Tải tệp âm thanh nốt đơn (&le; 5 giây; WAV, MP3, OGG, FLAC) hoặc <strong>thu âm trực tiếp từ micro</strong>. Hệ thống kết nối mô hình <code>nsynth-timbre-v2</code> (<code>bass, brass, guitar, keyboard, organ, string</code>) trên Python FastAPI.</p>
  </div>

  <div class="g2">
    <label class="fld">
      <span>Cách 1: Chọn tệp âm thanh nốt đơn (&le; 5 giây, tối đa 6 MB)</span>
      <input id="ai-f" type="file" accept=".wav,.mp3,.ogg,.flac,audio/*">
    </label>
    <div class="fld">
      <span>Cách 2: Thu trực tiếp âm thanh ngoài môi trường (Micro, tối đa 4.5s)</span>
      <div class="row" style="margin-top:4px">
        <button id="ai-mic-btn" type="button" class="btn btn-dark" data-api="<?= AppHelper::e(AppHelper::url('api_ai_recognize')) ?>">🎙 Bắt đầu thu Micro</button>
        <span id="ai-mic-timer" class="tiny muted">Sẵn sàng thu WAV 16kHz (tự lọc nhiễu nền)</span>
      </div>
    </div>
  </div>

  <div class="terms">
    Điều kiện sử dụng: Tệp âm thanh tải lên hoặc thu trực tiếp chỉ dùng để phân tích đặc trưng âm học (140 đặc trưng + lọc nhiễu Wiener tự thích nghi) và đối chiếu 300 mẫu NSynth trong kho; không công bố công khai nếu bạn không gửi đóng góp.
  </div>

  <div class="row">
    <button id="ai-go" type="button" class="btn btn-amber" data-api="<?= AppHelper::e(AppHelper::url('api_ai_recognize')) ?>">Phân tích &amp; Nhận diện AI</button>
    <a href="<?= AppHelper::e(AppHelper::url('library')) ?>" class="btn btn-out">Chuyển sang lọc kho mẫu thủ công</a>
  </div>

  <div id="ai-st" class="alert" role="status" aria-live="polite">Chưa có kết quả. Hãy chọn một tệp âm thanh hoặc bấm "Bắt đầu thu Micro".</div>

  <div id="ai-err-actions" class="row" style="display:none">
    <button id="ai-retry" type="button" class="btn btn-dark btn-sm" data-api="<?= AppHelper::e(AppHelper::url('api_ai_retry')) ?>">↻ Thử lại (dùng lại query_id đã lưu)</button>
    <a href="<?= AppHelper::e(AppHelper::url('library')) ?>" class="btn btn-out btn-sm">Lọc kho mẫu thủ công</a>
  </div>

  <div id="ai-result" class="stack" style="display:none">
    <div id="ai-summary" class="card" style="background:#f8fafc"></div>

    <div class="sec-h">
      <h2 style="margin:0;font-size:18px">Các mẫu âm sắc gần nhất (NSynth)</h2>
      <label class="fld" style="min-width:180px">
        <span class="tiny">Lọc kết quả theo họ nhạc cụ</span>
        <select id="ai-fam-filter">
          <option value="Tất cả">Tất cả họ</option>
          <?php foreach (AppConfig::FAMILIES as $fam): ?>
            <option value="<?= AppHelper::e($fam) ?>"><?= AppHelper::e($fam) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div id="ai-matches" class="stack"></div>

    <form id="fb-form" class="card stack" data-api="<?= AppHelper::e(AppHelper::url('api_feedback')) ?>" style="background:#fffbeb;border-color:#fde68a">
      <strong>Phản hồi kết quả không phù hợp</strong>
      <input type="hidden" id="fb-query" value="">
      <div class="g2">
        <label class="fld">
          <span>Chọn mẫu chưa phù hợp</span>
          <select id="fb-sample" required></select>
        </label>
        <label class="fld">
          <span>Lý do</span>
          <select id="fb-reason">
            <?php foreach (AppConfig::FEEDBACK_REASONS as $reason): ?>
              <option value="<?= AppHelper::e($reason) ?>"><?= AppHelper::e($reason) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label class="fld">
        <span>Ghi chú thêm (tùy chọn)</span>
        <input type="text" id="fb-note" maxlength="300" placeholder="Ví dụ: Đây là tiếng Organ chứ không phải Guitar...">
      </label>
      <div class="row">
        <button type="submit" class="btn btn-dark btn-sm">Gửi phản hồi kèm query_id</button>
      </div>
      <div id="fb-msg" class="alert" role="status" style="display:none"></div>
    </form>
  </div>
</section>

<section class="card stack" style="margin-top:20px">
  <div class="sec-h">
    <div>
      <span class="eyebrow" style="color:#b45309">Melody-to-Instrument Transfer (pYIN + Onset + NSynth)</span>
      <h2 style="margin:4px 0 0">Chuyển giai điệu bài hát sang họ nhạc cụ khác</h2>
    </div>
  </div>
  <p class="muted small" style="margin:0">
    Tải lên một đoạn giai điệu đơn âm / huýt sáo / 1 nhạc cụ (&le; 30 giây, ví dụ <code>data/sample/demo/converted/source_twinkle_melody.wav</code>), hệ thống sẽ tách chuỗi nốt MIDI và chơi lại đúng giai điệu đó bằng nhạc cụ bạn chọn.
  </p>

  <div class="g2">
    <label class="fld">
      <span>Chọn tệp giai điệu đầu vào (&le; 30 giây; WAV, MP3, OGG, FLAC)</span>
      <input id="conv-file" type="file" accept=".wav,.mp3,.ogg,.flac,audio/*">
    </label>
    <label class="fld">
      <span>Chọn họ nhạc cụ đích</span>
      <select id="conv-family">
        <option value="guitar">Đàn Guitar (guitar)</option>
        <option value="organ">Đàn Organ (organ)</option>
        <option value="brass">Kèn đồng (brass)</option>
        <option value="keyboard">Đàn Phím / Keyboard (keyboard)</option>
        <option value="string">Nhạc cụ Dây kéo (string)</option>
        <option value="bass">Đàn Bass (bass)</option>
      </select>
    </label>
  </div>

  <div class="row">
    <button id="conv-go" type="button" class="btn btn-dark" data-api="<?= AppHelper::e(AppHelper::url('api_ai_convert')) ?>">🎵 Chuyển đổi sang nhạc cụ đích</button>
  </div>

  <div id="conv-st" class="alert" role="status" aria-live="polite" style="display:none"></div>

  <div id="conv-result" class="card stack" style="display:none;background:#f8fafc">
    <div id="conv-summary"></div>
    <audio id="conv-audio" controls style="width:100%"></audio>
    <div class="row">
      <a id="conv-download" href="#" download="converted.wav" class="btn btn-amber btn-sm">⬇ Tải tệp WAV kết quả</a>
    </div>
  </div>
</section>
