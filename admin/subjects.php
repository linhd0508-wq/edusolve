<?php
// admin/subjects.php - Quản lý môn học (CN28)
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireRole('Admin');
$pdo = getDbConnection();
$error = '';
$success = '';

// Thêm môn học mới
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = trim((string)($_POST['subject_name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($name === '') {
            $error = 'Vui lòng nhập tên môn học.';
        } else {
            try {
                $stmt = $pdo->prepare('INSERT INTO Subjects (SubjectName, Description) VALUES (:name, :desc)');
                $stmt->execute([':name' => $name, ':desc' => $desc !== '' ? $desc : null]);
                $success = 'Đã thêm môn học mới.';
            } catch (PDOException $e) {
                $error = 'Môn học này đã tồn tại hoặc không thể thêm.';
            }
        }
    } elseif ($action === 'delete') {
        $subjectId = (int)($_POST['subject_id'] ?? 0);
        if ($subjectId > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM Subjects WHERE SubjectId = :id');
                $stmt->execute([':id' => $subjectId]);
                $success = 'Đã xóa môn học.';
            } catch (PDOException $e) {
                $error = 'Không thể xóa môn học vì đang có câu hỏi thuộc môn này.';
            }
        }
    }
}

$subjects = $pdo->query('
    SELECT s.SubjectId, s.SubjectName, s.Description, s.CreatedAt,
           (SELECT COUNT(*) FROM Questions q WHERE q.SubjectId = s.SubjectId) AS QuestionCount
    FROM Subjects s
    ORDER BY s.SubjectId ASC
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý môn học - EduSolve Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="index.php">EduSolve Admin</a>
        <div class="navbar-nav me-auto">
            <a class="nav-link" href="index.php">Tổng quan</a>
            <a class="nav-link" href="users.php">Tài khoản</a>
            <a class="nav-link active" href="subjects.php">Môn học</a>
            <a class="nav-link" href="../index.php">Về trang chủ</a>
        </div>
        <a class="btn btn-outline-light btn-sm" href="../logout.php">Đăng xuất</a>
    </div>
</nav>

<div class="container py-4">
    <h3 class="mb-3">Quản lý môn học</h3>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <!-- Form thêm môn học -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <h5 class="card-title mb-3">Thêm môn học mới</h5>
            <form method="POST" class="row g-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="add">
                <div class="col-md-4">
                    <input type="text" name="subject_name" class="form-control" placeholder="Tên môn học (vd: Vật lý)" required>
                </div>
                <div class="col-md-6">
                    <input type="text" name="description" class="form-control" placeholder="Mô tả ngắn (không bắt buộc)">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Thêm</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Danh sách môn học -->
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Tên môn học</th>
                        <th>Mô tả</th>
                        <th>Số câu hỏi</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($subjects as $s): ?>
                    <tr>
                        <td><?= (int)$s['SubjectId'] ?></td>
                        <td><strong><?= htmlspecialchars($s['SubjectName'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                        <td><?= htmlspecialchars($s['Description'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int)$s['QuestionCount'] ?></td>
                        <td>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Xóa môn học này?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="subject_id" value="<?= (int)$s['SubjectId'] ?>">
                                <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger" <?= (int)$s['QuestionCount'] > 0 ? 'disabled' : '' ?>>
                                    Xóa
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>