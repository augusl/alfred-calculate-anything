# Changelog

### v4.4.0

- Enhanced world clocks with English, Simplified Chinese, Traditional Chinese, Spanish and Swedish city/region aliases (e.g. `time tokyo`, `time nyc`, `时间 纽约`, `時間 倫敦`), showing the zone name and offset difference in the subtitle.
- Added `time world` (`时间 世界`, `時間 世界`) and a **World clocks** setting for comparing cities with your local time. Press `⌘+Return` on any date or clock result to copy ISO 8601 with the UTC offset.
- Added explicit target time zone conversion via `to`/`in`/`->`/`转`/`轉` (e.g. `time 15:00 nyc to tokyo`, `时间 明天上午9点转纽约`).
- Fixed Chinese dates after a city or a duration. Queries such as `时间 +5 天 今年 纽约` use the city's calendar year.
- Preserved standalone time zone abbreviations such as `PST` and `JST` and skipped empty date formats.
- Dates and weekdays now use the first valid time on days that skip midnight. Explicit clock times inside a daylight saving gap are rejected.

### v4.3.4

- Fixed an upgrade issue that could leave only `0` working as a numeric trigger. Importing this version restores all 27 numeric prefixes, including those used by `1usd`, `1btc` and `１公里转米`.

### v4.3.3

- Fixed clocks before weekdays in English and Chinese. `1200 Monday`, `3pm next Monday` and ISO times ending in `Z` now keep the intended time. Invalid clock minutes are rejected.
- Restored `time 2024-03-01 +100 Monday` as a count of Mondays. With a clock, `09:00 +530 Monday` still uses UTC+05:30. Use `+100 Mondays` to make the count explicit in either case.

### v4.3.2

- Fixed weekday calculations with time zones such as `GMT+8`, `UTC+0800` and `Etc/GMT+8`. A clock before the weekday keeps its time. Invalid and conflicting offsets are rejected.
- Kept weekday shifts in the order entered, including `time 2024-03-01 +1 month 12:00+2 monday`. Simplified and Traditional Chinese queries now use the same time zone when choosing the year and calculating the date.
- Added a time zone label to results for shorthand such as `time 2024-03-01 -5`. Adding a unit, as in `-5 days`, switches to date arithmetic.

### v4.3.1

- Fixed time calculations with abbreviations, fortnights and named weekdays. `+15 mins`, `- 1 fortnight` and `+2 monday` keep their quantities and follow the order entered.
- Fixed the year used by Simplified and Traditional Chinese dates near New Year when a quantity precedes the time zone.
- Preserved fractional seconds in Unix millisecond timestamps, short intervals and countdowns, including across daylight saving changes.
- Incomplete inputs such as `+15` and `12-31 days` now prompt for a valid date. Use `GMT+15` for a clock or `12 - 31 days` to subtract from a short Unix timestamp.

### v4.3.0

