<?php
// includes/gemini_service.php
function loadEnvIfNeeded(string $envPath): void
{
    if (!file_exists($envPath)) return;
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) return;
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if (getenv($name) === false) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}

function callGemini(string $systemPrompt, string $userPrompt): array
{
    loadEnvIfNeeded(dirname(__DIR__) . '/.env');
    $apiKey = getenv('GEMINI_API_KEY') ?: '';
    if ($apiKey === '') return ['ok'=>false, 'http_code'=>500, 'error'=>'Hệ thống AI chưa được cấu hình khóa truy cập ở máy chủ.'];
    $model = getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash-lite';
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . urlencode($model) . ':generateContent';
    $payload = [
        'system_instruction' => ['parts' => [['text' => $systemPrompt]]],
        'contents' => [['parts' => [['text' => $userPrompt]]]],
        'generationConfig' => ['temperature' => 0.4, 'maxOutputTokens' => 4096]
    ];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 90
    ]);
    $rawResponse = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($rawResponse === false || $curlError !== '') {
        error_log('Gemini cURL error: ' . $curlError);
        return ['ok'=>false, 'http_code'=>502, 'error'=>'Không thể kết nối tới dịch vụ AI lúc này. Vui lòng thử lại sau.'];
    }
    $decoded = json_decode((string)$rawResponse, true);
    if ($httpCode === 200) {
        $candidate = $decoded['candidates'][0] ?? [];
        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && isset($part['text']) && is_string($part['text'])) $text .= $part['text'];
        }
        $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';
        error_log('Gemini model: ' . $model . '; finishReason: ' . $finishReason);
        if (trim($text) === '') return ['ok'=>false, 'http_code'=>502, 'error'=>'AI không trả về nội dung phản hồi. Vui lòng thử lại.'];
        if ($finishReason === 'MAX_TOKENS') $text .= "\n\nLưu ý: Phản hồi chưa hoàn chỉnh do giới hạn token. Bạn có thể thử lại.";
        return ['ok'=>true, 'http_code'=>200, 'data'=>$text];
    }
    error_log('Gemini API error (' . $httpCode . '), status: ' . ($decoded['error']['status'] ?? 'UNKNOWN'));
    $friendlyError = match ($httpCode) {
        429 => 'Dịch vụ AI đang đạt giới hạn yêu cầu. Vui lòng đợi một lát rồi thử lại.',
        400 => 'Dữ liệu gửi lên AI không hợp lệ.',
        403 => 'Khóa truy cập AI không có quyền sử dụng dịch vụ này.',
        404 => 'Không tìm thấy mô hình AI được cấu hình.',
        503 => 'Dịch vụ AI đang quá tải hoặc tạm thời không khả dụng. Vui lòng thử lại sau.',
        default => 'Xử lý yêu cầu AI thất bại (mã lỗi ' . $httpCode . ').'
    };
    return ['ok'=>false, 'http_code'=>$httpCode, 'error'=>$friendlyError];
}

function getAiHint(string $subject, string $questionContent): array
{
    $systemPrompt = "Bạn là trợ lý học tập của hệ thống EduSolve. Nhiệm vụ của bạn là GỢI Ý HƯỚNG GIẢI cho người học, KHÔNG giải hết toàn bộ bài và KHÔNG đưa đáp án cuối cùng.\n\n"
        . "Trình bày ngắn gọn bằng tiếng Việt theo 3 mục, ưu tiên không quá 250 từ:\n"
        . "1. Kiến thức / khái niệm cốt lõi\n2. Các bước định hướng cách giải\n3. Lưu ý tránh sai sót";
    $userPrompt = 'Môn học: ' . ($subject !== '' ? $subject : 'Tổng hợp') . "\nĐề bài:\n" . $questionContent;
    return callGemini($systemPrompt, $userPrompt);
}

function evaluateUserSolution(string $subject, string $questionContent, string $userSolution): array
{
    $systemPrompt = "Bạn là trợ lý học tập của hệ thống EduSolve. Nhiệm vụ của bạn là ĐÁNH GIÁ LỜI GIẢI của người học đối với câu hỏi một cách khách quan, mang tính xây dựng.\n\n"
        . "Trình bày ngắn gọn bằng tiếng Việt theo 4 mục, ưu tiên không quá 250 từ:\n"
        . "1. Nhận xét chung\n2. Điểm làm tốt\n3. Lỗi sai hoặc điểm còn thiếu\n4. Hướng dẫn cách sửa / cải thiện";
    $userPrompt = 'Môn học: ' . ($subject !== '' ? $subject : 'Tổng hợp') . "\nĐề bài:\n" . $questionContent . "\n\nLời giải của người học:\n" . $userSolution;
    return callGemini($systemPrompt, $userPrompt);
}
