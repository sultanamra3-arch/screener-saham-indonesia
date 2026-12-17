"""Perbarui data/hsc.txt otomatis dari sumber publik, dengan pengaman.

Situs BEI memakai verifikasi anti-bot, jadi tidak diambil langsung. Sumber: idx-stocks-ownership.vercel.app/hsc
(situs komunitas yang menampilkan daftar HSC sebagaimana dipublikasikan BEI).

Pengaman:
- hasil baca harus masuk akal: ≥ 200 kode, dan ≥ 75% kodenya ada di daftar saham screener;
- perubahan kecil (masuk + keluar ≤ BATAS) langsung dipakai, lalu pengelola dikabari di Telegram dengan tombol Batalkan;
- perubahan besar tidak dipakai: dikirim ke pengelola sebagai usulan dengan tombol Simpan (api/hsc.php act=propose).
Daftar yang dipakai selalu disalin ke server (api/hsc.php act=set) supaya bot dan workflow memakai daftar yang sama.

Pakai: python scripts/hsc_auto.py   (butuh env HOOK; tanpa HOOK hanya membaca dan mencetak)
"""
from __future__ import annotations

import json
import os
import re
import sys
from datetime import date
from pathlib import Path

import requests

ROOT = Path(__file__).resolve().parent.parent
HSC = ROOT / "data" / "hsc.txt"
STOCKS = ROOT / "data" / "stocks.json"
SRC = "https://idx-stocks-ownership.vercel.app/hsc"
API = "https://chartflow.my.id/api/hsc.php"
BATAS = 15
STOP = {"KSEI", "PENG", "EFEK", "DATA", "LIST", "HIGH", "NAMA", "KODE", "CODE", "NAME", "IHSG", "SAHAM", "HTML", "HTTP", "JSON",
        "NULL", "TRUE", "META", "HEAD", "BODY", "LINK", "TYPE", "TEXT", "FONT", "ICON", "MAIN", "FORM", "SPAN", "BEI", "IDX"}
UA = {"User-Agent": "Mozilla/5.0 (screener-saham; +https://chartflow.my.id)", "Accept": "text/html,application/json"}


def log(*a):
    print(*a, flush=True)


def current() -> dict:
    meta, codes = {}, set()
    if HSC.exists():
        for ln in HSC.read_text().splitlines():
            ln = ln.split("#", 1)[0].strip()
            m = re.match(r"^(pengumuman|tanggal)\s*:\s*(.+)$", ln, re.I)
            if m:
                meta[m.group(1).lower()] = m.group(2).strip()
                continue
            codes |= {x for x in re.split(r"[\s,;]+", ln) if re.fullmatch(r"[A-Z]{4}", x)}
    return {"ann": meta.get("pengumuman"), "date": meta.get("tanggal"), "codes": codes}


def parse(html: str) -> set[str]:
    """Kode saham dari tabel (baris yang memuat persen) atau dari data JSON halaman."""
    # tiap baris tabel menautkan ke /saham/KODE (juga ada di data halaman bila dirender Next.js)
    found: set[str] = set(re.findall(r'/saham/([A-Z]{4})(?=["\'?#/\\])', html))
    if len(found) >= 200:
        return found   # tautan /saham/KODE sudah pasti kode saham (META, LINK, dll. juga kode saham sungguhan)
    found = set()
    for row in re.findall(r"<tr[^>]*>(.*?)</tr>", html, re.S | re.I):
        if "%" not in row:
            continue
        m = re.search(r">\s*([A-Z]{4})\s*<", row)
        if m:
            found.add(m.group(1))
    if len(found) >= 200:
        return found
    found = set()   # cadangan: data JSON halaman
    for m in re.finditer(r'"(?:code|kode|ticker|symbol|emiten|kodeEmiten)"\s*:\s*"([A-Z]{4})"', html, re.I):
        found.add(m.group(1))
    return {c for c in found if c not in STOP}


