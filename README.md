# Hệ thống Tìm kiếm & Nhận dạng Nhạc cụ từ Nốt đơn (Instrument Sound Finder)

Kho lưu trữ Bài tập lớn học phần **Phát triển Phần mềm Mã nguồn mở** — **Nhóm 08 (Lớp KHMT18-01)**.

---

## 1. Giới thiệu & Chức năng chính

**Instrument Sound Finder** là ứng dụng web mã nguồn mở cho phép nhận dạng họ nhạc cụ dựa trên **âm sắc (timbre)** từ một đoạn ghi âm nốt đơn lẻ ($\le 5$ giây) và truy xuất các mẫu âm thanh tương đồng nhất trong thư viện.

### Đối tượng người dùng
* **Người học nhạc / Người biên soạn âm thanh:** Tải lên một nốt nhạc đơn lẻ để nhận diện họ nhạc cụ, nghe đối chiếu trực tiếp hai âm mẫu (A → B) và lọc kho mẫu theo họ nhạc cụ hoặc cao độ MIDI.
* **Người phụ trách thư viện âm thanh (Quản trị viên):** Thêm mẫu âm mới, chỉnh sửa nhãn họ/cao độ, công bố hoặc gỡ mẫu khỏi hệ thống tìm kiếm và theo dõi phản hồi từ người dùng.
* **Nhà phát triển bên thứ ba:** Nhúng trực tiếp trình nhận dạng và nghe thử nốt đơn vào trang web khác thông qua `<iframe>`.

### Năm nhóm chức năng chính
1. **Quản lý thư viện âm thanh (`/?page=admin`):** Nhập mẫu âm mới (`.wav`, `.mp3`, `.ogg`, `.flac`), gán nhãn họ nhạc cụ, cao độ MIDI, nguồn và giấy phép; chỉnh sửa nhãn, chuyển trạng thái `published` / `unpublished` và đồng bộ tức thì chỉ mục tìm kiếm sang dịch vụ Python.
2. **Duyệt và nghe kho mẫu (`/?page=browse`):** Lọc danh sách mẫu theo họ nhạc cụ và cao độ MIDI, xem thông tin nguồn/giấy phép, chọn 2 mẫu bất kỳ (Mẫu A và Mẫu B) để nghe từng mẫu hoặc phát nối tiếp so sánh.
3. **Tìm và nhận dạng từ một nốt (`/?page=search`):** Kiểm tra hợp lệ tệp âm thanh ($\le 5$ giây, khai báo điều kiện sử dụng), gọi dịch vụ Python phân loại họ nhạc cụ và trả về Top-5 mẫu âm sắc gần nhất kèm cơ chế **Thử lại** chống trùng bản ghi khi dịch vụ gián đoạn.
4. **Xem chi tiết kết quả & Phản hồi:** Nghe thử các mẫu gợi ý, lọc kết quả theo họ nhạc cụ, xem độ tương đồng, thông tin ghi công và gửi phản hồi khi kết quả chưa phù hợp (lưu kèm `query_id` và `sample_id`).
5. **Trình nghe nhúng độc lập (`/embed/index.html`):** Widget gọn nhẹ nhúng qua `<iframe>` cho phép gửi một nốt đơn và phát trực tiếp các âm mẫu tương đồng trả về.

### Kiến trúc hệ thống
```text
[Người dùng / Trình duyệt]
        │  HTTP / HTML / JSON
        ▼
[Ứng dụng Web PHP 8.2+] ◄──── SQL (PDO) ────► [CSDL MySQL 8.0 & Kho tệp WAV]
        │  REST API (JSON / Multipart)
        ▼
[Dịch vụ Python FastAPI] ──► Librosa (104 đặc trưng) + ExtraTrees + Cosine Similarity
```

---

## 2. Môi trường thử nghiệm & Yêu cầu phần mềm

