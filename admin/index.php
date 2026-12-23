<?php
// admin/index.php - Trang tổng quan Quản trị viên (CN24)
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireRole('Admin');
$pdo = getDbConnection();

// Thống kê nhanh 6 chỉ số chính
$stats = [
    'users'     => (int)$pdo->query('SELECT COUNT(*) FROM Users')->fetchColumn(),
    'subjects'  => (int)$pdo->query('SELECT COUNT(*) FROM Subjects')->fetchColumn(),
    'questions' => (int)$pdo->query('SELECT COUNT(*) FROM Questions')->fetchColumn(),
    'answers'   => (int)$pdo->query('SELECT COUNT(*) FROM Answers')->fetchColumn(),
    'reports'   => (int)$pdo->query("SELECT COUNT(*) FROM Reports WHERE Status = 'Pending'")->fetchColumn(),
    'ai_logs'   => (int)$pdo->query('SELECT COUNT(*) FROM AIInteractions')->fetchColumn(),
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản trị hệ thống - EduSolve</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="index.php">EduSolve Admin</a>
        <div class="navbar-nav me-auto">
            <a class="nav-link active" href="index.php">Tổng quan</a>
            <a class="nav-link" href="users.php">Tài khoản</a>
            <a class="nav-link" href="subjects.php">Môn học</a>
            <a class="nav-link" href="../index.php">Về trang chủ</a>
        </div>
        <span class="navbar-text text-white me-3">
            <?= htmlspecialchars(currentUser()['full_name'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?>
        </span>
        <a class="btn btn-outline-light btn-sm" href="../logout.php">Đăng xuất</a>
    </div>
</nav>

<div class="container py-4">
    <h3 class="mb-4">Tổng quan hệ thống (Admin Dashboard)</h3>
    <div class="row g-3">
        <div class="col-md-4 col-lg-2">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Người dùng</h6>
                    <h3><?= $stats['users'] ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-lg-2">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Môn học</h6>
                    <h3><?= $stats['subjects'] ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-lg-2">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Câu hỏi</h6>
                    <h3><?= $stats['questions'] ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-lg-2">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Lời giải</h6>
                    <h3><?= $stats['answers'] ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-lg-2">
            <div class="card text-center shadow-sm border-warning">
                <div class="card-body">
                    <h6 class="text-muted">Báo cáo chờ</h6>
                    <h3 class="text-warning"><?= $stats['reports'] ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-lg-2">
            <div class="card text-center shadow-sm">
                <div class="card-body">
                    <h6 class="text-muted">Lượt AI</h6>
                    <h3><?= $stats['ai_logs'] ?></h3>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>