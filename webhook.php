<?php
// Telegram webhook. Point the bot at this file's public URL (see setup.php).
// Telegram sends each update with the secret header set by setup.php; the reply is returned in the
// response body as a Bot API method call, so this file never needs the bot token.
require __DIR__ . '/bot.php';

$secret = (string)getenv('TELEGRAM_WEBHOOK_SECRET');
$given  = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strlen($secret) < 32 || !hash_equals($secret, $given)) {
    http_response_code(404);
    exit;
}

$update = json_decode((string)file_get_contents('php://input'), true);
$reply  = is_array($update) ? bot_handle($update) : null;
if ($reply === null) { http_response_code(200); exit; }

header('Content-Type: application/json; charset=utf-8');
echo json_encode($reply, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
