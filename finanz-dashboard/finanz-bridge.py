#!/usr/bin/env python3
"""
Finanz-Bridge – kleiner lokaler Helfer fuer das Finanz-Dashboard.

Was er tut (nur Python-Standardbibliothek, keine Installation noetig):
  * liefert finanz-dashboard.html unter http://localhost:8765 aus
  * speichert deine Dashboard-Daten in data.json (plus taegliches Backup in backups/)
  * leitet LESENDE Anfragen an die sevdesk-API weiter (Browser duerfen das wegen CORS nicht direkt)
  * holt Wertpapier-Kurse (Yahoo Finance), Devisenkurse und Krypto-Kurse (CoinGecko)

Sicherheit:
  * lauscht nur auf 127.0.0.1 – von aussen nicht erreichbar
  * akzeptiert nur Anfragen, deren Host/Origin localhost ist (Schutz gegen fremde Webseiten)
  * sevdesk wird ausschliesslich lesend (GET) angesprochen – das Dashboard kann nichts buchen oder loeschen
  * mehrere sevdesk-Konten (Taetigkeiten): das Dashboard schickt den jeweiligen Token im Header X-Sevdesk-Token

Start:  python3 finanz-bridge.py        (Optionen: --port 8765  --no-browser)
Token:  im Dashboard unter Einstellungen eintragen ODER Umgebungsvariable SEVDESK_TOKEN setzen.
"""

import argparse
import datetime as dt
import json
import os
import re
import shutil
import sys
import threading
import urllib.error
import urllib.parse
import urllib.request
import webbrowser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

VERSION = "1.1"
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
HTML_FILE = os.path.join(BASE_DIR, "finanz-dashboard.html")
DATA_FILE = os.path.join(BASE_DIR, "data.json")
BACKUP_DIR = os.path.join(BASE_DIR, "backups")
KEEP_BACKUPS = 60
SEVDESK_BASE = "https://my.sevdesk.de/api/v1/"
UA = "Mozilla/5.0 (Finanz-Dashboard lokal)"
LOCK = threading.Lock()


def load_data():
    if not os.path.exists(DATA_FILE):
        return {}
    with open(DATA_FILE, "r", encoding="utf-8") as f:
        return json.load(f)


def save_data(obj):
    with LOCK:
        tmp = DATA_FILE + ".tmp"
        with open(tmp, "w", encoding="utf-8") as f:
            json.dump(obj, f, ensure_ascii=False, indent=1)
        os.replace(tmp, DATA_FILE)
        # ein Backup pro Tag, die letzten KEEP_BACKUPS behalten
        os.makedirs(BACKUP_DIR, exist_ok=True)
        target = os.path.join(BACKUP_DIR, "data-%s.json" % dt.date.today().isoformat())
        shutil.copyfile(DATA_FILE, target)
        files = sorted(f for f in os.listdir(BACKUP_DIR) if f.startswith("data-"))
        for old in files[:-KEEP_BACKUPS]:
            try:
                os.remove(os.path.join(BACKUP_DIR, old))
            except OSError:
                pass


def sevdesk_token(header_token=""):
    """Token-Reihenfolge: Header des Dashboards (je Taetigkeit) > Umgebungsvariable > erste Taetigkeit in data.json."""
    tok = (header_token or "").strip()
    if tok:
        return tok
    tok = os.environ.get("SEVDESK_TOKEN", "").strip()
    if tok:
        return tok
    try:
        data = load_data()
        firms = data.get("firms") or []
        if firms and firms[0].get("token"):
            return firms[0]["token"].strip()
        return (data.get("settings") or {}).get("sevdeskToken", "").strip()
    except Exception:
        return ""


def http_get_json(url, headers=None, timeout=25):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json", **(headers or {})})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.status, json.loads(r.read().decode("utf-8"))


