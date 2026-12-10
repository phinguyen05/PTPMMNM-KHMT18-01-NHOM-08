<section aria-labelledby="browse-title">
    <h1 id="browse-title">Duyệt kho mẫu & So sánh 2 âm mẫu</h1>

    <div class="panel filter-row">
        <div class="field">
            <label for="browse-family">Họ nhạc cụ</label>
            <select id="browse-family">
                <option value="">Tất cả họ</option>
                <option value="guitar">Guitar</option>
                <option value="flute">Flute</option>
                <option value="brass">Brass</option>
                <option value="keyboard">Keyboard</option>
                <option value="string">String</option>
            </select>
        </div>
        <div class="field">
            <label for="browse-pitch">Cao độ</label>
            <select id="browse-pitch">
                <option value="">Tất cả cao độ</option>
                <option value="60 (C4)">60 (C4)</option>
                <option value="67 (G4)">67 (G4)</option>
            </select>
        </div>
    </div>

    <div class="panel compare-panel" aria-labelledby="compare-title">
        <h2 id="compare-title">So sánh trực tiếp Mẫu A và Mẫu B</h2>
        <div class="two-col">
            <div class="field">
                <label for="sample-a-label">Mẫu A</label>
                <input type="text" id="sample-a-label" readonly placeholder="Chưa chọn Mẫu A" data-url="">
                <button type="button" id="play-sample-a" class="btn btn-sec" disabled>Phát Mẫu A</button>
            </div>
            <div class="field">
                <label for="sample-b-label">Mẫu B</label>
                <input type="text" id="sample-b-label" readonly placeholder="Chưa chọn Mẫu B" data-url="">
                <button type="button" id="play-sample-b" class="btn btn-sec" disabled>Phát Mẫu B</button>
            </div>
        </div>
        <div class="btn-group mt-2">
            <button type="button" id="play-ab-seq" class="btn btn-pri" disabled>Phát nối tiếp A → B</button>
            <button type="button" id="clear-ab" class="btn btn-ghost">Xóa chọn</button>
        </div>
    </div>

    <div id="browse-list" class="stack">
        <?php foreach (($allSamples ?? []) as $s): ?>
            <article class="panel item-card" data-family="<?= htmlspecialchars($s['family']) ?>" data-pitch="<?= htmlspecialchars($s['pitch']) ?>">
                <div class="item-head">
                    <div>
                        <h3><?= htmlspecialchars($s['name']) ?></h3>
                        <p class="muted">Họ: <?= htmlspecialchars($s['family']) ?> | Cao độ: <?= htmlspecialchars($s['pitch']) ?></p>
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-pri btn-play"
                                data-name="<?= htmlspecialchars($s['name']) ?>"
                                data-url="<?= htmlspecialchars($s['url']) ?>">
                            Phát: <?= htmlspecialchars($s['name']) ?>
                        </button>
                        <button type="button" class="btn btn-ghost btn-pick" data-slot="A"
                                data-name="<?= htmlspecialchars($s['name']) ?>"
                                data-url="<?= htmlspecialchars($s['url']) ?>">Chọn A</button>
                        <button type="button" class="btn btn-ghost btn-pick" data-slot="B"
                                data-name="<?= htmlspecialchars($s['name']) ?>"
                                data-url="<?= htmlspecialchars($s['url']) ?>">Chọn B</button>
                    </div>
                </div>
                <details class="source-box">
                    <summary>Thông tin nguồn & giấy phép</summary>
                    <p>Nguồn: <?= htmlspecialchars($s['source']) ?> — Giấy phép: <?= htmlspecialchars($s['license']) ?></p>
                </details>
            </article>
        <?php endforeach; ?>
    </div>
</section>