<?php
// CoinPlayHub Telegram bot: https://t.me/CoinplayhubBot · calculators at https://coinplayhub.bet/tools/
// Turns a message ("/convert 0.5 btc gbp", "0.5 btc to gbp", "odds 5/2") into a reply.
// Pure functions apart from bot_rates(), so it can be tested from the command line (php test.php).
// The same formulas as assets/app.js; every reply links to the matching tool page.

const BOT_DATA_DIR    = __DIR__ . '/data';
const BOT_RATES_CACHE = BOT_DATA_DIR . '/rates.json';
// Every reply links to the matching calculator page on this site.
if (!function_exists('site_url')) {
    function site_url(string $path = '/'): string { return 'https://coinplayhub.bet' . $path; }
}
const BOT_RATES_TTL   = 120;
const BOT_COINS = ['btc' => 'bitcoin', 'bitcoin' => 'bitcoin', 'eth' => 'ethereum', 'ether' => 'ethereum', 'ethereum' => 'ethereum',
                   'usdt' => 'tether', 'tether' => 'tether', 'ltc' => 'litecoin', 'litecoin' => 'litecoin', 'trx' => 'tron', 'tron' => 'tron',
                   'sol' => 'solana', 'solana' => 'solana', 'doge' => 'dogecoin', 'dogecoin' => 'dogecoin',
                   'sat' => 'satoshi', 'sats' => 'satoshi', 'satoshi' => 'satoshi', 'satoshis' => 'satoshi'];
const BOT_FIAT  = ['usd', 'eur', 'gbp', 'aud', 'chf', 'brl', 'pkr', 'bdt', 'ngn', 'kes', 'ghs'];
const BOT_SYMBOL = ['bitcoin' => 'BTC', 'satoshi' => 'sats', 'tether' => 'USDT', 'ethereum' => 'ETH', 'litecoin' => 'LTC', 'tron' => 'TRX',
                    'solana' => 'SOL', 'dogecoin' => 'DOGE'];
const BOT_FIAT_SIGN = ['usd' => '$', 'eur' => '€', 'gbp' => '£', 'aud' => 'A$', 'chf' => 'CHF ', 'brl' => 'R$ ', 'pkr' => 'Rs ',
                       'bdt' => '৳', 'ngn' => '₦', 'kes' => 'KSh ', 'ghs' => 'GH₵'];
const BOT_YAW = ['cs2' => 0.022, 'cs' => 0.022, 'csgo' => 0.022, 'apex' => 0.022, 'valorant' => 0.07, 'val' => 0.07, 'ow2' => 0.0066, 'ow' => 0.0066, 'overwatch' => 0.0066];
const BOT_GAME_NAME = ['cs2' => 'CS2', 'cs' => 'CS2', 'csgo' => 'CS2', 'apex' => 'Apex Legends', 'valorant' => 'Valorant', 'val' => 'Valorant',
                       'ow2' => 'Overwatch 2', 'ow' => 'Overwatch 2', 'overwatch' => 'Overwatch 2'];