def yahoo_quote(symbol, rng="1y"):
    url = "https://query1.finance.yahoo.com/v8/finance/chart/%s?range=%s&interval=1d" % (
        urllib.parse.quote(symbol), urllib.parse.quote(rng))
    _, js = http_get_json(url)
    res = (js.get("chart") or {}).get("result") or []
    if not res:
        raise ValueError("Symbol nicht gefunden: %s" % symbol)
    r = res[0]
    meta = r.get("meta", {})
    ts = r.get("timestamp") or []
    closes = (((r.get("indicators") or {}).get("quote") or [{}])[0]).get("close") or []
    hist = [[t, c] for t, c in zip(ts, closes) if c is not None]
    return {
        "symbol": meta.get("symbol", symbol),
        "name": meta.get("longName") or meta.get("shortName") or symbol,
        "currency": meta.get("currency", ""),
        "price": meta.get("regularMarketPrice"),
        "time": meta.get("regularMarketTime"),
        "history": hist,
    }


def yahoo_search(q):
    url = "https://query2.finance.yahoo.com/v1/finance/search?q=%s&quotesCount=8&newsCount=0" % urllib.parse.quote(q)
    _, js = http_get_json(url)
    out = []
    for it in js.get("quotes", []):
        if not it.get("symbol"):
            continue
        out.append({
            "symbol": it.get("symbol"),
            "name": it.get("longname") or it.get("shortname") or it.get("symbol"),
            "exchange": it.get("exchDisp") or it.get("exchange", ""),
            "type": it.get("typeDisp") or it.get("quoteType", ""),
        })
    return out


def coingecko(ids, vs="eur"):
    url = "https://api.coingecko.com/api/v3/simple/price?ids=%s&vs_currencies=%s&include_24hr_change=true" % (
        urllib.parse.quote(ids), urllib.parse.quote(vs))
    _, js = http_get_json(url)
    return js


