<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

requireLogin('login.php');

$pageTitle = 'Đặt câu hỏi - EduSolve';
$user = currentUser();

$subjects = [];
$error = '';
$title = '';
$content = '';
$subjectId = 0;
$imagePath = null;
$savedImage = null;
$inserted = false;

try {
    $pdo = getDbConnection();

    $subjects = $pdo->query(
        "SELECT SubjectId, SubjectName
         FROM dbo.Subjects
         ORDER BY SubjectName"
    )->fetchAll(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $title = trim((string) ($_POST['title'] ?? ''));
        $content = trim((string) ($_POST['content'] ?? ''));
        $subjectId = (int) ($_POST['subject'] ?? 0);

        $validSubjects = array_map(
            'intval',
            array_column($subjects, 'SubjectId')
        );

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

            $error = 'Phiên gửi biểu mẫu không hợp lệ.';

        } elseif ($title === '' || $content === '') {

            $error = 'Vui lòng nhập đầy đủ nội dung.';

        } elseif (!in_array($subjectId, $validSubjects, true)) {

            $error = 'Vui lòng chọn môn học hợp lệ.';

        } else {

            $file = $_FILES['image'] ?? null;
            if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                    $error = 'Tải ảnh thất bại. Vui lòng chọn lại ảnh.';
                } elseif ($file['size'] > 2 * 1024 * 1024 || $file['size'] <= 0) {
                    $error = 'Ảnh phải có dung lượng tối đa 2 MB.';
                } else {
                    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                    $info = @getimagesize($file['tmp_name']);
                    if (!isset($types[$mime]) || !$info || $info['mime'] !== $mime || $info[0] > 6000 || $info[1] > 6000) {
                        $error = 'Chỉ nhận ảnh JPG, PNG, WEBP hợp lệ, tối đa 6000 x 6000 pixel.';
                    } else {
                        $dir = __DIR__ . '/uploads/questions';
                        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                            throw new RuntimeException('Cannot create upload directory');
                        }
                        $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
                        $destination = $dir . '/' . $name;
                        if (!move_uploaded_file($file['tmp_name'], $destination)) {
                            throw new RuntimeException('Cannot save image');
                        }
                        $savedImage = $destination;
                        $imagePath = 'uploads/questions/' . $name;
                    }
                }
            }
            if ($error === '') {
            $stmt = $pdo->prepare(
                "INSERT INTO dbo.Questions
                    (UserId, SubjectId, Title, Content, ImagePath, Status, CreatedAt)
                 OUTPUT INSERTED.QuestionId
                 VALUES (?, ?, ?, ?, ?, 'Open', SYSDATETIME())"
            );

            $stmt->execute([
                $user['id'],
                $subjectId,
                $title,
                $content,
                $imagePath
            ]);

            $inserted = true;
            $questionId = (int) $stmt->fetchColumn();

            header('Location: question_detail.php?id=' . $questionId);
            exit;
            }
        }
    }

} catch (Throwable $e) {

    if (!$inserted && $savedImage !== null && is_file($savedImage)) {
        @unlink($savedImage);
    }
    error_log($e->getMessage());
    $error = 'Không thể xử lý câu hỏi. Vui lòng thử lại.';

}

require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
    <div class="row">

        <?php require __DIR__ . '/includes/sidebar.php'; ?>

        <section class="col-lg-9 col-md-8">

            <h2 class="fw-bold">Đặt câu hỏi</h2>

            <p class="text-muted mb-4">
                Chia sẻ thắc mắc cùng cộng đồng EduSolve.
            </p>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <div class="card-body p-4">

                    <form method="POST" action="ask.php" enctype="multipart/form-data">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars(csrfToken()) ?>">

                        <div class="mb-4">

                            <label class="form-label fw-bold">
                                Tiêu đề câu hỏi *
                            </label>

                            <input type="text"
                                   name="title"
                                   class="form-control"
                                   placeholder="Nhập tiêu đề câu hỏi"
                                   value="<?= htmlspecialchars($title) ?>"
                                   required>

                        </div>

                        <div class="mb-4">

                            <label class="form-label fw-bold">
                                Môn học *
                            </label>

                            <select name="subject"
                                    class="form-select"
                                    required>

                                <option value="">
                                    -- Chọn môn học --
                                </option>

                                <?php foreach ($subjects as $subject): ?>

                                    <option
                                        value="<?= (int) $subject['SubjectId'] ?>"
                                        <?= $subjectId === (int) $subject['SubjectId'] ? 'selected' : '' ?>>

                                        <?= htmlspecialchars($subject['SubjectName']) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="mb-4">

                            <label class="form-label fw-bold">
                                Nội dung câu hỏi *
                            </label>

                            <textarea name="content"
                                      class="form-control"
                                      rows="8"
                                      placeholder="Mô tả chi tiết câu hỏi..."
                                      required><?= htmlspecialchars($content) ?></textarea>

                            <div class="form-text">
                                Hỗ trợ công thức toán học bằng LaTeX.
                            </div>

                        </div>

                        <div class="mb-4">
                            <label for="image" class="form-label fw-bold">Hình ảnh bài tập (không bắt buộc)</label>
                            <input id="image" type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                            <div class="form-text">JPG, PNG, WEBP; tối đa 2 MB và 6000 x 6000 pixel.</div>
                        </div>

                        <div class="alert alert-info">

                            <h6 class="fw-bold">
                                <i class="bi bi-lightbulb"></i>
                                Lưu ý khi đặt câu hỏi
                            </h6>

                            <ul class="mb-0">
                                <li>Trình bày rõ ràng.</li>
                                <li>Chọn đúng môn học.</li>
                                <li>Không đăng nội dung trùng lặp.</li>
                                <li>Tôn trọng cộng đồng.</li>
                            </ul>

                        </div>

                        <div class="d-flex justify-content-end gap-2">

                            <a href="questions.php"
                               class="btn btn-outline-secondary">
                                Hủy
                            </a>

                            <button type="submit"
                                    class="btn btn-primary"
                                    <?= empty($subjects) ? 'disabled' : '' ?>>

                                <i class="bi bi-send"></i>
                                Đăng câu hỏi

                            </button>

                        </div>

                    </form>

                </div>
            </div>

        </section>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
