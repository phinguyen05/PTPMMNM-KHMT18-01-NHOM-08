<?php
use App\Controllers\WebController;

$pitches = [];
foreach (($allSamples ?? []) as $row) {
    $p = (int) $row['pitch'];
    $pitches[$p] = WebController::formatPitch($p);
}
ksort($pitches);
?>
<section aria-labelledby="browse-title">
    <h1 id="browse-title">Duyệt kho mẫu & So sánh 2 âm mẫu</h1>

    <div class="panel filter-row">
        <div class="field">
            <label for="browse-family">Họ nhạc cụ</label>
            <select id="browse-family">
                <option value="">Tất cả họ (4 họ)</option>
                <option value="brass">Brass</option>
                <option value="guitar">Guitar</option>
                <option value="organ">Organ</option>
                <option value="string">String</option>
            </select>
        </div>
        <div class="field">
            <label for="browse-pitch">Cao độ MIDI</label>
            <select id="browse-pitch">
                <option value="">Tất cả cao độ</option>
                <?php foreach ($pitches as $pitchVal => $pitchLabel): ?>
                    <option value="<?= $pitchVal ?>"><?= htmlspecialchars($pitchLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="panel compare-panel" aria-labelledby="compare-title">
        <h2 id="compare-title">So sánh trực tiếp Mẫu A và Mẫu B</h2>
        <div class="two-col">
            <div class="field">
                <label for="sample-a-label">Mẫu A</label>
                <input type="text" id="sample-a-label" readonly placeholder="Chưa chọn Mẫu A" data-id="" data-url="">
                <button type="button" id="play-sample-a" class="btn btn-sec" disabled>Phát Mẫu A</button>
            </div>
            <div class="field">
                <label for="sample-b-label">Mẫu B</label>
                <input type="text" id="sample-b-label" readonly placeholder="Chưa chọn Mẫu B" data-id="" data-url="">
                <button type="button" id="play-sample-b" class="btn btn-sec" disabled>Phát Mẫu B</button>
            </div>
        </div>
        <div id="compare-detail" class="source-box hidden"></div>
        <div class="btn-group mt-2">
            <button type="button" id="play-ab-seq" class="btn btn-pri" disabled>Phát nối tiếp A &rarr; B</button>
            <button type="button" id="clear-ab" class="btn btn-ghost">Xóa chọn</button>
        </div>
    </div>

    <div id="browse-list" class="stack">
        <?php foreach (($allSamples ?? []) as $s): ?>
            <?php
            $sid = (int) $s['id'];
            $pitchInt = (int) $s['pitch'];
            $pitchText = WebController::formatPitch($pitchInt);
            $displayName = ucfirst($s['instrument_family']) . ' ' . $pitchText . ' — ' . $s['sample_code'];
            ?>
            <article class="panel item-card"
                     data-family="<?= htmlspecialchars($s['instrument_family']) ?>"
                     data-pitch="<?= $pitchInt ?>">
                <div class="item-head">
                    <div>
                        <h3><?= htmlspecialchars($displayName) ?></h3>
                        <p class="muted">
                            Họ: <strong><?= htmlspecialchars($s['instrument_family']) ?></strong>
                            | Cao độ: <?= htmlspecialchars($pitchText) ?>
                            | Mã nhạc cụ: <code><?= htmlspecialchars($s['instrument_code']) ?></code>
                        </p>
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-pri btn-play"
                                data-name="<?= htmlspecialchars($displayName) ?>"
                                data-url="<?= htmlspecialchars($s['public_url']) ?>">
                            Phát mẫu
                        </button>
                        <button type="button" class="btn btn-ghost btn-pick" data-slot="A"
                                data-id="<?= $sid ?>"
                                data-name="<?= htmlspecialchars($displayName) ?>"
                                data-url="<?= htmlspecialchars($s['public_url']) ?>">Chọn A</button>
                        <button type="button" class="btn btn-ghost btn-pick" data-slot="B"
                                data-id="<?= $sid ?>"
                                data-name="<?= htmlspecialchars($displayName) ?>"
                                data-url="<?= htmlspecialchars($s['public_url']) ?>">Chọn B</button>
                    </div>
                </div>
                <details class="source-box">
                    <summary>Thông tin nguồn &amp; giấy phép</summary>
                    <p>Nguồn: <?= htmlspecialchars($s['source_name']) ?> — Giấy phép: <?= htmlspecialchars($s['usage_license']) ?></p>
                </details>
            </article>
        <?php endforeach; ?>
    </div>
</section>