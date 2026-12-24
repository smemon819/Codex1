"""Turn phones.json into report-en.html and report-ur.html, the pages used to check the AI test by hand."""
import html
import json
import pathlib
from urllib.parse import urlparse

here = pathlib.Path(__file__).parent
data = json.loads((here / "phones.json").read_text(encoding="utf-8"))
offers = json.loads((here / "offers.json").read_text(encoding="utf-8"))
e = html.escape

TEXT = {
    "en": {
        "title": f"{len(data['phones'])}-phone AI test", "other": "اردو میں دیکھیں", "sizes": "Sizes and prices",
        "size": "RAM + storage", "list": "List price", "shop": "PriceOye price", "stock": "Stock", "s_title": "Compare shops", "s_shop": "Shop", "s_price": "Price", "s_low": "Lowest, PTA approved",
        "s_star": "* This shop does not say on its page if the phone is PTA approved. Ask before you buy.", "s_links": "Also check these shops (we do not have their prices)", "brand": "Samsung store",
        "facts": "Quick facts", "budget": "Budget", "camera": "Camera", "battery_time": "Battery time", "heat": "Heat",
        "five": "5G in Pakistan", "glass": "Screen glass", "ip": "Water and dust (IP)", "screen": "Screen type",
        "battery": "Battery size", "updates": "Updates", "pros": "Pros", "cons": "Cons", "issues": "Common issues",
        "reports": "User reports", "buy": "Buy if", "avoid": "Don't buy if", "sources": "Sources",
        "4g": "4G only", "5g_yes": "Yes, bands confirmed", "5g_unknown": "Yes, but bands not confirmed",
        "ok": "Passed all automatic checks", "hold": "Needs approval", "gap": "{size}: prices differ by {gap:.0f}%",
        "gone": "no size in stock at PriceOye", "bands": "5G bands not found", "issue": "new common issue",
        "deal": "Better deal: {big} costs only Rs {extra:,} more than {small}.",
        "intro": "Checked {date}. {ok} of {all} phones passed every automatic check.",
        "how": 'Compare the prices, quick facts and issues with what you know. "Lab" means Notebookcheck, which tests every phone the same way. Do not compare battery hours from different testers.',
    },
    "ur": {
        "title": f"{len(data['phones'])} فونز کا AI ٹیسٹ", "other": "View in English", "sizes": "سائز اور قیمتیں",
        "size": "ریم + اسٹوریج", "list": "لسٹ قیمت", "shop": "PriceOye قیمت", "stock": "اسٹاک", "s_title": "دکانوں کا موازنہ", "s_shop": "دکان", "s_price": "قیمت", "s_low": "سب سے کم، PTA سے منظور شدہ",
        "s_star": "* اس دکان کے صفحے پر نہیں لکھا کہ فون PTA سے منظور شدہ ہے۔ خریدنے سے پہلے پوچھ لیں۔", "s_links": "یہ دکانیں بھی دیکھیں (ان کی قیمتیں ہمارے پاس نہیں ہیں)", "brand": "سام سنگ اسٹور",
        "facts": "اہم باتیں", "budget": "بجٹ", "camera": "کیمرا", "battery_time": "بیٹری ٹائم", "heat": "گرم ہونا",
        "five": "پاکستان میں 5G", "glass": "اسکرین کا شیشہ", "ip": "پانی اور گرد (IP)", "screen": "اسکرین کی قسم",
        "battery": "بیٹری کا سائز", "updates": "اپ ڈیٹس", "pros": "خوبیاں", "cons": "خامیاں", "issues": "عام مسائل",
        "reports": "صارفین کی رائے", "buy": "کب خریدیں", "avoid": "کب نہ خریدیں", "sources": "ذرائع",
        "4g": "نہیں، صرف 4G", "5g_yes": "ہاں، بینڈز کی تصدیق ہو گئی", "5g_unknown": "ہاں، مگر بینڈز کی تصدیق نہیں ہوئی",
        "ok": "تمام خودکار جانچ میں کامیاب", "hold": "آپ کی منظوری ضروری ہے", "gap": "{size}: قیمتوں میں {gap:.0f}% فرق",
        "gone": "PriceOye پر کوئی سائز اسٹاک میں نہیں", "bands": "5G بینڈز معلوم نہیں ہوئے", "issue": "نیا عام مسئلہ",
        "deal": "بہتر سودا: {big} کی قیمت {small} سے صرف {extra:,} روپے زیادہ ہے۔",
        "intro": "جانچ کی تاریخ: {date}۔ {all} میں سے {ok} فون تمام خودکار جانچ میں کامیاب رہے۔",
        "how": "قیمتیں، اہم باتیں اور مسائل اپنی معلومات سے ملا کر دیکھیں۔ لیب سے مراد Notebookcheck ہے، جو ہر فون کو ایک ہی طریقے سے جانچتا ہے۔ مختلف اداروں کے بیٹری کے گھنٹوں کا آپس میں مقابلہ نہ کریں۔",
    },
}

