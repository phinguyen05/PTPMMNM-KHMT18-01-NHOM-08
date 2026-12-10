<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'Phân loại Nhạc cụ') ?></title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <header class="topbar">
        <div class="wrap topbar-flex">
            <a class="logo" href="/?page=search">🎵 Nhạc Cụ AI</a>
            <nav class="nav-links" aria-label="Điều hướng">
                <a href="/?page=search" class="<?= ($page ?? '') === 'search' ? 'active' : '' ?>">Nhận dạng nốt đơn</a>
                <a href="/?page=browse" class="<?= ($page ?? '') === 'browse' ? 'active' : '' ?>">Duyệt & So sánh</a>
                <a href="/?page=admin" class="<?= ($page ?? '') === 'admin' ? 'active' : '' ?>">Quản trị thư viện</a>
                <a href="/embed/demo-host.html" target="_blank">Embed Demo</a>
            </nav>
        </div>
    </header>

    <div class="wrap">
        <div id="audio-status" class="banner banner-info" role="status" aria-live="polite">
            Trạng thái: Chưa phát mẫu âm thanh nào. (Dùng Tab để di chuyển, Enter/Space để kích hoạt)
        </div>
        <div id="audio-error" class="banner banner-error hidden" role="alert" aria-live="assertive"></div>
    </div>

    <audio id="player" preload="none"></audio>

    <main class="wrap page-body">
        <?php include __DIR__ . '/' . ($page ?? 'search') . '.php'; ?>
    </main>

    <script src="/assets/js/app.js"></script>
</body>
</html>