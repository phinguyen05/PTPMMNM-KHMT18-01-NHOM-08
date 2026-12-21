# Hệ thống Tìm kiếm, Nhận dạng & Chuyển đổi Nhạc cụ (Instrument Sound Finder — Âm Sắc Studio)

Kho lưu trữ Bài tập lớn học phần **Phát triển Phần mềm Mã nguồn mở** — **Nhóm 08 (Lớp KHMT18-01)**.

Ứng dụng web mã nguồn mở kết hợp **PHP 8.2+** và dịch vụ AI **Python FastAPI (`nsynth-timbre-v2`)**, cho phép:
- Nhận dạng **6 họ nhạc cụ** (`bass`, `brass`, `guitar`, `keyboard`, `organ`, `string`) từ nốt đơn (file tải lên hoặc **thu trực tiếp bằng micro ngoài môi trường** có lọc nhiễu tự thích nghi).
- Đo cao độ nốt nhạc (`pYIN`) và truy xuất **Top-5 mẫu âm sắc gần nhất** trong kho 300 mẫu NSynth.
- **Chuyển giai điệu một đoạn nhạc/bài hát sang các họ nhạc cụ khác** (`POST /convert`).

---

## 1. Hướng dẫn Cài đặt & Chạy nhanh dự án

### Yêu cầu môi trường
- **Windows:** Windows 10/11, **Python 3.10+**, **XAMPP (PHP 8.2+ & MySQL/MariaDB)**.
- **Ubuntu / Linux:** PHP `8.2+` (`php-cli`, `php-mysql`, `php-curl`, `php-mbstring`), Python `3.10+` (`python3-venv`, `libsndfile1`), MySQL `8.0+`.

### Bước 1: Tải mã nguồn và tạo tệp cấu hình `.env`
```powershell
git clone https://github.com/phinguyen05/PTPMMNM-KHMT18-01-NHOM-08.git
cd PTPMMNM-KHMT18-01-NHOM-08
copy .env.example .env    # Trên Linux dùng: cp .env.example .env
```
Mở `.env` chỉnh thông số MySQL (`DB_HOST`, `DB_USER`, `DB_PASS`) nếu dùng REST API `/api/...` (mặc định `PYTHON_SERVICE_URL=http://127.0.0.1:8000`).

### Bước 2: Cài đặt Python & Huấn luyện mô hình AI (`nsynth-timbre-v2`)
- **Trên Windows (PowerShell):**
  ```powershell
  python -m venv service-python\.venv
  .\service-python\.venv\Scripts\python.exe -m pip install --upgrade pip
  .\service-python\.venv\Scripts\python.exe -m pip install -r service-python\requirements.txt

  # Tải tập con NSynth (nếu chưa có data/raw), chia 6 họ và huấn luyện mô hình
  if (-not (Test-Path "data\raw\nsynth-test\examples.json")) { .\service-python\.venv\Scripts\python.exe scripts\download_data.py }
  .\service-python\.venv\Scripts\python.exe service-python\training\split_dataset.py
  .\service-python\.venv\Scripts\python.exe -u service-python\training\train.py
  ```
- **Trên Ubuntu / Linux:**
  ```bash
  sudo apt update && sudo apt install -y php-cli php-mysql php-curl php-mbstring mysql-server python3-venv libsndfile1
  chmod +x scripts/*.sh && ./scripts/setup.sh
  source service-python/.venv/bin/activate
  [ -f data/raw/nsynth-test/examples.json ] || python scripts/download_data.py
  python service-python/training/split_dataset.py
  python -u service-python/training/train.py
  ```

### Bước 3: Khởi chạy ứng dụng (mở 2 cửa sổ Terminal song song)

- **Terminal 1 — Dịch vụ Python AI FastAPI (`http://127.0.0.1:8000`):**
  ```powershell
  cd service-python
  .\.venv\Scripts\python.exe -m uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload
  # Trên Linux: source .venv/bin/activate && uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload
  ```
- **Terminal 2 — Máy chủ Web PHP (`http://localhost:8083`):**
  ```powershell
  # Windows (XAMPP — nhớ truyền kèm app-php/public/index.php ở cuối)
  C:\xampp\php\php.exe -S localhost:8083 -t app-php/public app-php/public/index.php
  # Trên Linux: php -S 127.0.0.1:8083 -t app-php/public app-php/public/index.php
  ```

