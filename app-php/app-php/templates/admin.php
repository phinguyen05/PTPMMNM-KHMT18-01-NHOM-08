<section aria-labelledby="admin-title">
    <div class="item-head">
        <h1 id="admin-title">Quản trị thư viện âm thanh</h1>
        <button type="button" id="btn-sync-index" class="btn btn-pri">Cập nhật danh sách tìm kiếm (Đồng bộ chỉ mục Python)</button>
    </div>
    <div id="admin-sync-status" class="banner banner-info hidden" role="status"></div>

    <form id="add-sample-form" class="panel">
        <h2>Thêm mẫu mới</h2>
        <div class="three-col">
            <div class="field">
                <label for="adm-name">Tên mẫu</label>
                <input type="text" id="adm-name" required placeholder="VD: Piano C4 #30">
            </div>
            <div class="field">
                <label for="adm-family">Họ nhạc cụ</label>
                <select id="adm-family">
                    <option value="guitar">guitar</option>
                    <option value="flute">flute</option>
                    <option value="brass">brass</option>
                    <option value="keyboard">keyboard</option>
                </select>
            </div>
            <div class="field">
                <label for="adm-pitch">Cao độ</label>
                <input type="text" id="adm-pitch" value="60 (C4)" required>
            </div>
        </div>
        <div class="field">
            <label for="adm-file">Tệp âm thanh</label>
            <input type="file" id="adm-file" accept="audio/*" required>
        </div>
        <button type="submit" class="btn btn-pri">Thêm mẫu</button>
    </form>

    <div class="panel table-wrap">
        <h2>Danh sách mẫu</h2>
        <table class="tbl">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Tên mẫu</th>
                    <th>Sửa nhãn họ</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($allSamples ?? []) as $s): ?>
                    <tr>
                        <td>#<?= (int)$s['id'] ?></td>
                        <td><?= htmlspecialchars($s['name']) ?></td>
                        <td>
                            <select aria-label="Nhãn mẫu <?= (int)$s['id'] ?>">
                                <option value="guitar" <?= $s['family'] === 'guitar' ? 'selected' : '' ?>>guitar</option>
                                <option value="flute" <?= $s['family'] === 'flute' ? 'selected' : '' ?>>flute</option>
                                <option value="brass" <?= $s['family'] === 'brass' ? 'selected' : '' ?>>brass</option>
                            </select>
                        </td>
                        <td><span class="pill">Đã công bố</span></td>
                        <td class="btn-group">
                            <button type="button" class="btn btn-sec btn-sm btn-play"
                                    data-name="<?= htmlspecialchars($s['name']) ?>"
                                    data-url="<?= htmlspecialchars($s['url']) ?>">
                                Phát: <?= htmlspecialchars($s['name']) ?>
                            </button>
                            <button type="button" class="btn btn-ghost btn-sm btn-toggle-pub">Gỡ mẫu</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="panel table-wrap">
        <h2>Phản hồi người dùng</h2>
        <table class="tbl">
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Query ID</th>
                    <th>Sample ID</th>
                    <th>Ghi chú</th>
                    <th>Thời gian</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($feedbacks ?? []) as $fb): ?>
                    <tr>
                        <td><?= htmlspecialchars($fb['id']) ?></td>
                        <td><code><?= htmlspecialchars($fb['query_id']) ?></code></td>
                        <td>#<?= htmlspecialchars($fb['sample_id']) ?></td>
                        <td><?= htmlspecialchars($fb['note']) ?></td>
                        <td><?= htmlspecialchars($fb['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>