"""Detak update harga.

Jadwal cron GitHub tidak dijamin: saat antrean padat, sebagian besar jadwal ditunda berjam-jam atau
dibuang, sehingga update harga yang dijadwalkan tiap 30 menit nyatanya hanya jalan 1-7 kali sehari.
Pemicu workflow_dispatch tidak dibuang. Karena itu job ini, sekali terpicu, tetap hidup sampai
~5 jam 45 menit (batas job GitHub 6 jam) dan di setiap slot memicu workflow update lewat
workflow_dispatch, memakai gerbang yang sama dengan jadwal (intraday_gate.py / daily_gate.py).

Pemakaian: python scripts/detak.py id|us|kripto   (butuh GH_TOKEN dengan izin actions: write)
File ini sama di repo screener-saham dan screener-saham-indonesia.
"""
import json
import os
import subprocess
import sys
import time
from datetime import datetime, timedelta, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
START = time.monotonic()
MAX_SEC = 345 * 60  # berhenti sebelum batas 6 jam; detak berikutnya (antre di grup concurrency) melanjutkan
CATCH_UP = timedelta(minutes=10)  # detak yang terlambat mulai masih mengerjakan slot <10 menit lalu

MARKETS = {
    # BEI: tiap 30 menit 09.13-15.43 WIB (menit 13/43, 02-08 UTC); istirahat diatur intraday_gate.py.
    # Penutupan 17.43 WIB + cadangan 18.13 (daily_gate.py melewatkan bila sudah masuk).
    "id": dict(workflow="update-data.yml", intraday_input="siang", data="data/stocks.json",
               ts=lambda d: (d.get("intraday") or {}).get("at"), fresh_min=20,
               intraday=lambda t: t.weekday() < 5 and 2 <= t.hour <= 8 and t.minute in (13, 43),
               close=lambda t: t.weekday() < 5 and (t.hour, t.minute) in ((10, 43), (11, 13))),
    # AS: menit 17/47, 13-21 UTC; intraday_gate.py menyaring jam New York (musim panas/dingin).
    # Penutupan 05.43 WIB + cadangan 06.13.
    "us": dict(workflow="update-data.yml", intraday_input="jam_bursa", data="data/stocks.json",
               ts=lambda d: (d.get("intraday") or {}).get("at"), fresh_min=20,
               intraday=lambda t: t.weekday() < 5 and 13 <= t.hour <= 21 and t.minute in (17, 47),
               close=lambda t: t.weekday() < 5 and (t.hour, t.minute) in ((22, 43), (23, 13))),
    # Kripto: tiap jam menit 23, setiap hari.
    "kripto": dict(workflow="update-kripto.yml", intraday_input=None, data="kripto/data/stocks.json",
                   ts=lambda d: d.get("updatedAt"), fresh_min=40,
                   intraday=lambda t: t.minute == 23,
                   close=lambda t: False),
}


def log(msg):
    line = f"{datetime.now(timezone.utc):%H:%M} UTC  {msg}"
    print(line, flush=True)
    summary = os.environ.get("GITHUB_STEP_SUMMARY")
    if summary:
        with open(summary, "a") as f:
            f.write(f"- {line}\n")


def action_at(cfg, t):
    if cfg["intraday"](t):
        return "intraday"
    if cfg["close"](t):
        return "close"
    return None


def next_action(cfg, after):
    t = after.replace(second=0, microsecond=0) + timedelta(minutes=1)
    for _ in range(3 * 24 * 60):
        a = action_at(cfg, t)
        if a:
            return t, a
        t += timedelta(minutes=1)
    return None, None


def refresh():
    """Ambil data terbaru (update sebelumnya sudah di-push) supaya gerbang menilai data yang benar."""
    for _ in range(3):
        f = subprocess.run(["git", "fetch", "-q", "--depth=1", "origin", "main"], cwd=ROOT)
        if f.returncode == 0:
            subprocess.run(["git", "reset", "-q", "--hard", "FETCH_HEAD"], cwd=ROOT, check=False)
            return
        time.sleep(15)
    log("git fetch gagal; gerbang memakai data lama")


def minutes_since_update(cfg):
    try:
        at = cfg["ts"](json.loads((ROOT / cfg["data"]).read_text()))
        if at:
            return (datetime.now(timezone.utc) - datetime.fromisoformat(at)).total_seconds() / 60
    except Exception:
        pass
    return None


def gate(script):
    env = dict(os.environ, GITHUB_EVENT_NAME="schedule")  # gerbang dilewati untuk dispatch; nilai di sini
    r = subprocess.run([sys.executable, f"scripts/{script}"], cwd=ROOT, env=env,
                       capture_output=True, text=True)
    return "SKIP=1" not in r.stdout


def dispatch(cfg, kind):
    repo = os.environ.get("GITHUB_REPOSITORY", "")
    cmd = ["gh", "api", "-X", "POST", f"repos/{repo}/actions/workflows/{cfg['workflow']}/dispatches",
           "-f", "ref=main"]
    if kind == "intraday" and cfg["intraday_input"]:
        cmd += ["-f", f"inputs[{cfg['intraday_input']}]=true"]
    for i in range(3):
        if subprocess.run(cmd, cwd=ROOT).returncode == 0:
            return True
        time.sleep(20 * (i + 1))
    return False


def handle(market, cfg, kind):
    refresh()
    if kind == "intraday":
        age = minutes_since_update(cfg)
        if age is not None and age < cfg["fresh_min"]:
            log(f"{kind}: lewati, data baru diperbarui {age:.0f} menit lalu")
            return
        if market != "kripto" and not gate("intraday_gate.py"):
            log(f"{kind}: lewati (di luar jam bursa / istirahat / libur)")
            return
    elif not gate("daily_gate.py"):
        log(f"{kind}: lewati, penutupan terakhir sudah masuk")
        return
    ok = dispatch(cfg, kind)
    log(f"{kind}: {'workflow update dipicu' if ok else 'GAGAL memicu workflow'}")


def main():
    market = sys.argv[1] if len(sys.argv) > 1 else ""
    if market not in MARKETS:
        sys.exit("pakai: detak.py id|us|kripto")
    cfg = MARKETS[market]
    now = datetime.now(timezone.utc)
    t, kind = next_action(cfg, now - CATCH_UP)
    while t is not None:
        wait = (t - datetime.now(timezone.utc)).total_seconds()
        if time.monotonic() - START + max(wait, 0) > MAX_SEC:
            log(f"selesai; slot berikutnya {t:%a %H:%M} UTC diteruskan detak berikutnya")
            return
        if wait > 0:
            time.sleep(wait)
        handle(market, cfg, kind)
        t, kind = next_action(cfg, max(t, datetime.now(timezone.utc).replace(second=0, microsecond=0)))


if __name__ == "__main__":
    main()
