# CoinPlayHub Telegram bot

A small PHP Telegram bot that runs crypto, betting and gaming calculators in chat. It is the code behind **[@CoinplayhubBot](https://t.me/CoinplayhubBot)**, the Telegram companion to the free calculators at **[CoinPlayHub](https://coinplayhub.bet/tools/)**.

Try it without installing anything: open [@CoinplayhubBot](https://t.me/CoinplayhubBot) and send `0.5 btc gbp`, or type `@CoinplayhubBot odds 6/4` in any chat.

## What it does

| Command | Example | Full calculator |
|---|---|---|
| Convert crypto at live CoinGecko prices | `/convert 0.5 btc gbp` or just `0.5 btc gbp` | [Crypto converter](https://coinplayhub.bet/tools/crypto-converter/) |
| Sats to BTC and money | `/sats 25000` | [Sats converter](https://coinplayhub.bet/tools/sats-converter/) |
| Wei, gwei, ether (exact) | `/eth 21000 gwei` | [ETH unit converter](https://coinplayhub.bet/tools/eth-unit-converter/) |
| Profit and ROI after fees | `/profit 1000 40000 65000 0.1 0.1` | [Crypto profit calculator](https://coinplayhub.bet/tools/crypto-profit-calculator/) |
| Dollar-cost averaging | `/dca 100 30000,42000,51000` | [DCA calculator](https://coinplayhub.bet/tools/dca-calculator/) |
| Staking returns | `/stake 1000 5 365` | [Staking calculator](https://coinplayhub.bet/tools/staking-apy-calculator/) |
| APR ↔ APY | `/apy 10` · `/apr 10.5` | [APR to APY converter](https://coinplayhub.bet/tools/apr-apy-converter/) |
| Betting odds | `/odds 6/4` · `/odds +150` · `/odds 2.5` | [Odds converter](https://coinplayhub.bet/tools/odds-converter/) |
| Parlay / accumulator | `/parlay 10 1.8 2.1 1.5` | [Parlay calculator](https://coinplayhub.bet/tools/parlay-calculator/) |
| Kelly stake | `/kelly 2.2 50 1000 0.5` | [Kelly criterion](https://coinplayhub.bet/tools/kelly-criterion/) |
| Bonus wagering | `/wagering 100 35` | [Wagering calculator](https://coinplayhub.bet/tools/wagering-calculator/) |
| Game sensitivity | `/sens 1.2 cs2 valorant 800` | [Sensitivity converter](https://coinplayhub.bet/tools/sensitivity-converter/) |
| cm/360 and eDPI | `/cm360 cs2 1.2 800` · `/edpi 800 1.2` | [cm/360 calculator](https://coinplayhub.bet/tools/cm-360-calculator/) |
| K/D and win rate | `/kd 25 10 5` · `/winrate 30 20 60` | [K/D calculator](https://coinplayhub.bet/tools/kd-ratio-calculator/) |
| Random teams | `/teams 2 Ann, Ben, Cat, Dan` | [Team generator](https://coinplayhub.bet/tools/random-team-generator/) |

Every reply links to the matching calculator page. In groups the bot answers only its own commands.

## How it works

- `bot.php`: parses a message and returns the reply. Plain functions; the only network call is a CoinGecko price fetch, cached for 2 minutes in `data/rates.json`.
- `webhook.php`: Telegram's webhook. It checks Telegram's secret header and returns the reply **in the HTTP response**, so the webhook never needs the bot token.
- `setup.php`: run once from the command line to register the webhook, command menu and descriptions.

## Run your own copy

Needs PHP 8.1+ with curl, on a server Telegram can reach over HTTPS.

1. Create a bot with [@BotFather](https://t.me/BotFather) (`/newbot`) and, for inline mode, send `/setinline`.
2. Upload the files so `webhook.php` is reachable at a public https URL, and make `data/` writable by PHP.
3. Give the web server a random webhook secret in the `TELEGRAM_WEBHOOK_SECRET` environment variable (`openssl rand -hex 32`).
4. Run the setup once, keeping the token out of your shell history and out of the repository:

```bash
read -rs TELEGRAM_BOT_TOKEN && export TELEGRAM_BOT_TOKEN
TELEGRAM_WEBHOOK_SECRET=your-secret WEBHOOK_URL=https://example.com/webhook.php php setup.php
```

Never commit your token. `.gitignore` already excludes `.env`, `*.token` and the `data/` cache.

## Test

```bash
php test.php
```

Checks the replies offline with fixed prices.

## Disclaimer

Results are estimates for education, not financial, tax or betting advice. Prices come from [CoinGecko](https://www.coingecko.com/).

## Licence

MIT. See [LICENSE](LICENSE). Made by [CoinPlayHub](https://coinplayhub.bet/). The maths is also available as a JavaScript module: [coinplayhub-calc](https://github.com/thomasfhaas7-dev/coinplayhub-calc1).