// ---------- formatting ----------
function bot_h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function bot_num(float $n, ?int $frac = null): string {
    if (!is_finite($n)) return '—';
    $a = abs($n);
    $f = $frac ?? ($a >= 1000 ? 2 : ($a >= 1 ? 4 : ($a >= 0.01 ? 6 : 8)));
    $s = number_format($n, $f, '.', ',');
    if (str_contains($s, '.')) $s = rtrim(rtrim($s, '0'), '.');
    return $s === '-0' ? '0' : $s;
}
function bot_money(float $n, string $cur): string {
    if (isset(BOT_FIAT_SIGN[$cur])) return ($n < 0 ? '-' : '') . BOT_FIAT_SIGN[$cur] . (abs($n) >= 1 ? number_format(abs($n), 2, '.', ',') : bot_num(abs($n), 6));
    if ($cur === 'satoshi') return bot_num($n, 0) . ' sats';
    return bot_num($n) . ' ' . (BOT_SYMBOL[$cur] ?? strtoupper($cur));
}
function bot_pct(float $n, int $d = 2): string { return is_finite($n) ? bot_num($n, $d) . '%' : '—'; }
function bot_signed(float $n, string $s): string { return ($n > 0 ? '+' : '') . $s; }
function bot_link(string $slug, string $label = 'Open the full calculator'): string {
    return "\n\n<a href=\"" . bot_h(site_url('/tools/' . $slug . '/')) . '">' . bot_h($label) . ' →</a>';
}
/** Parse "1,234.5", "2.5k", "1m", "50%". Returns NAN when not a number. */
function bot_n(?string $s): float {
    if ($s === null) return NAN;
    $s = strtolower(str_replace([',', '_', '$', '£', '€', '%'], '', trim($s)));
    if (!preg_match('/^(-?\d*\.?\d+)([km]?)$/', $s, $m)) return NAN;
    return (float)$m[1] * ($m[2] === 'k' ? 1e3 : ($m[2] === 'm' ? 1e6 : 1));
}
function bot_ok(float ...$xs): bool { foreach ($xs as $x) if (!is_finite($x)) return false; return true; }

// ---------- prices ----------
/** USD value of one unit of each currency, plus the time of the price snapshot. Refreshes the shared cache when stale. */
function bot_rates(): ?array {
    $c = is_file(BOT_RATES_CACHE) ? json_decode((string)file_get_contents(BOT_RATES_CACHE), true) : null;
    if (!$c || time() - ($c['updated'] ?? 0) > BOT_RATES_TTL) {
        $url = 'https://api.coingecko.com/api/v3/simple/price?ids=bitcoin,tether,ethereum,litecoin,tron,solana,dogecoin&vs_currencies=' . implode(',', BOT_FIAT);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_USERAGENT => 'CoinPlayHub/1.0', CURLOPT_HTTPHEADER => ['Accept: application/json']]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $p = $code === 200 ? json_decode((string)$body, true) : null;
        if (is_array($p) && isset($p['bitcoin']['usd'])) {
            $c = ['updated' => time(), 'prices' => $p];
            $tmp = BOT_RATES_CACHE . '.tmp';
            if (@file_put_contents($tmp, json_encode($c)) !== false) @rename($tmp, BOT_RATES_CACHE);
        }
    }
    if (!$c || !isset($c['prices']['bitcoin']['usd'])) return null;
    return bot_usd_table($c['prices']) + ['_updated' => (int)$c['updated']];
}
function bot_usd_table(array $p): array {
    $t = ['usd' => 1.0, 'satoshi' => $p['bitcoin']['usd'] / 1e8];
    foreach (BOT_FIAT as $f) if ($f !== 'usd' && !empty($p['bitcoin'][$f])) $t[$f] = $p['bitcoin']['usd'] / $p['bitcoin'][$f];
    foreach ($p as $k => $v) if (isset($v['usd'])) $t[$k] = (float)$v['usd'];
    return $t;
}
function bot_cur(string $w): ?string {
    $w = strtolower($w);
    return BOT_COINS[$w] ?? (in_array($w, BOT_FIAT, true) ? $w : null);
}
function bot_price_note(array $usd): string {
    return "\n<i>Live CoinGecko price, " . gmdate('H:i', $usd['_updated']) . ' UTC</i>';
}