- **Truy cập trên trình duyệt:**
  - **Trang web chính:** `http://localhost:8083` *(đăng ký/đăng nhập thành viên để mở khóa Nhận diện AI, Thu Micro, Chuyển đổi nhạc cụ và So sánh A/B)*
  - **Nhận diện AI, Thu Micro & Chuyển giai điệu:** `http://localhost:8083/index.php?route=search`
  - **Giao diện test API trực quan (Swagger UI):** `http://127.0.0.1:8000/docs`
  - **Kiểm tra trạng thái AI (6 họ, 300 mẫu):** `http://127.0.0.1:8000/health`
  - **Trình nghe nhúng iframe:** `http://localhost:8083/embed/demo-host.html`

### Bước 4: (Tùy chọn) Nạp CSDL MySQL cho REST API `/api/...`
Khi cần dùng nhóm endpoint `/api/samples`, `/api/analyze`, `/api/convert`, `/api/index/rebuild` kết nối MySQL (đảm bảo MySQL đang chạy ở cổng `3306`):
```powershell
# Windows (XAMPP)
C:\xampp\mysql\bin\mysql.exe -u root < database\migrations\001_init.sql
C:\xampp\mysql\bin\mysql.exe -u root instrument_sound_finder < database\seed\001_nsynth_seed.sql

# Linux: ./scripts/import_nsynth.sh
```

### Bước 5: Chạy kiểm thử tự động & script demo AI
```powershell
# 1. Bộ kiểm thử tự động Python AI & FastAPI (8 test)
cd service-python; .\.venv\Scripts\python.exe -m pytest -v; cd ..

# 2. Bộ kiểm thử tự động PHP (12 test)
C:\xampp\php\php.exe app-php\tests\run_tests.php

# 3. Chạy thử nhanh 4 kịch bản AI (/health, /analyze sạch, /analyze mic ồn 15dB, /convert)
.\service-python\.venv\Scripts\python.exe -u service-python\training\demo_all_ai.py

# 4. Đánh giá lại mô hình & sinh 6 bản demo chuyển giai điệu Twinkle Twinkle
.\service-python\.venv\Scripts\python.exe -u service-python\training\evaluate.py
.\service-python\.venv\Scripts\python.exe -u service-python\training\demo_melody_transfer.py
```

---

## 2. Chức năng chính & Kiến trúc hệ thống

### Các nhóm chức năng chính
1. **Nhận dạng nhạc cụ từ nốt đơn (`/?route=search`, `POST /analyze`):** Phân loại 6 họ nhạc cụ (`bass`, `brass`, `guitar`, `keyboard`, `organ`, `string`), ước lượng cao độ MIDI/tên nốt (`pYIN`), trả Top-5 mẫu âm sắc gần nhất kèm cơ chế **Thử lại** giữ nguyên `query_id` và gửi phản hồi chất lượng.
2. **Thu âm trực tiếp ngoài môi trường (Micro trình duyệt):** Thu âm WAV 16kHz trực tiếp bằng Web Audio API; phía Python tự động lọc thông cao `55 Hz`, khử nhiễu phổ Wiener tự thích nghi (kiểm tra `Spectral Flatness` để không làm méo âm sạch), cắt vùng hoạt động (VAD) và cảnh báo khi độ tin cậy thấp.
3. **Chuyển giai điệu bài hát sang họ nhạc cụ khác (`POST /convert`):** Tách chuỗi nốt MIDI từ đoạn giai điệu đơn âm ($\le 30\text{s}$) bằng `pYIN + Median Filter + Spectral Flux Onset Detection`, sau đó tổng hợp lại bằng kho 300 mẫu NSynth của họ đích (`Phase Vocoder Pitch Shift` có cache + đường bao `ADSR` + `Overlap-Add`).
4. **Duyệt kho mẫu & So sánh A/B (`/?route=library`, `/?route=compare`):** Lọc kho mẫu theo họ/cao độ, nghe trực tiếp và phát nối tiếp so sánh Mẫu A → Mẫu B.
5. **Quản trị & Đóng góp (`/?route=contribute`, `/?route=admin`):** Phân quyền Khách / Thành viên / Admin, duyệt đóng góp, quản lý bình luận/phản hồi và đồng bộ chỉ mục tìm kiếm Python (`/api/index/rebuild`).
6. **Trình nghe nhúng độc lập (`/embed/index.html`):** Nhúng qua `<iframe>` vào bất kỳ trang web bên thứ ba nào.

