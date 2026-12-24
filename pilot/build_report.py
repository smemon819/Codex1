"""Turn phones.json into report.html, the page used to check the AI test by hand."""
import json, html, pathlib
from urllib.parse import urlparse

here = pathlib.Path(__file__).parent
data = json.loads((here / "phones.json").read_text(encoding="utf-8"))
e = html.escape

def gap(p):
    return abs(p["list_price"] - p["shop_price"]) / p["list_price"] * 100

def reasons(p):
    r = []
    if gap(p) > 25:
        r.append(f"prices differ by {gap(p):.0f}%")
    if p["stock"] in ("discontinued", "out of stock"):
        r.append(f"{p['stock']} at PriceOye")
    if p["net"] == "5G" and "confirmed" not in p["bands5g"]:
        r.append("5G bands not found")
    if "COMMON" in p["issues_en"] and not p.get("issue_approved"):
        r.append("new common issue")
    return r

def ul(items):
    return "<ul>" + "".join(f"<li>{e(i)}</li>" for i in items) + "</ul>"

UNKNOWN_UR = {"Not found": "معلوم نہیں ہو سکا", "Not stated by Xiaomi": "شاؤمی نے نہیں بتایا", "Not stated by Samsung": "سام سنگ نے نہیں بتایا"}


def tech_cell(value, lang):
    if lang == "ur" and value in UNKNOWN_UR:
        return UNKNOWN_UR[value]
    return f'<bdi lang="en">{e(value)}</bdi>'


def quick(p, lang):
    """The facts buyers ask about first, in the owner's priority order."""
    q = p["quick"]
    if lang == "en":
        five = "4G only" if p["net"] == "4G" else "Yes, bands confirmed" if "confirmed" in p["bands5g"] else "Yes, but bands not confirmed"
        rows = [("Budget", q["budget_en"]), ("Camera", q["camera_en"]), ("Battery time", q["battery_time_en"]), ("Heat", q["heat_en"]), ("5G in Pakistan", five)]
        names = ("Screen glass", "Water and dust (IP)", "Screen type")
    else:
        five = "نہیں، صرف 4G" if p["net"] == "4G" else "ہاں، بینڈز کی تصدیق ہو گئی" if "confirmed" in p["bands5g"] else "ہاں، مگر بینڈز کی تصدیق نہیں ہوئی"
        rows = [("بجٹ", q["budget_ur"]), ("کیمرا", q["camera_ur"]), ("بیٹری ٹائم", q["battery_time_ur"]), ("گرم ہونا", q["heat_ur"]), ("پاکستان میں 5G", five)]
        names = ("اسکرین کا شیشہ", "پانی اور گرد (IP)", "اسکرین کی قسم")
    # The last three values are technical names, kept in English in both languages.
    tech = zip(names, (q["glass"], q["ip"], q["screen"]))
    return ('<table>' + "".join(f"<tr><th>{e(a)}</th><td>{e(b)}</td></tr>" for a, b in rows)
            + "".join(f'<tr><th>{e(a)}</th><td>{tech_cell(b, lang)}</td></tr>' for a, b in tech) + "</table>")