// ---------- commands ----------
function bot_help(): string {
    return "<b>CoinPlayHub calculators</b>\n"
        . "<b>Crypto</b>\n"
        . "/convert 0.5 btc gbp – any of BTC ETH USDT LTC TRX SOL DOGE sats ↔ USD EUR GBP AUD CHF BRL…\n"
        . "/sats 25000 – sats to BTC and money\n"
        . "/eth 21000 gwei – wei, gwei, ether\n"
        . "<b>Investing</b>\n"
        . "/profit 1000 40000 65000 [buy fee %] [sell fee %]\n"
        . "/dca 100 30000,42000,51000 [current price]\n"
        . "/stake 1000 5 365 – amount, APY %, days\n"
        . "/apy 10 [times per year] – APR to APY\n"
        . "/apr 10 [times per year] – APY to APR\n"
        . "<b>Betting maths</b>\n"
        . "/odds 2.5 or 6/4 or +150\n"
        . "/parlay 10 1.8 2.1 1.5 – stake, then odds\n"
        . "/kelly 2.2 50 1000 [fraction] – odds, win %, bankroll\n"
        . "/wagering 100 35 [deposit] – bonus, multiplier\n"
        . "<b>Gaming</b>\n"
        . "/sens 1.2 cs2 valorant [dpi] – cs2 apex valorant ow2\n"
        . "/edpi 800 1.2 · /cm360 cs2 1.2 800\n"
        . "/kd 25 10 [assists] · /winrate 30 20 [target %]\n"
        . "/teams 2 Ann, Ben, Cat, Dan – random teams\n\n"
        . "Tip: type <code>@" . bot_h(bot_username()) . " 0.5 btc gbp</code> in any chat to share a result. "
        . 'Results are estimates, not financial or tax advice.'
        . "\n\n<a href=\"" . bot_h(site_url('/tools/')) . '">All 48 tools on CoinPlayHub →</a>';
}
function bot_username(): string { // saved by inc/bot_setup.php from Telegram's getMe
    $f = BOT_DATA_DIR . '/telegram.json';
    $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($d) && !empty($d['username']) ? (string)$d['username'] : 'your_bot';
}

/** Returns [title, html] or null when the text isn't understood. */
function bot_answer(string $text, ?callable $rates = null): ?array {
    $rates ??= 'bot_rates';
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if ($text === '') return null;
    // "/cmd@BotName args" or "cmd args"
    if (!preg_match('#^/?([a-z0-9]+)(?:@\w+)?\s*(.*)$#i', $text, $m)) return null;
    $cmd = strtolower($m[1]); $rest = $m[2]; $a = $rest === '' ? [] : explode(' ', $rest);
    if (is_numeric(str_replace(',', '', $cmd)) || preg_match('/^\d/', $cmd)) { // bare "0.5 btc gbp"
        $a = explode(' ', $text); $cmd = 'convert';
    } elseif (bot_cur($cmd) && !in_array($cmd, ['eth', 'sats', 'sat'], true)) { // "btc eur"
        $a = explode(' ', $text); $cmd = 'convert';
    }
    switch ($cmd) {
        case 'start': case 'help': return ['Help', bot_help()];
        case 'convert': case 'c': case 'price': return bot_convert($a, $rates);
        case 'sats': case 'sat': return bot_convert([$a[0] ?? '', 'sats', $a[1] ?? 'usd'], $rates, true);
        case 'eth': case 'gwei': case 'wei': return bot_eth($cmd === 'eth' ? $a : array_merge($a, [$cmd]), $rates);
        case 'profit': return bot_profit($a);
        case 'dca': return bot_dca($a);
        case 'stake': case 'staking': return bot_stake($a);
        case 'apy': case 'apr': return bot_apy($cmd, $a);
        case 'odds': return bot_odds($rest);
        case 'parlay': case 'acca': return bot_parlay($a);
        case 'kelly': return bot_kelly($a);
        case 'wagering': case 'wager': return bot_wagering($a);
        case 'sens': return bot_sens($a);
        case 'edpi': return bot_edpi($a);
        case 'cm360': return bot_cm360($a);
        case 'kd': return bot_kd($a);
        case 'winrate': case 'wr': return bot_winrate($a);
        case 'teams': return bot_teams($rest);
    }
    return null;
}

function bot_usage(string $title, string $how, string $slug): array {
    return [$title, '<b>' . bot_h($title) . "</b>\nUse it like this: <code>" . bot_h($how) . '</code>' . bot_link($slug)];
}

