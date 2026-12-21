# Tài liệu Quy trình Huấn luyện AI & Xử lý Âm thanh (`nsynth-timbre-v2`)

Tài liệu này mô tả chi tiết quá trình chuẩn bị dữ liệu, trích xuất đặc trưng, tăng cường dữ liệu chống nhiễu micro, huấn luyện/đánh giá mô hình phân loại **6 họ nhạc cụ** và thuật toán **chuyển đổi giai điệu sang nhạc cụ khác** trong `service-python/`.

---

## 1. Dữ liệu & Chiến lược chia tập (`service-python/training/split_dataset.py`)

- **Nguồn dữ liệu:** Google Magenta NSynth (`nsynth-valid` + `nsynth-test`, giấy phép **CC BY 4.0**), dải cao độ MIDI `36–84` (`C2–C6`).
- **6 họ nhạc cụ đơn nguồn thuần nhất:**
  - `bass` (`electronic`)
  - `brass` (`acoustic`)
  - `guitar` (`acoustic`)
  - `keyboard` (`electronic`)
  - `organ` (`electronic`)
  - `string` (`acoustic`)
  - *Lý do chọn đơn nguồn thuần nhất:* Thực nghiệm ban đầu trên 7 họ pha trộn nguồn (`bass_synthetic`, `reed`, `guitar_electronic`) bị chồng lấp phổ âm sắc mạnh làm Accuracy giảm xuống `39.21%`. Khi giữ thuần nhất 1 nguồn âm/họ, độ chính xác trên nhạc cụ chưa thấy tăng lên **`76.46%`**.
- **Chia tập không rò rỉ dữ liệu (Group Split theo `instrument_code`):**
  - Nhạc cụ đã vào tập kiểm thử hoàn toàn **không xuất hiện** trong tập huấn luyện (`overlap_instruments = 0`).
  - **Tập huấn luyện (`train`):** `1.440` mẫu sạch (`240` mẫu/họ, từ `25` nhạc cụ).
  - **Kho thư viện chuẩn (`library`):** `300` mẫu (`50` mẫu/họ) → xuất sang `app-php/storage/library/` và sinh `database/seed/001_nsynth_seed.sql`.
  - **Tập kiểm thử độc lập (`test_unseen`):** `480` mẫu (`80` mẫu/họ, từ `6` nhạc cụ hoàn toàn chưa thấy khi train).
  - **4 tệp demo bảo vệ:** lưu tại `data/sample/demo/` kèm `demo_manifest.json`.

---

## 2. Tiền xử lý chống nhiễu môi trường & 140 đặc trưng (`service-python/app/audio_preprocess.py`)

Hàm `extract_timbre_features()` được **dùng chung 100%** giữa lúc huấn luyện (`train.py`) và lúc suy luận API (`main.py`) để không bị lệch train/serve.

### 2.1. Chuỗi làm sạch tín hiệu (hỗ trợ thu micro ngoài môi trường)
1. **Chuẩn hóa đầu vào:** Chuyển về mono, tần số lấy mẫu `16.000 Hz`, chuẩn hóa biên độ về `[-1, 1]`.
2. **Lọc thông cao Butterworth bậc 4 (`55 Hz`, `sosfiltfilt` pha bằng 0):** Loại bỏ ù điện 50 Hz, gió/rung micro nhưng vẫn bảo toàn nốt trầm nhất `C2` (`65.4 Hz`).
3. **Khử nhiễu phổ tự thích nghi (Adaptive Wiener Spectral Gating):**
   - Ước lượng `SNR (dB)` và phổ nhiễu nền từ 15% khung yếu nhất.
   - Kiểm tra độ phẳng phổ (`spectral_flatness`): chỉ kích hoạt khử nhiễu khi thực sự có tạp âm nền (`quiet_flatness >= 0.12` và `SNR < 28 dB`), tránh cắt nhầm đuôi tắt dần tự nhiên của âm phòng thu sạch (như đàn guitar).
   - Làm mượt mặt nạ Wiener bằng cửa sổ `3×3` để tránh tiếng lách tách (*musical noise*).
4. **Cắt đoạn hoạt động (Energy-based VAD):** Loại bỏ khoảng lặng/tiếng ồn thừa trước và sau nốt nhạc, giữ tối thiểu `0.35s` để bảo toàn đặc tính tắt dần.

### 2.2. Vector đặc trưng âm sắc 140 chiều
| Nhóm đặc trưng | Số chiều | Vai trò phân biệt âm sắc |
| :--- | :---: | :--- |
| 20 MFCC + 20 Delta MFCC (mean, std) | 80 | Hình dáng đường bao phổ & tốc độ biến thiên âm sắc |
| 7 Spectral Contrast (mean, std) | 14 | Độ tương phản đỉnh hài âm so với nền phổ |
| Centroid, Bandwidth, Rolloff, Flatness, ZCR, RMS (mean, std) | 12 | Độ sáng, độ rộng phổ, độ trong/nhiễu và năng lượng |
| **Attack (0–250ms) & Sustain − Attack (10 MFCC)** | 20 | Tách nhạc cụ gảy/gõ (`guitar`, `keyboard`, `bass`) với nhạc cụ ngân (`brass`, `organ`, `string`) |
| **HPSS & Động học đường bao** | 6 | Tỷ lệ Harmonic/Percussive, `attack_energy_ratio`, độ dốc tắt dần `decay_slope`, `crest_factor`, `attack_time_norm` |
| **Tỷ lệ năng lượng 4 dải tần chuẩn hóa** | 8 | Phân bố năng lượng `<180`, `180–600`, `600–2200`, `>2200 Hz` (tách rất tốt `bass`) |
| **Tổng cộng** | **140** | Đồng bộ giữa `train.py`, `evaluate.py` và API |

