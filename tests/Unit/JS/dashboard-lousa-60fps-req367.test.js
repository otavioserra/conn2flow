import {readFileSync} from 'node:fs';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {Window} from 'happy-dom';
import vm from 'node:vm';

// REQ-367 (BATCH-377) / Frente 2 — arraste, redimensionamento e rotação da Lousa a 60 FPS: vizinhos lidos só no início do
// gesto, uma escrita por quadro, estado sempre restaurado, e a Editbar sem varrer a página a cada mudança na lousa.
const source=readFileSync('gestor/modulos/dashboard/dashboard.js','utf8');
const start=source.indexOf('\tfunction initDashboardWidgets() {');
const init=source.slice(start,source.indexOf('\n\tinitDashboardWidgets();',start));
const component=readFileSync('gestor/modulos/dashboard/resources/pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html','utf8');
const block=(from,to)=>component.slice(component.indexOf(from),component.indexOf(to));
const menu=block('<details id="dashboard-options"','<!-- density-selector < -->')+'</div></details>';
const panel=block('<div id="dashboard-tab-widgets"','<!-- tab-content-widgets > -->').replace('class="dashboard-tab-panel space-y-6 hidden"','class="dashboard-tab-panel"');

// Lousa de 1300 px: 12 colunas, passo de 110 px. Os retângulos saem da célula de cada card e das escritas do gesto.
let saved,quadros,pedidos,leituras,box,observador;
const colunas=12,passo=()=>(box.width+20)/colunas;
async function settle(){for(let i=0;i<10;i++)await Promise.resolve();}
async function boot(layout,modo='lousa'){
 const grid=document.getElementById('dashboard-widgets-grid');
 Object.defineProperty(grid,'clientWidth',{configurable:true,get:()=>1300});
 grid.getBoundingClientRect=()=>{leituras.lousa++;return {left:box.left,top:box.top,width:box.width,height:600};};
 const gestor={raiz:'/',dashboard_user_prefs:{widgets_layout:layout,widgets:{pode_editar:true,modo,layout_perfil:[],salvos:[]}}};
 const fetch=vi.fn(async()=>({ok:true,json:async()=>({status:'Ok',data:{html:'<p>ok</p>',css:''}})}));
 class RO{constructor(cb){observador=cb;}observe(){}}
 new Function('document','gestor','fetch','getLocalStorage','setLocalStorage','dashboardSalvarPreferenciaBackend','sessionStorage','ResizeObserver',init+'\ninitDashboardWidgets();')(document,gestor,fetch,()=>null,()=>{},(key,value)=>{saved.push(structuredClone(value));},sessionStorage,RO);
 await settle();document.getElementById('dashboard-edit-mode').click();
 document.querySelectorAll('.dashboard-widget-card').forEach(c=>{c.getBoundingClientRect=()=>{
  leituras[c.dataset.widgetInstance]=(leituras[c.dataset.widgetInstance]||0)+1;
  const [x,,span]=c.style.gridColumn.split(/[\s/]+/),y=parseInt(c.style.gridRow,10)-1,move=(c.style.transform.match(/-?[\d.]+(?=px)/g)||[0,0]).map(Number);
  return {left:box.left+(x-1)*passo()+move[0],top:box.top+y*20+move[1],width:parseFloat(c.style.width)||c.style.gridColumn.match(/\d+$/)[0]*passo()-20,height:parseFloat(c.style.height)};
 };});
}
const grid=()=>document.getElementById('dashboard-widgets-grid');
const card=id=>document.querySelector(`[data-widget-instance="${id}"]`);
const w=(id,extra)=>Object.assign({id:'menus',name:'Menus',registro_id:'main',instance_id:id,width:4,height:1,height_px:220},extra);
const obj=(id,extra)=>Object.assign({id:'objeto',name:'Objeto',instance_id:id,width:2,height:1,height_px:120,object:{type:'text',text:'Oi'}},extra);
const layout=()=>[w('a',{x:0,y:0}),w('b',{x:6,y:0}),w('c',{x:0,y:20}),obj('o',{x:6,y:20,rotation:30})];
const alca=(id,sel)=>{const el=card(id).querySelector(sel);el.setPointerCapture=vi.fn();el.hasPointerCapture=()=>true;el.releasePointerCapture=vi.fn();return el;};
const arrasto=id=>alca(id,'.dashboard-widget-drag-handle');
const canto=(id,c)=>alca(id,`[data-corner="${c}"]`);
function ev(el,type,x,y,extra={}){el.dispatchEvent(new PointerEvent(type,Object.assign({bubbles:true,pointerId:7,clientX:x,clientY:y},extra)));}
function quadro(){const fila=quadros;quadros=new Map();fila.forEach(cb=>cb(0));}
const ultimo=id=>saved.at(-1).find(x=>x.instance_id===id);
// Escritas do selo no card (o happy-dom também passa `style` por `setAttribute`).
const selos=espia=>espia.mock.calls.filter(c=>c[0]==='data-geometry').length;
const zerar=()=>{Object.keys(leituras).forEach(k=>{leituras[k]=0;});pedidos=0;};
// Nada do gesto sobra no DOM, seja qual for a forma como ele terminou.
function limpo(id){
 const c=card(id);
 expect([c.style.willChange,c.style.transform,c.style.width,c.hasAttribute('data-geometry')]).toEqual(['','','',false]);
 expect(['is-dragging','is-resizing','is-rotating'].some(n=>c.classList.contains(n))).toBe(false);
 expect(grid().classList.contains('is-interacting')).toBe(false);
 expect(grid().querySelectorAll('.dashboard-board-ghost, .dashboard-board-guide')).toHaveLength(0);
 expect(quadros.size).toBe(0);
}