function bot_convert(array $a, callable $rates, bool $sats = false): array {
    $a = array_values(array_filter($a, fn($w) => !in_array(strtolower($w), ['to', 'in', 'into', '=', '->', 'from'], true)));
    $amt = bot_n($a[0] ?? null); $from = bot_cur($a[1] ?? ''); $to = bot_cur($a[2] ?? 'usd');
    if (!bot_ok($amt) && isset($a[0]) && bot_cur($a[0])) { $amt = 1.0; $from = bot_cur($a[0]); $to = bot_cur($a[1] ?? 'usd'); } // "/convert btc eur"
    $slug = $sats ? 'sats-converter' : 'crypto-converter';
    if (!bot_ok($amt) || !$from || !$to || $amt < 0) return bot_usage('Crypto converter', $sats ? '/sats 25000 [currency]' : '/convert 0.5 btc gbp', $slug);
    $usd = $rates();
    if (!$usd || !isset($usd[$from], $usd[$to])) return ['Prices unavailable', 'Live prices are unavailable right now. Please try again in a minute.' . bot_link($slug)];
    $per = $usd[$from] / $usd[$to]; $res = $amt * $per;
    if (!$sats && $from === 'bitcoin' && in_array($to, ['gbp', 'aud'], true)) $slug = 'bitcoin-to-' . $to;
    $line = bot_money($amt, $from) . ' = <b>' . bot_money($res, $to) . '</b>';
    $extra = $amt == 1 || $from === 'satoshi' ? '' : "\n1 " . (BOT_SYMBOL[$from] ?? strtoupper($from)) . ' = ' . bot_money($per, $to);
    if ($from === 'satoshi' || $from === 'bitcoin') {
        $btc = $amt * $usd[$from] / $usd['bitcoin'];
        $extra = "\n" . bot_num($btc * 1e8, 0) . ' sats = ' . bot_num($btc, 8) . ' BTC' . $extra;
    }
    return [strip_tags($line), $line . $extra . bot_price_note($usd) . bot_link($slug)];
}

function bot_eth(array $a, callable $rates): array {
    $amt = trim($a[0] ?? ''); $unit = strtolower($a[1] ?? 'ether'); if ($unit === 'eth') $unit = 'ether';
    $exp = ['wei' => 0, 'gwei' => 9, 'ether' => 18];
    if (!preg_match('/^(\d+\.?\d*|\.\d+)$/', $amt) || !isset($exp[$unit])) return bot_usage('ETH unit converter', '/eth 21000 gwei', 'eth-unit-converter');
    $wei = bot_shift_dec($amt, $exp[$unit]);
    $lines = [];
    foreach ($exp as $u => $k) $lines[] = bot_shift_dec($wei, -$k) . ' ' . $u;
    $usd = $rates(); $ether = (float)bot_shift_dec($wei, -18);
    $value = $usd ? "\nValue: " . bot_money($ether * $usd['ethereum'], 'usd') . bot_price_note($usd) : '';
    return [implode(' = ', $lines), '<b>' . bot_h(implode("\n", $lines)) . '</b>' . $value . bot_link('eth-unit-converter')];
}
function bot_shift_dec(string $str, int $k): string {
    [$i, $f] = array_pad(explode('.', $str, 2), 2, '');
    $digits = $i . $f; $point = strlen($i) + $k;
    if ($point < 0) { $digits = str_repeat('0', -$point) . $digits; $point = 0; }
    if ($point > strlen($digits)) $digits .= str_repeat('0', $point - strlen($digits));
    $ip = ltrim(substr($digits, 0, $point), '0'); $ip = $ip === '' ? '0' : $ip;
    $fp = rtrim(substr($digits, $point), '0');
    return $fp !== '' ? $ip . '.' . $fp : $ip;
}