Hệ thống đã được cài đặt và kiểm thử ổn định trên hai môi trường:
* **Máy thử nghiệm 1 (Windows):** Windows 11, CPU Intel Core i5/i7, RAM 8–16 GB; PHP `8.2.x` (XAMPP), Python `3.12`, MySQL `8.0` / MariaDB `10.4+`.
* **Máy thử nghiệm 2 (Linux):** Ubuntu `22.04` / `24.04` LTS; PHP `8.2+` (`php-cli`, `php-mysql`, `php-curl`), Python `3.10+` (`python3-venv`, `libsndfile1`), MySQL Server `8.0+`.

---

## 3. Hướng dẫn Cài đặt & Chạy ứng dụng

### Bước 1: Tải mã nguồn và tạo tệp cấu hình `.env`
```bash
git clone https://github.com/phinguyen05/PTPMMNM-KHMT18-01-NHOM-08.git
cd PTPMMNM-KHMT18-01-NHOM-08
cp .env.example .env
```
Mở tệp `.env` và điều chỉnh thông số kết nối MySQL phù hợp với máy của bạn (`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`).

### Bước 2: Cài đặt thư viện Python và huấn luyện mô hình

* **Trên Windows (PowerShell):**
  ```powershell
  python -m venv service-python\.venv
  .\service-python\.venv\Scripts\Activate.ps1
  pip install --upgrade pip
  pip install -r service-python\requirements.txt

  # Tải tập con NSynth (nếu chưa có data/raw), chia tập và huấn luyện mô hình
  if (-not (Test-Path "data\raw\nsynth-test\examples.json")) { python scripts\download_data.py }
  python service-python\training\split_dataset.py
  python service-python\training\train.py
  ```

* **Trên Ubuntu / Linux:**
  ```bash
  sudo apt update
  sudo apt install -y php-cli php-mysql php-curl php-mbstring mysql-server python3-venv libsndfile1
  chmod +x scripts/*.sh
  ./scripts/setup.sh

  source service-python/.venv/bin/activate
  [ -f data/raw/nsynth-test/examples.json ] || python scripts/download_data.py
  python service-python/training/split_dataset.py
  python service-python/training/train.py
  ```

### Bước 3: Khởi tạo cơ sở dữ liệu MySQL và nạp 200 mẫu NSynth

* **Trên Windows (PowerShell — đảm bảo MySQL trong XAMPP đang chạy ở cổng `3306`):**
  ```powershell
  C:\xampp\mysql\bin\mysql.exe -u root < database\migrations\001_init.sql
  C:\xampp\mysql\bin\mysql.exe -u root instrument_sound_finder < database\seed\001_nsynth_seed.sql
  ```

* **Trên Ubuntu / Linux:**
  ```bash
  ./scripts/import_nsynth.sh
  ```

### Bước 4: Khởi chạy ứng dụng (2 cửa sổ Terminal)

* **Terminal 1 — Dịch vụ Python FastAPI (`http://127.0.0.1:8000`):**
  ```powershell
  cd service-python
  .\.venv\Scripts\Activate.ps1   # Trên Linux dùng: source .venv/bin/activate
  uvicorn app.main:app --host 127.0.0.1 --port 8000 --reload
  ```

* **Terminal 2 — Máy chủ Web PHP (`http://127.0.0.1:8080`):**
  ```powershell
  cd app-php\public
  C:\xampp\php\php.exe -S 127.0.0.1:8080 index.php   # Trên Linux dùng: php -S 127.0.0.1:8080 index.php
  ```

* **Đường dẫn truy cập trên trình duyệt:**
  * Kiểm tra trạng thái liên dịch vụ: `http://127.0.0.1:8080/api/health`
  * Nhận dạng nốt đơn: `http://127.0.0.1:8080/?page=search`
  * Duyệt & so sánh kho mẫu: `http://127.0.0.1:8080/?page=browse`
  * Quản trị thư viện: `http://127.0.0.1:8080/?page=admin`
  * Trang minh họa nhúng iframe: `http://127.0.0.1:8080/embed/demo-host.html`

### Bước 5: Chạy kiểm thử tự động
```powershell
cd service-python
.\.venv\Scripts\python.exe -m pytest -v   # Trên Linux có thể chạy: ./scripts/run_tests.sh
```

