"""Build the importable Alfred archive from runtime files only."""

from pathlib import Path
import plistlib
from zipfile import ZipFile, ZIP_DEFLATED

root = Path(__file__).resolve().parents[1]
info = plistlib.loads((root / "info.plist").read_bytes())
output = root / "dist" / f"Calculate-Anything-{info['version']}.alfredworkflow"
output.parent.mkdir(exist_ok=True)

files = [
    "info.plist", "icon.png", "LICENSE", "autoload.php", "process.php", "alfred/Alfred.php",
    "workflow/run.sh", "workflow/calculateanything.php", "workflow/lib/clear.php",
    "data/crypto-currencies.json", "assets/calculate-anything.jpg",
]
for pattern in ("flags/???.png", "workflow/tools/*.php", "lang/*.php"):
    files.extend(sorted(path.relative_to(root).as_posix() for path in root.glob(pattern)))

# Alfred matches keyword icons by object UID. Reuse one source for all three time filters.
icons = {obj["config"].get("keyword"): obj["uid"] + ".png" for obj in info["objects"] if "keyword" in obj["config"]}
flags = {
    "CNH": "CNY", "COU": "COP", "MRU": "MRO", "SLE": "SLL", "STN": "STD",
    "VES": "VEF", "ZWG": "ZWL", "ZMK": "ZMW", "GGP": "others/GG", "JEP": "others/JE",
    "IMP": "others/IM", "LTL": "others/LT", "LVL": "others/LV",
}
with ZipFile(output, "w", ZIP_DEFLATED) as archive:
    for name in files:
        archive.write(root / name, name)
    for keyword, icon in icons.items():
        source = icons["time"] if keyword in ("时间", "時間") else icon
        if (root / source).is_file():
            archive.write(root / source, icon)
    for code, source in flags.items():
        archive.write(root / "flags" / (source + ".png"), f"flags/{code}.png")
print(output)
