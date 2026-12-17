# Calculate Anything

Calculate Anything is a natural language calculator for **Alfred 6.0.6** on macOS. It runs on **PHP 8.3–8.6**. Start with a number for conversions. Use `time`, `vat` or `color` for dates, tax and colors, and `len` or `count` for text length.

<p align="center">
<img src="https://i.ibb.co/LZnQcCL/calculate-anything-gh.jpg">
</p>

## Installation

1. Install a PHP CLI with `mbstring`. With Homebrew, run `brew install php`. The launcher tries PHP on the shell path, then Homebrew on Apple Silicon and Intel Macs. It skips versions below 8.3 and interpreters without `mbstring`.
2. To build from source, run `python3 scripts/package.py` in the repository. The workflow includes all its PHP code and runs without Composer or a `vendor` directory.
3. Double-click the `.alfredworkflow` file in `dist/` and import it into Alfred. Open **Configure Workflow** to choose a language, number formats, default currencies, time zone, VAT rate and pixel base.

Unit, storage, percentage, typography, date, VAT and color calculations work offline. Online rates require PHP cURL. Choose a provider or enter a key as described below. The optional PHP Intl extension adds Unicode normalization and localized day and month names. Enable BCMath for exact large byte and bit counts beyond floating-point precision.

## 简体中文与繁體中文

在 **Configure Workflow → Language** 中选择 **简体中文** 或 **繁體中文**。两种中文模式均支持简繁混合输入、英文缩写及全角数字。默认语言是英文。时间、税额和颜色的中文关键词也可直接使用。

在 **Configure Workflow → Language** 選擇 **繁體中文** 後，結果、操作提示及錯誤訊息會以繁體中文顯示。可在同一頁設定時區、匯率金鑰、稅率及像素基準。

| 功能 | 简体中文 | 繁體中文 |
| --- | --- | --- |
| 长度 / 長度 | `100公里转米` | `100公里轉公尺` |
| 存储 / 儲存 | `1千字节转比特` | `8位元換位元組` |
| 百分比 | `20占50的百分比` | `20佔50的百分比` |
| 字号 / 字級 | `12像素转rem` | `12像素轉rem` |
| 时间 / 時間 | `时间 明天下午3点半` | `時間 3個工作日後` |
| 世界时钟 / 世界時鐘 | `时间 世界`、`时间 纽约`、`时间 15:00 转 东京` | `時間 世界`、`時間 紐約`、`時間 15:00 轉 東京` |
| UTF-8 字节数 / 位元組數 | `字节数 你好` → 6 | `位元組數 你好` → 6 |
| Unicode 字符数 / 字元數 | `字符数 你好` → 2 | `字元數 你好` → 2 |
| 税额 / 稅額 | `增值税 400` | `營業稅 400` 或 `增值稅 400` |
| 颜色 / 顏色 | `颜色 #09f 转 rgb` | `顏色 #09f 轉 rgb` |
| 汇率 / 匯率 | `100美元转人民币` | `100美元轉新台幣` |
| 加密货币 / 加密貨幣 | `0.5比特币换以太坊` | `1比特幣換台幣` |

- `len` 统计 UTF-8 字节数，`count` 统计 Unicode 码点。空格也计入长度。按回车复制并粘贴数字。
- `len` 計算 UTF-8 位元組數，`count` 計算 Unicode 碼位。空格也計入長度。按 Return 複製並貼上數字。
- 人民币请用 `CNY`、`RMB` 或 `人民币`。`¥` 和 `￥` 均表示日元。只输入年或月时，取该年或该月首日零点。`晚上12点` 表示次日零点。
- 人民幣請用 `CNY`、`RMB` 或 `人民幣`。`¥` 和 `￥` 均表示日圓。只輸入年或月時，取該年或該月首日零點。`晚上12點` 表示次日零點。

`时间 2024年1月1日到2024年3月1日有几天` → `60天`。若要查看年月日的差距，可用 `時間 2024年1月1日至2024年3月1日` → `2個月`。