---

## 4. Dữ liệu, Mô hình & Đánh giá hiệu năng

### 4.1. Nguồn dữ liệu, thư viện bên thứ ba và giấy phép
* **Dữ liệu âm thanh:** Tập con trích xuất từ **Google Magenta NSynth Dataset** (`nsynth-test`, phiên bản v2.3.3), phát hành theo giấy phép **Creative Commons Attribution 4.0 International (CC BY 4.0)**.
  * Gồm **4 họ nhạc cụ** (`brass`, `guitar`, `organ`, `string`) trong dải cao độ MIDI `36–84` (C2–C6).
  * Phân chia tách biệt theo mã nhạc cụ (`instrument_code`, không rò rỉ nhạc cụ giữa các tập): **1.040 mẫu** huấn luyện (16 nhạc cụ), **200 mẫu** thư viện chuẩn (50 mẫu/họ lưu tại `app-php/storage/library/`) và **360 mẫu** kiểm thử độc lập (6 nhạc cụ chưa từng xuất hiện khi huấn luyện).
* **Thư viện mã nguồn mở sử dụng:**
  * Python: `FastAPI` (MIT), `Uvicorn` (BSD-3-Clause), `Librosa` (ISC), `SoundFile` (BSD-3-Clause), `NumPy` (BSD-3-Clause), `Scikit-learn` (BSD-3-Clause), `Joblib` (BSD-3-Clause), `Pytest` (MIT).
  * PHP & CSDL: `PHP 8.2` (PHP License 3.01), `MySQL 8.0` / `MariaDB` (GPLv2).
* **Giấy phép dự án:** Mã nguồn của nhóm được phát hành theo giấy phép **MIT** (xem tệp `LICENSE` và chi tiết ghi công tại `docs/licenses-and-sources.md`).

### 4.2. Đặc trưng âm sắc & Mô hình học máy
* **Tiền xử lý:** Tín hiệu đầu vào được chuyển về âm thanh đơn kênh (`mono`), tần số lấy mẫu `16.000 Hz`, kiểm tra độ dài tối đa `5` giây.
* **Trích xuất 104 đặc trưng âm sắc (`librosa`):** 20 hệ số MFCC (mean & std), 20 hệ số Delta MFCC (mean & std), Spectral Centroid, Spectral Bandwidth, Spectral Rolloff, Spectral Flatness, 7 dải Spectral Contrast và Zero Crossing Rate.
* **Phân loại & Tìm kiếm tương đồng:** Chuẩn hóa bằng `StandardScaler`, phân loại họ nhạc cụ bằng `ExtraTreesClassifier(n_estimators=300)` và xếp hạng Top-K mẫu gần nhất bằng độ đo **Cosine Similarity** trên không gian vector đặc trưng đã chuẩn hóa.

### 4.3. Kết quả thực nghiệm & Hạn chế hiện tại
* **Kết quả kiểm chứng chéo 4-fold theo mã nhạc cụ (1.040 mẫu train):** Accuracy `69.62%`, Macro-F1 `64.61%`.
* **Kết quả trên tập kiểm thử nhạc cụ mới (360 mẫu test):**
  * **Accuracy tổng thể:** `81.94%`
  * **Macro-F1:** `81.91%`
  * **Precision@5 (truy xuất mẫu cùng họ trong Top-5):** `68.67%`
* **Trường hợp hệ thống còn xử lý sai:** Trên tập kiểm thử độc lập, họ **`string`** (nhạc cụ dây) còn bị phân loại nhầm sang **`guitar`** ở `31/90` mẫu (chủ yếu ở các nốt thuộc dải cao độ trầm C2–G3) và họ **`organ`** nhầm sang **`guitar`** ở `19/90` mẫu. Nguyên nhân là ở quãng trầm, đường bao phổ hài âm (harmonic envelope) và phân bố năng lượng MFCC của các mẫu dây trầm có độ chồng lấp cao với tiếng đàn guitar gảy đơn âm.