function bot_profit(array $a): array {
    [$inv, $buy, $sell] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null), bot_n($a[2] ?? null)];
    $bf = isset($a[3]) ? bot_n($a[3]) : 0.0; $sf = isset($a[4]) ? bot_n($a[4]) : 0.0;
    if (!bot_ok($inv, $buy, $sell, $bf, $sf) || $inv <= 0 || $buy <= 0 || $sell < 0) return bot_usage('Crypto profit calculator', '/profit 1000 40000 65000 [buy fee %] [sell fee %]', 'crypto-profit-calculator');
    $coins = $inv * (1 - $bf / 100) / $buy; $back = $coins * $sell * (1 - $sf / 100); $p = $back - $inv; $roi = $p / $inv * 100;
    $t = 'Profit: ' . bot_signed($p, bot_num($p, 2)) . ' (' . bot_signed($roi, bot_pct($roi)) . ')';
    return [$t, '<b>' . bot_h($t) . "</b>\nCoins bought: " . bot_num($coins, 8) . "\nYou get back: " . bot_num($back, 2)
        . ($bf || $sf ? "\nFees: " . bot_pct($bf) . ' buy, ' . bot_pct($sf) . ' sell' : '') . bot_link('crypto-profit-calculator')];
}

function bot_dca(array $a): array {
    $amt = bot_n($a[0] ?? null);
    $prices = array_values(array_filter(array_map('bot_n', preg_split('/[,;]+/', $a[1] ?? '')), fn($p) => is_finite($p) && $p > 0));
    $cur = isset($a[2]) ? bot_n($a[2]) : (count($prices) ? end($prices) : NAN);
    if (!bot_ok($amt, $cur) || $amt <= 0 || $cur <= 0 || !$prices) return bot_usage('DCA calculator', '/dca 100 30000,42000,51000 [current price]', 'dca-calculator');
    $coins = 0.0; foreach ($prices as $p) $coins += $amt / $p;
    $inv = $amt * count($prices); $val = $coins * $cur; $pl = $val - $inv; $roi = $pl / $inv * 100;
    $t = 'DCA: ' . count($prices) . ' buys, average price ' . bot_num($inv / $coins, 2);
    return [$t, '<b>' . bot_h($t) . "</b>\nInvested: " . bot_num($inv, 2) . "\nCoins: " . bot_num($coins, 8)
        . "\nValue at " . bot_num($cur, 2) . ': ' . bot_num($val, 2) . "\nProfit/loss: " . bot_signed($pl, bot_num($pl, 2)) . ' (' . bot_signed($roi, bot_pct($roi)) . ')'
        . bot_link('dca-calculator')];
}

function bot_stake(array $a): array {
    [$p, $r, $d] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null), isset($a[2]) ? bot_n($a[2]) : 365.0];
    if (!bot_ok($p, $r, $d) || $p <= 0 || $d <= 0 || $r <= -100) return bot_usage('Staking calculator', '/stake 1000 5 365 (amount, APY %, days)', 'staking-apy-calculator');
    $final = $p * (1 + $r / 100) ** ($d / 365);
    $t = 'After ' . bot_num($d, 0) . ' days: ' . bot_num($final, 2);
    return [$t, '<b>' . bot_h($t) . "</b>\nEarned: " . bot_signed($final - $p, bot_num($final - $p, 2)) . ' at ' . bot_pct($r) . ' APY' . bot_link('staking-apy-calculator')];
}

function bot_apy(string $cmd, array $a): array {
    $r = bot_n($a[0] ?? null); $n = isset($a[1]) ? (int)bot_n($a[1]) : 365;
    if (!bot_ok($r) || $r <= -100 || $n < 1) return bot_usage('APR ↔ APY converter', '/' . $cmd . ' 10 [times compounded per year, default 365]', 'apr-apy-converter');
    if ($cmd === 'apy') { $out = ((1 + $r / 100 / $n) ** $n - 1) * 100; $t = bot_pct($r) . ' APR = ' . bot_pct($out, 4) . ' APY'; }
    else { $out = $n * ((1 + $r / 100) ** (1 / $n) - 1) * 100; $t = bot_pct($r) . ' APY = ' . bot_pct($out, 4) . ' APR'; }
    return [$t, '<b>' . bot_h($t) . "</b>\nCompounded " . $n . ' times a year.' . bot_link('apr-apy-converter')];
}