# Short technical values are stored once in English. These are their Urdu forms.
URDU = {
    "in stock": "اسٹاک میں ہے", "out of stock": "اسٹاک میں نہیں", "discontinued": "بند ہو چکا ہے",
    "Not found": "معلوم نہیں ہو سکا", "Not stated by Xiaomi": "شاؤمی نے نہیں بتایا", "Not stated by Samsung": "سام سنگ نے نہیں بتایا",
    "6 Android upgrades, 6 years security": "6 اینڈرائیڈ اپ گریڈ، 6 سال سیکیورٹی",
    "3 Android upgrades, 5 years security": "3 اینڈرائیڈ اپ گریڈ، 5 سال سیکیورٹی",
    "6 years": "6 سال", "Until 2032 (Notebookcheck)": "2032 تک (Notebookcheck)", "Until 2028 (Notebookcheck)": "2028 تک (Notebookcheck)",
    "IP54 (light splashes)": "IP54 (ہلکے چھینٹے)", "IP64 (dust and splashes)": "IP64 (گرد اور چھینٹے)",
    "IP65 (dust and water jets)": "IP65 (گرد اور پانی کی دھار)", "IP67 (short time under water)": "IP67 (تھوڑی دیر پانی کے اندر)",
    "IP68 (under water)": "IP68 (پانی کے اندر)", "IP68/IP69 (under water and strong jets)": "IP68/IP69 (پانی کے اندر اور تیز دھار)",
    "IP69 (strong water jets)": "IP69 (پانی کی تیز دھار)",
    "3 Android upgrades, 6 years security": "3 اینڈرائیڈ اپ گریڈ، 6 سال سیکیورٹی",
    "3 Android upgrades, security until 2031 (Notebookcheck)": "3 اینڈرائیڈ اپ گریڈ، سیکیورٹی 2031 تک (Notebookcheck)",
    "Security until April 2029 (Notebookcheck)": "سیکیورٹی اپریل 2029 تک (Notebookcheck)",
    "Reinforced glass": "مضبوط کیا ہوا شیشہ", "Panda Glass": "Panda Glass", "Aluminosilicate glass": "ایلومینو سلیکیٹ شیشہ",
    "Gorilla Glass 3 (older type)": "Gorilla Glass 3 (پرانی قسم)",
}
LATIN_OK = ("Gorilla Glass", "AMOLED", "IPS LCD", "PLS LCD", "LCD")


def value(text, lang):
    if lang == "en":
        return e(text)
    if text in URDU:
        return e(URDU[text])
    if text.startswith(LATIN_OK) or text.endswith("mAh"):
        return f'<bdi lang="en" dir="ltr">{e(text)}</bdi>'
    raise ValueError(f"No Urdu text for: {text}")


def gap(v):
    return abs(v["list_price"] - v["shop_price"]) / v["list_price"] * 100


def reasons(p, t):
    r = [t["gap"].format(size=v["size"], gap=gap(v)) for v in p["variants"] if gap(v) > 25]
    if all(v["stock"] != "in stock" for v in p["variants"]):
        r.append(t["gone"])
    if p["net"] == "5G" and "confirmed" not in p["bands5g"]:
        r.append(t["bands"])
    if "COMMON" in p["issues_en"] and not p.get("issue_approved"):
        r.append(t["issue"])
    return r


def deal(p, t):
    """Point out a bigger size that costs at most 5% more."""
    live = [v for v in p["variants"] if v["stock"] == "in stock"]
    for small, big in zip(live, live[1:]):
        extra = big["shop_price"] - small["shop_price"]
        if 0 <= extra <= small["shop_price"] * 0.05:
            bdi = '<bdi dir="ltr" class="keep">{}</bdi>'.format
            return f'<p class="ok">{t["deal"].format(big=bdi(big["size"]), small=bdi(small["size"]), extra=extra)}</p>'
    return ""


