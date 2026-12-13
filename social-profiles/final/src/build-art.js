// Generates art.svg (circuit illustration) and logo.svg (SM monogram) as clean vectors.
const fs=require('fs');
const C='#2dd4e6', O='#3fb5c6', BG='#0b1a30';
let s=[];
// grid
for(let x=0;x<=1300;x+=65)s.push(`<line x1="${x}" y1="0" x2="${x}" y2="1000" stroke="#1d3d58" stroke-width="1.2" opacity=".55"/>`);
for(let y=0;y<=1000;y+=65)s.push(`<line x1="0" y1="${y}" x2="1300" y2="${y}" stroke="#1d3d58" stroke-width="1.2" opacity=".55"/>`);
// background network
const N=[[100,60],[260,150],[180,300],[60,360],[150,470],[40,600],[120,720],[260,690],[60,860],[230,940],[330,40],[400,120],[20,180]];
const E=[[0,1],[1,2],[2,3],[3,4],[4,5],[5,6],[6,7],[6,8],[8,9],[7,9],[1,10],[10,11],[0,12],[12,3],[2,4],[4,7],[1,11],[3,5]];
E.forEach(([a,b])=>s.push(`<line x1="${N[a][0]}" y1="${N[a][1]}" x2="${N[b][0]}" y2="${N[b][1]}" stroke="${O}" stroke-width="1.5" opacity=".45"/>`));
N.forEach(([x,y],i)=>s.push(`<circle cx="${x}" cy="${y}" r="${i%3?7:11}" fill="${C}" opacity="${i%3?.55:.9}" filter="url(#glow)"/>`));
// helpers
const codeWin=(x,y,w,h)=>{let o=`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="8" fill="${BG}" fill-opacity=".8" stroke="${O}" stroke-width="3"/><line x1="${x}" y1="${y+24}" x2="${x+w}" y2="${y+24}" stroke="${O}" stroke-width="2"/>`;
 [0,1,2].forEach(i=>o+=`<circle cx="${x+16+i*14}" cy="${y+12}" r="4" fill="${O}"/>`);
 const L=[.55,.7,.4,.62,.5,.75,.35,.6];for(let i=0;i*16+42<h-8;i++)o+=`<rect x="${x+16+(i%3==1?14:0)}" y="${y+40+i*16}" width="${(w-50)*L[i%8]}" height="4" rx="2" fill="${O}" opacity=".7"/>`;return o};
const server=(x,y,w,n=3)=>{let o='';for(let i=0;i<n;i++){const yy=y+i*34;o+=`<rect x="${x}" y="${yy}" width="${w}" height="26" rx="5" fill="${BG}" stroke="${O}" stroke-width="2.5"/><circle cx="${x+14}" cy="${yy+13}" r="5" fill="none" stroke="${O}" stroke-width="2"/>`;[0,1,2].forEach(k=>o+=`<circle cx="${x+w-36+k*11}" cy="${yy+13}" r="3" fill="${O}"/>`)}return o};
const cloud=(cx,cy)=>`<path d="M${cx-75} ${cy+35} a32 32 0 0 1 8 -62 a48 48 0 0 1 90 -18 a40 40 0 0 1 52 80 z" fill="${BG}" fill-opacity=".85" stroke="${O}" stroke-width="3"/>`;
const tag=(x,y,sz)=>`<text x="${x}" y="${y}" font-family="DejaVu Sans Mono" font-size="${sz}" fill="${O}" opacity=".85">&lt;/&gt;</text>`;
// components
s.push(codeWin(120,170,200,160),codeWin(130,720,190,160),server(890,470,130),server(520,830,100),cloud(760,230),server(718,215,90,2),cloud(760,800));
s.push(tag(95,575,54),tag(630,340,36),tag(630,760,36));
[[700,130],[930,350],[960,720]].forEach(([x,y])=>s.push(`<rect x="${x}" y="${y}" width="60" height="6" rx="3" fill="${O}" opacity=".4"/><rect x="${x}" y="${y+14}" width="38" height="6" rx="3" fill="${O}" opacity=".3"/>`));
// traces: points..., end type (d=dot, o=open ring)
const T=[
[[470,400],[470,300],[430,260],[330,260],'d'],[[510,400],[510,250],'o'],[[550,400],[550,190],'o'],[[590,400],[590,300],[630,260],[680,260],'d'],[[630,400],[630,170],[680,120],'d'],
[[380,470],[260,470],[240,450],[240,370],'d'],[[380,500],[340,500],'d'],[[380,530],[175,530],'d'],[[380,560],[300,560],[240,620],[240,705],'d'],[[380,590],[340,590],'d'],
[[720,460],[780,460],[800,440],[800,300],'d'],[[720,490],[820,490],[880,430],[1080,430],'o'],[[720,530],[880,530],'d'],[[720,560],[840,560],[920,640],[1080,640],'o'],[[720,590],[780,590],[800,610],[800,740],'d'],[[720,620],[840,620],[880,680],[1000,680],'o'],
[[470,660],[470,760],[420,810],[330,810],'d'],[[510,660],[510,900],'o'],[[550,660],[550,800],[570,825],'d'],[[590,660],[590,760],[640,810],[690,810],'d'],[[630,660],[630,710],'o']];
T.forEach(t=>{const end=t.pop(),[ex,ey]=t[t.length-1];
 s.push(`<polyline points="${t.map(p=>p.join(',')).join(' ')}" fill="none" stroke="${C}" stroke-width="3.5" stroke-linejoin="round" opacity=".9"/>`);
 s.push(`<circle cx="${t[0][0]}" cy="${t[0][1]}" r="6" fill="${C}"/>`);
 s.push(end=='d'?`<circle cx="${ex}" cy="${ey}" r="9" fill="${C}" filter="url(#glow)"/>`:`<circle cx="${ex}" cy="${ey}" r="9" fill="${BG}" stroke="${C}" stroke-width="3"/>`)});
