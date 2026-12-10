<section aria-labelledby="search-title">
    <h1 id="search-title">Nhận dạng nhạc cụ từ một nốt đơn</h1>

    <form id="search-form" class="panel" enctype="multipart/form-data">
        <div class="field">
            <label for="note-file">Tệp nốt đơn (giới hạn thời lượng &le; 5 giây)</label>
            <input type="file" id="note-file" name="file" accept=".wav,.mp3,.ogg,.flac,audio/*" required>
            <small class="muted">Chỉ tải lên tệp chứa 1 nốt nhạc đơn lẻ (.wav, .mp3, .ogg, .flac), độ dài tối đa 5 giây.</small>
        </div>
        <div class="field check-field">
            <input type="checkbox" id="consent-check" name="consent" required>
            <label for="consent-check">Tôi khai báo quyền sử dụng hợp pháp và đồng ý điều kiện sử dụng mẫu âm thanh.</label>
        </div>
        <button type="submit" class="btn btn-pri">Nhận dạng nốt đơn</button>
    </form>

    <div class="panel state-panel" aria-live="polite">
        <div id="st-empty"><strong>Trạng thái:</strong> Chưa có kết quả.</div>
        <div id="st-loading" class="hidden"><strong>Trạng thái:</strong> Đang phân tích đặc trưng âm sắc...</div>
        <div id="st-error" class="hidden" role="alert">
            <p class="err-msg"><strong>Trạng thái:</strong> Có lỗi — <span id="st-error-text"></span></p>
            <div class="btn-group">
                <button type="button" id="btn-retry" class="btn btn-pri" data-query-token="">Thử lại</button>
                <a href="/?page=browse" class="btn btn-ghost">Lọc kho mẫu thủ công</a>
            </div>
        </div>
    </div>

    <div id="result-box" class="hidden">
        <div class="panel">
            <h2>Kết quả dự đoán</h2>
            <p>
                Họ nhạc cụ dự đoán: <strong id="res-family">-</strong> (<span id="res-conf">0%</span>)
                | Query ID: <code id="res-qid">-</code>
            </p>
            <p id="res-probs" class="muted"></p>
            <div class="field">
                <label for="res-filter-family">Lọc danh sách mẫu gần nhất theo họ nhạc cụ</label>
                <select id="res-filter-family">
                    <option value="">Tất cả (4 họ)</option>
                    <option value="brass">brass</option>
                    <option value="guitar">guitar</option>
                    <option value="organ">organ</option>
                    <option value="string">string</option>
                </select>
            </div>
        </div>

        <div id="nearest-list" class="stack"></div>

        <div class="panel">
            <h3>Phản hồi kết quả không phù hợp</h3>
            <form id="feedback-form">
                <div class="two-col">
                    <div class="field">
                        <label for="fb-sample">Chọn mẫu gần nhất liên quan (tùy chọn)</label>
                        <select id="fb-sample">
                            <option value="">-- Không chọn mẫu cụ thể --</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="fb-expected">Họ nhạc cụ đúng kỳ vọng (tùy chọn)</label>
                        <select id="fb-expected">
                            <option value="">-- Chọn họ đúng --</option>
                            <option value="brass">brass</option>
                            <option value="guitar">guitar</option>
                            <option value="organ">organ</option>
                            <option value="string">string</option>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="fb-note">Ghi chú</label>
                    <input type="text" id="fb-note" placeholder="Nhập nhận xét nếu kết quả chưa đúng">
                </div>
                <button type="submit" class="btn btn-sec">Gửi phản hồi</button>
            </form>
            <p id="fb-done" class="ok-msg hidden" role="status"></p>
        </div>
    </div>
</section>