- Added `len` for UTF-8 bytes and `count` for Unicode code points, following [Alfred Strlen](https://github.com/crispgm/alfred-strlen). Return copies and pastes the count into the active app.
- Added Chinese keywords `字节数`, `位元組數`, `字符数` and `字元數`. All six keywords measure the original input, including spaces and combining marks.

### v4.2.4

- Fixed timestamps, countdowns and date differences across time zones. Relative dates and times use the input zone's calendar, including at midnight and New Year.
- Enter a time zone alone, such as `time America/New_York`, to see its local clock. Queries also accept PHP's legacy zone names.
- Rejected incomplete expressions such as `2024-03 hours` and out-of-range time zone offsets. Compact subtraction still handles month ends, clocks and Unix timestamps.

### v4.2.3

- In Chinese, `- 2月` subtracts two months even when followed by a clock or time zone. To compare dates, use `到` or `至`, or include the year or day in the second date.
- Fixed compact date ranges such as `2024年3月1日-2024年2月29日`. Incomplete expressions such as `2024-03-01 hours` now return an error.
- Accepted fixed offsets such as `GMT+8`, `GMT-04:30` and `UTC+08:00` in time queries.
- Added `America/Ciudad_Juarez`, `America/Coyhaique` and `Europe/Kyiv` to the time zone menu. Existing selections, including `Europe/Kiev`, remain available.

### v4.2.2

- Fixed numeric tickers such as `1 888 in USD` and default targets for `1 401JK`. Grouped amounts such as `1 888 USD` still work.
- Fixed currency names ending in a Swedish conversion word, including `Kyrgyzstani som` and `Uzbekistan som`.
- Preserved month-end and leap-year adjustments when a clock time or time zone follows the offset. Named time zones such as `America/New_York` are accepted.
- Concurrent cryptocurrency lookups now merge their cached prices under a short lock after each network request.

### v4.2.1

- Fixed full currency names such as `100 us dollars` and `100 canadian dollars` so they use the configured targets. Full-width `＠` works for exact crypto lookups.
- Custom tickers now match without regard to case. Ambiguous active matches return an error. The workflow refreshes old custom prices while preserving cached CoinMarketCap IDs.
- Applied signed date offsets from left to right, including month-end and leap-day adjustments. Fixed Chinese month subtraction in chains and rejected conflicting time-of-day labels.
- Preserved explicit time zones during date calculations and corrected elapsed hours, minutes and seconds across daylight saving changes.

### v4.2.0

- Refreshed the CoinMarketCap directory to 7,672 assets. Use `@slug` to select a specific asset. Built-in prices are fetched and cached by ID. Old ticker-only quotes expire on upgrade.
- Added optional public CoinMarketCap quotes and Frankfurter daily reference rates. The default crypto cache lifetime is now one hour. Explicit cache settings take precedence.
- Aligned the five language catalogues, covering 154 current fiat codes plus regional rates, metals and legacy entries. Added Simplified and Traditional Chinese crypto aliases and fixed the peso and cedi signs.
- Corrected month subtraction, short-month and leap-year arithmetic, Chinese midnight and date ranges. Shared the time icon across all three keywords and removed obsolete settings translations.

### v4.1.1

- Fixed Chinese date ranges, countdowns, partial dates, midnight, weekday offsets and percentage expressions with spaces. Spanish and Swedish dates now use local midnight for tomorrow and yesterday.
- Corrected localized pixel bases, ambiguous VAT input, mixed-unit rounding and full-width dollar signs. Existing Chinese currency names remain valid.
- Prevented unranked coins from overriding ranked quotes. Ambiguous quotes are skipped. Numeric tickers require a target or a slug.
- The launcher now skips incompatible PHP installations without starting a second interpreter on a successful query.

### v4.1.0

- Updated the Script Filters for Alfred 6.0.6 and PHP 8.3–8.6. One filter handles numeric prefixes, including full-width digits. All filters pass the query as a literal argument.
- Added Simplified and Traditional Chinese, including localized results, error messages, date expressions and separate keywords for time, VAT and color.
- Replaced the older date dependencies with PHP's built-in date handling. Fixed time zones, calendar differences, workdays and timestamp conversion.
- Corrected unit factors, data sizes, percentage comparisons, VAT calculations, typography conversions and clipboard values. Zero and negative inputs are supported.
- Enabled the color keyword and conversions in both directions, including alpha channels.
- Fixed fiat and cryptocurrency cross-rates, configurable target currencies and quote caching. The workflow now requests only missing cryptocurrency quotes and handles provider errors without exposing API keys.
- Added offline regression tests and a script for building and testing the importable workflow.

### v4.0.7

- Fixed: Removed old file from process

### v4.0.6

- Improved: Percentages matcher
- Improved: Added RMB alias of CNY
- Fixed: Updated currency conversion error output
- Fixed: Updated cryptocurrency conversion error output
- Fixed: Updated API Key description in config window

### v4.0.5

- Fixed: rerun was returning false to Alfred and caused an issue in some cases

### v4.0.4

- Improved: Display error message if no API key is set
- Improved: Minor bug fixes

### v4.0.3

- Improved: exchangeratehost now requires an API key so it has been removed in favor of Fixer.io, there's no point in maintaining two different services if both require user registration to get an API key
  
### v4.0.2

- Fixed: Missing normalizer_normalize on certain PHP installations

### v4.0.1

- Improved: Workflow description now includes more examples
- Fixed: Not able to convert to multiple default currencies if the first default currency is the same as the input currency
- Fixed: Some users were not able to use currency conversion, depending on their PHP installation
- Fixed: Time keyword not working in PHP 8.2+
- Fixed: Time keyword not grabbing the new config value for Alfred 5

### v4.0.0

- New: Now the workflow uses the new Alfred 5 Configuration window
- New: Now you can convert from fiat currency to crypto currency
- New: Now you can convert from crypto currency to fiat currency
- New: Now you can use negative numbers for example `-25F to C`
- New: Now you can use numbers starting with dot for example `.250km to meters`
- New: Added new language: Swedish
- New: Added new option to configure the decimals separator to support multiple inputs
- New: Added new option to configure the number of decimals in currency conversions
- New: Added new option to configure the number of decimals in cryptocurrency conversions
- New: Added new option to configure the output format of numbers
- New: Added keyword _clear to clear all workflow cache
- Improved: Unit conversion works a lot better and the code was reduced a lot
- Fixed: Time keyword not working with certain PHP versions
- Fixed: Binary mode not working for data storage conversions
- Removed: Auto updater was removed as Alfred 5 will handle future updates
- Removed: The old key `ca` to configure the workflow is removed
- Removed: Convertor library was removed
- Many fixes and improvements to list them all.
  
### v3.5.0

- Changed: Currency conversion is prioritized over cryptocurrencies, there`s thousands of useless cryptocurrencies and some use the same code, for example British Pound and Crypto Good Boy Points both use the code GBP, now if you try to convert 100 GBP it will default to British Pound, you can still configure it to use the crypto if you prefer it that way
- Fixed: Crytocurrency to currency noy working correctly when the currency cache was expired

### 3.4.0

- New: You can now provide a workflow variable to define the duration of the currencies cache
- New: Support for more cryptocurrencies, up to 5,000
- New: You can also define custom cryptocurrencies
- Updated: Fixer.io API now uses API Layer, the workflow will check your API key to make sure the correct endpoint is used.
- Improved: Now the workflow shows a message when it's updating currency and cryptocurrencies rates
- Improved: Replaced file_get_contents with curl for some operations
- Fixed: datastorage_force_binary was not working as expected
- Fixed: No output in cryptocurrencies when "from" and "to" were the same
- Fixed: Error on updater not working correctly with some PHP versions

### 3.3.0

- Updated dependencies

### 3.2.0

- New: Added Power units w, kw, ps, and hp.
- New: Added knot
- Improved: Fixer API error handling
- Fixed: Time errors caused by workflow missing user configuration
- Fixed: Currency format error

### 3.1.1

- Improved: Mac OS Monterey support
- Fixed: Support vat percentage with decimals
- Fixed: Spelling error

### 3.0.2

- Changed: Time keyword changed to "argument required" to not display results when not required
- Improved: Configuration menu, when entering to a submenu now you can go back to the main menu instead of closing Alfred
- Improved: Updates message in results
- Improved: Previous settings migration
- Fixed: Round units conversion

### 3.0.1

- New: Quart now defaults to US Quart (0.946353 Liters) to mimic the same results as other converters. You can sill type `1 uk quart in liter` or `1 ukqt in liter` or `1 us quart in liter`
- Improved: Decimals formatting
- Improved: Added eurs keyword
- Fixed: Temperature conversion not working
- Fixed: Cache folder not created for new installations
- Fixed: Forgot to change the name of a env variable after a PR in time conversions

### 3.0.0

- New: Now the Workflow settings are saved in the workflow variables, if you configure alfred to use Dropbox now the settings of the workflow will also be synced. Existing config will be converted automatically on update.
- New: Added support for data storage: Byte, Kilobyte, Megabyte, Gigabyte, Terabyte, Petabyte, Exabyte, Zettabyte, Yottabyte, bit, Kibibyte, Mebibyte, Gibibyte, Tebibyte, Pebibyte, Exbibyte, Zebibyte, Yobibyte.
- New: Added US Gallon in Volume conversions
- New: Added Fluid Ounces in Volume conversions
- New: Gallon now defaults to US Gallon (3.78541 Liters) to mimic the same results as other converters. You can sill type `1 uk gal in liter` or `1 ukgal in liter` `1 uk gallon in liter` or `1 us gal in liter`
- New: Pint now defaults to US Pint (0.473176 Liters) to mimic the same results as other converters. You can sill type `1 uk pint in liter` or `1 uk pint in liter` `1 uk pt in liter` or `1 us pint in liter`
- New: Added stopword `as` so you can type `1 kilometer as meters` or `1km as m`, etc.
- New: Added stopword `en` (spanish) so you can type `1 kilometro en metros` or `1km en m`, etc.
- New: When downloading rates the workflow will rerun it's query to update the results
- New: The workflow was restructured and some parts were rewritten
- New: Added millas, milla, miles, mile, keywords so you can type `4 miles in feet`
- New: Updated documentation and examples
- Improved: Updater, now displays notifications using alfred and will also notify you in the results
- Improved: Updated translations
- Improved: Added space between number and unit/currency for better readability
- Improved: Removed some dependencies
- Fixed: Subtitle not formatted according the currency locale in crypto conversions
- Fixed: Error in subtitle for time conversions (milliseconds)
- Fixed: Incorrect Time Unit Conversion
- Fixed: Incorrect crypto conversion when downloading updated currency rates
- Fixed: crypto currencies result now displays default workflow icon instead of an empty space

### 2.1.0

- New: Removed exchangeratesapi as it now requires an API Key
- New: Added exchangerate.host
- New: Improved configuration. Now displays a list of time zones to choose from
- New: Improved configuration. Now displays a list of currencies to choose from
- New: Improved configuration. Now displays a list of languages to choose from
- Fixed: Unable to run/save configuration on certain cases

### 2.0.4

- New: Improved natural language for percentages 40 as a % of 50 = 80%, 20 is what % of 50 = 40%
- Fixed: Modifier keys for units (command key to copy value without format)
- Fixed: Modifier keys for percentages (command key to copy value without format)
- Fixed: Percentages now working even if there are no spaces in the query (6000-10%)
- Fixed: An error in vat calculation that when pressing enter the wrong value was copied to clipboard

### 2.0.3

- New: Improved currency conversion speed.
- New: You can use quick calculations for VAT.
- New: Added calculate clear to easily clear the workflow cache, settings or both.
- Changed: Vat action modifiers to be the same as currency, etc.
- Fixed: months to year calculation
- Fixed: updater error causing the workflow to not work

### 2.0.2

- Changed: standard output for percentage calculations
- Fixed: Error that prevented the conversion of some units
- Fixed: unit conversion displaying null in Alfred
- Fixed: vat calculations not able to use natural language
- Improved: Detection of units
- Improved: Detection of percentages
- Improved: Language translations

### 2.0.1

- New: Improved actions modifiers, more info in the docs.
- Fixed: Error when saving base currencies

### 2.0.0

- New: Complete rewrite to be more maintainable and extendable
- New: Added cryptocurrencies support
- New: Actions mofidiers, you can press CMD or option to copy the value in different formats
- New: Display exchange rate conversions in multiple currencies at once
- New: Added new workflow updater

### 1.0.7

- Fixed a bug where some configuration was saves in lowercase causing some problems with dates and currency formatting

### 1.0.6

- New: pixels, em, rem, pt calculations example: 12px or 12px to em or 12px to rem or 12px to pt
- New: Added today + X workdays
- Updated translations
- Fixed currency now works correctly with decimals and commas
- Fixed some units conversion not working

### 1.0.5

- New: Added new way to configure the workflow
- New: Added OneUpdated for automatic updates
- Fixed percentage calculation error
- Improved decimal places to ignore last 0 for example 17.50 becomes 17.5
- Improved the workflow, cleaning and removing nodes and code

### 1.0.4

- Fixed speed calculations not working

### 1.0.3

- Changed currency cache expiration to 2 hours for fixer.io and 12 hours for exchangerates

### 1.0.2

- Added support for fixer.io
- Some cleanup

### 1.0.1

- FIXED Decimal pints to display values correcly from currencies
- FIXED currency conversions to base currency always displayed the $ symbol
- FIXED currency conversions from base currency eur to EUR triggered error

### 1.0.0

- Initial release

## License

This project is licensed under the MIT License. See [LICENSE.md](LICENSE.md) for details.