### Kiến trúc hệ thống
```text
[Người dùng / Trình duyệt (Upload / Thu Micro / Nghe A-B / Đổi nhạc cụ)]
        │  HTTP / HTML / JSON
        ▼
[Ứng dụng Web PHP 8.2+ (app-php/)] ◄──► [MySQL & Kho 300 tệp WAV (/storage/library/)]
        │  REST API (Multipart / JSON: /health, /analyze, /convert, /index/rebuild)
        ▼
[Dịch vụ Python FastAPI :8000 (service-python/)]
   ├── Tiền xử lý chống nhiễu: High-pass 55Hz (sosfiltfilt) + Adaptive Wiener + VAD
   ├── Phân loại & Truy xuất: 140 đặc trưng (MFCC, Attack-Sustain, HPSS, Sub-band)
   │                          + ExtraTrees (400 cây) + Cosine Similarity
   └── Chuyển giai điệu:      pYIN + Onset Detection -> NSynth Sample Synthesis + OLA
```

---

## 3. Dữ liệu, Mô hình AI (`nsynth-timbre-v2`) & Kết quả đánh giá

### 3.1. Dữ liệu & Bản quyền
- **Dữ liệu âm thanh:** Tập con **Google Magenta NSynth** (`nsynth-valid` + `nsynth-test`, giấy phép **CC BY 4.0**), dải cao độ MIDI `36–84` (`C2–C6`).
- **6 họ nhạc cụ đơn nguồn thuần nhất:** `bass` (`electronic`), `brass` (`acoustic`), `guitar` (`acoustic`), `keyboard` (`electronic`), `organ` (`electronic`), `string` (`acoustic`).
- **Chia tập Group Split theo `instrument_code` (0 nhạc cụ trùng train/test):**
  - Huấn luyện: **1.440 mẫu sạch** (`25` nhạc cụ) + **720 bản sao giả lập thu micro** (`bandpass 85–7200 Hz` + vang phòng `RT60 60–160 ms` + nhiễu hồng $1/f$ & nhiễu trắng ở SNR `15–26 dB`).
  - Thư viện chuẩn: **300 mẫu** (`50` mẫu/họ lưu tại `app-php/storage/library/` và `database/seed/001_nsynth_seed.sql`).
  - Kiểm thử độc lập: **480 mẫu** từ **6 nhạc cụ hoàn toàn chưa thấy khi train**.

### 3.2. Kết quả thực nghiệm (Nhạc cụ chưa thấy — `480` mẫu test)

| Chỉ số đánh giá | Phòng thu sạch (Clean) | Giả lập thu micro ồn 15 dB + Reverb |
| :--- | :---: | :---: |
| **Accuracy tổng thể** | **76.46%** | **66.46%** |
| **Macro-F1** | **70.93%** | **62.77%** |
| **Top-5 Timbre Retrieval Precision@5** | **60.92%** | **24.58%** |
| **Kiểm chứng 4 tệp mẫu demo bảo vệ** | **PASS 4/4** | — |

- Hiệu năng nổi bật từng họ trên tập sạch: `bass` (**100.0% F1**), `organ` (**99.4% F1**), `guitar` (**81.2% F1**), `keyboard` (**78.7% F1**), `brass` (**66.4% F1**, 100% Recall).
- **Hạn chế ghi nhận:**
  1. Trên tập kiểm thử độc lập, họ **`string`** (1 cây đàn dây lạ trong `nsynth-valid+test`) còn bị nhầm sang **`brass`** do cả hai đều có đặc trưng hài âm ngân kéo dài; hướng cải thiện là bổ sung thêm dữ liệu nhạc cụ dây từ `nsynth-train` hoặc TinySOL.
  2. Tính năng chuyển giai điệu (`pYIN`) tối ưu cho **giai điệu đơn âm / 1 bè chính**; với bản nhạc đa âm có nhiều hợp âm chồng nhau cần nâng cấp bước tách nốt sang mô hình đa âm như Spotify `basic-pitch`.