---

## 5. Ví dụ dùng lại (Trình nghe nhúng & Nốt mẫu)

Dự án cung cấp sẵn trình nghe nhúng độc lập và bộ nốt mẫu để các nhóm/ứng dụng khác có thể tái sử dụng ngay:

* **Tệp trình nghe nhúng:** `app-php/public/embed/index.html` (kèm trang minh họa tích hợp `app-php/public/embed/demo-host.html`).
* **Hai nốt mẫu kiểm chứng đi kèm (`data/sample/demo/`):**
  1. `data/sample/demo/case1_1_guitar_C4_guitar_acoustic_021-060-075.wav` (Nốt Đô C4 — Họ `guitar`)
  2. `data/sample/demo/case1_2_organ_C4_organ_electronic_028-060-075.wav` (Nốt Đô C4 — Họ `organ`)

### Cách tích hợp vào trang web khác
Nhúng đoạn mã HTML sau vào bất kỳ trang web nào khi dịch vụ PHP đang chạy tại cổng `8080`:

```html
<iframe
  src="http://127.0.0.1:8080/embed/index.html"
  title="Trình nhận dạng nhạc cụ nốt đơn"
  style="width: 100%; max-width: 560px; height: 280px; border: 1px solid #cbd5e1; border-radius: 8px;">
</iframe>
```

**Quy trình thử nghiệm dùng lại:**
1. Mở trang `http://127.0.0.1:8080/embed/demo-host.html` (hoặc trang HTML có nhúng đoạn `<iframe>` trên).
2. Trong khung nhúng, bấm chọn tệp `case1_1_guitar_C4_guitar_acoustic_021-060-075.wav` rồi nhấn **Gửi mẫu**.
3. Khung nhúng gọi API `POST /api/analyze`, hiển thị họ nhạc cụ dự đoán (`guitar`), liệt kê danh sách mẫu gần nhất và cho phép nhấn **Phát: `<tên mẫu>`** để nghe trực tiếp âm thanh kết quả.

---

## 6. Cấu trúc thư mục & Thành viên Nhóm 08

```text
PTPMMNM-KHMT18-01-NHOM-08/
├── app-php/                 # Ứng dụng Web PHP 8.2+, REST API, giao diện & widget nhúng
├── data/                    # Dữ liệu mẫu thư viện và 4 tệp .wav phục vụ Ca Demo bảo vệ
├── database/                # Lược đồ MySQL (001_init.sql) và dữ liệu khởi tạo 200 mẫu NSynth
├── docs/                    # Đặc tả hợp đồng API, báo cáo đánh giá mô hình & bản quyền dữ liệu
├── scripts/                 # Kịch bản cài đặt môi trường, nạp CSDL và chạy kiểm thử tự động
├── service-python/          # Dịch vụ FastAPI, trích xuất đặc trưng Librosa, mô hình ML & pytest
├── skills/                  # Thư viện Agent Skills chuẩn hóa quy tắc phát triển của nhóm
├── CONTRIBUTING.md          # Quy trình tạo Issue, nhánh Git và Pull Request
├── LICENSE                  # Giấy phép mã nguồn mở MIT
└── README.md                # Tài liệu hướng dẫn cài đặt, vận hành và dùng lại
```

| Thành viên | Vai trò & Phần phụ trách chính |
| :--- | :--- |
| **Nguyễn Xong Phi** | Kiến trúc hệ thống, dịch vụ Python FastAPI (`service-python/app/`), ghép nối tích hợp |
| **Đoàn Đức Phúc** | Thiết kế CSDL MySQL (`database/`), Backend PHP (`app-php/src/`) & kiểm thử API |
| **Nguyễn Đức Khoa** | Xử lý tập dữ liệu NSynth, trích xuất đặc trưng, huấn luyện & đánh giá mô hình ML (`training/`) |
| **Lê Quốc Duy** | Giao diện người dùng responsive (`templates/`, `assets/`), widget nhúng (`embed/`) & tài liệu |