def ul(items):
    return "<ul>" + "".join(f"<li>{e(i)}</li>" for i in items) + "</ul>"


def sizes(p, t, lang):
    brand = any("brand_store_price" in v for v in p["variants"])
    head = [t["size"], t["list"], t["shop"]] + ([t["brand"]] if brand else []) + [t["stock"]]
    rows = ""
    for v in p["variants"]:
        cells = [f'<bdi dir="ltr" class="keep">{e(v["size"])}</bdi>', f'{v["list_price"]:,}', f'<b>{v["shop_price"]:,}</b>']
        if brand:
            cells.append(f'{v["brand_store_price"]:,}' if "brand_store_price" in v else "–")
        cells.append(value(v["stock"], lang))
        rows += "<tr>" + "".join(f'<td data-label="{e(h)}">{c}</td>' for h, c in zip(head, cells)) + "</tr>"
    return f'<div class="scroll"><table class="sizes"><tr>{"".join(f"<th>{e(h)}</th>" for h in head)}</tr>{rows}</table></div>'


SHOPS = {"priceoye": "PriceOye", "mega": "Mega.pk", "techroid": "Techroid", "shophive": "Shophive", "advance": "Advance Telecom"}
# Same list as Offers::LINKS in the engine. An empty brand list means every brand.
LINKS = [("Daraz", "https://www.daraz.pk/", ()), ("Mistore", "https://mistore.pk/", ("xiaomi",)), ("Telemart", "https://telemart.pk/", ()),
         ("Bawany Mobile", "https://www.bawanymobile.com/shop", ("infinix", "oppo", "realme", "samsung", "tecno", "vivo"))]


def shops(p, t, lang):
    """Every shop's price for each size, in stock first, then cheapest."""
    head = [t["s_shop"], t["s_price"], t["stock"]]
    out = f'<h3>{t["s_title"]}</h3>'
    unstated = False
    for v in p["variants"]:
        rows = [{"shop": "priceoye", "price": v["shop_price"], "stock": v["stock"], "pta": True, "url": next(u for u in p["sources"] if "priceoye" in u)}]
        rows += [{**o, "stock": o["stock"].replace("_", " ")} for o in offers["offers"].get(p["id"], {}).get(v["size"], [])]
        rows.sort(key=lambda o: (o["stock"] != "in stock", o["price"], o["shop"]))
        live = [o["price"] for o in rows if o["stock"] == "in stock" and o["pta"]]
        body = ""
        for o in rows:
            low = len(rows) > 1 and o["pta"] and o["stock"] == "in stock" and o["price"] == min(live)
            star = "" if o["pta"] else " *"
            unstated |= not o["pta"]
            tag = f' <span class="low">{t["s_low"]}</span>' if low else ""
            cells = [f'<a href="{e(o["url"])}"><bdi dir="ltr">{SHOPS[o["shop"]]}{star}</bdi></a>', f'<span>{o["price"]:,}{tag}</span>', value(o["stock"], lang)]
            body += "<tr>" + "".join(f'<td data-label="{e(h)}">{c}</td>' for h, c in zip(head, cells)) + "</tr>"
        out += f'<p><b><bdi dir="ltr" class="keep">{e(v["size"])}</bdi></b></p><table class="sizes"><tr>{"".join(f"<th>{e(h)}</th>" for h in head)}</tr>{body}</table>'
    if unstated:
        out += f'<p class="src">{t["s_star"]}</p>'
    links = " · ".join(f'<a href="{u}">{n}</a>' for n, u, brands in LINKS if not brands or p["brand"].lower() in brands)
    return out + f'<p class="src">{t["s_links"]}: {links}</p>'


def facts(p, t, lang):
    q = p["quick"]
    five = t["4g"] if p["net"] == "4G" else t["5g_yes"] if "confirmed" in p["bands5g"] else t["5g_unknown"]
    rows = [(t[k], e(q[f"{k}_{lang}"])) for k in ("budget", "camera", "battery_time", "heat")]
    rows.append((t["five"], e(five)))
    rows += [(t[k], value(q[k], lang)) for k in ("glass", "ip", "screen")]
    rows += [(t[k], value(p[k], lang)) for k in ("battery", "updates")]
    return '<table class="facts">' + "".join(f"<tr><th>{e(a)}</th><td>{b}</td></tr>" for a, b in rows) + "</table>"


