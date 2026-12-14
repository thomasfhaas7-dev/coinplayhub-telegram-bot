<?php
// One-time setup, run from the command line:
//   TELEGRAM_BOT_TOKEN=... TELEGRAM_WEBHOOK_SECRET=... WEBHOOK_URL=https://example.com/webhook.php php setup.php
// Registers the webhook (with the secret), the command menu and the descriptions, and saves the bot's
// username to data/telegram.json. Never prints the token.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/bot.php';

$token  = trim((string)getenv('TELEGRAM_BOT_TOKEN'));
$secret = trim((string)getenv('TELEGRAM_WEBHOOK_SECRET'));
$hook   = trim((string)getenv('WEBHOOK_URL'));
if (!preg_match('/^\d+:[\w-]{30,}$/', $token)) exit("Set TELEGRAM_BOT_TOKEN to the token from @BotFather\n");
if (strlen($secret) < 32) exit("Set TELEGRAM_WEBHOOK_SECRET to a random string of at least 32 characters, e.g. from: openssl rand -hex 32\n");
if (!preg_match('#^https://#', $hook)) exit("Set WEBHOOK_URL to the public https URL of webhook.php\n");

function tg(string $token, string $method, array $params = []): array {
    $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($params)]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
    return is_array($r) ? $r : ['ok' => false, 'description' => 'no response'];
}
function step(string $name, array $r): array {
    echo str_pad($name, 26) . ($r['ok'] ? 'ok' : 'FAILED: ' . ($r['description'] ?? '?')) . "\n";
    return $r;
}

$me = step('getMe', tg($token, 'getMe'));
if (!$me['ok']) exit(1);
$user = $me['result']['username'];
file_put_contents(BOT_DATA_DIR . '/telegram.json', json_encode(['username' => $user]));
echo "Bot: @$user (inline mode " . (!empty($me['result']['supports_inline_queries']) ? 'ON' : 'OFF – turn it on in @BotFather with /setinline') . ")\n";

step('setWebhook', tg($token, 'setWebhook', [
    'url' => $hook, 'secret_token' => $secret,
    'allowed_updates' => ['message', 'inline_query'], 'drop_pending_updates' => true, 'max_connections' => 10,
]));
step('setMyCommands', tg($token, 'setMyCommands', ['commands' => [
    ['command' => 'convert', 'description' => 'Crypto ↔ money at live prices: /convert 0.5 btc gbp'],
    ['command' => 'sats', 'description' => 'Sats to BTC and money: /sats 25000'],
    ['command' => 'eth', 'description' => 'Wei, gwei, ether: /eth 21000 gwei'],
    ['command' => 'profit', 'description' => 'Profit/loss: /profit 1000 40000 65000'],
    ['command' => 'dca', 'description' => 'Dollar-cost averaging: /dca 100 30000,42000,51000'],
    ['command' => 'stake', 'description' => 'Staking returns: /stake 1000 5 365'],
    ['command' => 'apy', 'description' => 'APR to APY: /apy 10'],
    ['command' => 'odds', 'description' => 'Odds converter: /odds 6/4'],
    ['command' => 'parlay', 'description' => 'Parlay returns: /parlay 10 1.8 2.1 1.5'],
    ['command' => 'kelly', 'description' => 'Kelly stake: /kelly 2.2 50 1000'],
    ['command' => 'wagering', 'description' => 'Bonus wagering: /wagering 100 35'],
    ['command' => 'sens', 'description' => 'Game sensitivity: /sens 1.2 cs2 valorant'],
    ['command' => 'cm360', 'description' => 'cm/360: /cm360 cs2 1.2 800'],
    ['command' => 'kd', 'description' => 'K/D ratio: /kd 25 10'],
    ['command' => 'winrate', 'description' => 'Win rate: /winrate 30 20 60'],
    ['command' => 'teams', 'description' => 'Random teams: /teams 2 Ann, Ben, Cat, Dan'],
    ['command' => 'help', 'description' => 'All commands'],
]]));
step('setMyShortDescription', tg($token, 'setMyShortDescription', ['short_description' => 'Free crypto, betting and gaming calculators from CoinPlayHub.bet – live prices, odds, staking, sensitivity.']));
step('setMyDescription', tg($token, 'setMyDescription', ['description' => "Free calculators from CoinPlayHub.bet.\n\nConvert crypto at live prices, work out profit, DCA and staking returns, convert betting odds, size Kelly stakes, convert game sensitivity and more.\n\nSend /help to see every command, or type @$user 0.5 btc gbp in any chat. Results are estimates, not financial or tax advice."]));
$info = tg($token, 'getWebhookInfo');
if ($info['ok']) {
    $w = $info['result'];
    echo 'Webhook: ' . ($w['url'] ?? '') . ' | pending ' . ($w['pending_update_count'] ?? 0)
       . (isset($w['last_error_message']) ? ' | last error: ' . $w['last_error_message'] : '') . "\n";
}
