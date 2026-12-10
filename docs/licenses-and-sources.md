# Nguồn dữ liệu & Giấy phép sử dụng

## 1. Dữ liệu âm thanh mẫu (Google Magenta NSynth)
- **Nguồn:** [NSynth Dataset — Google Magenta](https://magenta.tensorflow.org/datasets/nsynth)
- **Giấy phép:** Creative Commons Attribution 4.0 International (**CC BY 4.0** — https://creativecommons.org/licenses/by/4.0/)
- **Phạm vi sử dụng trong dự án:**
  - Chọn lọc 4 họ nhạc cụ đơn âm (`brass`, `guitar`, `organ`, `string`) trong dải cao độ MIDI 36–84 (C2–C6).
  - 200 mẫu thư viện chuẩn (`50` mẫu/họ) lưu tại `app-php/storage/library/` và `data/sample/library/`.
  - 4 tệp mẫu kiểm chứng demo lưu tại `data/sample/demo/`.

## 2. Thư viện & Công cụ mã nguồn mở
- **Backend Web:** PHP 8.2+, MySQL 8.0+ / MariaDB 10.6+ (PDO, cURL).
- **Dịch vụ Phân tích & Học máy:** Python 3.10+, FastAPI, Uvicorn, Librosa, SoundFile, NumPy, Scikit-learn, Joblib, Pytest.