beforeEach(()=>{
 saved=[];quadros=new Map();pedidos=0;leituras={lousa:0};box={left:0,top:0,width:1300};sessionStorage.clear();document.body.innerHTML=menu+panel;
 let id=0;
 vi.stubGlobal('requestAnimationFrame',cb=>{pedidos++;quadros.set(++id,cb);return id;});
 vi.stubGlobal('cancelAnimationFrame',n=>quadros.delete(n));
});
afterEach(()=>{document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));vi.unstubAllGlobals();});

describe('Lousa — uma escrita por quadro, sem ler layout (req-367)',()=>{
 it.each([['arrastar',()=>arrasto('a')],['redimensionar',()=>canto('a','se')]])('%s: 50 movimentos no mesmo quadro viram uma escrita e nenhuma leitura de retângulo',async(_,pegar)=>{
  await boot(layout());const h=pegar(),a=card('a');
  ev(h,'pointerdown',10,10);
  expect(a.style.willChange).toBe('transform');
  expect([leituras.b,leituras.c,leituras.o]).toEqual([1,1,1]);
  zerar();
  const escrita=vi.spyOn(a,'setAttribute');
  for(let i=1;i<=50;i++)ev(h,'pointermove',10+i*3,10+i);
  expect([pedidos,selos(escrita),a.style.transform]).toEqual([1,0,'']);
  quadro();
  expect(pedidos).toBe(1);
  expect(selos(escrita)).toBe(1);
  for(let i=0;i<20;i++){ev(h,'pointermove',200+i*9,80+i*5);quadro();}
  expect(leituras).toEqual({lousa:0,a:0,b:0,c:0,o:0});
  ev(h,'pointerup',400,200);
 });

 it('sombra, selo e estilo só são reescritos quando o valor muda',async()=>{
  await boot(layout());const h=arrasto('a'),a=card('a');
  ev(h,'pointerdown',10,10);ev(h,'pointermove',30,12,{altKey:true});quadro();
  const selo=vi.spyOn(a,'setAttribute'),sombra=grid().querySelector('.dashboard-board-ghost');
  let trocas=0;const mo=new MutationObserver(r=>{trocas+=r.length;});mo.observe(sombra,{attributes:true});
  for(let i=1;i<8;i++){ev(h,'pointermove',30+i,12,{altKey:true});quadro();}
  await new Promise(r=>setTimeout(r));mo.disconnect();
  expect([trocas,selos(selo)]).toEqual([0,0]);
  expect(a.style.transform).toBe('translate3d(27px,2px,0)');
  ev(h,'pointerup',37,12);
 });

 it('o arraste soma o deslocamento sem mexer na rotação do objeto',async()=>{
  await boot(layout());const h=arrasto('o'),o=card('o');
  ev(h,'pointerdown',700,420);ev(h,'pointermove',750,440,{altKey:true});quadro();
  expect([o.style.transform,o.style.getPropertyValue('--widget-rotation'),o.classList.contains('is-rotated')]).toEqual(['translate3d(50px,20px,0)','30deg',true]);
  ev(h,'pointerup',750,440);
  expect([ultimo('o').rotation,o.style.getPropertyValue('--widget-rotation')]).toEqual([30,'30deg']);
 });
});