def write(codes: set[str], ann: str, day: str) -> str:
    rows = sorted(codes)
    txt = ("# Daftar saham Kepemilikan Saham Terkonsentrasi Tinggi (HSC) dari BEI.\n"
           "# Saham di daftar ini dikeluarkan dari perhitungan IHSG, tapi tetap bisa diperdagangkan.\n"
           "# Sumber resmi: idx.co.id > Perusahaan Tercatat > Kepemilikan Saham Terkonsentrasi Tinggi\n"
           "# Diperbarui otomatis tiap hari bursa (scripts/hsc_auto.py) atau oleh pengelola lewat bot (/menu → 📋 Daftar HSC).\n#\n"
           f"pengumuman: {ann}\ntanggal: {day}\n#\n"
           + "\n".join(" ".join(rows[i:i + 12]) for i in range(0, len(rows), 12)) + "\n")
    HSC.write_text(txt)
    return txt


def post(act: str, **kw) -> int:
    """Kirim ke server; kembalikan kode HTTP (0 = tanpa HOOK / gagal terhubung)."""
    hook = os.environ.get("HOOK", "")
    if not hook:
        return 0
    try:
        r = requests.post(API, data={"k": hook, "act": act, **kw}, timeout=30)
        log(f"api/hsc.php {act}: {r.status_code} {r.text[:120]}")
        return r.status_code
    except Exception as e:
        log(f"api/hsc.php {act} gagal: {e}")
        return 0


def main() -> int:
    cur = current()
    today = date.today().isoformat()
    try:
        r = requests.get(SRC, headers=UA, timeout=40)
        r.raise_for_status()
        got = parse(r.text)
    except Exception as e:
        log(f"Sumber HSC tidak bisa dibaca: {e}")
        post("fail", why=str(e)[:200])
        return 0
    universe = set()
    try:
        universe = {o["ticker"] for o in json.loads(STOCKS.read_text())["stocks"]}
    except Exception:
        pass
    share = len(got & universe) / len(got) if got and universe else 0
    log(f"Terbaca {len(got)} kode HSC, {share:.0%} ada di daftar saham screener; daftar sekarang {len(cur['codes'])}")
    if len(got) < 200 or (universe and share < 0.75):
        log("Hasil baca tidak masuk akal: daftar tidak diubah")
        post("fail", why=f"terbaca {len(got)} kode, {share:.0%} dikenal")
        return 0
    add, rem = sorted(got - cur["codes"]), sorted(cur["codes"] - got)
    if not add and not rem:
        log("Daftar HSC sama dengan sumber")
        # tandai tanggal pemeriksaan sebulan sekali supaya laporan kesehatan tahu daftar masih dicek
        try:
            old = date.fromisoformat(cur["date"] or "2000-01-01")
        except ValueError:
            old = date(2000, 1, 1)
        if (date.today() - old).days > 30:
            write(cur["codes"], cur["ann"] or "dicek otomatis", today)
        post("ok")
        return 0
    ann = f"otomatis {today} (idx-stocks-ownership, data BEI)"
    if len(add) + len(rem) > BATAS and cur["codes"]:
        log(f"Perubahan besar (+{len(add)} −{len(rem)}): dikirim ke pengelola sebagai usulan")
        post("propose", codes=" ".join(sorted(got)), ann=ann, add=" ".join(add), rem=" ".join(rem))
        return 0
    old = HSC.read_text() if HSC.exists() else ""
    txt = write(got, ann, today)
    code = post("set", txt=txt, add=" ".join(add), rem=" ".join(rem), auto="1")
    if code == 409:   # pengelola pernah membatalkan perubahan yang sama
        HSC.write_text(old)
        log("Perubahan ini pernah dibatalkan pengelola: daftar tidak diubah")
        return 0
    log(f"data/hsc.txt diperbarui: +{len(add)} {add} −{len(rem)} {rem}")
    if os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as f:
            f.write(f"- Daftar HSC otomatis: +{len(add)} {' '.join(add)} −{len(rem)} {' '.join(rem)}\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