---

## 3. Tăng cường dữ liệu micro & Huấn luyện mô hình (`audio_augment.py`, `train.py`)

1. **Giả lập thu micro ngoài môi trường (`service-python/training/audio_augment.py`):**
   - Lọc thông dải mô phỏng micro (`85–7200 Hz`) → Vang phòng nhẹ (`RT60 = 60–160 ms`) → Chèn khoảng thừa đầu/cuối (`0.05–0.25s`) → Cộng tạp âm nền (`72%` nhiễu hồng $1/f$ kiểu tiếng quạt/điều hòa + `28%` nhiễu trắng) ở mức `SNR = 15–26 dB`.
2. **Kiểm chứng chéo theo mã nhạc cụ (`StratifiedGroupKFold`) trong `train.py`:**
   - Trong từng fold, **chỉ bổ sung 50% bản sao nhiễu vào tập Train** (`StandardScaler` cũng chỉ fit trên Train), đánh giá riêng trên Validation sạch và Validation mic ồn.
   - So sánh 5 mô hình ứng viên: `ExtraTreesClassifier(400)`, `RandomForestClassifier(400)`, `CalibratedClassifierCV(SVC-RBF)`, `MLPClassifier(192, 96)`, `HistGradientBoostingClassifier`.
   - Tiêu chí chọn: `0.65 * Macro-F1 (sạch) + 0.35 * Macro-F1 (mic ồn)` → **`extra_trees_400`** đạt cao nhất và được huấn luyện cuối cùng trên `2.160` vector (`1.440` sạch + `720` giả lập micro).
3. **Đầu ra mô hình (`service-python/models/`):**
   - `classifier.joblib`, `scaler.joblib`, `model_info.json`, `library_index.npz` (`300 × 140`), `library_metadata.json`.

---

## 4. Kết quả đánh giá (`service-python/training/evaluate.py` & `docs/evaluation-report.md`)

Đánh giá trên **`480` mẫu thuộc `6` nhạc cụ chưa từng thấy khi train** (`0` trùng lặp):

| Chỉ số | Phòng thu sạch (Clean) | Giả lập thu micro ồn 15 dB + Reverb |
| :--- | :---: | :---: |
| **Accuracy tổng** | **76.46%** | **66.46%** |
| **Macro-F1** | **70.93%** | **62.77%** |
| **Top-5 Retrieval Precision@5** | **60.92%** | **24.58%** |
| **4 tệp demo bảo vệ** | **PASS 4/4** | — |

- Chi tiết bảng F1 từng họ (`bass` 100%, `organ` 99.4%, `guitar` 81.2%, `keyboard` 78.7%, `brass` 66.4%) và ma trận nhầm lẫn xem tại `docs/evaluation-report.md`.
- *Hạn chế ghi nhận:* Họ `string` trong tập test độc lập (chỉ 1 nhạc cụ dây lạ) còn bị nhầm sang `brass` do cả 2 đều có dạng sóng hài âm ngân kéo dài.

---

## 5. Thuật toán chuyển giai điệu sang nhạc cụ khác (`service-python/app/melody_transfer.py`)

Pipeline thuần Python 2 giai đoạn phục vụ endpoint `POST /convert`:
1. **Tách giai điệu (Audio → Chuỗi nốt MIDI):**
   - Làm sạch đầu vào (`high-pass 55 Hz` + khử nhiễu) → Ước lượng tần số cơ bản $F_0(t)$ bằng **pYIN (`librosa.pyin`)** → Lọc trung vị (`Median Filter`, cửa sổ 5 khung) xóa rung/nhiễu cao độ → Phát hiện điểm bắt đầu nốt mới bằng **Spectral Flux Onset Detection** (`delta=0.35`) để tách các nốt cùng cao độ đánh liên tiếp → xuất danh sách `NoteEvent(start_sec, duration_sec, midi_pitch, note_name, velocity)`.
2. **Tổng hợp lại bằng họ nhạc cụ đích (Notes → WAV):**
   - Tra mẫu gần nhất theo `midi_pitch` trong kho 300 mẫu NSynth của `target_family` → Dịch cao độ bằng `librosa.effects.pitch_shift` (có cache) nếu thiếu đúng cao độ → Áp đường bao **ADSR mềm** (`fade-in 12 ms`, `release 65 ms`) → Ghép **Overlap-Add** và chuẩn hóa đỉnh `-1 dBFS`.
   - Đã kiểm chứng với giai điệu *Twinkle Twinkle Little Star* (tách đúng **7/7 nốt** sang cả 6 họ nhạc cụ, lưu tại `data/sample/demo/converted/`).

---

## 6. Lệnh tái lập toàn bộ quy trình AI (PowerShell)

```powershell
# 1. Chia tập dữ liệu 6 họ & sinh lại SQL seed 300 mẫu
.\service-python\.venv\Scripts\python.exe service-python\training\split_dataset.py

# 2. Huấn luyện mô hình 6 họ chịu nhiễu (nsynth-timbre-v2)
.\service-python\.venv\Scripts\python.exe -u service-python\training\train.py

# 3. Đánh giá Clean vs Mic ồn 15 dB & xuất docs/evaluation-report.md
.\service-python\.venv\Scripts\python.exe -u service-python\training\evaluate.py

# 4. Sinh 6 bản demo chuyển giai điệu & chạy kiểm thử tự động
.\service-python\.venv\Scripts\python.exe -u service-python\training\demo_melody_transfer.py
cd service-python; .\.venv\Scripts\python.exe -m pytest -v
```
