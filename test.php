<?php
// Offline check of the bot's replies with fixed prices: php test.php
require __DIR__ . '/bot.php';
$p = ['bitcoin' => ['usd' => 50000, 'eur' => 46000, 'gbp' => 39000, 'aud' => 76000], 'tether' => ['usd' => 1, 'eur' => 0.92, 'gbp' => 0.78, 'aud' => 1.52],
      'ethereum' => ['usd' => 1500, 'eur' => 1380, 'gbp' => 1170, 'aud' => 2280]];
$rates = fn() => bot_usd_table($p) + ['_updated' => time()];
$fail = 0;
$check = function (string $in, string $expect) use ($rates, &$fail) {
    $r = bot_answer($in, $rates);
    $ok = $r && str_contains(strip_tags($r[1]), $expect);
    if (!$ok) $fail++;
    echo ($ok ? 'ok   ' : 'FAIL ') . str_pad($in, 34) . ($r ? strtok(strip_tags($r[1]), "\n") : 'no answer') . "\n";
};
$check('0.5 btc gbp', '£19,500.00');
$check('/convert 100 usdt eur', '€92.00');
$check('/sats 25000', '0.00025 BTC');
$check('/eth 21000 gwei', '0.000021 ether');
$check('/profit 1000 40000 65000', '+625');
$check('/dca 100 30000,42000,51000', '39,087.59');
$check('/apy 10', '10.5156% APY');
$check('/odds 6/4', '+150');
$check('/parlay 10 1.8 2.1 1.5', '56.7');
$check('/kelly 2.2 50 1000', '83.33');
$check('/wagering 100 35', '3,500');
$check('/sens 1.2 cs2 valorant', '0.3771');
$check('/cm360 cs2 1.2 800', '43.3 cm');
$check('/kd 25 10 5', 'KDA: 3');
$check('/winrate 30 20 70', '17');
$check('/teams 2 Ann, Ben, Cat, Dan', 'Team 2');
echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