describe('Lousa — fim e cancelamento do gesto (req-367)',()=>{
 it('o último movimento, ainda sem quadro, entra na posição gravada',async()=>{
  await boot(layout());const h=arrasto('a');
  ev(h,'pointerdown',10,10);ev(h,'pointermove',120,10);quadro();ev(h,'pointermove',230,10);
  ev(h,'pointerup',230,10);
  expect(ultimo('a').x).toBe(2);
  limpo('a');
 });

 const gestos=[['arrastar','a',()=>arrasto('a')],['redimensionar','a',()=>canto('a','nw')],['girar','o',()=>alca('o','.dashboard-widget-rotate-handle')]];
 const fins=[
  ['pointercancel',h=>ev(h,'pointercancel',300,200)],
  ['captura perdida',h=>ev(h,'lostpointercapture',300,200)],
  ['Esc',()=>document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}))],
  ['janela sem foco',()=>{vi.spyOn(document,'hasFocus').mockReturnValue(false);window.dispatchEvent(new Event('blur'));}],
 ];
 it.each(gestos.flatMap(g=>fins.map(f=>[g[0],f[0],g,f])))('%s + %s: desfaz tudo, não grava e aceita um gesto novo',async(_n,_f,[nome,id,pegar],[,fim])=>{
  await boot(layout());const h=pegar(),c=card(id);
  const antes=[c.style.gridColumn,c.style.gridRow,c.style.height,c.style.getPropertyValue('--widget-rotation')];
  ev(h,'pointerdown',100,100);ev(h,'pointermove',260,190);quadro();ev(h,'pointermove',300,200);
  fim(h);
  limpo(id);
  expect([c.style.gridColumn,c.style.gridRow,c.style.height,c.style.getPropertyValue('--widget-rotation')]).toEqual(antes);
  expect(h.releasePointerCapture).toHaveBeenCalledWith(7);
  // O Esc do gesto não desmarca o objeto.
  expect(c.classList.contains('is-selected')).toBe(true);
  ev(h,'pointermove',500,300);ev(h,'pointerup',500,300);
  expect([saved,quadros.size]).toEqual([[],0]);
  ev(h,'pointerdown',100,100);ev(h,'pointermove',300,200);ev(h,'pointerup',300,200);
  expect(saved).toHaveLength(1);
  limpo(id);
 });

 it('o foco que vai para um iframe da página e a captura implícita do ícone (toque) não interrompem o gesto',async()=>{
  await boot(layout());const h=arrasto('a');
  ev(h,'pointerdown',10,10);ev(h,'pointermove',120,10);quadro();
  vi.spyOn(document,'hasFocus').mockReturnValue(true);window.dispatchEvent(new Event('blur'));
  ev(h.firstElementChild,'lostpointercapture',120,10);
  expect(card('a').classList.contains('is-dragging')).toBe(true);
  ev(h,'pointerup',120,10);
  expect(ultimo('a').x).toBe(1);
 });

 it('sair do modo de edição no meio do arraste desfaz o gesto; um segundo dedo não abre outro',async()=>{
  await boot(layout());const h=arrasto('a'),se=canto('b','se');
  ev(h,'pointerdown',10,10);ev(h,'pointermove',120,10);quadro();
  ev(se,'pointerdown',900,200,{pointerId:8});
  expect(card('b').classList.contains('is-resizing')).toBe(false);
  document.getElementById('dashboard-edit-mode').click();
  limpo('a');
  expect(saved).toEqual([]);
 });
});

describe('Lousa — rolagem e mudança de largura no meio do gesto (req-367)',()=>{
 it('rolar leva o card junto com o ponteiro e não relê os vizinhos',async()=>{
  await boot(layout());const h=arrasto('a');
  ev(h,'pointerdown',10,10);ev(h,'pointermove',20,10,{altKey:true});quadro();zerar();
  box.top=-200;window.dispatchEvent(new Event('scroll'));window.dispatchEvent(new Event('scroll'));quadro();
  expect(card('a').style.transform).toBe('translate3d(10px,200px,0)');
  expect(leituras).toEqual({lousa:1,a:0,b:0,c:0,o:0});
  ev(h,'pointerup',20,10);
  expect(card('a').style.gridRow).toMatch(/^11 /);
 });

 it('rolar outro painel, sem mover a lousa, não conta como arraste',async()=>{
  await boot(layout());const h=arrasto('a');
  ev(h,'pointerdown',10,10);window.dispatchEvent(new Event('scroll'));ev(h,'pointerup',10,10);
  expect(saved).toEqual([]);limpo('a');
 });

 it('lousa que estreita relê os vizinhos uma vez e o snap usa as linhas novas',async()=>{
  await boot(layout());const h=arrasto('a');
  ev(h,'pointerdown',10,10);ev(h,'pointermove',20,10);quadro();zerar();
  box.width=1180;observador();observador();quadro();
  expect([leituras.lousa,leituras.b,leituras.c,leituras.o]).toEqual([1,1,1,1]);
  // `b` agora começa em 600 px (6 × 100); antes, em 660.
  ev(h,'pointermove',607,10);quadro();
  expect(card('a').style.transform).toBe('translate3d(600px,0px,0)');
  expect(card('a').getAttribute('data-geometry')).toBe('X 6 · Y 0');
  ev(h,'pointerup',607,10);
 });
});

