const {chromium}=require('playwright');const fs=require('fs'),path=require('path');
const tpl=fs.readFileSync(path.join(__dirname,'cover.tpl'),'utf8');
// name W H artLeft artTop artWidth textLeft nameSize subSize tagSize
const covers=[['linkedin-cover',1584,396,-40,-210,830,860,60,24,17],
              ['facebook-cover',1640,624,-80,-140,1000,830,68,28,19],
              ['banner-16x9',1920,1080,-40,40,1300,1180,104,40,26]];
(async()=>{const b=await chromium.launch();const out=path.resolve(__dirname,'..');
for(const [f,W,H,AL,AT,AW,TL,N,S,G] of covers){
 const html=tpl.replace(/\{(\w+)\}/g,(_,k)=>({W,H,AL,AT,AW,TL,N,S,G,TG:'flex'})[k]);
 fs.writeFileSync(path.join(__dirname,f+'.html'),html);
 const p=await b.newPage({viewport:{width:W,height:H}});await p.goto('file://'+path.join(__dirname,f+'.html'));await p.waitForTimeout(300);
 await p.screenshot({path:path.join(out,f+'.png')});await p.close();}
for(const [f,sz,src='logo.svg'] of [['logo-2000',2000],['profile-pic-800',800],['logo-icon-180',180,'logo-icon.svg']]){
 const p=await b.newPage({viewport:{width:sz,height:sz}});
 fs.writeFileSync(path.join(__dirname,'logo-view.html'),`<body style="margin:0"><img src="${src}" width="${sz}" height="${sz}">`);await p.goto('file://'+path.join(__dirname,'logo-view.html'));await p.waitForTimeout(200);
 await p.screenshot({path:path.join(out,f+'.png')});await p.close();}
await b.close();})();
