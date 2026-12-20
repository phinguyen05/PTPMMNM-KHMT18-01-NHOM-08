# Báo cáo đánh giá mô hình phân loại & so khớp âm sắc (NSynth — 6 họ nhạc cụ)

- **Mô hình:** `extra_trees_400` (phiên bản `nsynth-timbre-v2`)
- **Số họ nhạc cụ:** `6` (`bass`, `brass`, `guitar`, `keyboard`, `organ`, `string`)
- **Đặc trưng:** `app/audio_preprocess.py` (`140` chiều — High-pass 55Hz + Khử nhiễu phổ tự thích nghi + VAD + MFCC/Delta/Contrast/Attack-vs-Sustain/HPSS/Sub-band)
- **Tập kiểm thử (nhạc cụ chưa thấy):** `480` mẫu từ `6` nhạc cụ (trùng train: **`0`**)

## 1. Chỉ số tổng quan trên nhạc cụ chưa thấy (Studio sạch vs Giả lập thu micro ồn 15 dB)

| Chỉ số | Phòng thu sạch (Clean) | Giả lập thu micro (SNR 15 dB + Reverb) |
| :--- | :---: | :---: |
| **Accuracy (Độ chính xác tổng)** | **76.46%** | **66.46%** |
| **Macro-F1** | **70.93%** | **62.77%** |
| **Top-5 Timbre Retrieval Precision@5** | **60.92%** | **24.58%** |

## 2. Kết quả theo từng họ nhạc cụ (Tập kiểm thử sạch)

| Họ nhạc cụ | Precision | Recall | F1-score | F1 (Mic ồn 15 dB) | Số mẫu test |
| :--- | :---: | :---: | :---: | :---: | :---: |
| `bass` | 100.0% | 100.0% | 100.0% | 97.5% | 80 |
| `brass` | 49.7% | 100.0% | 66.4% | 64.2% | 80 |
| `guitar` | 76.7% | 86.2% | 81.2% | 52.2% | 80 |
| `keyboard` | 84.3% | 73.8% | 78.7% | 67.5% | 80 |
| `organ` | 100.0% | 98.8% | 99.4% | 87.9% | 80 |
| `string` | 0.0% | 0.0% | 0.0% | 7.1% | 80 |

## 3. Ma trận nhầm lẫn (Confusion Matrix — Tập sạch)

| Thực tế \ Dự đoán | `bass` | `brass` | `guitar` | `keyboard` | `organ` | `string` |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **`bass`** | 80 | 0 | 0 | 0 | 0 | 0 |
| **`brass`** | 0 | 80 | 0 | 0 | 0 | 0 |
| **`guitar`** | 0 | 0 | 69 | 11 | 0 | 0 |
| **`keyboard`** | 0 | 0 | 21 | 59 | 0 | 0 |
| **`organ`** | 0 | 1 | 0 | 0 | 79 | 0 |
| **`string`** | 0 | 80 | 0 | 0 | 0 | 0 |

## 4. Độ ổn định theo dải cao độ

| Dải cao độ | Số mẫu test | Accuracy |
| :--- | :---: | :---: |
| Trầm (MIDI 36-54) | 163 | 98.77% |
| Trung (MIDI 55-68) | 158 | 70.89% |
| Cao (MIDI 69-84) | 159 | 59.12% |

## 5. Kiểm chứng 4 tệp mẫu demo bảo vệ

| Kịch bản | Tệp âm thanh | Mã nhạc cụ | Cao độ | Thực tế | Dự đoán | Mẫu gần nhất | Kết quả |
| :--- | :--- | :--- | :---: | :---: | :---: | :--- | :---: |
| Cặp 1 (Cùng nốt Đô, khác họ) | `data/sample/demo/case1_1_guitar_C4_guitar_acoustic_014-060-075.wav` | `guitar_acoustic_014` | C4 (MIDI 60) | `guitar` | `guitar` (56.1%) | Guitar C#4 (guitar_acoustic_010) (`sim=0.667`) | **Đạt** |
| Cặp 1 (Cùng nốt Đô, khác họ) | `data/sample/demo/case1_2_organ_C4_organ_electronic_113-060-075.wav` | `organ_electronic_113` | C4 (MIDI 60) | `organ` | `organ` (67.4%) | Organ C#4 (organ_electronic_057) (`sim=0.520`) | **Đạt** |
| Cặp 2 (Khác cao độ, cùng nhạc cụ) | `data/sample/demo/case2_1_guitar_C4_guitar_acoustic_014-060-075.wav` | `guitar_acoustic_014` | C4 (MIDI 60) | `guitar` | `guitar` (56.1%) | Guitar C#4 (guitar_acoustic_010) (`sim=0.667`) | **Đạt** |
| Cặp 2 (Khác cao độ, cùng nhạc cụ) | `data/sample/demo/case2_2_guitar_C5_guitar_acoustic_014-072-075.wav` | `guitar_acoustic_014` | C5 (MIDI 72) | `guitar` | `guitar` (47.6%) | Keyboard C#5 (keyboard_electronic_098) (`sim=0.612`) | **Đạt** |