function bot_odds(string $s): array {
    $s = trim($s);
    if (preg_match('#^(\d+(?:\.\d+)?)\s*[/:-]\s*(\d+(?:\.\d+)?)$#', $s, $m) && $m[2] > 0) $d = 1 + $m[1] / $m[2];
    elseif (preg_match('/^[+-]\d+(?:\.\d+)?$/', $s)) { $x = (float)$s; $d = $x > 0 ? 1 + $x / 100 : ($x < 0 ? 1 + 100 / -$x : NAN); }
    elseif (preg_match('/^(\d+(?:\.\d+)?)%$/', $s, $m) && $m[1] > 0 && $m[1] < 100) $d = 100 / $m[1];
    else $d = bot_n($s);
    if (!bot_ok($d) || $d <= 1) return bot_usage('Odds converter', '/odds 2.5  or  /odds 6/4  or  /odds +150  or  /odds 40%', 'odds-converter');
    $am = $d >= 2 ? ($d - 1) * 100 : -100 / ($d - 1);
    $t = 'Decimal ' . bot_num($d, 4) . ' = ' . bot_frac($d) . ' = ' . ($am > 0 ? '+' : '') . round($am);
    return [$t, '<b>' . bot_h($t) . "</b>\nImplied probability: " . bot_pct(100 / $d) . "\nProfit on a 100 stake: " . bot_num(($d - 1) * 100, 2) . bot_link('odds-converter')];
}
function bot_frac(float $d): string { // best fraction for d − 1 with denominator ≤ 100
    $x = $d - 1; $h0 = 0; $h1 = 1; $k0 = 1; $k1 = 0; $v = $x;
    for ($i = 0; $i < 20; $i++) {
        $a = floor($v); $h2 = $a * $h1 + $h0; $k2 = $a * $k1 + $k0;
        if ($k2 > 100) break;
        [$h0, $h1, $k0, $k1] = [$h1, $h2, $k1, $k2];
        if (abs($v - $a) < 1e-9) break;
        $v = 1 / ($v - $a);
    }
    return (int)$h1 . '/' . (int)$k1;
}

function bot_parlay(array $a): array {
    $stake = bot_n($a[0] ?? null); $legs = array_map('bot_n', array_slice($a, 1));
    if (!bot_ok($stake, ...$legs) || $stake <= 0 || count($legs) < 2 || min($legs) <= 1) return bot_usage('Parlay calculator', '/parlay 10 1.8 2.1 1.5 (stake, then decimal odds)', 'parlay-calculator');
    $odds = array_product($legs);
    $t = count($legs) . '-leg parlay at ' . bot_num($odds, 2) . ': returns ' . bot_num($odds * $stake, 2);
    return [$t, '<b>' . bot_h($t) . "</b>\nProfit: " . bot_num($odds * $stake - $stake, 2) . "\nImplied chance all win: " . bot_pct(100 / $odds) . bot_link('parlay-calculator')];
}

function bot_kelly(array $a): array {
    [$d, $p, $bank] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null), bot_n($a[2] ?? null)];
    $fr = isset($a[3]) ? bot_n($a[3]) : 1.0;
    if (!bot_ok($d, $p, $bank, $fr) || $d <= 1 || $p <= 0 || $p >= 100 || $bank <= 0 || $fr <= 0 || $fr > 1) return bot_usage('Kelly criterion', '/kelly 2.2 50 1000 [fraction, e.g. 0.5]', 'kelly-criterion');
    $b = $d - 1; $q = 1 - $p / 100; $f = ($b * $p / 100 - $q) / $b; $used = max(0, $f * $fr);
    $t = $f <= 0 ? 'No edge: Kelly says don’t bet' : 'Kelly stake: ' . bot_num($used * $bank, 2) . ' (' . bot_pct($used * 100) . ' of bankroll)';
    return [$t, '<b>' . bot_h($t) . "</b>\nYour edge: " . bot_pct(($p / 100 * $d - 1) * 100) . "\nFull Kelly: " . bot_pct($f * 100) . ($fr < 1 ? "\nFraction used: " . bot_num($fr, 2) : '') . bot_link('kelly-criterion')];
}