### 3.3. Tài liệu kỹ thuật chi tiết
- Quy trình huấn luyện AI, chống nhiễu & chuyển giai điệu: [docs/ai-training-guide.md](docs/ai-training-guide.md)
- Báo cáo đánh giá & Ma trận nhầm lẫn chi tiết: [docs/evaluation-report.md](docs/evaluation-report.md)
- Đặc tả hợp đồng API (PHP ↔ Python v2): [docs/api-contract.md](docs/api-contract.md)
- Nguồn dữ liệu & Ghi công bản quyền CC BY 4.0: [docs/licenses-and-sources.md](docs/licenses-and-sources.md)

---

## 4. Ví dụ dùng lại (Trình nghe nhúng `<iframe>` & Bộ mẫu demo)

Nhúng đoạn mã sau vào bất kỳ trang web nào khi PHP đang chạy tại cổng `8083`:
```html
<iframe
  src="http://localhost:8083/embed/index.html"
  title="Trình nhận dạng nhạc cụ nốt đơn"
  style="width: 100%; max-width: 560px; height: 280px; border: 1px solid #cbd5e1; border-radius: 8px;">
</iframe>
```
- **Bộ mẫu demo nhận diện (`data/sample/demo/`):** `case1_1_guitar_C4_guitar_acoustic_014-060-075.wav`, `case1_2_organ_C4_organ_electronic_113-060-075.wav`, `case2_2_guitar_C5_guitar_acoustic_014-072-075.wav`.
- **Bộ mẫu demo chuyển giai điệu (`data/sample/demo/converted/`):** `source_twinkle_melody.wav` cùng 6 bản chuyển đổi sang `guitar`, `organ`, `brass`, `keyboard`, `string`, `bass`.

---

## 5. Cấu trúc thư mục, Giấy phép & Thành viên Nhóm 08

```text
PTPMMNM-KHMT18-01-NHOM-08/
├── app-php/                 # Ứng dụng Web PHP 8.2+, REST API, giao diện, thu micro & widget nhúng
├── data/                    # Dữ liệu mẫu, 4 tệp demo nhận diện & 6 bản demo chuyển giai điệu
├── database/                # Lược đồ MySQL (001_init.sql) & SQL seed 300 mẫu NSynth (6 họ)
├── docs/                    # Tài liệu huấn luyện AI, báo cáo đánh giá, hợp đồng API & bản quyền
├── scripts/                 # Kịch bản tải dữ liệu, cài đặt môi trường & chạy kiểm thử
├── service-python/          # Dịch vụ FastAPI, tiền xử lý chống nhiễu, mô hình ML, chuyển giai điệu & pytest
├── skills/                  # Quy chuẩn phát triển & quy trình Git của nhóm
├── CONTRIBUTING.md          # Quy trình tạo nhánh Git & Pull Request
├── LICENSE                  # Giấy phép mã nguồn mở MIT
└── README.md                # Tài liệu hướng dẫn cài đặt, vận hành và đánh giá
```

- **Giấy phép mã nguồn:** MIT License (xem `LICENSE`).
- **Thư viện mã nguồn mở:** `FastAPI`, `Uvicorn`, `Librosa`, `SciPy`, `SoundFile`, `NumPy`, `Scikit-learn`, `Joblib`, `Pytest`, `PHP 8.2`, `MySQL 8.0`.

| Thành viên | Vai trò & Phần phụ trách chính |
| :--- | :--- |
| **Nguyễn Xong Phi** | Kiến trúc hệ thống, khung dịch vụ Python FastAPI (`service-python/app/`), tích hợp hệ thống |
| **Đoàn Đức Phúc** | Thiết kế CSDL MySQL (`database/`), REST API PHP (`app-php/src/Router.php`, `ApiController.php`, `PythonServiceClient.php`) & kiểm thử API |
| **Nguyễn Đức Khoa** | Dữ liệu NSynth 6 họ, tiền xử lý chống nhiễu micro, 140 đặc trưng, huấn luyện/đánh giá `nsynth-timbre-v2`, thuật toán chuyển giai điệu (`melody_transfer.py`) & nối tích hợp AI vào Web |
| **Lê Quốc Duy** | Giao diện người dùng responsive (`templates/`, `assets/`), widget nhúng (`embed/`) & tài liệu |
