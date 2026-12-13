import html, sys
sys.path.insert(0, '.')
from cv_data import *
e = html.escape

# ---------- HTML (for PDF) ----------
def h():
    o = [f"""<!doctype html><html><head><meta charset="utf-8"><style>
@page{{size:A4;margin:14mm 15mm}}
*{{box-sizing:border-box}}body{{font-family:Inter,sans-serif;color:#1c2633;font-size:9.6pt;line-height:1.42;margin:0}}
header{{border-bottom:3px solid #0b1a30;padding-bottom:8px;margin-bottom:10px}}
h1{{font-size:24pt;margin:0;color:#0b1a30;letter-spacing:-.5px}}
.t{{color:#0e8fa0;font-weight:600;font-size:11pt;margin-top:2px}}
.c{{font-size:8.6pt;color:#4a5866;margin-top:5px}}
h2{{font-size:10pt;text-transform:uppercase;letter-spacing:1.5px;color:#0b1a30;border-bottom:1px solid #c9d3dd;padding-bottom:2px;margin:13px 0 6px}}
.row{{display:flex;justify-content:space-between;align-items:baseline}}
.role{{font-weight:700;font-size:10.2pt}}.org{{color:#4a5866}}.d{{font-size:8.8pt;color:#4a5866;white-space:nowrap}}
ul{{margin:3px 0 8px 16px;padding:0}}li{{margin:1px 0}}
.sk{{display:grid;grid-template-columns:150px 1fr;gap:2px 10px}}.sk b{{color:#0b1a30}}
.p{{margin-bottom:5px;break-inside:avoid}}.p b{{color:#0b1a30}}.p i{{color:#4a5866;font-style:normal}}
.job{{break-inside:avoid}}
</style></head><body><header><h1>{e(NAME)}</h1><div class="t">{e(TITLE)}</div>
<div class="c">{' &nbsp;·&nbsp; '.join(f'<span style="white-space:nowrap">{e(x)}</span>' for x in CONTACT)}</div></header>
<h2>Profile</h2><p style="margin:0">{e(SUMMARY)}</p>
<h2>Core Skills</h2><div class="sk">{''.join(f'<b>{e(a)}</b><span>{e(b)}</span>' for a,b in SKILLS)}</div>
<h2>Experience</h2>"""]
    for role, org, dates, kind, pts in EXPERIENCE:
        o.append(f'<div class="job"><div class="row"><span><span class="role">{e(role)}</span> <span class="org">· {e(org)} · {e(kind)}</span></span><span class="d">{e(dates)}</span></div><ul>{"".join(f"<li>{e(p)}</li>" for p in pts)}</ul></div>')
    o.append('<h2>Selected Projects</h2>')
    for n, w, d in PROJECTS:
        o.append(f'<div class="p"><b>{e(n)}</b> <i>— {e(w)}</i><br>{e(d)}</div>')
    o.append('<h2>Education</h2>' + ''.join(f'<div class="row"><span><b>{e(a)}</b> <span class="org">· {e(b)}</span></span></div>' for a,b in EDUCATION))
    o.append('<h2>Certifications</h2>' + ''.join(f'<div><b>{e(a)}</b> <span class="org">· {e(b)}</span></div>' for a,b in CERTS))
    o.append(f'<h2>Learning & Languages</h2><div>{e(LEARNING)}</div><div>{e(LANGUAGES)}</div></body></html>')
    return ''.join(o)
open('cv.html','w').write(h())

# ---------- DOCX (editable) ----------
from docx import Document
from docx.shared import Pt, RGBColor, Mm
from docx.enum.text import WD_TAB_ALIGNMENT
NAVY, TEAL, GREY = RGBColor(0x0b,0x1a,0x30), RGBColor(0x0e,0x8f,0xa0), RGBColor(0x4a,0x58,0x66)
doc = Document()
s = doc.sections[0]; s.page_height, s.page_width = Mm(297), Mm(210)
s.top_margin = s.bottom_margin = Mm(14); s.left_margin = s.right_margin = Mm(16)
st = doc.styles['Normal']; st.font.name = 'Calibri'; st.font.size = Pt(10)
st.paragraph_format.space_after = Pt(1)
def para(text='', bold=False, size=None, color=None, after=None):
    p = doc.add_paragraph(); r = p.add_run(text); r.bold = bold
    if size: r.font.size = Pt(size)
    if color: r.font.color.rgb = color
    if after is not None: p.paragraph_format.space_after = Pt(after)
    return p
def head(t):
    p = para(t.upper(), True, 10.5, NAVY, 3); p.paragraph_format.space_before = Pt(10)
para(NAME, True, 22, NAVY, 0); para(TITLE, True, 11, TEAL, 2); para('  ·  '.join(CONTACT), size=9, color=GREY, after=4)
head('Profile'); para(SUMMARY)
head('Core Skills')
for a, b in SKILLS:
    p = doc.add_paragraph(); r = p.add_run(a + ': '); r.bold = True; r.font.color.rgb = NAVY; p.add_run(b)
head('Experience')
for role, org, dates, kind, pts in EXPERIENCE:
    p = doc.add_paragraph(); p.paragraph_format.tab_stops.add_tab_stop(Mm(178), WD_TAB_ALIGNMENT.RIGHT)
    p.paragraph_format.space_before = Pt(4)
    r = p.add_run(role); r.bold = True; r = p.add_run(f'  ·  {org}  ·  {kind}'); r.font.color.rgb = GREY
    r = p.add_run('\t' + dates); r.font.color.rgb = GREY; r.font.size = Pt(9)
    for x in pts: doc.add_paragraph(x, style='List Bullet')
head('Selected Projects')
for n, w, d in PROJECTS:
    p = doc.add_paragraph(); p.paragraph_format.space_after = Pt(4)
    r = p.add_run(n); r.bold = True; r.font.color.rgb = NAVY
    r = p.add_run(f'  —  {w}\n'); r.font.color.rgb = GREY; p.add_run(d)
head('Education')
for a, b in EDUCATION:
    p = doc.add_paragraph(); r = p.add_run(a); r.bold = True; r = p.add_run('  ·  ' + b); r.font.color.rgb = GREY
head('Certifications')
for a, b in CERTS:
    p = doc.add_paragraph(); r = p.add_run(a); r.bold = True; r = p.add_run('  ·  ' + b); r.font.color.rgb = GREY
head('Learning & Languages'); para(LEARNING); para(LANGUAGES)
import os
out = '../private' if os.environ.get('CV_PRIVATE') else '..'
os.makedirs(out, exist_ok=True)
doc.save(out + '/Sameer-Memon-CV.docx')
