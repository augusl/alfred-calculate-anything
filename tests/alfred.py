"""Run the actual Script Filter shell commands from the packaged workflow."""

from datetime import datetime
import json
from pathlib import Path
import plistlib
import select
import subprocess
import sys
import tempfile
import time
from zipfile import ZipFile


def check_concurrent_quotes(workflow, workdir, php):
    # Both requests must reach the fake provider before either is allowed to write.
    script = r'''
    require "autoload.php";
    class Offline extends Workflow\CalculateAnything {
        public function doRequest(string $url, array $headers = []): array {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            echo "ready\n";
            if (!fgets(STDIN)) exit(1);
            return ["data" => [["id" => (int) $params["id"], "quote" => ["USD" => ["price" => 2]]]]];
        }
    }
    echo (new Offline($argv[1]))->processQuery()[0]["title"];
    '''
    env = dict(alfred_workflow_data=str(workdir), rerun="1", crypto_public_api="1")
    workers = [subprocess.Popen([php, "-r", script, "--", f"1 {coin} to USD"], cwd=workflow, env=env,
                                stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
               for coin in ("BTC", "ETH")]
    try:
        for worker in workers:
            assert select.select([worker.stdout], [], [], 5)[0] and worker.stdout.readline() == b"ready\n"
        for worker in workers:
            worker.stdin.write(b"go\n")
            worker.stdin.flush()
        for worker in workers:
            assert worker.communicate(timeout=5) == (b"2 USD", b"") and worker.returncode == 0
    finally:
        for worker in workers:
            if worker.poll() is None:
                worker.kill()
                worker.wait()
    quotes = json.loads((workdir / "cache/coinmarketcap/rates.json").read_text())["quotes"]
    assert set(quotes) == {"id:1", "id:1027"}, quotes


def run(workflow, workdir, php):
    info = plistlib.loads((workflow / "info.plist").read_bytes())
    objects = {node["uid"]: node for node in info["objects"]}
    assert len(objects) == len(info["objects"])
    assert set(info["uidata"]) == set(objects)
    for source, edges in info["connections"].items():
        assert source in objects
        assert all(edge["destinationuid"] in objects for edge in edges)

    panel = {s["variable"]: s["config"] for s in info["userconfigurationconfig"]}
    assert {value for _, value in panel["language"]["pairs"]} >= {"en_EN", "es_ES", "sv_SE", "zh_CN", "zh_TW"}
    zones = {value for _, value in panel["timezone"]["pairs"]}
    standard = json.loads(subprocess.check_output([php, "-r", "echo json_encode(DateTimeZone::listIdentifiers());"]))
    assert set(standard) <= zones, sorted(set(standard) - zones)
    assert {"none", "Europe/Kiev"} <= zones and len(zones) == len(panel["timezone"]["pairs"])
    assert panel["currency_provider"]["default"] == "fixer"
    assert {value for _, value in panel["currency_provider"]["pairs"]} == {"fixer", "frankfurter"}
    assert panel["crypto_public_api"]["default"] is False
    settings = {name: str(config["default"]) for name, config in panel.items()}
    env = dict(settings, alfred_version="6.0.6", alfred_debug="1", alfred_workflow_data=str(workdir),
               PATH=f"{php.parent}:/usr/bin:/bin", timezone="UTC", datastorage_force_binary="0")
    cases = {
        ".": ("5km to m", "500 m"), ",": ("5km to m", "500 m"), "-": ("40c f", "-40 f"),
        "vat": ("of 400", "VAT of 400 = 64"), "time": ("0", "1 January, 1970, 12:00:00 am"),
        "color": ("#09f to rgb", "rgb(0, 153, 255)"),
        "时间": ("2024年2月29日", "2024年2月29日 00:00:00"), "時間": ("2024年2月29日", "2024年2月29日 00:00:00"),
        "增值税": ("400", "400 的增值税为 64"), "營業稅": ("400", "400 的營業稅為 64"),
        "颜色": ("#09f 转 rgb", "rgb(0, 153, 255)"), "顏色": ("#09f 轉 rgb", "rgb(0, 153, 255)"),
    }
    cases['增值稅'] = cases['營業稅']
    for alias, keyword in zip("．，－−", ".,--"):
        cases[alias] = cases[keyword]
    for digit in range(10):
        cases[str(digit)] = ("km to m", f"{digit * 1000:,} m")
        cases[chr(ord("０") + digit)] = cases[str(digit)]
    byte_keys = {"len", "字节数", "位元組數"}
    point_keys = {"count", "字符数", "字元數"}

    def execute(node, argument, **options):
        config = node["config"]
        assert config["type"] == 0 and config["scriptargtype"] == 1
        assert "{query}" not in config["script"]
        result = subprocess.run(["/bin/bash", "-c", config["script"], "alfred", argument],
                                cwd=workflow, env={**env, **options}, check=True,
                                capture_output=True, text=True, timeout=10)
        assert not result.stderr, result.stderr
        return result.stdout

    nodes = [obj for obj in objects.values() if obj["type"].endswith(".scriptfilter")]
    filters = {key: node for node in nodes for key in node["config"]["keyword"].split("||")}
    assert set(filters) == set(cases) | byte_keys | point_keys
    assert len(filters) == sum(len(node["config"]["keyword"].split("||")) for node in nodes)
    assert len({(workflow / (filters[k]["uid"] + ".png")).read_bytes() for k in ("time", "时间", "時間")}) == 1

    # Alfred can retain the old "0" keyword when an update reuses that input's UID.
    retained = {"02CB4726-DF90-475A-835E-0038EE019394": "0"}
    upgraded = {key for node in nodes
                for key in retained.get(node["uid"], node["config"]["keyword"]).split("||")}
    assert upgraded == set(filters), f"Keywords lost on upgrade: {sorted(set(filters) - upgraded)}"
    assert not filters["1"]["config"]["withspace"]

    def query(keyword, argument, **options):
        response = execute(filters[keyword], argument, alfred_workflow_keyword=keyword, **options)
        return json.loads(response)["items"]

    for keyword, (argument, title) in cases.items():
        node = filters[keyword]
        target = info["connections"][node["uid"]][0]["destinationuid"]
        assert objects[target]["type"].endswith(".clipboard")
        assert objects[target]["config"]["autopaste"] is False
        locale = "zh_CN" if keyword in ("时间", "增值税", "颜色") else (
            "zh_TW" if keyword in ("時間", "營業稅", "增值稅", "顏色") else "en_EN")
        result = query(keyword, argument, language=locale, decimal_separator="comma" if keyword in (",", "，") else "dot")
        assert result[0]["title"] == title, (keyword, result)
        if locale != "en_EN":
            assert query(keyword, argument)[0]["title"] == title, keyword

    for keyword in byte_keys | point_keys:
        node = filters[keyword]
        config = node["config"]
        assert config["withspace"] and config["argumenttype"] == 0 and config["argumenttrimmode"] == 1
        edge, = info["connections"][node["uid"]]
        target = objects[edge["destinationuid"]]
        assert edge["modifiers"] == 0 and target["type"].endswith(".clipboard")
        assert target["config"]["autopaste"] and target["config"]["clipboardtext"] == "{query}"
        assert query(keyword, "") == []
        for text in ("你好, 世界", "  Ａ  e\u0301\t👩‍💻\r\n ", "-$HOME '\" \\ {query} $(echo test)", "字" * 1024):
            value = str(len(text.encode("utf-8")) if keyword in byte_keys else len(text))
            assert query(keyword, text) == [{"title": text, "subtitle": value, "arg": value, "valid": True}], keyword

    item = query("１", "００公里转米", language="zh_CN")[0]
    assert item["title"] == "100,000 m" and item["arg"] == "100,000"
    assert item["mods"]["cmd"]["arg"] == "100000" and item["mods"]["alt"]["arg"] == "100,000 m"
    assert query("1", "0天轉小時", language="zh_TW")[0]["title"] == "240 小時"
    assert query("1", "MB to KB", datastorage_force_binary="1")[0]["title"] == "1,024 kB"
    assert query("vat", "400", vat_value="0")[0]["arg"] == "0"
    assert query("时间", "2025年12月")[0]["arg"] == "2025年12月1日 00:00:00"
    assert query("時間", "2024年12月31日晚上12點")[0]["arg"] == "2025年1月1日 00:00:00"
    assert query("时间", "2024年1月1日到2024年3月1日有几天")[0]["arg"] == "60天"
    assert query("时间", "2024年3月1日 - 3月")[0]["arg"] == "2023年12月1日 00:00:00"
    assert query("时间", "2024年3月1日 - 2月 15:00")[0]["arg"] == "2024年1月1日 15:00:00"
    assert query("時間", "2024年3月31日 - 1月 下午3點 GMT+8")[0]["arg"] == "2024年2月29日 07:00:00"
    assert query("時間", "今年3月1日至3月 下午3點")[0]["arg"] == "15小時"
    assert query("time", "2024-01-31 + 1 month 09:00 GMT+8", date_format="Y-m-d H:i")[0]["arg"] == "2024-02-29 01:00"
    assert query("time", "31/03/2024-1 month", date_format="Y-m-d")[0]["arg"] == "2024-02-29"
    assert query("time", "seconds until now UTC", timezone="Asia/Shanghai")[0]["arg"] == "0"
    assert query("time", "seconds until +15 mins")[0]["arg"] == "900"
    assert query("时间", "毫秒 直到 +500 毫秒")[0]["arg"] == "500"
    assert query("時間", "1微秒後")[1]["arg"] == "1微秒後"
    assert query("time", "2024-03-01 - 1 fortnight", date_format="Y-m-d")[0]["arg"] == "2024-02-16"
    weekday = query("time", "2024-03-01 12:00 +2 monday", date_format="Y-m-d H:i")
    assert weekday[0]["arg"] == "2024-03-11 12:00" and weekday[-1]["arg"] == "1710158400"
    target = query("time", "2024-03-01 12:00 nyc to tokyo", date_format="Y-m-d H:i", timezone="Asia/Shanghai")[0]
    assert target["arg"] == "2024-03-02 02:00" and "+1h vs local" in target["subtitle"]
    assert target["mods"]["cmd"]["arg"] == "2024-03-02T02:00:00+09:00"
    for keyword, phrase in (("时间", "纽约2024年3月1日下午3点转东京"), ("時間", "紐約2024年3月1日下午3點轉東京")):
        converted = query(keyword, phrase, date_format="| H:i | Y-m-d", world_clocks="纽约, 东京")
        assert [row["arg"] for row in converted[:3]] == ["05:00", "2024-03-02", "15:00"]
        assert converted[2]["mods"]["cmd"]["arg"] == "2024-03-01T15:00:00-05:00"
        assert converted[-1]["arg"] == "1709323200"
    assert query("时间", "2024年3月1日下午3点转纽约", timezone="Asia/Shanghai")[0]["arg"] == "2024年3月1日 02:00:00"
    assert query("時間", "2024年3月1日倫敦下午3點轉東京", timezone="Asia/Taipei")[0]["arg"] == "2024年3月2日 00:00:00"
    assert query("时间", "+1 天 2024年2月29日")[0]["arg"] == "2024年3月1日 00:00:00"
    assert query("時間", "加1天 2024年2月29日")[0]["arg"] == "2024年3月1日 00:00:00"
    assert not query("時間", "今天+今年")[0]["valid"]
    assert query("time", "2024-03-01 to UTC+0530", date_format="P")[0]["arg"] == "+05:30"
    assert query("time", "2024-03-01 to +05:30", date_format="P")[0]["arg"] == "+05:30"
    shorthand = query("time", "2024-03-01 -5 to tokyo", date_format="Y-m-d H:i", timezone="Asia/Shanghai")[0]
    assert shorthand["arg"] == "2024-03-01 14:00"
    assert shorthand["subtitle"].startswith("UTC-05:00 → Asia/Tokyo (UTC+09:00) · +1h vs local · ")
    for bad_target in ("2024-03-01 to +5", "2024-03-01 to +001", "2024-03-01 to +0530"):
        assert not query("time", bad_target)[0]["valid"], bad_target
    world = query("时间", "世界", timezone="Asia/Shanghai", world_clocks="纽约, 东京", date_format="| H:i")
    assert len(world) == 2 and "America/New_York" in world[0]["subtitle"] and "Asia/Tokyo" in world[1]["subtitle"]
    instants = [datetime.strptime(row["mods"]["cmd"]["arg"], "%Y-%m-%dT%H:%M:%S%z") for row in world]
    assert instants[0] == instants[1] and instants[0].strftime("%H:%M") == world[0]["arg"]
    single = query("time", "nyc", timezone="America/New_York")
    assert "America/New_York" in single[0]["subtitle"]
    assert datetime.fromisoformat(single[0]["mods"]["cmd"]["arg"]).timestamp() == int(single[-1]["arg"])
    assert not query("time", "2024-03-10 02:30 nyc to UTC")[0]["valid"]
    assert query("time", "2024-03-10 Sunday America/Havana to UTC", date_format="H:i")[0]["arg"] == "05:00"
    assert not query("time", "2024-03-10 Sunday 00:30 America/Havana")[0]["valid"]
    assert query("time", "2024-03-10 01:30 nyc + 1 hour to UTC")[0]["mods"]["cmd"]["arg"] == "2024-03-10T07:30:00+00:00"
    for keyword, text in (("time", "2024-03-01 1200 Monday"), ("time", "2024-03-01 12:00 next Monday"),
                          ("时间", "2024年3月1日 1200 下周一"), ("時間", "2024年3月1日 1200 下週一")):
        result = query(keyword, text, date_format="Y-m-d H:i")
        assert result[0]["arg"] == "2024-03-04 12:00" and result[-1]["arg"] == "1709553600", text
    assert query("time", "2024-03-01T09:00:00Z Mon")[-1]["arg"] == "1709542800"
    assert query("time", "2024-03-01 3pm Monday")[-1]["arg"] == "1709564400"
    assert query("time", "2024-03-01 +100 Monday", date_format="Y-m-d")[0]["arg"] == "2026-01-26"
    for zone in ("GMT+8", "UTC+0800"):
        monday = query("time", f"2024-03-01 {zone} Monday 09:00", date_format="Y-m-d H:i")
        assert monday[0]["arg"] == "2024-03-04 01:00" and monday[-1]["arg"] == "1709514000"
    for keyword, phrase in (("时间", "下周一上午9点"), ("時間", "下週一上午9點")):
        monday = query(keyword, f"2024年3月1日 GMT+8 {phrase}")
        assert monday[0]["arg"] == "2024年3月4日 01:00:00" and monday[-1]["arg"] == "1709514000"
        short = query(keyword, "2024年3月1日 -5", timezone="Asia/Shanghai")[0]
        assert short["arg"] == "2024年3月1日 13:00:00" and short["subtitle"].startswith("UTC-05:00 → UTC+08:00 · ")
    assert not query("time", "2024-03-01 UTC+0860 Monday 09:00")[0]["valid"]
    assert query("time", "2024-03-01 +1 month 12:00+2 mon", date_format="Y-m-d H:i")[0]["arg"] == "2024-04-08 12:00"
    for keyword, text, zone in (("time", "GMT-5", "-05:00"), ("time", "PST", "-08:00"),
                                ("时间", "JST", "+09:00"), ("时间", "现在 UTC", "+08:00"),
                                ("時間", "現在 America/New_York", "+08:00")):
        start = int(time.time())
        clock = query(keyword, text, timezone="Asia/Shanghai", date_format="P")
        assert len(clock) == 2 and clock[0]["title"] == clock[0]["arg"] == zone, clock
        assert start <= int(clock[-1]["arg"]) <= int(time.time()), clock
    for text in ("+15", "12-31 days", "2024-03 hours", "2024-3-1 days", "2024-03-01T15:00:00+24:00"):
        assert not query("time", text)[0]["valid"]
    assert query("時間", "2024年3月31日減1個月")[0]["arg"] == "2024年2月29日 00:00:00"
    assert query("时间", "2024年3月1日 - 3月 + 1天")[0]["arg"] == "2023年12月2日 00:00:00"
    assert query("時間", "2024年1月31日加1個月加1天")[0]["arg"] == "2024年3月1日 00:00:00"
    assert query("时间", "2024年1月31日加1个月上午9点")[0]["arg"] == "2024年2月29日 09:00:00"
    assert query("時間", "2024年2月29日加1年下午3點")[0]["arg"] == "2025年2月28日 15:00:00"
    assert not query("时间", "中午10点")[0]["valid"]
    assert not query("時間", "上午13點")[0]["valid"]
    assert query("2", "0 占 50 的百分比", language="zh_CN")[0]["arg"] == "40%"
    assert query("2", "0 佔 50 的百分之幾", language="zh_TW")[0]["arg"] == "40%"
    assert query("1", "2px in em base 1,000px")[0]["arg"] == "0.012em"
    assert query("1", "2px in em base 1.000px", decimal_separator="comma")[0]["arg"] == "0.012em"
    assert not query("vat", "400", vat_value="1,000")[0]["valid"]
    assert query("1", " 42", apikey_coinmarket="fixture") == []
    assert query("1", " @wrapped-solana to @wrapped-solana")[0]["title"] == "1 SOL (wrapped-solana)"
    assert query("１", "＠bitcoin轉聰", language="zh_TW")[0]["title"] == "100,000,000 sats"
    assert query("1", "00 us dollars", base_currencies="USD")[0]["title"] == "100 USD"
    assert query("1", "00 canadian dollars", base_currencies="CAD")[0]["title"] == "100 CAD"
    assert query("1", " 888 in 888")[0]["arg"] == "1"
    assert query("1", "00 Kyrgyzstani som till KGS", language="sv_SE")[0]["title"] == "100 KGS"
    assert query("1", "索拉納兌SOL", language="zh_TW")[0]["title"] == "1 SOL"
    assert query("1", "币安币转BNB", language="zh_CN")[0]["title"] == "1 BNB"
    assert query("1", "比特幣轉聰", language="zh_TW")[0]["title"] == "100,000,000 sats"
    assert query("1", "USD to USD")[0]["icon"]["path"] == "flags/USD.png"
    assert query("1", "usd", base_currencies="USD")[0]["title"] == "1 USD"
    assert "Updating" in query("1", "btc", base_currencies="USD", crypto_public_api="1")[0]["title"]
    for code in ("MRU", "SLE", "STN", "VES", "ZWG", "CNH"):
        assert (workflow / query("1", f"{code} to {code}")[0]["icon"]["path"]).is_file()
    assert not query("1", "btc to usd", crypto_public_api="0")[0]["valid"]
    assert "Updating" in query("1", "btc to usd", crypto_public_api="1")[0]["title"]
    assert "Updating" in query("1", "USD to ZWG", currency_provider="frankfurter")[0]["title"]
    assert query("1", "00＄转美元", language="zh_CN")[0]["arg"] == "100"

    # The first PHP lacks mbstring. The second is a working interpreter on PATH.
    stub = workdir / "PHP without mbstring" / "php"
    stub.parent.mkdir(parents=True)
    stub.write_text('#!/bin/bash\necho attempt >> "$alfred_workflow_data/attempts"\n'
                    'exec "$test_php" -d disable_functions=mb_strtolower "$@"\n')
    stub.chmod(0o755)
    fallback = {"PATH": f"{stub.parent}:{env['PATH']}", "test_php": str(php)}
    assert query("1", "km to m", **fallback)[0]["arg"] == "1,000"
    assert (workdir / "attempts").read_text() == "attempt\n"
    ini = workdir / "no-mbstring.ini"
    ini.write_text("disable_functions=mb_strtolower\n")
    for locale in ("zh_Hant", "zh-TW"):
        missing = query("time", "0", language=locale, PHPRC=str(ini), PHP_INI_SCAN_DIR="")
        assert missing[0]["title"].startswith("請安裝") and not missing[0]["valid"]

    for argument in ['0"quoted"', "0'quoted'", "0$example", "0\\example", "0{query}"]:
        assert query("1", argument) == []
    item = query("1", "00€ to $")[0]
    assert "Fixer" in item["title"] and not item["valid"]
    cache = workdir / "cache" / "fixer" / "rates.json"
    cache.parent.mkdir(parents=True)
    cache.write_text("{}", encoding="utf-8")
    clear = next(obj for obj in objects.values() if obj["config"].get("keyword") == "_caclear")
    action = objects[info["connections"][clear["uid"]][0]["destinationuid"]]
    assert execute(action, "", language="zh_TW", **fallback) == "已清除匯率快取"
    assert not cache.exists()
    check_concurrent_quotes(workflow, workdir, php)
    print(f"{php}: {len(nodes)} filters, {len(filters)} keywords, literal arguments, clipboard and cache checks passed")


with tempfile.TemporaryDirectory(prefix="Alfred workflow ") as directory:
    root = Path(directory)
    with ZipFile(sys.argv[1]) as archive:
        assert not archive.testzip()
        assert all(not name.startswith((".git", "vendor/", "tests/", "cache/", "prefs.plist")) for name in archive.namelist())
        archive.extractall(root / "Workflow")
    for index, binary in enumerate(sys.argv[2:] or [subprocess.check_output(["which", "php"], text=True).strip()]):
        run(root / "Workflow", root / f"Data {index}", Path(binary))