- `时间 2024年3月31日 - 1月 下午3点` 表示减一个月，得到 2024 年 2 月 29 日 15:00。计算日期差可用 `今年3月1日到3月 下午3点` 或 `今年3月1日 - 3月1日 下午3点`，结果都是 15 小时。
- `時間 2024年3月31日 - 1月 下午3點` 表示減一個月，得到 2024 年 2 月 29 日 15:00。計算日期差可用 `今年3月1日至3月 下午3點` 或 `今年3月1日 - 3月1日 下午3點`，結果都是 15 小時。
- 日期按输入顺序计算。连续加减时请写出每一步的运算符，例如 `时间 2024年3月1日 - 3月 + 1天` 得到 2023 年 12 月 2 日。`下午3点` 和 `下午15点` 都表示 15:00。遇到 `上午13点` 这类冲突写法时会提示修改。
- 日期按輸入順序計算。連續加減時請寫出每一步的運算符號，例如 `時間 2024年1月31日加1個月加1天` 得到 2024 年 3 月 1 日。`晚上9點` 和 `晚上21點` 都表示 21:00。遇到 `中午10點` 這類衝突寫法時會提示修改。
- `时间 纽约` 显示纽约时间以及相对本地时区的时差。`时间 世界` 列出多个城市。在 **World clocks** 填入 `纽约, 伦敦, 东京` 可自定义列表，并在日期时间结果下显示这些城市的对应时间。按 **Command + Return** 复制含时区偏移的 ISO 8601 时间。
- `時間 紐約` 顯示紐約時間及其與本地時區的時差。`時間 世界` 列出多個城市。在 **World clocks** 填入 `紐約, 倫敦, 東京` 可自訂清單，並在日期時間結果下顯示這些城市的對應時間。按 **Command + Return** 複製含時區偏移的 ISO 8601 時間。
- `时间 明天上午9点 纽约` 把纽约明早 9 点换算到本地，`时间 明天上午9点 转 纽约` 把本地明早 9 点换算到纽约。`时间 纽约2024年3月1日下午3点转东京` 得到东京 3 月 2 日早上 5 点。
- `時間 明天上午9點 紐約` 把紐約明早 9 點換算至本地，`時間 明天上午9點 轉 紐約` 把本地明早 9 點換算至紐約。`時間 紐約2024年3月1日下午3點轉東京` 得到東京 3 月 2 日早上 5 點。
- `时间 GMT+8 下周一上午9点` 按东八区计算。日期后的 `-5` 表示 UTC−5，`-5 天` 表示减 5 天。指定目标时区可写 `转 UTC-5`、`转 UTC+0530` 或 `转 +05:30`。
- `時間 GMT+8 下週一上午9點` 依東八區計算。日期後的 `-5` 表示 UTC−5，`-5 天` 表示減 5 天。指定目標時區可寫 `轉 UTC-5`、`轉 UTC+0530` 或 `轉 +05:30`。
- `时间 1200 下周一` 和 `时间 下周一中午12点` 等效。要指定第 100 个星期一，写 `+100 Mondays`，指定时区可写 `UTC+01:00`。
- `時間 1200 下週一` 和 `時間 下週一中午12點` 相同。要指定第 100 個星期一，請寫 `+100 Mondays`，指定時區可寫 `UTC+01:00`。
- `时间 今年 +1 天 America/New_York` 按纽约当地年份计算元旦的次日。`时间 +15 mins` 表示 15 分钟后。
- `時間 今年 +1 天 America/New_York` 依紐約當地年份計算元旦的隔天。`時間 +15 mins` 表示 15 分鐘後。

在 **汇率来源** 选择 **Frankfurter** 即可免密钥查每日参考汇率，例如 `100离岸人民币转美元`。加密货币可启用 **公开币价**，或填写 CoinMarketCap 密钥。输入 `1SOL转美元` 查询 Solana，输入 `1 @wrapped-solana 转美元` 指定同代码的 Wrapped Solana。

