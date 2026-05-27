<?php
declare(strict_types=1);

if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

return [
    'site_name' => 'Шиномонтаж на Погодина, 11',
    'admin_email' => '',
    'mail_from' => '',
    'telegram_bot_token' => '',
    'telegram_chat_id' => '',
    'rate_limit_seconds' => 60,
    'lead_storage' => __DIR__ . '/leads.csv',
];