class Handler(BaseHTTPRequestHandler):
    server_version = "FinanzBridge/" + VERSION

    # ---------- Hilfen ----------
    def log_message(self, fmt, *args):
        sys.stderr.write("[bridge] %s\n" % (fmt % args))

    def allowed_origin(self):
        port = self.server.server_address[1]
        ok_hosts = {"127.0.0.1:%d" % port, "localhost:%d" % port}
        if self.headers.get("Host", "") not in ok_hosts:
            return False
        origin = self.headers.get("Origin")
        if origin and origin not in {"http://" + h for h in ok_hosts}:
            return False
        return True

    def send_json(self, code, obj):
        body = json.dumps(obj, ensure_ascii=False).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    # ---------- GET ----------
    def do_GET(self):
        if not self.allowed_origin():
            return self.send_json(403, {"error": "Nur lokal erreichbar."})
        u = urllib.parse.urlparse(self.path)
        q = urllib.parse.parse_qs(u.query)
        p = u.path
        try:
            if p in ("/", "/index.html", "/finanz-dashboard.html"):
                with open(HTML_FILE, "rb") as f:
                    body = f.read()
                self.send_response(200)
                self.send_header("Content-Type", "text/html; charset=utf-8")
                self.send_header("Cache-Control", "no-store")
                self.send_header("Content-Length", str(len(body)))
                self.end_headers()
                return self.wfile.write(body)
            if p == "/api/ping":
                return self.send_json(200, {"ok": True, "version": VERSION, "sevdeskToken": bool(sevdesk_token()),
                                            "tokenFromEnv": bool(os.environ.get("SEVDESK_TOKEN"))})
            if p == "/api/data":
                return self.send_json(200, load_data())
            if p.startswith("/api/sevdesk/"):
                return self.sevdesk_proxy(p[len("/api/sevdesk/"):], u.query)
            if p == "/api/quote":
                sym = (q.get("symbol") or [""])[0]
                rng = (q.get("range") or ["1y"])[0]
                if not re.fullmatch(r"[A-Za-z0-9.\-=^]{1,25}", sym) or rng not in ("5d", "1mo", "6mo", "1y", "5y"):
                    return self.send_json(400, {"error": "Ungueltiges Symbol"})
                return self.send_json(200, yahoo_quote(sym, rng))
            if p == "/api/search":
                term = (q.get("q") or [""])[0][:60]
                return self.send_json(200, {"results": yahoo_search(term)})
            if p == "/api/crypto":
                ids = (q.get("ids") or [""])[0]
                if not re.fullmatch(r"[a-z0-9\-,]{1,400}", ids):
                    return self.send_json(400, {"error": "Ungueltige IDs"})
                return self.send_json(200, coingecko(ids))
            return self.send_json(404, {"error": "Nicht gefunden"})
        except urllib.error.HTTPError as e:
            return self.send_json(e.code, {"error": "Upstream-Fehler %s" % e.code})
        except Exception as e:  # noqa: BLE001
            return self.send_json(502, {"error": str(e)})

    def sevdesk_proxy(self, path, query):
        if not re.fullmatch(r"[A-Za-z0-9/_\-]{1,120}", path):
            return self.send_json(400, {"error": "Ungueltiger Pfad"})
        tok = sevdesk_token(self.headers.get("X-Sevdesk-Token", ""))
        if not re.fullmatch(r"[A-Za-z0-9]{0,128}", tok or ""):
            return self.send_json(400, {"error": "Ungueltiger Token"})
        if not tok:
            return self.send_json(401, {"error": "Kein sevdesk-API-Token hinterlegt (Einstellungen)."})
        url = SEVDESK_BASE + path + ("?" + query if query else "")
        try:
            code, js = http_get_json(url, headers={"Authorization": tok}, timeout=60)
            return self.send_json(code, js)
        except urllib.error.HTTPError as e:
            msg = "sevdesk antwortet mit %s" % e.code
            if e.code == 401:
                msg = "sevdesk: Token ungueltig (401)."
            return self.send_json(e.code, {"error": msg})

    # ---------- POST ----------
    def do_POST(self):
        if not self.allowed_origin():
            return self.send_json(403, {"error": "Nur lokal erreichbar."})
        if urllib.parse.urlparse(self.path).path != "/api/data":
            return self.send_json(404, {"error": "Nicht gefunden"})
        if "application/json" not in self.headers.get("Content-Type", ""):
            return self.send_json(415, {"error": "JSON erwartet"})
        n = int(self.headers.get("Content-Length", "0"))
        if n <= 0 or n > 20_000_000:
            return self.send_json(400, {"error": "Leer oder zu gross"})
        try:
            obj = json.loads(self.rfile.read(n).decode("utf-8"))
            if not isinstance(obj, dict):
                raise ValueError("Objekt erwartet")
            save_data(obj)
            return self.send_json(200, {"ok": True, "savedAt": dt.datetime.now().isoformat(timespec="seconds")})
        except Exception as e:  # noqa: BLE001
            return self.send_json(400, {"error": str(e)})


def main():
    ap = argparse.ArgumentParser(description="Finanz-Dashboard Bridge")
    ap.add_argument("--port", type=int, default=8765)
    ap.add_argument("--no-browser", action="store_true")
    a = ap.parse_args()
    try:
        srv = ThreadingHTTPServer(("127.0.0.1", a.port), Handler)
    except OSError:
        url = "http://localhost:%d/" % a.port
        print("Port %d ist belegt – laeuft die Bridge schon? Oeffne %s" % (a.port, url))
        if not a.no_browser:
            webbrowser.open(url)
        return
    url = "http://localhost:%d/" % a.port
    print("Finanz-Dashboard laeuft auf %s  (Fenster offen lassen, Beenden mit Strg+C)" % url)
    if not a.no_browser:
        threading.Timer(0.6, lambda: webbrowser.open(url)).start()
    try:
        srv.serve_forever()
    except KeyboardInterrupt:
        print("\nBeendet.")


if __name__ == "__main__":
    main()
