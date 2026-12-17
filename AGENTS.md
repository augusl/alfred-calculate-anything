# AGENTS.md

## Cursor Cloud specific instructions

This is **Calculate Anything**, an Alfred 6.0.6 workflow for macOS, written in PHP 8.3–8.6. It performs natural language calculations and conversions (currency, cryptocurrency, units, percentages, px/em/rem, time, VAT, data storage, color, text length).

### Project structure

- `info.plist` and `workflow/run.sh` — Alfred Script Filters, settings and PHP selection
- `process.php` — CLI entry point taking an action and query. Also supports the older `$query` and `$action` include interface
- `len` and `count` measure the original text in `process.php` before query normalization. They return UTF-8 byte and Unicode code point counts, respectively.
- `alfred/Alfred.php` — helper functions for Alfred integration (env vars, translations, file I/O)
- `workflow/calculateanything.php` — core `CalculateAnything` class
- `workflow/tools/` — individual calculator modules (currency, units, percentage, etc.)
- `workflow/lib/clear.php` — cache clearing entry point for `_caclear`
- `lang/` — English, Spanish, Swedish and Simplified/Traditional Chinese translations with `-keys.php` input aliases
- `data/` — static data files (e.g. `crypto-currencies.json`)

### Running the application

Since this is an Alfred workflow (not a web app), test via CLI:

```bash
php -r '$query = "100km to m"; $action = ""; include "process.php";'
```

For keyword-triggered actions, set `$action` or pass it as the first CLI argument.

```bash
php -r '$query = "+15 days"; $action = "time"; include "process.php";'
php -r '$query = "of 400"; $action = "vat"; putenv("vat_percentage=16"); include "process.php";'
php process.php len '你好, 世界'
php process.php count '你好, 世界'
```

Output is Alfred-compatible JSON (`{"items": [...]}`).

### Tests and packaging

Run the offline tests, build the workflow and check the packaged Script Filter commands.

```bash
php tests/run.php
python3 scripts/package.py
python3 tests/alfred.py dist/Calculate-Anything-4.4.0.alfredworkflow
```

Pass PHP binary paths after the archive to check additional versions.

### Linting

```bash
phpcs --standard=phpcs.xml workflow/ alfred/ process.php
phpmd workflow/ text phpmd.xml
```

`phpcs` and `phpmd` are installed globally via Composer (`~/.config/composer/vendor/bin/`). Ensure `$HOME/.config/composer/vendor/bin` is in `PATH`.

### Dependencies

- Runtime requires PHP CLI with mbstring. Composer installation is optional. Intl provides Unicode normalization and localized dates. BCMath preserves large storage values.
- Dev tools: `phpcs` and `phpmd` (installed globally via `composer global require`)
- Live rates use cURL. Fixer and the keyed CoinMarketCap endpoint require keys. Frankfurter and opt-in public CoinMarketCap quotes work without keys. Regression tests use offline fixtures.
- Use `scripts/update_crypto.py` with complete, ID-sorted active map pages to refresh the bundled directory. See README.md for the request parameters.