在 **匯率來源** 選擇 **Frankfurter** 即可免金鑰查詢每日參考匯率，例如 `100離岸人民幣轉新台幣`。加密貨幣可啟用 **公開幣價**，或填入 CoinMarketCap 金鑰。輸入 `1索拉納換美元` 查詢 Solana，輸入 `1 @wrapped-solana 換美元` 指定同代碼的 Wrapped Solana。

## Configuration

English keywords work in all five languages. The input decimal separator and the output format are independent. For example, set the input separator to comma to enter `1,5km to m`. Use **Command + Return** on a numeric result to copy a plain value with a decimal point.

<p align="center">
<img src="https://i.ibb.co/k65g7v7/config.webp">
</p>

## Currency

Enter a value followed by names, currency codes or symbols.

```text
- 100 us dollars in mexican pesos
- 100 canadian dollars in argentinian peso
- 100 euros to dollars
- 100 euros in dollars
- 100 euros as dollars
- 100 euros a dolares (you can also write it in your own language)
- 100 usd to mxn
- 100 usd mxn
- 100usd yen
- 100€ to $
- 100 ¥ in €
- 100¥ €
- 100eur (if no target the currency will be converted to the base currencies that you configured)
```

In **Set base currencies**, enter a comma-separated list such as `USD, EUR, SGD`. Enter `120 euros` to see one result for each currency. With an empty list, the target is USD.

<p align="center">
<img src="/assets/gifts/currency-v3.gif?raw=true">
</p>

### Currency Modifiers

Use these shortcuts to copy a result.

- **Return**
   Press Return to copy the value with format, for example 2,376.54
- **Command + Return**
   Press Command + Return to copy the value without formatting, for example 2376.54
- **Option + Return**
   Press Option + Return to copy the value of a single unit, for example 23.76

### Currency provider

