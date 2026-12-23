<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/level_functions.php';

$pageTitle = 'Chi tiết câu hỏi - EduSolve';

$id = (int) ($_GET['id'] ?? 0);
$user = currentUser();

$question = null;
$answers = [];
$error = '';
$success = '';
$answerContent = '';

try {

    $pdo = getDbConnection();

    // Lấy thông tin câu hỏi
    $stmt = $pdo->prepare(
        "SELECT q.*, s.SubjectName, u.FullName
         FROM dbo.Questions q
         JOIN dbo.Subjects s ON q.SubjectId = s.SubjectId
         JOIN dbo.Users u ON q.UserId = u.UserId
         WHERE q.QuestionId = ?
         AND q.Status <> 'Hidden'"
    );

    $stmt->execute([$id]);
    $question = $stmt->fetch(PDO::FETCH_ASSOC);

    // Xử lý POST (gửi câu trả lời hoặc chấp nhận lời giải)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        requireLogin('login.php');
        $action = $_POST['action'] ?? 'post_answer';

        if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {

            $error = 'Phiên gửi biểu mẫu không hợp lệ.';

        } elseif ($action === 'accept_answer') {

            $answerId = (int) ($_POST['answer_id'] ?? 0);

            if (!$question || $question['Status'] !== 'Open') {
                $error = 'Câu hỏi không còn mở để chấp nhận lời giải.';
            } elseif ((int) $question['UserId'] !== (int) $user['id']) {
                $error = 'Chỉ người đặt câu hỏi mới có thể chấp nhận lời giải.';
            } else {
                // Lấy thông tin lời giải cần chấp nhận
                $stmtAns = $pdo->prepare(
                    "SELECT AnswerId, UserId, IsAIGenerated, IsAccepted
                     FROM dbo.Answers
                     WHERE AnswerId = ? AND QuestionId = ? AND Status = 'Active'"
                );
                $stmtAns->execute([$answerId, $id]);
                $targetAnswer = $stmtAns->fetch(PDO::FETCH_ASSOC);

                if (!$targetAnswer) {
                    $error = 'Không tìm thấy lời giải hợp lệ.';
                } elseif ((int) $targetAnswer['IsAccepted'] === 1) {
                    $error = 'Lời giải này đã được chấp nhận trước đó.';
                } else {
                    // Kiểm tra nghiệp vụ Gamification (chặn tự chấp nhận & chặn AI)
                    $check = canAwardAcceptedAnswer(
                        (int) $question['UserId'],
                        (int) $targetAnswer['UserId'],
                        (bool) $targetAnswer['IsAIGenerated']
                    );

                    if (!$check['valid']) {
                        $error = $check['message'];
                    } else {
                        // Cập nhật trạng thái lời giải và câu hỏi
                        $pdo->prepare(
                            "UPDATE dbo.Answers SET IsAccepted = 1 WHERE AnswerId = ?"
                        )->execute([$answerId]);

                        $pdo->prepare(
                            "UPDATE dbo.Questions SET Status = 'Solved' WHERE QuestionId = ?"
                        )->execute([$id]);

                        // Cộng +1 bài giải thành công, tự xét thăng cấp và ghi LevelHistory
                        $reason = 'Lời giải được chấp nhận (Câu hỏi #' . $id . ')';
                        $award = addSolvedPost($pdo, (int) $targetAnswer['UserId'], 1, $reason);

                        // Cập nhật lại trạng thái câu hỏi để hiển thị ngay
                        $question['Status'] = 'Solved';

                        if (!empty($award['success'])) {
                            $success = 'Đã chấp nhận lời giải thành công! Tác giả được cộng +1 bài giải.';
                            if (!empty($award['leveled_up'])) {
                                $success .= ' Chúc mừng tác giả đã thăng lên Cấp '
                                    . (int) $award['new_level'] . ': '
                                    . htmlspecialchars($award['new_title']) . '!';
                            }
                        } else {
                            $success = 'Đã chấp nhận lời giải thành công.';
                        }
                    }
                }
            }

        } else {

            $answerContent = trim((string) ($_POST['answer'] ?? ''));

            if (!$question || $question['Status'] !== 'Open') {

                $error = 'Câu hỏi không còn mở để trả lời.';

            } elseif ($answerContent === '') {

                $error = 'Vui lòng nhập nội dung câu trả lời.';

            } else {

                $stmt = $pdo->prepare(
                    "INSERT INTO dbo.Answers
                        (QuestionId, UserId, Content,
                         IsAccepted, IsAIGenerated, Status, CreatedAt)
                     SELECT ?, ?, ?, 0, 0, 'Active', SYSDATETIME()
                     WHERE EXISTS (
                         SELECT 1 FROM dbo.Questions
                         WHERE QuestionId = ? AND Status = 'Open'
                     )"
                );

                $stmt->execute([
                    $id,
                    $user['id'],
                    $answerContent,
                    $id
                ]);

                if ($stmt->rowCount() > 0) {
                    header('Location: question_detail.php?id=' . $id);
                    exit;
                }

                $error = 'Không thể gửi lời giải cho câu hỏi này.';
            }
        }
    }

    // Lấy danh sách câu trả lời
    if ($question) {

        $stmt = $pdo->prepare(
            "SELECT a.*, u.FullName
             FROM dbo.Answers a
             JOIN dbo.Users u ON a.UserId = u.UserId
             WHERE a.QuestionId = ?
             AND a.Status = 'Active'
             ORDER BY a.IsAccepted DESC, a.CreatedAt ASC"
        );

        $stmt->execute([$id]);
        $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    }

} catch (Throwable $e) {

    error_log($e->getMessage());
    $error = 'Không thể xử lý yêu cầu. Vui lòng thử lại.';

}