describe('Lousa — posições finais iguais às do código anterior (req-367)',()=>{
 // Valores gerados com o dashboard.js da 3.3.0 (main 8304c48c) nesta mesma sequência de ponteiro.
 const ESPERADO={
  'alça ne':'0,0,4,220 6,0,4,220 0,15,5,320 6,20,2,120',
  'alça nw':'0,0,4,220 6,0,4,220 0,20,4,220 4,17,4,180',
  'alça se':'0,0,6,340 6,0,4,220 0,20,4,220 6,20,2,120',
  'alça sw abaixo do mínimo':'0,0,4,220 8,0,2,120 0,20,4,220 6,20,2,120',
  'arraste com Alt':'0,0,4,220 6,23,4,220 4,11,4,220 6,35,2,120',
  'arraste para fora da borda':'0,0,4,220 8,0,4,220 0,20,4,220 6,20,2,120',
  'arraste':'6,0,4,220 6,12,4,220 0,20,4,220 6,24,2,120',
  'objeto girado':'0,0,4,220 6,0,4,220 0,20,4,220 2,32,2,120',
 };
 const casos=[
  ['arraste',()=>arrasto('a'),[[10,10],[300,40],[667,12]]],
  ['arraste com Alt',()=>arrasto('c'),[[10,410],[180,300],[431,233]],{altKey:true}],
  ['arraste para fora da borda',()=>arrasto('b'),[[670,10],[2000,-300],[5000,-900]]],
  ['objeto girado',()=>arrasto('o'),[[670,410],[500,300],[237,643]]],
  ['alça se',()=>canto('a','se'),[[420,220],[500,260],[643,337]]],
  ['alça nw',()=>canto('o','nw'),[[660,400],[500,300],[417,333]]],
  ['alça ne',()=>canto('c','ne'),[[420,400],[600,350],[538,301]],{altKey:true}],
  ['alça sw abaixo do mínimo',()=>canto('b','sw'),[[660,220],[900,100],[1400,-500]]],
 ];
 it.each(casos)('%s',async(nome,pegar,pontos,extra={})=>{
  await boot(layout());const h=pegar();
  ev(h,'pointerdown',...pontos[0],extra);
  pontos.slice(1).forEach(p=>{ev(h,'pointermove',...p,extra);quadro();});
  ev(h,'pointerup',...pontos.at(-1),extra);
  expect(saved).toHaveLength(1);
  expect(saved[0].map(x=>[x.x,x.y,x.width,x.height_px].join(',')).join(' ')).toBe(ESPERADO[nome]);
 });
});

describe('Editbar — a lousa não refaz a varredura da página (req-367)',()=>{
 it('mudança dentro da lousa não agenda o offset; fora dela continua agendando',async()=>{
  const win=new Window({url:'https://site.test/'});
  const ctx=vm.createContext({window:win,document:win.document});
  Object.defineProperty(win.document,'readyState',{value:'complete'});
  win.document.body.innerHTML='<iframe id="c2f-site-toolbar" style="position:fixed;top:0;height:20px"></iframe><header id="topo" style="position:sticky;top:0"></header><div id="dashboard-widgets-grid"><div class="dashboard-widget-card"></div></div>';
  vm.runInContext(readFileSync('gestor/modulos/dashboard/dashboard.toolbar.js','utf8'),ctx);
  win.dispatchEvent(new win.MessageEvent('message',{origin:win.location.origin,data:{type:'c2f-toolbar:resize',offset:30,height:30}}));
  await win.happyDOM.waitUntilComplete();
  const frame=vi.spyOn(win,'requestAnimationFrame'),lousa=win.document.getElementById('dashboard-widgets-grid'),c=lousa.firstElementChild;
  lousa.classList.add('is-interacting');c.style.transform='translate3d(10px,0,0)';c.setAttribute('data-geometry','X 1');
  const sombra=win.document.createElement('div');lousa.appendChild(sombra);sombra.remove();
  await win.happyDOM.waitUntilComplete();
  expect(frame).not.toHaveBeenCalled();
  win.document.getElementById('topo').style.top='4px';
  await win.happyDOM.waitUntilComplete();
  expect(frame).toHaveBeenCalledTimes(1);
  await win.happyDOM.close();
 });
});
