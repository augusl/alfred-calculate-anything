"""Build the offline catalogue from active CoinMarketCap /map pages sorted by ID."""

import json
from pathlib import Path
import re
import sys

LIMIT = 5000
# Keep the established 42-coin shortcut and avoid unrelated lookalikes of stETH and USDS.
PREFERRED = {"42": 93, "steth": 8085, "usds": 33039}


def catalogue(paths):
    assets = {}
    previous = 0
    for index, path in enumerate(paths):
        page = json.loads(Path(path).read_text(encoding="utf-8"))
        if page["status"]["error_code"] != 0:
            raise ValueError(f"Provider error in {path}")
        rows = page["data"]
        if len(rows) > LIMIT or (len(rows) == LIMIT) != (index < len(paths) - 1):
            raise ValueError("Supply all pages in order, including the final short page")
        for row in rows:
            key, symbol, slug = row["id"], row["symbol"], row["slug"]
            if row["is_active"] != 1 or not isinstance(key, int) or key <= previous:
                raise ValueError(f"Inactive, repeated or out-of-order ID {key}")
            if slug in assets or not re.fullmatch("[a-z0-9][a-z0-9-]*", slug) or not symbol.strip():
                raise ValueError(f"Invalid or repeated asset {slug}")
            previous = key
            assets[slug] = (key, symbol, row["rank"] or float("inf"))
    if len(assets) < LIMIT or assets.get("bitcoin", ())[:2] != (1, "BTC"):
        raise ValueError("Incomplete catalogue")

    # The first entry in each case-insensitive symbol group is the default.
    def priority(slug):
        key, symbol, rank = assets[slug]
        code = symbol.lower()
        return code, key != PREFERRED.get(code), rank, key

    return {slug: assets[slug][:2] for slug in sorted(assets, key=priority)}


if __name__ == "__main__":
    if not sys.argv[1:]:
        sys.exit("Usage: python3 scripts/update_crypto.py page1.json page5001.json ...")
    coins = catalogue(sys.argv[1:])
    lines = [f'  "{slug}": {json.dumps(asset, ensure_ascii=False)}' for slug, asset in coins.items()]
    output = Path(__file__).resolve().parents[1] / "data" / "crypto-currencies.json"
    output.write_text("{\n" + ",\n".join(lines) + "\n}\n", encoding="utf-8")
    print(f"{len(coins)} assets, {len({symbol.lower() for _, symbol in coins.values()})} distinct tickers")
