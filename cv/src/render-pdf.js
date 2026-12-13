const {chromium}=require('playwright');const path=require('path');
const out=process.env.CV_PRIVATE?'../private':'..';
(async()=>{const b=await chromium.launch();const p=await b.newPage();
await p.goto('file://'+path.resolve(__dirname,'cv.html'));
await p.pdf({path:path.resolve(__dirname,out,'Sameer-Memon-CV.pdf'),format:'A4',preferCSSPageSize:true});await b.close();})();