function bot_wagering(array $a): array {
    [$bonus, $mult] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null)]; $dep = isset($a[2]) ? bot_n($a[2]) : 0.0;
    if (!bot_ok($bonus, $mult, $dep) || $bonus <= 0 || $mult <= 0 || $dep < 0) return bot_usage('Wagering calculator', '/wagering 100 35 [deposit, if the multiplier applies to it too]', 'wagering-calculator');
    $turn = ($bonus + $dep) * $mult;
    $t = 'Wagering needed: ' . bot_num($turn, 2);
    return [$t, '<b>' . bot_h($t) . "</b>\n(" . bot_num($bonus + $dep, 2) . ' × ' . bot_num($mult, 2) . ', at 100% game contribution)' . bot_link('wagering-calculator')];
}

function bot_game(string $g): ?string { $g = strtolower($g); return isset(BOT_YAW[$g]) ? $g : null; }
function bot_sens(array $a): array {
    $s = bot_n($a[0] ?? null); $f = bot_game($a[1] ?? ''); $t = bot_game($a[2] ?? ''); $dpi = isset($a[3]) ? bot_n($a[3]) : NAN;
    if (!bot_ok($s) || $s <= 0 || !$f || !$t) return bot_usage('Sensitivity converter', '/sens 1.2 cs2 valorant [dpi] (cs2, apex, valorant, ow2)', 'sensitivity-converter');
    $out = $s * BOT_YAW[$f] / BOT_YAW[$t];
    $title = BOT_GAME_NAME[$f] . ' ' . bot_num($s, 4) . ' = ' . BOT_GAME_NAME[$t] . ' ' . bot_num($out, 4);
    $cm = bot_ok($dpi) && $dpi > 0 ? "\ncm/360°: " . bot_num(360 / (BOT_YAW[$f] * $s * $dpi) * 2.54, 2) . ' at ' . bot_num($dpi, 0) . ' DPI' : '';
    return [$title, '<b>' . bot_h($title) . '</b>' . $cm . bot_link('sensitivity-converter')];
}
function bot_edpi(array $a): array {
    [$dpi, $s] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null)];
    if (!bot_ok($dpi, $s) || $dpi <= 0 || $s <= 0) return bot_usage('eDPI calculator', '/edpi 800 1.2 (DPI, in-game sensitivity)', 'edpi-calculator');
    $t = 'eDPI: ' . bot_num($dpi * $s, 1);
    return [$t, '<b>' . $t . '</b>' . bot_link('edpi-calculator')];
}
function bot_cm360(array $a): array {
    $g = bot_game($a[0] ?? ''); [$s, $dpi] = [bot_n($a[1] ?? null), bot_n($a[2] ?? null)];
    if (!$g || !bot_ok($s, $dpi) || $s <= 0 || $dpi <= 0) return bot_usage('cm/360 calculator', '/cm360 cs2 1.2 800 (game, sensitivity, DPI)', 'cm-360-calculator');
    $cm = 360 / (BOT_YAW[$g] * $s * $dpi) * 2.54;
    $t = BOT_GAME_NAME[$g] . ': ' . bot_num($cm, 2) . ' cm/360°';
    return [$t, '<b>' . bot_h($t) . '</b> (' . bot_num($cm / 2.54, 2) . ' in)' . bot_link('cm-360-calculator')];
}
function bot_kd(array $a): array {
    [$k, $d] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null)]; $as = isset($a[2]) ? bot_n($a[2]) : 0.0;
    if (!bot_ok($k, $d, $as) || $k < 0 || $d < 0 || $as < 0) return bot_usage('K/D ratio calculator', '/kd 25 10 [assists]', 'kd-ratio-calculator');
    $t = 'K/D: ' . bot_num($d > 0 ? $k / $d : $k, 2);
    return [$t, '<b>' . $t . '</b>' . (isset($a[2]) ? "\nKDA: " . bot_num($d > 0 ? ($k + $as) / $d : $k + $as, 2) : '') . bot_link('kd-ratio-calculator')];
}
function bot_winrate(array $a): array {
    [$w, $l] = [bot_n($a[0] ?? null), bot_n($a[1] ?? null)]; $tg = isset($a[2]) ? bot_n($a[2]) : NAN;
    if (!bot_ok($w, $l) || $w < 0 || $l < 0 || $w + $l == 0) return bot_usage('Win rate calculator', '/winrate 30 20 [target %]', 'win-rate-calculator');
    $g = $w + $l; $t = 'Win rate: ' . bot_pct($w / $g * 100) . ' over ' . bot_num($g, 0) . ' games';
    $need = '';
    if (bot_ok($tg) && $tg > 0 && $tg < 100) $need = "\nWins in a row to reach " . bot_pct($tg) . ': ' . max(0, (int)ceil(($tg / 100 * $g - $w) / (1 - $tg / 100) - 1e-9));
    return [$t, '<b>' . bot_h($t) . '</b>' . $need . bot_link('win-rate-calculator')];
}
function bot_teams(string $rest): array {
    if (!preg_match('/^(\d+)\s+(.+)$/s', trim($rest), $m)) return bot_usage('Random team generator', '/teams 2 Ann, Ben, Cat, Dan', 'random-team-generator');
    $n = (int)$m[1]; $names = array_values(array_filter(array_map('trim', preg_split('/[,\n]+/', $m[2])), 'strlen'));
    if ($n < 2 || count($names) < $n) return bot_usage('Random team generator', '/teams 2 Ann, Ben, Cat, Dan (at least as many names as teams)', 'random-team-generator');
    $names = array_slice($names, 0, 100); shuffle($names);
    $teams = array_fill(0, $n, []); foreach ($names as $i => $x) $teams[$i % $n][] = $x;
    $out = []; foreach ($teams as $i => $t) $out[] = '<b>Team ' . ($i + 1) . ':</b> ' . bot_h(implode(', ', $t));
    return [$n . ' random teams', implode("\n", $out) . bot_link('random-team-generator')];
}