CSS = """*{box-sizing:border-box}body{margin:0;background:#f6f7f7;color:#1c2526;font:16px/1.55 system-ui,sans-serif}main{max-width:760px;margin:auto;padding:24px 16px}
h1{font-size:1.7rem;margin:0 0 8px}h2{font-size:1.3rem;margin:0 0 8px}h3{font-size:1rem;margin:18px 0 4px;color:#0b5c5c}article{background:#fff;border:1px solid #d9dfdf;border-radius:8px;padding:18px;margin:18px 0}
.src{color:#566364;font-size:.88rem;margin-top:16px}.hold,.ok{padding:8px 12px;border-radius:6px;margin:8px 0}.hold{background:#fdf0d5;color:#5f3d00}.ok{background:#dff3e6;color:#0f4a27}
ul{margin:0;padding-inline-start:20px}p{margin:4px 0}a{color:#0b5c5c}.scroll{overflow-x:auto}table{width:100%;border-collapse:collapse}th,td{text-align:start;vertical-align:top;padding:6px 0;padding-inline-end:12px;border-bottom:1px solid #e3e8e8}
.facts th{width:34%;font-weight:600}.sizes th{font-size:.85rem;color:#566364;font-weight:600}.keep{white-space:nowrap}.low{background:#dff3e6;color:#0f4a27;border-radius:4px;padding:2px 6px;font-size:.8rem}
@media(max-width:560px){.sizes tr:first-child{display:none}.sizes tr{display:block;border-bottom:1px solid #cfd8d8;padding:8px 0}.sizes td{display:flex;justify-content:space-between;gap:12px;border:0;padding:2px 0}.sizes td::before{content:attr(data-label);color:#566364}.sizes td:first-child{font-weight:700}.sizes td:first-child::before{content:none}}
[lang=ur] body{font-family:"Noto Nastaliq Urdu","Jameel Noori Nastaleeq","Urdu Typesetting",serif;line-height:2.1}bdi[lang=en],.src a{font-family:system-ui,sans-serif;font-size:.9rem}"""

for lang, t in TEXT.items():
    cards = []
    for n, p in enumerate(data["phones"], 1):
        r = reasons(p, t)
        sep = "; " if lang == "en" else "؛ "
        status = f'<p class="hold">{t["hold"]}: {e(sep.join(r))}</p>' if r else f'<p class="ok">{t["ok"]}</p>'
        links = " · ".join(f'<a href="{e(s)}">{e(urlparse(s).netloc.removeprefix("www."))}</a>' for s in p["sources"])
        cards.append(f"""<article id="{p['id']}"><h2>{n}. <bdi>{e(p['name'])}</bdi></h2>{status}
<h3>{t['sizes']}</h3>{sizes(p, t, lang)}{deal(p, t)}{shops(p, t, lang)}<h3>{t['facts']}</h3>{facts(p, t, lang)}
<h3>{t['pros']}</h3>{ul(p[f'pros_{lang}'])}<h3>{t['cons']}</h3>{ul(p[f'cons_{lang}'])}
<h3>{t['issues']}</h3><p>{e(p[f'issues_{lang}'])}</p><h3>{t['reports']}</h3>{ul(p[f'reports_{lang}'])}
<h3>{t['buy']}</h3><p>{e(p[f'buy_{lang}'])}</p><h3>{t['avoid']}</h3><p>{e(p[f'avoid_{lang}'])}</p>
<p class="src">{t['sources']}: {links}</p></article>""")
    passed = sum(not reasons(p, t) for p in data["phones"])
    other = "ur" if lang == "en" else "en"
    intro = t["intro"].format(date=f'<bdi>{e(data["checked"])}</bdi>', ok=passed, all=len(data["phones"]))
    page = f"""<!DOCTYPE html><html lang="{lang}" dir="{'rtl' if lang == 'ur' else 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{t['title']}</title><style>{CSS}</style></head><body><main>
<h1>{t['title']}</h1><p><a href="report-{other}.html" lang="{other}">{t['other']}</a></p><p>{intro}</p><p>{t['how']}</p>{''.join(cards)}</main></body></html>"""
    (here / f"report-{lang}.html").write_text(page, encoding="utf-8")
    print(lang, passed, "passed")
for p in data["phones"]:
    print(p["name"], [f"{v['size']} {gap(v):.0f}%" for v in p["variants"]], reasons(p, TEXT["en"]) or "PASS")
