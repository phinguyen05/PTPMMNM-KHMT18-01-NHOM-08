<?php
use App\Controllers\WebController;
$families = ['brass', 'guitar', 'organ', 'string'];
?>
<section aria-labelledby="admin-title">
    <div class="item-head">
        <h1 id="admin-title">Quản trị thư viện âm thanh</h1>
        <button type="button" id="btn-sync-index" class="btn btn-pri">Đồng bộ chỉ mục Python (/api/index/rebuild)</button>
    </div>
    <div id="admin-sync-status" class="banner banner-info hidden" role="status"></div>

    <form id="add-sample-form" class="panel" enctype="multipart/form-data">
        <h2>Thêm mẫu mới vào thư viện</h2>
        <div class="three-col">
            <div class="field">
                <label for="adm-code">Mã nhạc cụ / Tên mẫu</label>
                <input type="text" id="adm-code" name="instrument_code" required placeholder="VD: guitar_acoustic_custom_01">
            </div>
            <div class="field">
                <label for="adm-family">Họ nhạc cụ</label>
                <select id="adm-family" name="instrument_family">
                    <?php foreach ($families as $fam): ?>
                        <option value="<?= $fam ?>"><?= $fam ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="adm-pitch">Cao độ MIDI (0–127)</label>
                <input type="text" id="adm-pitch" name="pitch" value="60" required>
            </div>
        </div>
        <div class="three-col">
            <div class="field">
                <label for="adm-source">Nguồn dữ liệu</label>
                <input type="text" id="adm-source" name="source_name" value="Nhập thủ công">
            </div>
            <div class="field">
                <label for="adm-license">Giấy phép sử dụng</label>
                <input type="text" id="adm-license" name="usage_license" value="CC BY 4.0 / Nội bộ nhóm 08">
            </div>
            <div class="field">
                <label for="adm-file">Tệp âm thanh (.wav, .mp3, .ogg, .flac)</label>
                <input type="file" id="adm-file" name="file" accept=".wav,.mp3,.ogg,.flac,audio/*" required>
            </div>
        </div>
        <button type="submit" class="btn btn-pri">Thêm mẫu &amp; đồng bộ</button>
    </form>

    <div class="panel table-wrap">
        <h2>Danh sách mẫu (<?= count($allSamples ?? []) ?> mẫu)</h2>
        <table class="tbl">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Mã mẫu &amp; Cao độ</th>
                    <th>Họ nhạc cụ</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($allSamples ?? []) as $s): ?>
                    <?php
                    $sid = (int) $s['id'];
                    $pitchInt = (int) $s['pitch'];
                    $isPub = ($s['status'] ?? 'published') === 'published';
                    ?>
                    <tr data-id="<?= $sid ?>" data-pitch="<?= $pitchInt ?>">
                        <td>#<?= $sid ?></td>
                        <td>
                            <strong><?= htmlspecialchars($s['sample_code']) ?></strong>
                            <div class="muted"><?= htmlspecialchars(WebController::formatPitch($pitchInt)) ?></div>
                        </td>
                        <td>
                            <select class="adm-family-select" aria-label="Nhãn mẫu <?= $sid ?>">
                                <?php foreach ($families as $fam): ?>
                                    <option value="<?= $fam ?>" <?= $s['instrument_family'] === $fam ? 'selected' : '' ?>><?= $fam ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <span class="<?= $isPub ? 'pill' : 'pill-off' ?> status-pill" data-status="<?= $isPub ? 'published' : 'unpublished' ?>">
                                <?= $isPub ? 'Đã công bố' : 'Đã gỡ' ?>
                            </span>
                        </td>
                        <td class="btn-group">
                            <button type="button" class="btn btn-sec btn-sm btn-play"
                                    data-name="<?= htmlspecialchars($s['sample_code']) ?>"
                                    data-url="<?= htmlspecialchars($s['public_url']) ?>">
                                Phát
                            </button>
                            <button type="button" class="btn btn-ghost btn-sm btn-toggle-pub">
                                <?= $isPub ? 'Gỡ mẫu' : 'Công bố' ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel table-wrap">
        <h2>Phản hồi người dùng (<?= count($feedbacks ?? []) ?>)</h2>
        <table class="tbl">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Query ID</th>
                    <th>Dự đoán &rarr; Kỳ vọng</th>
                    <th>Mẫu chọn</th>
                    <th>Ghi chú</th>
                    <th>Thời gian</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($feedbacks)): ?>
                    <tr><td colspan="6" class="muted">Chưa có phản hồi nào từ người dùng.</td></tr>
                <?php else: ?>
                    <?php foreach ($feedbacks as $fb): ?>
                        <tr>
                            <td>#<?= (int) $fb['id'] ?></td>
                            <td><code>#<?= (int) $fb['query_id'] ?></code></td>
                            <td>
                                <?= htmlspecialchars((string) ($fb['predicted_family'] ?? '-')) ?>
                                &rarr;
                                <strong><?= htmlspecialchars((string) ($fb['expected_family'] ?: '-')) ?></strong>
                            </td>
                            <td><?= htmlspecialchars((string) ($fb['sample_code'] ?? '-')) ?></td>
                            <td><?= htmlspecialchars((string) ($fb['comment'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) $fb['created_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>