require_once __DIR__ . '/includes/header.php';
?>

<main class="container py-4">
    <div class="row">

        <?php require __DIR__ . '/includes/sidebar.php'; ?>

        <section class="col-lg-9 col-md-8">

            <a href="questions.php"
               class="text-decoration-none d-inline-block mb-3">

                <i class="bi bi-arrow-left"></i>
                Quay lại danh sách câu hỏi

            </a>

            <?php if ($error): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars($error) ?>
                </div>

            <?php endif; ?>

            <?php if ($success): ?>

                <div class="alert alert-success">
                    <i class="bi bi-check-circle-fill me-1"></i>
                    <?= $success ?>
                </div>

            <?php endif; ?>

            <?php if (!$question): ?>

                <div class="alert alert-warning">
                    Không tìm thấy câu hỏi.
                </div>

            <?php else: ?>

                <div class="card shadow-sm mb-4">
                    <div class="card-body p-4">

                        <span class="badge bg-primary">
                            <?= htmlspecialchars($question['SubjectName']) ?>
                        </span>

                        <?php if ($question['Status'] === 'Solved'): ?>

                            <span class="badge bg-success">
                                Đã giải quyết
                            </span>

                        <?php else: ?>

                            <span class="badge bg-warning text-dark">
                                <?= $question['Status'] === 'Open'
                                    ? 'Đang mở'
                                    : htmlspecialchars($question['Status']) ?>
                            </span>

                        <?php endif; ?>

                        <h2 class="fw-bold mt-3">
                            <?= htmlspecialchars($question['Title']) ?>
                        </h2>

                        <div class="text-muted small mb-3">

                            <i class="bi bi-person-circle"></i>

                            <?= htmlspecialchars($question['FullName']) ?>

                            |

                            <?= htmlspecialchars((string) $question['CreatedAt']) ?>

                        </div>

                        <hr>

                        <div class="fs-5">
                            <?= nl2br(htmlspecialchars($question['Content'])) ?>
                        </div>

                        <?php if (!empty($question['ImagePath']) && preg_match('~\Auploads/questions/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $question['ImagePath'])): ?>
                            <div class="mt-3">
                                <a href="<?= htmlspecialchars($question['ImagePath'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer">
                                    <img src="<?= htmlspecialchars($question['ImagePath'], ENT_QUOTES, 'UTF-8') ?>" class="img-fluid rounded border" style="max-height: 480px; object-fit: contain;" alt="Hình ảnh bài tập">
                                </a>
                            </div>
                        <?php endif; ?>
                        <?php if (isLoggedIn()): ?>
                            <div class="mt-3">
                                <button type="button" id="aiHint" class="btn btn-outline-primary"><i class="bi bi-stars"></i> Gợi ý hướng giải (AI)</button>
                                <div id="aiHintResult" class="alert alert-info mt-3" role="status" hidden style="white-space: pre-wrap"></div>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>

                <h4 class="fw-bold mb-3">
                    <?= count($answers) ?> câu trả lời
                </h4>

                <?php if (empty($answers)): ?>

                    <div class="alert alert-info">
                        Chưa có câu trả lời.
                    </div>

                <?php endif; ?>

                <?php foreach ($answers as $answer): ?>

                    <div class="card shadow-sm mb-3 <?= $answer['IsAccepted'] ? 'border-success' : '' ?>">

                        <div class="card-body p-4">

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">

                                <div class="fw-bold">

                                    <i class="bi bi-person-circle text-primary"></i>

                                    <?= htmlspecialchars($answer['FullName']) ?>

                                    <?php if ($answer['IsAccepted']): ?>

                                        <span class="badge bg-success">
                                            <i class="bi bi-check-circle"></i>
                                            Lời giải được chấp nhận
                                        </span>

                                    <?php endif; ?>

                                    <?php if ($answer['IsAIGenerated']): ?>

                                        <span class="badge bg-info text-dark">
                                            AI
                                        </span>

                                    <?php endif; ?>

                                </div>

                                <?php
                                    $canShowAcceptBtn = isLoggedIn()
                                        && $question['Status'] === 'Open'
                                        && (int) $question['UserId'] === (int) $user['id']
                                        && !(bool) $answer['IsAccepted']
                                        && !(bool) $answer['IsAIGenerated']
                                        && (int) $answer['UserId'] !== (int) $user['id'];
                                ?>

                                <?php if ($canShowAcceptBtn): ?>
                                    <form method="POST"
                                          action="question_detail.php?id=<?= $id ?>"
                                          onsubmit="return confirm('Xác nhận chấp nhận lời giải này? Tác giả sẽ được cộng +1 bài giải thành công.');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="accept_answer">
                                        <input type="hidden" name="answer_id" value="<?= (int) $answer['AnswerId'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-success">
                                            <i class="bi bi-check2-circle me-1"></i>
                                            Chấp nhận lời giải
                                        </button>
                                    </form>
                                <?php endif; ?>

                            </div>

                            <p>
                                <?= nl2br(htmlspecialchars($answer['Content'])) ?>
                            </p>

                            <small class="text-muted">
                                <?= htmlspecialchars((string) $answer['CreatedAt']) ?>
                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

                <?php if ($question['Status'] !== 'Open'): ?>

                    <div class="alert alert-secondary">
                        Câu hỏi hiện không mở để nhận lời giải mới.
                    </div>

                <?php elseif (isLoggedIn()): ?>

                    <div class="card shadow-sm mt-4">

                        <div class="card-body p-4">

                            <h4 class="fw-bold mb-3">
                                Câu trả lời của bạn
                            </h4>

                            <form method="POST"
                                  action="question_detail.php?id=<?= $id ?>">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars(csrfToken()) ?>">
                                <input type="hidden"
                                       name="action"
                                       value="post_answer">

                                <textarea name="answer"
                                          class="form-control mb-3"
                                          rows="6"
                                          placeholder="Nhập lời giải của bạn..."
                                          required><?= htmlspecialchars($answerContent) ?></textarea>

                                <button type="submit"
                                        class="btn btn-primary">

                                    <i class="bi bi-send"></i>
                                    Gửi câu trả lời

                                </button>
                                <button type="button" id="aiEvaluate" class="btn btn-outline-primary"><i class="bi bi-stars"></i> Đánh giá lời giải (AI)</button>
                                <div id="aiEvaluateResult" class="alert alert-info mt-3" role="status" hidden style="white-space: pre-wrap"></div>

                            </form>

                        </div>

                    </div>

                <?php else: ?>

                    <div class="alert alert-info">

                        Bạn cần đăng nhập để gửi câu trả lời.

                        <a href="login.php" class="alert-link">
                            Đăng nhập ngay
                        </a>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </section>
    </div>
</main>

<?php if ($question && isLoggedIn()): ?>
<script>
(() => {
    const subject = <?= json_encode($question['SubjectName'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const question = <?= json_encode($question['Title'] . "\n" . $question['Content'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const hint = document.getElementById('aiHint');
    const evaluate = document.getElementById('aiEvaluate');
    async function assist(action, output) {
        const solution = document.querySelector('textarea[name="answer"]')?.value.trim() || '';
        output.hidden = false;
        if (action === 'evaluate' && !solution) {
            output.textContent = 'Vui lòng nhập lời giải trước khi đánh giá.';
            return;
        }
        const buttons = [hint, evaluate].filter(Boolean);
        buttons.forEach(b => b.disabled = true);
        output.className = 'alert alert-info mt-3';
        output.textContent = 'AI đang xử lý, vui lòng chờ...';
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 60000);
        try {
            const response = await fetch('api/ai_assist.php', {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action, subject, question_content: question, user_solution: action === 'evaluate' ? solution : ''}),
                signal: controller.signal
            });
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error('AI chưa thể phản hồi. Vui lòng thử lại sau.');
            output.textContent = typeof data.result === 'string' ? data.result : JSON.stringify(data.result, null, 2);
            if (window.MathJax?.typesetPromise) window.MathJax.typesetPromise([output]).catch(() => {});
        } catch (error) {
            output.className = 'alert alert-warning mt-3';
            output.textContent = 'Không thể nhận kết quả AI. Bạn vẫn có thể gửi lời giải bình thường.';
        } finally {
            clearTimeout(timer);
            buttons.forEach(b => b.disabled = false);
        }
    }
    hint?.addEventListener('click', () => assist('hint', document.getElementById('aiHintResult')));
    evaluate?.addEventListener('click', () => assist('evaluate', document.getElementById('aiEvaluateResult')));
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>