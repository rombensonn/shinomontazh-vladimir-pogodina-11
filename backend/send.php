<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$config = require __DIR__ . '/config.php';

function respond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function value(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function cleanText(string $text): string
{
    $text = strip_tags($text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return trim($text);
}

function textLength(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

function clientIp(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function enforceRateLimit(int $seconds): void
{
    if ($seconds <= 0) {
        return;
    }

    $dir = sys_get_temp_dir() . '/shinomontazh_pogodina_rate';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create rate limit directory.');
    }

    $file = $dir . '/' . hash('sha256', clientIp()) . '.lock';
    $now = time();

    if (is_file($file)) {
        $last = (int) file_get_contents($file);
        if ($last > 0 && ($now - $last) < $seconds) {
            respond(429, [
                'ok' => false,
                'message' => 'Заявка уже отправлялась недавно. Попробуйте чуть позже или позвоните мастеру.',
            ]);
        }
    }

    file_put_contents($file, (string) $now, LOCK_EX);
}

function appendLead(array $config, array $lead): bool
{
    $path = (string) ($config['lead_storage'] ?? (__DIR__ . '/leads.csv'));
    $isNew = !is_file($path) || filesize($path) === 0;
    $handle = fopen($path, 'ab');

    if ($handle === false) {
        return false;
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            return false;
        }

        if ($isNew) {
            fputcsv($handle, ['created_at', 'name', 'phone', 'comment', 'ip_hash'], ';', '"', '');
        }

        fputcsv(
            $handle,
            [
                $lead['created_at'],
                $lead['name'],
                $lead['phone'],
                $lead['comment'],
                hash('sha256', $lead['ip']),
            ],
            ';',
            '"',
            ''
        );

        fflush($handle);
        flock($handle, LOCK_UN);
        return true;
    } finally {
        fclose($handle);
    }
}

function sendEmail(array $config, array $lead): bool
{
    $to = trim((string) ($config['admin_email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $from = trim((string) ($config['mail_from'] ?? ''));
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $from = $to;
    }

    $siteName = (string) ($config['site_name'] ?? 'Шиномонтаж');
    $subject = 'Новая заявка: ' . $siteName;
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $message = implode("\n", [
        'Новая заявка с сайта',
        '',
        'Имя: ' . $lead['name'],
        'Телефон: ' . $lead['phone'],
        'Комментарий: ' . ($lead['comment'] !== '' ? $lead['comment'] : 'не указан'),
        'Дата: ' . $lead['created_at'],
    ]);

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $siteName . ' <' . $from . '>',
        'Reply-To: ' . $from,
    ];

    return @mail($to, $encodedSubject, $message, implode("\r\n", $headers));
}

function sendTelegram(array $config, array $lead): bool
{
    $token = trim((string) ($config['telegram_bot_token'] ?? ''));
    $chatId = trim((string) ($config['telegram_chat_id'] ?? ''));

    if ($token === '' || $chatId === '') {
        return false;
    }

    $text = implode("\n", [
        'Новая заявка: ' . (string) ($config['site_name'] ?? 'Шиномонтаж'),
        'Имя: ' . $lead['name'],
        'Телефон: ' . $lead['phone'],
        'Комментарий: ' . ($lead['comment'] !== '' ? $lead['comment'] : 'не указан'),
        'Дата: ' . $lead['created_at'],
    ]);

    $url = 'https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage';
    $payload = http_build_query([
        'chat_id' => $chatId,
        'text' => $text,
        'disable_web_page_preview' => 'true',
    ]);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status >= 200 && $status < 300;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $payload,
            'timeout' => 8,
        ],
    ]);

    $result = @file_get_contents($url, false, $context);
    return $result !== false;
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        respond(405, [
            'ok' => false,
            'message' => 'Метод не поддерживается.',
        ]);
    }

    if (value('company') !== '') {
        respond(200, [
            'ok' => true,
            'message' => 'Заявка отправлена.',
        ]);
    }

    $name = cleanText(value('name'));
    $phone = cleanText(value('phone'));
    $comment = cleanText(value('comment'));
    $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';

    if ($name === '' && $phone === '' && $comment === '') {
        respond(422, [
            'ok' => false,
            'message' => 'Заполните имя и телефон.',
        ]);
    }

    if (textLength($name) < 2 || textLength($name) > 80 || !preg_match('/^[\p{L}\s-]+$/u', $name)) {
        respond(422, [
            'ok' => false,
            'message' => 'Укажите корректное имя.',
        ]);
    }

    if (!preg_match('/^[0-9+()\-\s]{7,25}$/u', $phone) || strlen($phoneDigits) < 10 || strlen($phoneDigits) > 15) {
        respond(422, [
            'ok' => false,
            'message' => 'Укажите корректный телефон.',
        ]);
    }

    if (textLength($comment) > 1000) {
        respond(422, [
            'ok' => false,
            'message' => 'Комментарий должен быть не длиннее 1000 символов.',
        ]);
    }

    if (value('consent_personal') !== '1' || value('consent_policy') !== '1') {
        respond(422, [
            'ok' => false,
            'message' => 'Подтвердите согласие на обработку персональных данных и политику обработки персональных данных.',
        ]);
    }

    enforceRateLimit((int) ($config['rate_limit_seconds'] ?? 60));

    $lead = [
        'created_at' => date('c'),
        'name' => $name,
        'phone' => $phone,
        'comment' => $comment,
        'ip' => clientIp(),
    ];

    $csvSaved = appendLead($config, $lead);
    $emailSent = sendEmail($config, $lead);
    $telegramSent = sendTelegram($config, $lead);

    if (!$csvSaved && !$emailSent && !$telegramSent) {
        respond(500, [
            'ok' => false,
            'message' => 'Не удалось сохранить заявку. Позвоните мастеру напрямую.',
        ]);
    }

    respond(200, [
        'ok' => true,
        'message' => 'Заявка отправлена. Мастер свяжется с вами для уточнения стоимости и времени.',
    ]);
} catch (Throwable $exception) {
    error_log('Lead form error: ' . $exception->getMessage());
    respond(500, [
        'ok' => false,
        'message' => 'Не удалось отправить заявку. Позвоните мастеру напрямую.',
    ]);
}