// ---------- Telegram update → API method (returned in the webhook response) ----------
function bot_handle(array $u, ?callable $rates = null): ?array {
    if (isset($u['inline_query'])) {
        $q = $u['inline_query']; $ans = bot_answer((string)($q['query'] ?? ''), $rates);
        $results = [];
        if ($ans && $ans[0] !== 'Help') {
            $results[] = ['type' => 'article', 'id' => substr(md5($ans[1]), 0, 16), 'title' => preg_match('/^.{0,120}/us', $ans[0], $tm) ? $tm[0] : 'Result',
                          'description' => 'Tap to send', 'input_message_content' => ['message_text' => $ans[1], 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]]];
        }
        $r = ['method' => 'answerInlineQuery', 'inline_query_id' => $q['id'], 'results' => $results, 'cache_time' => 30, 'is_personal' => false];
        if (!$results) $r['button'] = ['text' => 'How to use: e.g. 0.5 btc gbp, odds 6/4', 'start_parameter' => 'help'];
        return $r;
    }
    $msg = $u['message'] ?? null;
    if (!$msg || !isset($msg['text'], $msg['chat']['id'])) return null;
    $text = (string)$msg['text'];
    $private = ($msg['chat']['type'] ?? '') === 'private';
    $ans = bot_answer($text, $rates);
    if (!$ans) {
        if (!$private) return null; // stay quiet in groups unless addressed with a known command
        $ans = ['?', "Sorry, I didn't understand that. Try <code>0.5 btc gbp</code> or <code>/odds 6/4</code>, or send /help."];
    }
    return ['method' => 'sendMessage', 'chat_id' => $msg['chat']['id'], 'text' => $ans[1], 'parse_mode' => 'HTML',
            'link_preview_options' => ['is_disabled' => true], 'reply_parameters' => ['message_id' => $msg['message_id'] ?? 0, 'allow_sending_without_reply' => true]];
}
