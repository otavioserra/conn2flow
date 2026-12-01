const fs=require('fs'),cp=require('child_process'),crypto=require('crypto');const {chromium}=require(process.env.PW);
const checks=[],m={};const ck=(n,v)=>{checks.push({name:n,passed:!!v});if(!v)console.log('FALHA',n)};
const totp=()=>{const s=process.env.E2E_TOTP.replace(/=+$/,''),A='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';let bits='';for(const c of s)bits+=A.indexOf(c).toString(2).padStart(5,'0');const k=Buffer.from(bits.match(/.{8}/g).map(x=>parseInt(x,2)));const t=Buffer.alloc(8);t.writeBigUInt64BE(BigInt(Math.floor(Date.now()/30000)));const h=crypto.createHmac('sha1',k).update(t).digest(),o=h[19]&15;return String((h.readUInt32BE(o)&0x7fffffff)%1e6).padStart(6,'0')};
const jar=()=>fs.readFileSync(process.env.CK,'utf8').split(/\r?\n/).map(l=>l.replace(/^#HttpOnly_/,'')).filter(l=>l&&!l.startsWith('#')).map(l=>l.split('\t')).filter(x=>x.length>=7).map(x=>({name:x[5],value:x[6],domain:x[0],path:x[2],secure:true}));
const perfil=p=>cp.execFileSync('ssh',['lab',`sudo -n mariadb admin_conn2flow -e "update usuarios set id_usuarios_perfis=${p} where id='req315-e2e'"`]);
const S='https://distribuido-conn2flow.local';
(async()=>{const b=await chromium.launch({executablePath:process.env.CH,headless:true});
for(const w of [1280,390]){const tag='@'+w;perfil(15);cp.execFileSync('C:/Program Files/Git/bin/bash.exe',['-c','./c2f auth:cookie --project=conn2flow-site-distribuido-lab >/dev/null 2>&1 && cp temp/agent-cookies.txt temp/req315-cookies.txt']);
 const c=await b.newContext({ignoreHTTPSErrors:true,viewport:{width:w,height:900}});await c.addCookies(jar());const g=await c.newPage();const tops=[],err=[];
 g.on('framenavigated',f=>{if(!f.parentFrame())tops.push(f.url())});g.on('console',x=>x.type()==='error'&&!/autofocusing/.test(x.text())&&err.push(x.text().slice(0,160)));g.on('response',r=>{if(r.status()>=500)err.push(r.status()+' '+r.url().slice(0,120))});
 const fr=()=>g.frames().find(f=>f.parentFrame()===g.mainFrame());
 const shot=n=>g.screenshot({path:`${process.env.OUT}/req315-${n}-${w}.png`});
 const go=async(p,re)=>{const r=await g.goto(S+p);ck(tag+' '+p+' HTTP 200',r.status()===200);await g.waitForFunction(()=>document.querySelector('.c2f-md-iframe'));for(let i=0;i<60&&!(fr()&&re.test(fr().url()));i++)await g.waitForTimeout(250);await fr()?.waitForLoadState('load').catch(()=>{});await g.waitForTimeout(1200);m[tag+' '+p]=fr()?.url().replace(/[a-f0-9]{40,}/g,'*').slice(0,150);ck(tag+' '+p+' moldura local',new URL(g.url()).origin===S&&await g.locator('[data-admin-main]').count()>0)};
 try{
 await go('/products/',/\/signin\//);ck(tag+' login no iframe',/conn2flow\.local\/_distributed\/run\/[a-f0-9]{64}\/signin\//.test(fr().url()));await shot('login');
 await fr().fill('input[name=usuario]','req315-e2e');await fr().fill('input[name=senha]',process.env.E2E_PASS);
 await fr().locator('form button[type=submit],form .login-button,form button').first().click();
 for(let i=0;i<60&&!/signin-2fa/.test(fr()?.url()||'');i++)await g.waitForTimeout(250);await g.waitForTimeout(1200);
 ck(tag+' 2FA no iframe',/signin-2fa/.test(fr().url()));m[tag+' 2fa']=(await fr().evaluate(()=>document.body.innerText)).slice(0,160);await shot('2fa');
 await fr().fill('input[name=codigo]',totp());await fr().locator('form button[type=submit],form button').first().click();
 for(let i=0;i<80&&!/run\/[a-f0-9]{64}\/products/.test(fr()?.url()||'');i++)await g.waitForTimeout(250);await g.waitForTimeout(2500);
 m[tag+' após 2FA']=fr().url().replace(/[a-f0-9]{40,}/g,'*').slice(0,150);ck(tag+' módulo abre no iframe após 2FA',/run\/[a-f0-9]{64}\/products\//.test(fr().url()));await shot('produto');
 m[tag+' produtos texto']=(await fr().evaluate(()=>document.body.innerText)).slice(0,160);
 ck(tag+' janela pai nunca saiu',tops.every(u=>u.startsWith(S)));
 ck(tag+' sem menu duplicado no iframe',await fr().evaluate(()=>!document.querySelector('[data-admin-sidebar],aside')));
 await go('/products/',/run\/[a-f0-9]{64}\/products/);ck(tag+' segunda abertura sem login',/run\/[a-f0-9]{64}\/products/.test(fr().url()));
 await go('/distribuido/products/',/run\//);ck(tag+' namespace /distribuido/ abre',/run\/[a-f0-9]{64}\/products/.test(fr().url()));
 await go('/en/products/',/run\//);ck(tag+' iframe em inglês',/Products/.test(await fr().evaluate(()=>document.body.innerText)));m[tag+' en']=(await fr().evaluate(()=>document.body.innerText)).slice(0,100);
 perfil(16);await go('/products/',/portal/);ck(tag+' portal no iframe',/_distributed\/portal\//.test(fr().url()));m[tag+' portal']=(await fr().evaluate(()=>document.body.innerText)).slice(0,300);
 ck(tag+' portal não sai da moldura',await fr().evaluate(()=>[...document.querySelectorAll('a[href]')].every(a=>a.target!=='_top')));await shot('portal');
 perfil(15);
 const d=await g.goto(S+'/dashboard/');ck(tag+' dashboard 200',d.status()===200);await g.waitForTimeout(1500);
 const menu=await g.evaluate(()=>[...document.querySelectorAll('aside a[href],nav a[href]')].map(a=>a.getAttribute('href')+'|'+a.textContent.trim()));
 ck(tag+' marketplace (plano) no menu',menu.some(x=>/^\/marketplace\//.test(x)));ck(tag+' products (fora do plano) fora do menu',!menu.some(x=>/^\/products\//.test(x)));
 ck(tag+' card no dashboard',await g.evaluate(()=>!!document.querySelector('[data-module-id="marketplace"],[data-id="marketplace"]')||[...document.querySelectorAll('a[href$="/marketplace/"]')].some(a=>a.closest('main'))));
 ck(tag+' sem rolagem horizontal',await g.evaluate(()=>document.documentElement.scrollWidth-innerWidth<=0));
 }catch(e){ck(tag+' '+e.message.split('\n')[0],false);await shot('falha');m[tag+' url falha']=fr()?.url().slice(0,200)}
 m[tag+' erros']=err;ck(tag+' sem erros',err.length===0);ck(tag+' topo sempre no cliente',tops.every(u=>u.startsWith(S)));await c.close()}
 // Portão de frame-ancestors e retorno sem cookies
 const c=await b.newContext({ignoreHTTPSErrors:true});const r=await c.request.get('https://conn2flow.local/_distributed/run/'+'a'.repeat(64)+'/signin/?_gestor_md_app=distribuido-lab&_gestor_md_modulo=products');
 ck('sem cookie: 401 com saída',r.status()===401&&/data-c2f-md-retry/.test(await r.text()));m['csp sem cookie']=r.headers()['content-security-policy'];ck('frame-ancestors restrito',/frame-ancestors https:\/\/distribuido-conn2flow\.local$/.test(m['csp sem cookie']||''));
 const r2=await c.request.get('https://conn2flow.local/_distributed/run/'+'a'.repeat(64)+'/signin/');ck('sem instalação: 401 e X-Frame mantido',r2.status()===401&&/SAMEORIGIN/i.test(r2.headers()['x-frame-options']||''));
 await b.close()})().catch(e=>ck(e.message,false)).finally(()=>{perfil(15);const r={passed:checks.filter(x=>x.passed).length,total:checks.length,measures:m,checks};fs.writeFileSync(process.env.REP,JSON.stringify(r,null,2)+'\n');console.log(r.passed+'/'+r.total,JSON.stringify(m,null,1))});
