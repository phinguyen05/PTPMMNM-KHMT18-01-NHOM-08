# Báo cáo đánh giá mô hình phân loại & so khớp âm sắc (NSynth)

- **Mô hình:** `extra_trees_300` (phiên bản `nsynth-timbre-v1`)
- **Đặc trưng:** `app/audio_preprocess.py` (`104` chiều librosa — MFCC, Delta MFCC, Spectral Contrast/Centroid/Bandwidth/Rolloff, ZCR, RMS)
- **Tập kiểm thử (nhạc cụ chưa thấy):** `360` mẫu từ `6` nhạc cụ (trùng train: **`0`**)

## 1. Chỉ số tổng quan trên nhạc cụ chưa thấy

| Chỉ số | Giá trị |
| :--- | :---: |
| **Accuracy (Độ chính xác tổng)** | **81.94%** |
| **Macro-F1** | **81.91%** |
| **Top-5 Timbre Retrieval Precision@5** | **68.67%** |

## 2. Kết quả theo từng họ nhạc cụ

| Họ nhạc cụ | Precision | Recall | F1-score | Số mẫu test |
| :--- | :---: | :---: | :---: | :---: |
| `brass` | 92.4% | 94.4% | 93.4% | 90 |
| `guitar` | 64.3% | 100.0% | 78.3% | 90 |
| `organ` | 100.0% | 67.8% | 80.8% | 90 |
| `string` | 88.1% | 65.6% | 75.2% | 90 |

## 3. Ma trận nhầm lẫn (Confusion Matrix)

| Thực tế \ Dự đoán | `brass` | `guitar` | `organ` | `string` |
| :--- | :---: | :---: | :---: | :---: |
| **`brass`** | 85 | 0 | 0 | 5 |
| **`guitar`** | 0 | 90 | 0 | 0 |
| **`organ`** | 7 | 19 | 61 | 3 |
| **`string`** | 0 | 31 | 0 | 59 |

## 4. Độ ổn định theo dải cao độ

| Dải cao độ | Số mẫu test | Accuracy |
| :--- | :---: | :---: |
| Trầm (MIDI 36-54) | 141 | 76.60% |
| Trung (MIDI 55-68) | 116 | 88.79% |
| Cao (MIDI 69-84) | 103 | 81.55% |

## 5. Kiểm chứng 4 tệp mẫu demo bảo vệ

| Kịch bản | Tệp âm thanh | Mã nhạc cụ | Cao độ | Thực tế | Dự đoán | Mẫu gần nhất | Kết quả |
| :--- | :--- | :--- | :---: | :---: | :---: | :--- | :---: |
| Cặp 1 (Cùng nốt Đô, khác họ) | `data/sample/demo/case1_1_guitar_C4_guitar_acoustic_021-060-075.wav` | `guitar_acoustic_021` | C4 (MIDI 60) | `guitar` | `guitar` (86.1%) | Guitar D4 (guitar_acoustic_014) (`sim=0.570`) | **Đạt** |
| Cặp 1 (Cùng nốt Đô, khác họ) | `data/sample/demo/case1_2_organ_C4_organ_electronic_028-060-075.wav` | `organ_electronic_028` | C4 (MIDI 60) | `organ` | `organ` (40.8%) | Guitar C#3 (guitar_acoustic_010) (`sim=0.527`) | **Đạt** |
| Cặp 2 (Khác cao độ, cùng nhạc cụ) | `data/sample/demo/case2_1_guitar_C4_guitar_acoustic_021-060-075.wav` | `guitar_acoustic_021` | C4 (MIDI 60) | `guitar` | `guitar` (86.1%) | Guitar D4 (guitar_acoustic_014) (`sim=0.570`) | **Đạt** |
| Cặp 2 (Khác cao độ, cùng nhạc cụ) | `data/sample/demo/case2_2_guitar_C5_guitar_acoustic_021-072-075.wav` | `guitar_acoustic_021` | C5 (MIDI 72) | `guitar` | `guitar` (92.8%) | Guitar B4 (guitar_acoustic_015) (`sim=0.581`) | **Đạt** |