Choose **Currency provider** in **Configure Workflow**. The default, [Fixer](https://fixer.io/symbols), accepts a Fixer or APILayer key. [Frankfurter](https://frankfurter.dev/) offers daily reference rates without a key. It receives a request for a USD rate table and no user-entered amount. Each provider has its own cache, valid for 24 hours by default.

All five languages recognize 181 codes. These include 154 current currency codes from [ISO 4217 List One](https://www.six-group.com/dam/download/financial-information/data-center/iso-currrency/lists/list-one.xml) as checked on 2026-12-17. The remaining entries cover regional or offshore rates such as CNH, historical currencies, metals, accounting units and the transitional code VED. Use [VES for the Venezuelan bolívar](https://www.six-group.com/dam/download/financial-information/data-center/iso-currrency/amendments/dl_currency_iso_amendment_170.pdf). A missing quote produces a message. Older codes such as SLL and ZWL are kept separate from SLE and ZWG.

### Currency Symbols

Use `100¥ to €` for Japanese yen, or `100 RMB to EUR` for Chinese yuan. A full name such as `100 us dollars` uses the same configured targets as `100 USD`. These aliases are for the English configuration. When a symbol also represents a unit, specify a target or use the three-letter currency code.

Symbol     | Currency       | Value
------     | -----------    | -----------
€          | EUR.           | Euro.
¥          | JPY.           | Japanese yen.
$          | USD.           | United States dollar.
R$         | BRL.           | Brazilian real
лв         | BGN            | Bulgarian lev
៛          | KHR            | Cambodian riel
C¥, RMB    | CNY            | Chinese yuan
₡          | CRC            | Costa Rican colon
₱          | PHP            | Philippine peso
Kč         | CZK            | Czech koruna
kr         | DKK            | Danish krone
RD$        | DOP            | Dominican peso
£          | GBP            | Pound sterling
₵          | GHS            | Ghanaian cedi
Q          | GTQ            | Guatemalan quetzal
L          | HNL            | Honduran lempira
Ft         | HUF            | Hungarian forint
₹          | INR            | Indian rupee
Rp         | IDR            | Indonesian rupiah
﷼          | IRR            | Iranian rial
₪          | ILS            | Israeli new shekel
J$         | JMD            | Jamaican dollar
₩          | KRW            | South Korean won
ден        | MKD            | Macedonian denar
RM         | MYR            | Malaysian ringgit
MT         | MZN            | Mozambican metical
ƒ          | ANG            | Netherlands Antillean guilder
C$         | NIO            | Nicaraguan córdoba
₦          | NGN            | Nigerian naira
B/.        | PAB            | Panamanian balboa
Gs         | PYG            | Paraguayan guaraní
S/.        | PEN            | Peruvian Sol
₺          | TRY            | Turkish Lira
TT$        | TTD            | Trinidad and Tobago dollar
₴          | UAH            | Ukrainian hryvnia

## Cryptocurrency

The bundled [CoinMarketCap catalogue](data/crypto-currencies.json) contains 7,672 active assets with 6,637 distinct case-insensitive tickers as of 2026-12-17. Each entry maps the slug in a CoinMarketCap URL to its asset ID and ticker. Quotes and cached prices use the ID, so a change in market ranking cannot switch an asset between queries.

- Use `1 SOL to USD` for Solana. Use `1 @wrapped-solana to USD` for the wrapped token. Both `@slug` and `＠slug` select the specific catalogue entry.
- Fiat codes and common aliases take priority. `RON` selects the Romanian leu, `@ronin` selects Ronin. `sats` means fractions of bitcoin. Use `@sats-ordinals` for the SATS token.
- Put a space before digit-leading symbols, e.g. `1 1INCH to USD` or `1 401JK`. For a numeric ticker, use a conversion word and a target. `1 888 in USD` converts one 888 token. `1 888 USD` means 1,888 dollars. To convert 1,888 IN tokens, use `1 888 IN to USD`.
- The shortcuts `MATIC`, `RNDR` and `TON` select POL, RENDER and GRAM respectively. The result shows the current ticker. For other assets with the same spelling, use the slug.
- Enter extra CoinMarketCap tickers in **Additional cryptocurrencies**, separated by commas. Matching ignores case. A custom ticker must identify a single active asset.

```text
- 2 bitcoins to dollars
- 0.1 bitcoin in dollars
- 5 bitcoins in ethereum
- 1 ethereum to ¥
- 10 ethereum in mxn
- 1eth btc
- 1btc (if no target currency is provided, the configured base currency will be used)
```

<p align="center">
<img src="/assets/gifts/crypto-v3.gif?raw=true">
</p>

### Cryptocurrency Modifiers

Use these shortcuts to copy a result.

- **Return**
   Press Return to copy the value with format, for example 2,376.54
- **Command + Return**
   Press Command + Return to copy the value without formatting, for example 2376.54
- **Option + Return**
   Press Option + Return to copy the value of a single unit, for example 23.76

### Cryptocurrency quotes

Enter a [CoinMarketCap](https://coinmarketcap.com/api/pricing/) key or enable **Public crypto quotes** to use the [rate-limited public API](https://coinmarketcap.com/api/documentation/pro-api-reference/keyless-public-api). The public option is off by default. A configured key takes priority. Only missing or expired IDs and custom tickers are requested. The amount stays on your Mac. Quotes are cached for one hour by default. Set the duration to `0.25` for 15 minutes or `0` to disable caching.

Non-USD fiat conversions also use the selected currency provider. Converting between bitcoin and satoshis works offline.

## Units

You can write your query using natural language or just a few characters. Either way works!

```text
- 100 kilometers to meters
- 100 km in meters
- 100 km m
- 100km m

- 100 miles as meters
- 100miles in meters
- 100 miles to m

- 100 ounces to kilograms
- 100oz to kg
- 100oz = kg
- 100oz kg

- 10 years to months
- 10years to seconds
- 10 years hr
- 1 year to sec
- 1hr seconds
- 1hr s
- 10 days hr
- 10 días a horas (use your own language)
```

If you don't remember the unit abbreviation, simply type the name of the unit. For example, instead of "oz" you can type "ounce" or "ounces" or even use words in your own language like "onza" or "onzas" in Spanish.

<p align="center">
<img src="/assets/gifts/units-v3.gif?raw=true">
</p>

### Unit modifiers

- **Return** copies the formatted number.
- **Command + Return** copies a plain number.
- **Option + Return** copies the result with its unit. A second result can show a split value such as `5 ft, 6 in`.

Unit conversions use a 365-day year and a month of one twelfth of a year. Use the `time` keyword for calendar arithmetic. The symbol `h` means hours with time units and hands with length units.

#### Available Length Units

Unit    | Unit Name
------  | -----------
m       | Meter
km      | Kilometer
dm      | Decimeter
cm      | Centimeter
mm      | Millimeter
μm      | Micrometer
nm      | Nanometer
pm      | Picometer
in      | Inch
ft      | Foot
yd      | Yard
mi      | Mile
nmi     | Nautical Mile
h       | Hand
ly      | Lightyear
au      | Astronomical Unit
pc      | Parsec

#### Available Area Units

Unit    | Unit Name
------  | -----------
m2      | Square Meter
km2     | Square Kilometer
cm2     | Square Centimeter
mm2     | Square Millimeter
ft2     | Square Foot
mi2     | Square Mile
ha      | Hectare
ac      | Acre

#### Available Volume Units

Unit    | Unit Name
------  | -----------
l       | Litre
ml      | Millilitre
m3      | Cubic Meter
kl      | kilolitre
hl      | hectolitre
qt      | Quart
pt      | Pint (US Pint)
ukpt    | Pint (UK Pint)
gal     | Gallon (US Gallon)
ukgal   | Gallon (UK Gallon)
floz    | US fluid ounce
dm3     | Cubic decimeter
cm3     | Cubic centimeter
yd3     | Cubic yard
ft3     | Cubic foot
in3     | Cubic inch
uspt    | US pint
usgal   | US gallon
usqt    | US quart
ukqt    | Imperial quart

#### Available Weight Units

Unit    | Unit Name
------  | -----------
kg      | Kilogram
g       | Gram
mg      | Milligram
N       | Newton
st      | Stone
lb      | Pound
oz      | Ounce
t       | Metric Tonne
ukt     | UK Long Ton
ust     | US Short Ton

#### Available Speed Units

Unit    | Unit Name
------  | -----------
mps     | Meters Per Second
kph     | Kilometers Per Hour
mph     | Miles Per Hour
fps     | Feet Per Second
knot    | Knot

#### Available Rotation Units

Unit    | Unit Name
------  | -----------
deg     | Degrees
rad     | Radian

#### Available Temperature Units

Unit    | Unit Name
------  | -----------
k       | Kelvin
c       | Centigrade
f       | Fahrenheit

#### Available Pressure Units

Unit    | Unit Name
------  | -----------
pa      | Pascal
hpa     | Hectopascal
kpa     | Kilopascal
mpa     | Megapascal
bar     | Bar
mbar    | Millibar
psi     | Pound-force Per Square Inch

#### Available Time Units

Unit    | Unit Name
------  | -----------
s       | Second
year    | Year
month   | Month
week    | Week
day     | Day
hr      | Hour
min     | Minute
ms      | Millisecond
μs      | Microsecond
ns      | Nanosecond

#### Available Energy/Power Units

Unit    | Unit Name
------  | -----------
j       | Joule
kj      | Kilojoule
mj      | Megajoule
cal     | Calorie
kcal    | Kilocalorie
Nm      | Newton Meter
ftlb    | Foot Pound
whr     | Watt Hour
kwhr    | Kilowatt Hour
mwhr    | Megawatt Hour
mev     | Mega Electron Volt
w       | Watt
kw      | Kilowatt
ps      | Metric horsepower
hp      | Mechanical horsepower

## Data Storage

You can write your query using natural language or just a few characters. Either way works!

```text
- 100 gigabytes in megabytes
- 100 gigas in megas
- 100 Mebibytes in Kibibytes
- 100 gb to mb
- 100gb to kb
- 100gb mb
- 400MiB in kib
- 2tb gb
- 1b kb
```

<p align="center">
<img src="/assets/gifts/datastorage-v3.gif?raw=true">
</p>

By default `1 MB to kB` gives `1,000 kB` and `1 MiB to KiB` gives `1,024 KiB`. **Binary Mode** also makes `1 MB` equal to `1,024 kB`. Enter `bit` or `bits` for bits. Both `b` and `B` mean bytes.

### Data Storage Modifiers

Use these shortcuts to copy a result.

- **Return**
   Press Return to copy the value with format, for example 2,376.54
- **Command + Return**
   Press Command + Return to copy the value without formatting, for example 2376.54

#### Data Storage Available Units

Unit     | Unit Name
------   | -----------
B        | Byte
kB       | Kilobyte
MB       | Megabyte
GB       | Gigabyte
TB       | Terabyte
PB       | Petabyte
EB       | Exabyte
ZB       | Zettabyte
YB       | Yottabyte
bit      | bit
KiB      | Kibibyte
MiB      | Mebibyte
GiB      | Gibibyte
TiB      | Tebibyte
PiB      | Pebibyte
EiB      | Exbibyte
ZiB      | Zebibyte
YiB      | Yobibyte

## Percentages

Use `%` to calculate a portion, adjust an amount or compare two numbers.

```sh
- 40 as a % of 50  // 40 is 80% of 50
- 20 is what % of 50 // 20 is 40% of 50
- 15% of 50 = 7.50  // 7.5 equals to 15% of 50
- 120 + 30% = 156  // 120 plus the 30% of 120
- 120 plus 30% = 156  // 120 plus the 30% of 120
- 120 - 30% = 84  // 120 minus the 30% of 120
- 120 minus 30% = 84  // 120 minus the 30% of 120
- 30 % 40 = 75%  // 30 is 75% of 40

Translations and natural language can also be used
- 120 más 30% = 156
- 120 menos 10% = 108
- 40 como % de 50 = // 40 es 80% de 50
```

<p align="center">
<img src="/assets/gifts/percentages-v3.gif?raw=true">
</p>

## PX, EM, REM, PT

Open Alfred, type `12px` and you'll see the value converted to em, rem and pt. It's that simple. Check the examples below.

```text
- 12px
- 12px to em
- 2 rem
- 2rem
- 2rem to pt

# use a custom px base or configure it in the workflow
- 12px in em base 17px
- 12px in em base 20
- 12px in em base 1,000px
```

## Color

Use `color #09f` to show all other formats, or request one with `color #09f to rgb`. Supported formats include 3/4/6/8-digit HEX, RGB(A), HSL(A), HWB, HSV/HSB, CMYK, YUV, XYZ and CIELAB. XYZ and Lab use D65. Alpha is preserved, including fully transparent colors. For example, `color rgba(255,0,0,0.5) to hex` produces `#ff000080`.

## Text length

Type `len` or `count`, a space, then the text. Alfred shows the input with the number underneath. **Return copies and pastes the number into the active app.** Both commands work offline.

| Input | `len` · UTF-8 bytes | `count` · Unicode code points |
| --- | ---: | ---: |
| `hello, world` | 12 | 12 |
| `你好, 世界` | 14 | 6 |
| `👩‍💻` | 11 | 3 |

The workflow measures the text Alfred sends, including spaces and line breaks. It keeps full-width characters and combining marks intact. A single visible emoji may contain several code points.

The commands follow [Alfred Strlen](https://github.com/crispgm/alfred-strlen) by David Zhang (MIT). They run in PHP. If the original workflow is also enabled, disable its duplicate keywords so each query has one result.

## Time

Use `time` for calendar calculations. Enter a Unix timestamp in seconds. The workflow interprets 12- and 13-digit timestamps as milliseconds. Workdays count Monday through Friday. Ambiguous slash dates are interpreted as month/day/year. Use `YYYY-MM-DD` for an unambiguous date.

Include the unit when adding time, as in `time +15 mins`. For a clock, use `time GMT+8` or `time +08:00`. If a short timestamp and subtraction look like a month and day, separate them with spaces, as in `time 12 - 31 days`.

After a date, `-5` means UTC−5. The subtitle shows the input and display offsets. Use `-5 days` to subtract five days. For weekdays, `time 2024-03-01 GMT+8 Monday 09:00` and `time 2024-03-01 Monday 09:00 GMT+8` both give March 4 at 01:00 in UTC.

The clock can come before or after the weekday. For example, `time 2024-03-01 1200 Monday` and `time 2024-03-01 Monday 12:00` both give March 4 at noon. You can also use `3pm next Monday` or `2024-03-01T09:00:00Z Mon`.

Without a clock, `+100 Monday` counts Mondays. With a clock, a three-digit offset before a singular weekday specifies the time zone, as in `09:00 +530 Monday` for UTC+05:30. Use `+100 Mondays` or `+ 100 Monday` for an explicit count and `+0100` or `UTC+01:00` for an explicit zone.

Use `v` for milliseconds or `u` for microseconds in the date format. With `Y-m-d H:i:s.v` and UTC selected, `time 1577836800123` shows `2020-01-01 00:00:00.123`.

Signed offsets run from left to right. Adding or subtracting months and years keeps the day of the month when possible. Otherwise the date falls on the last valid day. For example, `time 2024-01-31 + 1 month + 1 day` moves to February 29 and then March 1. In Chinese, `时间 2024年3月1日 - 3月` subtracts three months. Use `到` or `至` for date ranges.

The clock and time zone can follow the offsets. Both `时间 2024年1月31日加1个月上午9点` and `時間 2024年1月31日上午9點加1個月` return February 29 at 09:00. Use `time 2024-01-31 + 1 month 09:00 America/New_York` to calculate in New York and show the result in your configured zone. For a fixed offset, `GMT+8`, `UTC+08:00` and `+08:00` are equivalent.

```text
# converts the timestamp to a regular date
- time 1577836800

# gives you the time from now plus 15 days
- time +15 days
- time now plus 3 days
- time +1 hr - 15 mins +30 secs

# a fortnight is two calendar weeks
- time 2024-03-01 +1 fortnight

# the second Monday on or after March 1, with the clock time preserved
- time 2024-03-01 12:00 +2 monday

# add one month, then find the second Monday on or after April 1
- time 2024-03-01 +1 month 12:00+2 monday

# gives you the time from now plus 3 working days
- time today + 3 workdays
- time now + 3 workdays
- time + 3 workdays

# number of days until specified date
- time days until 31 december

# the start date of current year
- time start of year

# the start date of specified year
- time start of 2021

# the end date of current year
- time end of year

# the end date of specified year
- time end of 2021

# it also works in your language
- time inicio de 2020
- time fin de 2020
- time dias hasta 31 diciembre

# get information about date
- time 31 December, 2021 18:00:00
- time 31/12/2021 18:00:00
- time 12/31/2021 18:00:00

# calculate the difference between two dates
- time 25 December, 2021 - 31 December, 2021
- time 30-11-2019 - 21-11-2019
- time 11/30/2019 - 11/21/2019
```

<p align="center">
<img src="/assets/gifts/time-v3.gif?raw=true">
</p>

### Time options & World Clocks

Choose the display time zone in **Configure Workflow** or keep the system default. Enter a time zone or city name alone — such as `time America/New_York`, `time tokyo`, `time nyc`, `time GMT+8` or `时间 纽约` — to see its local clock and offset from your local zone. The Unix timestamp stays the same. Standalone abbreviations such as `time PST` and `time JST` use PHP's interpretation. Use a city or an IANA name for seasonal time changes.

- Type `time world` (or `时间 世界`, `時間 世界`, `time mundo`, `time världsklocka`) to see your local zone alongside UTC, New York, Los Angeles, London, Shanghai and Tokyo.
- Set **World clocks** to a comma-separated list of city names, IANA zones or fixed offsets such as `New York, Europe/London, +05:30`. This replaces the default list and adds those clocks below date and time results. Differences are relative to your configured local zone at the requested instant.
- Use `to`, `in`, `->` or Chinese `转`/`轉` to display a time in another zone. Try `time 15:00 to tokyo`, `time 15:00 nyc to london` or `time 1577836800 in tokyo`.
- For a target zone or a **World clocks** entry, use a `UTC`/`GMT` prefix (`UTC+5`, `UTC+0530`, `GMT-4:30`) or an explicit colon offset (`+05:30`, `-04:00`).
- Press **Command + Return** on a date or clock result to copy an ISO 8601 timestamp with its UTC offset, such as `2024-03-02T05:00:00+09:00`.

For calculations without a target connector, the input zone determines the local date and time. For example, `time tomorrow 09:30 America/New_York` (or `time tomorrow 09:30 nyc`) uses tomorrow in New York and shows the result in your configured zone. `time seconds until now UTC` returns zero in every zone.

If a zone skips midnight, a date or weekday without a clock starts at the first valid time that day. The workflow rejects explicitly entered times inside the gap. When a clock time occurs twice, specify the offset to choose the occurrence, e.g. `time 2024-11-03 01:30 -04:00 to UTC` or `time 2024-11-03 01:30 -05:00 to UTC`. Across a daylight saving change, `+ 1 day` uses calendar days while `+ 24 hours` measures elapsed time.

Separate multiple [PHP date formats](https://www.php.net/manual/en/datetime.format.php) with a pipe, e.g. `Y-m-d H:i:s | j F Y`. The default Chinese date format is `Y年n月j日 H:i:s`.

## VAT (Value Added Tax)

Set the percentage in **Configure Workflow**. An empty field uses 16%. A zero rate is valid. Enter the percentage without grouping separators, e.g. `7.5%` or `7,5%`. For three fractional digits, use the configured decimal separator to avoid ambiguity. With the default rate, `vat of 400` gives three results.

- `64` is the tax on 400.
- `464` is the total after adding tax, also available with `400 + vat`.
- `344.82758621` is the pre-tax amount when 400 already includes tax. Use `400 - vat` to calculate it directly.

<p align="center">
<img src="/assets/gifts/vat-v3.gif?raw=true">
</p>

## Languages

This is a list of available languages:

Language   | Code
------     | -----------
English    | en_EN
Spanish    | es_ES
Swedish    | sv_SE
简体中文   | zh_CN
繁體中文   | zh_TW

To add a language, copy `lang/en_EN.php` and `lang/en_EN-keys.php` to the new locale name. Translate the values and change the code and name. Add the locale to the language menu in `info.plist` and rebuild the workflow. Missing messages and keywords use English defaults.

## Keywords

The `lang/*-keys.php` files map words to symbols. For example, `'ounces' => 'oz'` lets `100 ounces to kg` use the same conversion as `100oz kg`. The `stop_words` lists define separators such as `to`, `in` and `=`. Chinese separators can join words directly, as in `1公里等于多少米`.

## Deleting cache

Type `_caclear` in Alfred to clear the workflow’s cached rates. The next exchange query fetches fresh quotes.

## Development

Run from the repository root. The regression tests use temporary data and offline API fixtures. The package test extracts the archive and runs its configured shell commands.

```sh
php process.php '' '100km to m'
language=zh_TW php process.php time '明天下午3點半'
php tests/run.php
python3 scripts/package.py
python3 tests/alfred.py dist/Calculate-Anything-4.4.0.alfredworkflow
```

Pass one or more PHP binary paths after the archive to verify other versions. The original `$query` and `$action` PHP include interface is still supported. The numeric Script Filter uses [Alfred’s multiple keywords](https://www.alfredapp.com/help/workflows/advanced/keywords/) to pass the matched prefix in `alfred_workflow_keyword`. The package tests simulate that environment, including full-width digits.

### Refreshing the offline catalogue

Download the [CoinMarketCap ID map](https://coinmarketcap.com/api/documentation/pro-api-reference/cryptocurrency) with `listing_status=active&sort=id&limit=5000`. Start at `start=1` and increment by 5,000 until the first short page. Keep the API responses outside the workflow. Run `python3 scripts/update_crypto.py page1.json page5001.json` with all pages in order. Review changed defaults, update the documented counts and run the tests before packaging. The first entry per case-insensitive ticker is the default, based on rank at refresh time with explicit exceptions in the script.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).
