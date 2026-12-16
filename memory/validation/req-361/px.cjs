const { chromium } = require('C:/Users/otavi/OneDrive/Documentos/GIT/conn2flow/node_modules/playwright');
const fs=require('fs');
(async()=>{const b=await chromium.launch();const p=await b.newPage();
for(const f of process.argv.slice(2).filter(a=>a.endsWith('.png'))){
const pts=JSON.parse(process.argv[2]);
const r=await p.evaluate(async({b64,pts})=>{const bmp=await createImageBitmap(await (await fetch('data:image/png;base64,'+b64)).blob());const c=new OffscreenCanvas(bmp.width,bmp.height);const x=c.getContext('2d');x.drawImage(bmp,0,0);return [bmp.width,bmp.height,...pts.map(([a,bb])=>Array.from(x.getImageData(a,bb,1,1).data).slice(0,3).join(','))]},{b64:fs.readFileSync(f).toString('base64'),pts});
console.log(f,r.join(' | '));}
await b.close();})();
