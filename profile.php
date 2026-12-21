<?php
$pageTitle = 'Hồ sơ cá nhân - EduSolve';

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
$sessionUser = currentUser();
$userId = (int)$sessionUser['id'];

$conn = getDbConnection();

$profileMsg = '';
$profileErr = '';
$pwdMsg     = '';
$pwdErr     = '';

// Xử lý form POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $token  = $_POST['csrf_token'] ?? '';

    if (!verifyCsrfToken($token)) {
        if ($action === 'update_profile') {
            $profileErr = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
        } else {
            $pwdErr = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
        }
    } elseif ($action === 'update_profile') {
        // CN04: Cập nhật họ và tên
        $fullName = trim($_POST['full_name'] ?? '');

        if ($fullName === '') {
            $profileErr = 'Họ và tên không được để trống.';
        } elseif (mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 100) {
            $profileErr = 'Họ và tên phải từ 2 đến 100 ký tự.';
        } else {
            $stmt = $conn->prepare("UPDATE Users SET FullName = :name WHERE UserId = :uid");
            $stmt->execute([
                ':name' => $fullName,
                ':uid'  => $userId,
            ]);

            // Đồng bộ lại tên mới trong session
            $_SESSION['user']['full_name'] = $fullName;
            $sessionUser['full_name'] = $fullName;
            $profileMsg = 'Cập nhật hồ sơ thành công!';
        }
    } elseif ($action === 'change_password') {
        // CN05: Đổi mật khẩu
        $currentPwd = $_POST['current_password'] ?? '';
        $newPwd     = $_POST['new_password'] ?? '';
        $confirmPwd = $_POST['confirm_password'] ?? '';

        if ($currentPwd === '' || $newPwd === '' || $confirmPwd === '') {
            $pwdErr = 'Vui lòng nhập đầy đủ các trường mật khẩu.';
        } elseif (strlen($newPwd) < 6) {
            $pwdErr = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
        } elseif ($newPwd !== $confirmPwd) {
            $pwdErr = 'Mật khẩu xác nhận không khớp.';
        } else {
            $stmt = $conn->prepare("SELECT PasswordHash FROM Users WHERE UserId = :uid");
            $stmt->execute([':uid' => $userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || !password_verify($currentPwd, $row['PasswordHash'])) {
                $pwdErr = 'Mật khẩu hiện tại không đúng.';
            } else {
                $newHash = password_hash($newPwd, PASSWORD_DEFAULT);
                $stmtUpdate = $conn->prepare("UPDATE Users SET PasswordHash = :hash WHERE UserId = :uid");
                $stmtUpdate->execute([
                    ':hash' => $newHash,
                    ':uid'  => $userId,
                ]);
                $pwdMsg = 'Đổi mật khẩu thành công!';
            }
        }
    }
}

// Lấy thông tin mới nhất từ DB kèm Level hiện tại
$stmtInfo = $conn->prepare("
    SELECT u.UserId, u.FullName, u.Email, u.Role, u.SolvedCount,
           l.LevelNumber, l.Title AS LevelTitle
    FROM Users u
    LEFT JOIN Levels l ON u.CurrentLevelId = l.LevelId
    WHERE u.UserId = :uid
");
$stmtInfo->execute([':uid' => $userId]);
$userInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC);

if (!$userInfo) {
    logoutUser();
    header('Location: login.php');
    exit;
}

$isAdmin = hasRole('Admin');
$csrf = csrfToken();

require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
    <div class="row">

        <?php require __DIR__ . '/includes/sidebar.php'; ?>

        <section class="col-lg-9 col-md-8">
          <div class="mb-3">
                <h4 class="fw-bold mb-0">
                    <i class="bi bi-person-circle me-2 text-primary"></i>Hồ sơ cá nhân
                </h4>
            </div>

            <!-- Thẻ tóm tắt tài khoản -->
            <div class="card shadow-sm mb-4">
                <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h5 class="fw-bold mb-1"><?= htmlspecialchars($userInfo['FullName'], ENT_QUOTES, 'UTF-8') ?></h5>
                        <div class="text-muted small mb-2"><?= htmlspecialchars($userInfo['Email'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($isAdmin): ?>
                                <span class="badge bg-danger"><i class="bi bi-shield-lock me-1"></i>Admin</span>
                            <?php else: ?>
                                <span class="badge bg-secondary"><i class="bi bi-person me-1"></i><?= htmlspecialchars($userInfo['Role'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                            <span class="badge bg-primary">
                                Level <?= (int)($userInfo['LevelNumber'] ?? 1) ?>: <?= htmlspecialchars($userInfo['LevelTitle'] ?? 'Tân binh', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>
                    <div class="text-md-end">
                        <div class="text-muted small">Tổng bài giải thành công</div>
                        <div class="fs-4 fw-bold text-success"><?= (int)$userInfo['SolvedCount'] ?> bài</div>
                        <a href="levels.php" class="small text-decoration-none">Xem chi tiết cấp độ →</a>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <!-- CN04: Form cập nhật hồ sơ -->
                <div class="col-md-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white fw-bold">
                            <i class="bi bi-pencil-square me-1 text-primary"></i>Cập nhật thông tin
                        </div>
                        <div class="card-body">
                            <?php if ($profileMsg): ?>
                                <div class="alert alert-success py-2 small"><?= htmlspecialchars($profileMsg, ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                            <?php if ($profileErr): ?>
                                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($profileErr, ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>

                            <form method="POST" action="profile.php">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="update_profile">

                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Email (không thể thay đổi)</label>
                                    <input type="email" class="form-control" value="<?= htmlspecialchars($userInfo['Email'], ENT_QUOTES, 'UTF-8') ?>" disabled>
                                </div>

                                <div class="mb-3">
                                    <label for="full_name" class="form-label small fw-semibold">Họ và tên</label>
                                    <input type="text" id="full_name" name="full_name" class="form-control"
                                           value="<?= htmlspecialchars($userInfo['FullName'], ENT_QUOTES, 'UTF-8') ?>"
                                           maxlength="100" required>
                                </div>

                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-save me-1"></i>Lưu thay đổi
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- CN05: Form đổi mật khẩu -->
                <div class="col-md-6">
                    <div class="card shadow-sm h-100">
                        <div class="card-header bg-white fw-bold">
                            <i class="bi bi-key me-1 text-warning"></i>Đổi mật khẩu
                        </div>
                        <div class="card-body">
                            <?php if ($pwdMsg): ?>
                                <div class="alert alert-success py-2 small"><?= htmlspecialchars($pwdMsg, ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                            <?php if ($pwdErr): ?>
                                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($pwdErr, ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>

                            <form method="POST" action="profile.php">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="change_password">

                                <div class="mb-3">
                                    <label for="current_password" class="form-label small fw-semibold">Mật khẩu hiện tại</label>
                                    <input type="password" id="current_password" name="current_password" class="form-control" required>
                                </div>

                                <div class="mb-3">
                                    <label for="new_password" class="form-label small fw-semibold">Mật khẩu mới (tối thiểu 6 ký tự)</label>
                                    <input type="password" id="new_password" name="new_password" class="form-control" minlength="6" required>
                                </div>

                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label small fw-semibold">Xác nhận mật khẩu mới</label>
                                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6" required>
                                </div>

                                <button type="submit" class="btn btn-warning btn-sm">
                                    <i class="bi bi-shield-check me-1"></i>Đổi mật khẩu
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>