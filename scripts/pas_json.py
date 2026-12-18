"""Tulis data/pas.json: daftar "Waktunya pas" (saham/koin berlampu hijau di kartu Saran).

Hitungannya memakai kode halaman itu sendiri (window.CF_PAS_JSON), dijalankan lewat Chromium tanpa layar,
supaya isinya selalu sama dengan yang tampil di aplikasi. Dibaca api/pas_check.php untuk notifikasi.

Pemakaian (dari akar repo):
  python scripts/pas_json.py --need index.html        exit 0 bila perlu dihitung ulang, 1 bila tidak
  python scripts/pas_json.py index.html               tulis data/pas.json
  python scripts/pas_json.py kripto/index.html        tulis kripto/data/pas.json
  python scripts/pas_json.py --live index.html        tulis data/pas_live.json dari harga jam bursa (sementara)
pas.json hanya dari harga penutupan (dipakai notifikasi, supaya tidak bolak-balik). pas_live.json dibaca
widget Android dan layar bot (api/screen_bot.php scr_pas_live) supaya angkanya sama dengan aplikasi.
Butuh: pip install playwright && python -m playwright install --with-deps chromium
"""
import functools
import http.server
import json
import sys
import threading
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
args = [a for a in sys.argv[1:] if not a.startswith("--")]
page = args[0] if args else "index.html"
data_dir = (ROOT / page).parent / "data"
out = data_dir / ("pas_live.json" if "--live" in sys.argv else "pas.json")
kripto = "kripto" in page


def need() -> bool:
    try:
        d = json.loads((data_dir / "stocks.json").read_text(encoding="utf-8"))
    except Exception:
        return False
    if not kripto and (d.get("intraday") or {}).get("at"):
        return False  # harga sementara (jam bursa): tunggu data penutupan
    try:
        old = json.loads(out.read_text(encoding="utf-8"))
        return old.get("date") != d.get("priceDate")
    except Exception:
        return True


if "--need" in sys.argv:
    ok = need()
    print("perlu dihitung" if ok else "pas.json sudah sesuai data terakhir")
    sys.exit(0 if ok else 1)

from playwright.sync_api import sync_playwright  # noqa: E402

class Quiet(http.server.SimpleHTTPRequestHandler):
    def log_message(self, *a):
        pass


handler = functools.partial(Quiet, directory=str(ROOT))
srv = http.server.ThreadingHTTPServer(("127.0.0.1", 0), handler)
threading.Thread(target=srv.serve_forever, daemon=True).start()
base = f"http://127.0.0.1:{srv.server_address[1]}/"

with sync_playwright() as p:
    b = p.chromium.launch()
    pg = b.new_page()
    errs = []
    pg.on("pageerror", lambda e: errs.append(str(e)))
    pg.route("**/*", lambda r: r.continue_() if r.request.url.startswith(base) else r.abort())
    pg.goto(base + page + "#summary")
    res, t0 = None, time.time()
    while time.time() - t0 < 90:
        res = pg.evaluate("window.CF_PAS_JSON ? window.CF_PAS_JSON() : null")
        if res:
            break
        pg.wait_for_timeout(1000)
    b.close()
srv.shutdown()
if not res:
    sys.exit("Gagal menghitung daftar Waktunya pas" + (f": {errs[:3]}" if errs else ""))
res["at"] = time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())
out.write_text(json.dumps(res, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
print(f"{out.relative_to(ROOT)}: {len(res['now'])} waktunya pas, {len(res.get('near', []))} hampir pas ({res['date']})")