// central browser window
let w=`<rect x="380" y="400" width="340" height="260" rx="12" fill="#12314a" stroke="${C}" stroke-width="4" filter="url(#soft)"/><line x1="380" y1="432" x2="720" y2="432" stroke="${C}" stroke-width="3"/>`;
[0,1,2].forEach(i=>w+=`<circle cx="${400+i*18}" cy="${416}" r="5" fill="${C}"/>`);
w+=`<rect x="400" y="448" width="300" height="72" rx="6" fill="#1b4a63" stroke="${O}" stroke-width="3"/>`;
[0,1,2].forEach(i=>w+=`<rect x="${400+i*104}" y="534" width="92" height="56" rx="5" fill="#1b4a63" stroke="${O}" stroke-width="3"/>`+[0,1,2].map(k=>`<rect x="${400+i*104}" y="${604+k*14}" width="${k==2?60:92}" height="4" rx="2" fill="${O}" opacity=".7"/>`).join(''));
s.push(w);
const defs=`<defs><filter id="glow" x="-100%" y="-100%" width="300%" height="300%"><feGaussianBlur stdDeviation="6" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter><filter id="soft" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="10" result="b"/><feColorMatrix in="b" values="0 0 0 0 0.18 0 0 0 0 0.83 0 0 0 0 0.9 0 0 0 .35 0"/><feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge></filter></defs>`;
fs.writeFileSync('art.svg',`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1300 1000" width="1300" height="1000">${defs}${s.join('')}</svg>`);

// ---- Logo: <SM> line-art monogram. Thick cyan stroke + thinner navy stroke = outline; thin centre trace + pins = circuit.
const P={l:'M235 372 L140 490 L235 608',s:'M445 380 L335 380 A55 55 0 0 0 335 490 L385 490 A55 55 0 0 1 385 600 L275 600',m:'M500 625 L500 375 L595 530 L690 375 L690 625',r:'M765 372 L860 490 L765 608'};
const pins=[[235,372],[140,490],[235,608],[445,380],[275,600],[335,490],[500,625],[595,530],[690,625],[765,372],[860,490],[765,608]];
const glyph=(d,col)=>`<path d="${d}" fill="none" stroke="${col}" stroke-width="50" stroke-linejoin="miter" stroke-miterlimit="2"/><path d="${d}" fill="none" stroke="${BG}" stroke-width="28" stroke-linejoin="miter" stroke-miterlimit="2"/><path d="${d}" fill="none" stroke="${col}" stroke-width="5" stroke-linejoin="round"/>`;
const logo=(bg)=>`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000" width="1000" height="1000"><defs><linearGradient id="mg" x1="0" x2="1"><stop offset="0" stop-color="${C}"/><stop offset=".55" stop-color="#ffffff"/></linearGradient></defs>${bg?`<rect width="1000" height="1000" fill="${BG}"/>`:''}${glyph(P.l,C)}${glyph(P.s,C)}${glyph(P.m,'url(#mg)')}${glyph(P.r,C)}${pins.map(([x,y])=>`<circle cx="${x}" cy="${y}" r="11" fill="${BG}" stroke="${C}" stroke-width="5"/>`).join('')}</svg>`;
fs.writeFileSync('logo.svg',logo(true));
// Simplified icon for small sizes (favicon, comments): solid strokes, no pins, tighter crop.
const solid=(d,col)=>`<path d="${d}" fill="none" stroke="${col}" stroke-width="58" stroke-linejoin="miter" stroke-miterlimit="2"/>`;
fs.writeFileSync('logo-icon.svg',`<svg xmlns="http://www.w3.org/2000/svg" viewBox="90 90 820 820" width="1000" height="1000"><defs><linearGradient id="mg" x1="0" x2="1"><stop offset="0" stop-color="${C}"/><stop offset=".55" stop-color="#ffffff"/></linearGradient></defs><rect x="90" y="90" width="820" height="820" fill="${BG}"/>${solid(P.l,C)}${solid(P.s,C)}${solid(P.m,'url(#mg)')}${solid(P.r,C)}</svg>`);
