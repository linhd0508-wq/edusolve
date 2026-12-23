<?php
// admin/users.php - Quản lý tài khoản (CN25)
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

requireRole('Admin');
$pdo = getDbConnection();
$message = '';

// Xử lý khóa / mở khóa tài khoản
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    $userId = (int)($_POST['user_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $myId   = (int)(currentUser()['id'] ?? 0);

    if ($userId > 0 && $userId !== $myId) {
        if ($action === 'lock') {
            $stmt = $pdo->prepare('UPDATE Users SET IsActive = 0 WHERE UserId = :id');
            $stmt->execute([':id' => $userId]);
            $message = 'Đã khóa tài khoản.';
        } elseif ($action === 'unlock') {
            $stmt = $pdo->prepare('UPDATE Users SET IsActive = 1 WHERE UserId = :id');
            $stmt->execute([':id' => $userId]);
            $message = 'Đã mở khóa tài khoản.';
        }
    }
}

$users = $pdo->query('
    SELECT u.UserId, u.FullName, u.Email, u.Role, u.SolvedCount, u.IsActive, u.CreatedAt, l.Title AS LevelTitle
    FROM Users u
    LEFT JOIN Levels l ON u.CurrentLevelId = l.LevelId
    ORDER BY u.UserId ASC
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý tài khoản - EduSolve Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container">
        <a class="navbar-brand" href="index.php">EduSolve Admin</a>
        <div class="navbar-nav me-auto">
            <a class="nav-link" href="index.php">Tổng quan</a>
            <a class="nav-link active" href="users.php">Tài khoản</a>
            <a class="nav-link" href="subjects.php">Môn học</a>
            <a class="nav-link" href="../index.php">Về trang chủ</a>
        </div>
        <a class="btn btn-outline-light btn-sm" href="../logout.php">Đăng xuất</a>
    </div>
</nav>

<div class="container py-4">
    <h3 class="mb-3">Quản lý tài khoản người dùng</h3>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Họ tên</th>
                        <th>Email</th>
                        <th>Vai trò</th>
                        <th>Cấp độ</th>
                        <th>Bài giải</th>
                        <th>Trạng thái</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= (int)$u['UserId'] ?></td>
                        <td><?= htmlspecialchars($u['FullName'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($u['Email'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge bg-<?= $u['Role'] === 'Admin' ? 'danger' : 'primary' ?>"><?= htmlspecialchars($u['Role'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td><?= htmlspecialchars($u['LevelTitle'] ?? 'Tân binh', ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= (int)$u['SolvedCount'] ?></td>
                        <td>
                            <?php if ((int)$u['IsActive'] === 1): ?>
                                <span class="badge bg-success">Hoạt động</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Đã khóa</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ((int)$u['UserId'] !== (int)(currentUser()['id'] ?? 0)): ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['UserId'] ?>">
                                    <?php if ((int)$u['IsActive'] === 1): ?>
                                        <button type="submit" name="action" value="lock" class="btn btn-sm btn-outline-danger">Khóa</button>
                                    <?php else: ?>
                                        <button type="submit" name="action" value="unlock" class="btn btn-sm btn-outline-success">Mở khóa</button>
                                    <?php endif; ?>
                                </form>
                            <?php else: ?>
                                <small class="text-muted">Tài khoản hiện tại</small>
                            <?php endif; ?>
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