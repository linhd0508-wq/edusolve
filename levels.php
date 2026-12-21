<?php
$pageTitle = 'Cấp độ & Danh hiệu - EduSolve';

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/level_functions.php';

$conn = getDbConnection();

// Lấy user_id từ URL nếu có, không thì lấy từ tài khoản đang đăng nhập
$currentUser = currentUser();
if (isset($_GET['user_id']) && (int)$_GET['user_id'] > 0) {
    $userId = (int)$_GET['user_id'];
} elseif ($currentUser) {
    $userId = (int)($currentUser['id'] ?? $currentUser['UserId'] ?? 0);
} else {
    header('Location: login.php');
    exit;
}

// Thông tin người dùng hiện tại từ bảng Users và Levels (dùng LEFT JOIN tránh lỗi khi NULL)
$stmtUser = $conn->prepare("
    SELECT u.UserId, u.FullName, u.SolvedCount, u.CurrentLevelId,
           l.LevelNumber, l.Title AS LevelTitle
    FROM Users u
    LEFT JOIN Levels l ON u.CurrentLevelId = l.LevelId
    WHERE u.UserId = :uid
");
$stmtUser->execute([':uid' => $userId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    require_once __DIR__ . '/includes/header.php';
    echo '<main class="container py-4"><div class="alert alert-danger">Không tìm thấy người dùng có ID = ' . (int)$userId . '</div></main>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Danh sách toàn bộ 10 cấp độ từ bảng Levels
$stmtLevels = $conn->query("SELECT * FROM Levels ORDER BY LevelNumber ASC");
$levels = $stmtLevels->fetchAll(PDO::FETCH_ASSOC);

$totalSolved = (int)$user['SolvedCount'];
$currentLevelNum = (int)($user['LevelNumber'] ?? 1);
$currentLevelTitle = $user['LevelTitle'] ?? 'Tân binh';
$currentColor = getLevelBadgeColor($currentLevelNum);

// Tính cấp độ tiếp theo
$nextLevel = null;
foreach ($levels as $lvl) {
    if ((int)$lvl['RequiredSolvedCount'] > $totalSolved) {
        $nextLevel = $lvl;
        break;
    }
}

$maxPosts = 200; // Mốc cao nhất: Huyền thoại tri thức (200 bài)

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .level-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
    }
    .level-badge {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 1rem;
        flex-shrink: 0;
    }
    .progress-track {
        height: 8px;
        background-color: #f1f5f9;
        border-radius: 999px;
        overflow: hidden;
    }
    .progress-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.4s ease;
    }
    .current-row {
        background-color: #f8fafc;
        border-radius: 12px;
        border: 1px dashed #cbd5e1;
    }
</style>

<main class="container py-4">
    <div class="row">

        <?php require __DIR__ . '/includes/sidebar.php'; ?>

        <section class="col-lg-9 col-md-8">
            <!-- Thẻ tóm tắt thành tích cá nhân -->
            <div class="level-card p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <p class="text-muted mb-1 small text-uppercase fw-semibold">Thành tích của bạn</p>
                        <h3 class="fw-bold mb-1"><?= htmlspecialchars($user['FullName']) ?></h3>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge rounded-pill px-3 py-2" style="background-color: <?= $currentColor ?>;">
                                Cấp <?= $currentLevelNum ?>: <?= htmlspecialchars($currentLevelTitle) ?>
                            </span>
                            <span class="text-secondary fw-semibold">
                                <i class="bi bi-check-circle-fill text-success me-1"></i><?= $totalSolved ?> bài giải thành công
                            </span>
                        </div>
                    </div>
                    <div class="text-md-end">
                        <?php if ($nextLevel): ?>
                            <div class="small text-muted">Cấp tiếp theo: <strong><?= htmlspecialchars($nextLevel['Title']) ?></strong></div>
                            <div class="fs-5 fw-bold text-primary mb-2">
                                Còn <?= (int)$nextLevel['RequiredSolvedCount'] - $totalSolved ?> bài nữa
                            </div>
                        <?php else: ?>
                            <div class="mb-2">
                                <span class="badge bg-warning text-dark fs-6 px-3 py-2">
                                    <i class="bi bi-trophy-fill me-1"></i>Đã đạt cấp cao nhất!
                                </span>
                            </div>
                        <?php endif; ?>
                        <a href="level_history.php?user_id=<?= $userId ?>" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-clock-history me-1"></i>Xem lịch sử thăng cấp
                        </a>
                    </div>
                </div>
            </div>

            <!-- Danh sách 10 cấp độ danh hiệu -->
            <div class="level-card p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <h5 class="fw-bold mb-0">
                        <i class="bi bi-bar-chart-steps me-2 text-primary"></i>Hệ thống 10 cấp độ danh hiệu
                    </h5>
                    <span class="text-muted small">Tính theo số bài giải thành công</span>
                </div>

                <div class="d-flex flex-column gap-3">
                    <?php foreach ($levels as $lvl):
                        $lvlNum = (int)$lvl['LevelNumber'];
                        $minPosts = (int)$lvl['RequiredSolvedCount'];
                        $color = getLevelBadgeColor($lvlNum);
                        $isCurrent = ($lvlNum === $currentLevelNum);
                        $isReached = ($totalSolved >= $minPosts);

                        // Thanh độ dài mô phỏng đúng tỷ lệ mốc 0 -> 200 bài
                        $barPercent = ($minPosts === 0) ? 0 : min(100, round(($minPosts / $maxPosts) * 100));
                        $bgLight = $color . '20';
                    ?>
                    <div class="d-flex align-items-center gap-3 p-2 <?= $isCurrent ? 'current-row' : '' ?>">
                        <div class="level-badge" style="background-color: <?= $bgLight ?>; color: <?= $color ?>;">
                            <?= $lvlNum ?>
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-semibold <?= $isReached ? 'text-dark' : 'text-muted' ?>">
                                    <?= htmlspecialchars($lvl['Title']) ?>
                                    <?php if ($isCurrent): ?>
                                        <span class="badge bg-primary ms-2" style="font-size: 0.7rem;">Hiện tại</span>
                                    <?php elseif ($isReached): ?>
                                        <i class="bi bi-check-lg text-success ms-1"></i>
                                    <?php endif; ?>
                                </span>
                                <span class="fw-semibold small <?= $isReached ? 'text-dark' : 'text-muted' ?>">
                                    <?= $minPosts ?> bài
                                </span>
                            </div>
                            <div class="progress-track">
                                <div class="progress-fill" style="width: <?= $barPercent ?>%; background-color: <?= $color ?>;"></div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>