cards = []
for n, p in enumerate(data["phones"], 1):
    r = reasons(p)
    status = f'<p class="hold">Needs your approval: {e("; ".join(r))}</p>' if r else '<p class="ok">Passed all automatic checks</p>'
    store = f'<div><dt>Samsung store</dt><dd>Rs {p["brand_store_price"]:,}</dd></div>' if "brand_store_price" in p else ""
    links = " · ".join(f'<a href="{e(s)}">{e(urlparse(s).netloc.removeprefix("www."))}</a>' for s in p["sources"])
    cards.append(f"""<article id="{p['id']}"><h2>{n}. {e(p['name'])}</h2><p class="v">{e(p['variant'])}</p>{status}
<dl><div><dt>List price</dt><dd>Rs {p['list_price']:,}</dd></div><div><dt>PriceOye price</dt><dd>Rs {p['shop_price']:,}</dd></div>{store}
<div><dt>Stock</dt><dd>{e(p['stock'])}</dd></div><div><dt>Battery</dt><dd>{e(p['battery'])}</dd></div><div><dt>Updates</dt><dd>{e(p['updates'])}</dd></div></dl>
<div class="two"><section><h3>Quick facts</h3>{quick(p, "en")}<h3>Pros</h3>{ul(p['pros_en'])}<h3>Cons</h3>{ul(p['cons_en'])}<h3>Common issues</h3><p>{e(p['issues_en'])}</p><h3>User reports</h3>{ul(p['reports_en'])}<h3>Buy if</h3><p>{e(p['buy_en'])}</p><h3>Don't buy if</h3><p>{e(p['avoid_en'])}</p></section>
<section lang="ur" dir="rtl"><h3>اہم باتیں</h3>{quick(p, "ur")}<h3>خوبیاں</h3>{ul(p['pros_ur'])}<h3>خامیاں</h3>{ul(p['cons_ur'])}<h3>عام مسائل</h3><p>{e(p['issues_ur'])}</p><h3>صارفین کی رائے</h3>{ul(p['reports_ur'])}<h3>کب خریدیں</h3><p>{e(p['buy_ur'])}</p><h3>کب نہ خریدیں</h3><p>{e(p['avoid_ur'])}</p></section></div>
<p class="src">Sources: {links}</p></article>""")

held = sum(bool(reasons(p)) for p in data["phones"])
css = """*{box-sizing:border-box}body{margin:0;background:#f6f7f7;color:#1c2526;font:16px/1.55 system-ui,sans-serif}main{max-width:880px;margin:auto;padding:24px 16px}
h1{font-size:1.7rem;margin:0 0 8px}h2{font-size:1.3rem;margin:0}h3{font-size:.95rem;margin:14px 0 2px;color:#0b5c5c}article{background:#fff;border:1px solid #d9dfdf;border-radius:8px;padding:18px;margin:18px 0}
.v,.src{color:#566364;margin:2px 0 8px}.src{font-size:.88rem;margin-top:14px}.hold,.ok{padding:8px 12px;border-radius:6px;margin:8px 0}.hold{background:#fdf0d5;color:#5f3d00}.ok{background:#dff3e6;color:#0f4a27}
dl{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:12px 0}dt{font-size:.82rem;color:#566364}dd{margin:0;font-weight:600}ul{margin:0;padding-inline-start:20px}p{margin:4px 0}
.two{display:grid;grid-template-columns:1fr 1fr;gap:24px}[lang=ur]{font-family:"Noto Nastaliq Urdu","Jameel Noori Nastaleeq","Urdu Typesetting",serif;line-height:2.1}table{width:100%;border-collapse:collapse;margin:4px 0 8px}th,td{text-align:start;vertical-align:top;padding:5px 0;border-bottom:1px solid #e3e8e8}th{width:36%;font-weight:600;padding-inline-end:10px}bdi[lang=en]{font-family:system-ui,sans-serif;font-size:.9rem}a{color:#0b5c5c}@media(max-width:640px){.two{grid-template-columns:1fr}}"""
page = f"""<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>10-phone AI test</title><style>{css}</style></head><body><main>
<h1>10-phone AI test</h1><p>Checked {e(data['checked'])}. {len(data['phones']) - held} of {len(data['phones'])} phones passed every automatic check. {held} need a person to look first.</p>
<p><b>How to check:</b> for each phone, compare the quick facts, the issues and the Urdu with what you know. "Lab" means Notebookcheck, which tests every phone the same way. Do not compare battery hours from different testers. Note the number of any phone that is wrong.</p>{''.join(cards)}</main></body></html>"""
(here / "report.html").write_text(page, encoding="utf-8")
for p in data["phones"]:
    print(p["name"], f"{gap(p):.1f}%", reasons(p) or "PASS")
