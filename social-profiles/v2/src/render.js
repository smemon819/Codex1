const {chromium}=require('playwright');const path=require('path');
(async()=>{const b=await chromium.launch();
for(const [f,w,h] of [['linkedin',1584,396],['facebook',1640,624]]){
 const p=await b.newPage({viewport:{width:w,height:h}});
 await p.goto('file://'+path.resolve(__dirname,f+'.html'));await p.waitForTimeout(300);
 await p.screenshot({path:path.resolve(__dirname,'..',`${f}-cover.png`)});}
await b.close();})();
