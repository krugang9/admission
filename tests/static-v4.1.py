#!/usr/bin/env python3
from __future__ import annotations

import json
import hashlib
import re
import shutil
import subprocess
import sys
from pathlib import Path

from pypdf import PdfReader
from pygments import lex
from pygments.lexers import PhpLexer
from pygments.token import Token

ROOT = Path(__file__).resolve().parents[1]
results: list[dict[str, str]] = []


def record(name: str, ok: bool, detail: str = "") -> None:
    results.append({"name": name, "status": "PASS" if ok else "FAIL", "detail": detail})
    print(("PASS" if ok else "FAIL"), name, detail)


def php_balance(path: Path) -> bool:
    stack: list[str] = []
    pairs = {")": "(", "]": "[", "}": "{"}
    for token, value in lex(path.read_text(encoding="utf-8"), PhpLexer(startinline=False)):
        if token in Token.Literal.String or token in Token.Comment:
            continue
        for char in value:
            if char in "([{":
                stack.append(char)
            elif char in ")]}":
                if not stack or stack.pop() != pairs[char]:
                    return False
    return not stack


def sql_balance(text: str) -> bool:
    text = re.sub(r"--[^\n]*", "", text)
    text = re.sub(r"'(?:''|[^'])*'", "''", text)
    depth = 0
    for char in text:
        if char == "(":
            depth += 1
        elif char == ")":
            depth -= 1
            if depth < 0:
                return False
    return depth == 0


record("Python CLI", sys.version_info >= (3, 10), sys.version.split()[0])
record("Node CLI", shutil.which("node") is not None, shutil.which("node") or "missing")
for script in [ROOT / "public/assets/app.js", ROOT / "public/assets/verify.js", ROOT / "tests/load/read-only.js"]:
    run = subprocess.run(["node", "--check", str(script)], capture_output=True, text=True)
    record(f"JavaScript syntax {script.relative_to(ROOT)}", run.returncode == 0, run.stderr.strip())

composer = json.loads((ROOT / "composer.json").read_text(encoding="utf-8"))
required_ext = {"ext-pdo_mysql", "ext-sodium", "ext-mbstring", "ext-gd", "ext-curl", "ext-openssl", "ext-zip"}
record("composer.json JSON", composer.get("version") == "4.1.0", composer.get("version", "missing"))
record("Required PHP extensions declared", required_ext.issubset(composer.get("require", {})), ", ".join(sorted(required_ext)))

php_files = sorted(ROOT.rglob("*.php"))
failed_php = [str(path.relative_to(ROOT)) for path in php_files if not php_balance(path)]
record("PHP structural token balance", not failed_php, ", ".join(failed_php) or f"{len(php_files)} files")

background = ROOT / "resources/templates/admission_form_a4_2pages.pdf"
reader = PdfReader(str(background))
sizes = [(round(float(p.mediabox.width)), round(float(p.mediabox.height))) for p in reader.pages]
record("PDF background opens", len(reader.pages) == 2, f"pages={len(reader.pages)}")
record("PDF background A4", all(abs(w - 595) <= 1 and abs(h - 842) <= 1 for w, h in sizes), str(sizes))
record("PDF background SHA-256", hashlib.sha256(background.read_bytes()).hexdigest() == "4576715d3db1216a95171e5abadaff30579696b377b897ecaef7a007ba60f5b8")

field_map = json.loads((ROOT / "resources/templates/field-map-v4.1.json").read_text(encoding="utf-8"))
record("PDF field map SHA-256", hashlib.sha256((ROOT / "resources/templates/field-map-v4.1.json").read_bytes()).hexdigest() == "2914c9f0fa8eb0a7708a606f1c42d30671bf03ac2d7875af55d6b5dac9459a98")
page_counts = {page: sum(1 for field in field_map["fields"] if field["page"] == page) for page in (1, 2)}
record("PDF field map 42 frames", field_map.get("frame_count") == len(field_map.get("fields", [])) == 42, str(page_counts))
record("PDF field map page distribution", page_counts == {1: 35, 2: 7}, str(page_counts))
record("PDF frame geometry positive", all(field["x_mm"] >= 0 and field["y_mm"] >= 0 and field["width_mm"] > 0 and field["height_mm"] > 0 for field in field_map["fields"]))

sql_files = [ROOT / "database/schema.sql", ROOT / "database/migrations/002.sql", ROOT / "database/migrations/003_v4_1_complete_integration.sql", ROOT / "database/seed_2570.sql"]
bad_sql = [str(path.relative_to(ROOT)) for path in sql_files if not sql_balance(path.read_text(encoding="utf-8"))]
record("SQL structural balance", not bad_sql, ", ".join(bad_sql) or f"{len(sql_files)} files")
migration = (ROOT / "database/migrations/003_v4_1_complete_integration.sql").read_text(encoding="utf-8")
frame_rows = len(re.findall(r"\(@knw_template_id,'[^']+',[12],", migration))
record("SQL seeds 42 PDF frames", frame_rows == 42, f"rows={frame_rows}")
record("SQL V4.1 integration tables", all(name in migration for name in ["migration_runs", "migration_files", "format ENUM('CSV','XLSX','PDF_ZIP')", "LEGACY_PDF"]))
sql_frames = [
    (key, int(page), *[round(float(value), 2) for value in values])
    for key, page, *values in re.findall(
        r"\(@knw_template_id,'([^']+)',([12]),([0-9.]+),([0-9.]+),([0-9.]+),([0-9.]+)\)", migration
    )
]
json_frames = [
    (field["key"], int(field["page"]), *[round(float(field[name]), 2) for name in ("x_mm", "y_mm", "width_mm", "height_mm")])
    for field in field_map["fields"]
]
record("SQL and JSON PDF coordinates match", sql_frames == json_frames, f"sql={len(sql_frames)} json={len(json_frames)}")

required_files = [
    "app/integration.php", "app/migration.php", "bin/migrate-google-drive.php", "bin/backup.php", "bin/restore.php",
    "INSTALLATION_TH.md", "TEST_REPORT_V4_1.md", "resources/templates/admission_form_a4_2pages.pdf",
]
missing = [name for name in required_files if not (ROOT / name).exists()]
record("Required deliverables present", not missing, ", ".join(missing) or "complete")

summary = {"passed": sum(item["status"] == "PASS" for item in results), "failed": sum(item["status"] == "FAIL" for item in results), "checks": results}
print(json.dumps(summary, ensure_ascii=False))
raise SystemExit(1 if summary["failed"] else 0)
