import vm from 'node:vm';
import {readFileSync} from 'node:fs';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';

// REQ-362 (BATCH-372) / Frente 1.4 — Lousa do Dashboard: alça de rotação com ícone menor e centralizado (CA-6), sem a
// setinha legada (↘) em card não selecionado da lousa (CA-6), desmarcar ao clicar fora da lousa (CA-6) e gesto fluido
// (CA-6b): no redimensionar o card segue o ponteiro em px no mesmo evento, a célula de destino vai na sombra e a grade
// só assenta ao soltar, num FLIP curto que não roda sob prefers-reduced-motion.
const source=readFileSync('gestor/modulos/dashboard/dashboard.js','utf8');
const start=source.indexOf('\tfunction initDashboardWidgets() {');
const init=source.slice(start,source.indexOf('\n\tinitDashboardWidgets();',start));
const component=readFileSync('gestor/modulos/dashboard/resources/pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html','utf8');
const block=(from,to)=>component.slice(component.indexOf(from),component.indexOf(to));
const menu=block('<details id="dashboard-options"','<!-- density-selector < -->')+'</div></details>';
const panel=block('<div id="dashboard-tab-widgets"','<!-- tab-content-widgets > -->').replace('class="dashboard-tab-panel space-y-6 hidden"','class="dashboard-tab-panel"');
const css=lang=>readFileSync(`gestor/modulos/dashboard/resources/${lang}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.css`,'utf8').replace(/\r\n/g,'\n');

let saved;
async function settle(){for(let i=0;i<10;i++)await Promise.resolve();}
function boot(layout,mode='lousa'){
 const grid=document.getElementById('dashboard-widgets-grid');
 Object.defineProperty(grid,'clientWidth',{configurable:true,get:()=>1300});
 grid.getBoundingClientRect=()=>({left:0,top:0,width:1300,height:600});
 const gestor={raiz:'/',dashboard_user_prefs:{widgets_layout:layout,widgets:{pode_editar:true,modo:mode,layout_perfil:[],salvos:[]}}};
 const fetch=vi.fn(async()=>({ok:true,json:async()=>({status:'Ok',data:{html:'<p>ok</p>',css:''}})}));
 new Function('document','gestor','fetch','getLocalStorage','setLocalStorage','dashboardSalvarPreferenciaBackend','sessionStorage','ResizeObserver',init+'\ninitDashboardWidgets();')(document,gestor,fetch,()=>null,()=>{},(key,value)=>{saved[key]=structuredClone(value);},sessionStorage,undefined);
}
const card=id=>document.querySelector(`[data-widget-instance="${id}"]`);
const ghost=()=>document.querySelector('.dashboard-board-ghost');
const w=(id,extra)=>Object.assign({id:'menus',name:'Menus',registro_id:'main',instance_id:id,width:4,height:1,height_px:220},extra);
const obj=(id,extra)=>Object.assign({id:'objeto',name:'Objeto',instance_id:id,width:2,height:1,height_px:120,object:{type:'text',text:'Oi'}},extra);
const edit=()=>document.getElementById('dashboard-edit-mode').click();
const last=()=>saved.dashboard_widgets_layout;
// REQ-367: o gesto escreve uma vez por quadro; aqui cada `pointermove` é seguido do seu quadro.
let quadros=[];
globalThis.requestAnimationFrame=cb=>quadros.push(cb);globalThis.cancelAnimationFrame=id=>{quadros[id-1]=null;};
function quadro(){const fila=quadros;quadros=[];fila.forEach(cb=>cb&&cb(0));}
function pointer(el,type,x,y,extra={}){el.dispatchEvent(new PointerEvent(type,Object.assign({bubbles:true,pointerId:7,clientX:x,clientY:y},extra)));if(type==='pointermove')quadro();}
function mock(el){el.setPointerCapture=()=>{};el.hasPointerCapture=()=>false;el.releasePointerCapture=()=>{};return el;}
const rect=(el,r)=>{el.getBoundingClientRect=()=>r;};
function reduce(on){window.matchMedia=q=>({matches:on && /reduce/.test(q),media:q,addEventListener(){},removeEventListener(){}});}
// Animação do assentamento: registra keyframes e permite cancelar.
function spyAnimate(el){el.animate=vi.fn(()=>{const a={cancel:vi.fn(()=>{if(a.oncancel)a.oncancel();}),onfinish:null,oncancel:null};el.lastAnimation=a;return a;});return el.animate;}

const originalMatchMedia=window.matchMedia;
beforeEach(()=>{saved={};sessionStorage.clear();document.body.innerHTML=menu+panel;reduce(false);});
afterEach(()=>{window.matchMedia=originalMatchMedia;});

describe('Lousa — redimensionar segue o ponteiro (req-362 CA-6b)',()=>{
 it('alça da direita: largura em px a cada movimento, célula na sombra e card sem trocar de célula no gesto',async()=>{
  boot([w('a',{x:0,y:0}),w('b',{x:8,y:0})]);await settle();edit();
  const a=card('a');rect(a,{left:0,top:0,width:420,height:220});
  pointer(a,'pointerdown',10,100);
  const east=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="e"]'));
  pointer(east,'pointerdown',420,110);
  expect(ghost()).not.toBeNull();
  const cell=a.style.gridColumn;
  // 437 px não é borda de coluna (passo 110): o card acompanha o ponteiro sem esperar a próxima coluna.
  pointer(east,'pointermove',457,110,{altKey:true});
  expect(a.style.width).toBe('457px');
  expect(a.style.gridColumn).toBe(cell);
  expect(ghost().style.gridColumn.replace(/\s+/g,' ')).toBe('1 / span 4');
  pointer(east,'pointermove',503,110,{altKey:true});
  expect(a.style.width).toBe('503px');
  expect(ghost().style.gridColumn.replace(/\s+/g,' ')).toBe('1 / span 5');
  expect(a.getAttribute('data-geometry')).toBe('5 × 220 px');
  pointer(east,'pointerup',503,110,{altKey:true});
  expect([ghost(),a.style.width,a.style.transform,a.hasAttribute('data-geometry')]).toEqual([null,'','',false]);
  expect(last().find(x=>x.instance_id==='a').width).toBe(5);
 });

 it('alça de cima: altura e deslocamento por transform no gesto; linha e altura gravadas só no fim',async()=>{
  boot([w('a',{x:0,y:10})]);await settle();edit();
  const a=card('a');rect(a,{left:0,top:200,width:420,height:220});
  pointer(a,'pointerdown',10,250);
  const north=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="n"]'));
  pointer(north,'pointerdown',210,200);pointer(north,'pointermove',210,153,{altKey:true});
  expect([a.style.height,a.style.transform]).toEqual(['267px','translate3d(0px,-47px,0)']);
  expect(last()).toBeUndefined();
  pointer(north,'pointerup',210,153,{altKey:true});
  const saveA=last().find(x=>x.instance_id==='a');
  expect([saveA.height_px,a.style.height,a.style.transform]).toEqual([260,'260px','']);
 });

 it('o visual respeita os limites (largura mínima, borda da lousa, altura mínima)',async()=>{
  boot([w('a',{x:0,y:0})]);await settle();edit();
  const a=card('a');rect(a,{left:0,top:0,width:420,height:220});
  pointer(a,'pointerdown',10,100);
  const se=mock(a.querySelector('.dashboard-widget-resize-handle'));
  pointer(se,'pointerdown',420,220);pointer(se,'pointermove',-900,-900,{altKey:true});
  // 2 colunas (2 × 110 − 20) e 120 px de altura mínima.
  expect([a.style.width,a.style.height]).toEqual(['200px','120px']);
  pointer(se,'pointermove',9000,220,{altKey:true});
  expect(a.style.width).toBe('1300px');
  pointer(se,'pointercancel',9000,220);
  expect([a.style.width,ghost()]).toEqual(['',null]);
  expect(last()).toBeUndefined();
 });

 it('na grade (sem lousa) a setinha continua redimensionando em colunas, sem sombra',async()=>{
  boot([w('a')],'grade');await settle();edit();
  const a=card('a'),se=mock(a.querySelector('.dashboard-widget-resize-handle'));
  rect(a,{left:0,top:0,width:400,height:220});
  pointer(se,'pointerdown',400,220);pointer(se,'pointermove',650,220);
  expect([a.getAttribute('data-widget-cols'),ghost(),a.style.width]).toEqual(['6',null,'']);
  pointer(se,'pointerup',650,220);
  expect(last()[0].width).toBe(6);
 });
});

describe('Lousa — assentamento ao soltar (req-362 CA-6b)',()=>{
 it('soltar o redimensionar anima do retângulo do gesto até a célula; sem redução pedida',async()=>{
  boot([w('a',{x:0,y:0})]);await settle();edit();
  const a=card('a'),animate=spyAnimate(a);
  let box={left:0,top:0,width:420,height:220};a.getBoundingClientRect=()=>box;
  pointer(a,'pointerdown',10,100);
  const east=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="e"]'));
  pointer(east,'pointerdown',420,110);pointer(east,'pointermove',470,110,{altKey:true});
  // O retângulo visual do fim do gesto (470) é a origem; depois do commit a célula tem 530 (5 colunas).
  box={left:0,top:0,width:470,height:220};
  const up=new PointerEvent('pointerup',{bubbles:true,pointerId:7,clientX:470,clientY:110,altKey:true});
  const original=a.getBoundingClientRect;let reads=0;a.getBoundingClientRect=()=>(reads++===0?original():{left:0,top:0,width:530,height:220});
  east.dispatchEvent(up);
  expect(animate).toHaveBeenCalledTimes(1);
  const [frames,timing]=animate.mock.calls[0];
  expect(frames[0]).toMatchObject({width:'470px',height:'220px'});
  expect(frames[1]).toMatchObject({transform:'translate(0px,0px)',width:'530px'});
  expect(timing.duration).toBeLessThanOrEqual(200);

  expect(document.documentElement.hasAttribute('data-c2f-reduced-motion')).toBe(false);
 });

 // REQ-445: o mesmo gesto do teste acima, em que o card muda de lugar. A versão anterior repetia o retângulo no início e no
 // fim: o código saía por não haver deslocamento e o teste passava sem olhar o movimento reduzido.
 const soltarRedimensionado=async()=>{
  boot([w('a',{x:0,y:0})]);await settle();edit();
  const a=card('a'),animate=spyAnimate(a);
  let box={left:0,top:0,width:420,height:220};a.getBoundingClientRect=()=>box;
  pointer(a,'pointerdown',10,100);
  const east=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="e"]'));
  pointer(east,'pointerdown',420,110);pointer(east,'pointermove',470,110,{altKey:true});
  let reads=0;a.getBoundingClientRect=()=>(reads++===0?{left:0,top:0,width:470,height:220}:{left:0,top:0,width:530,height:220});
  pointer(east,'pointerup',470,110,{altKey:true});
  return animate;
 };
 it.each([
  ['nenhuma redução pedida',false,false,false,1],
  ['sistema, sem os controles na página',true,false,false,0],
  ['sistema, com os controles',true,false,true,0],
  ['preferência do usuário',false,true,true,0],
 ])('assentamento do redimensionar: %s',async(_nome,sistema,preferencia,controles,vezes)=>{
  try{
   reduce(sistema);
   if(controles)vm.runInThisContext(readFileSync('gestor/assets/interface/controles.js','utf8'));
   if(preferencia)document.documentElement.setAttribute('data-c2f-reduced-motion','1');
   expect(await soltarRedimensionado()).toHaveBeenCalledTimes(vezes);
  }finally{document.documentElement.removeAttribute('data-c2f-reduced-motion');delete window.c2fControles;}
 });

 it('soltar o arraste anima o card de onde estava sob o ponteiro; novo gesto cancela o assentamento em curso',async()=>{
  boot([w('a',{x:0,y:0}),w('b',{x:8,y:0})]);await settle();edit();
  const a=card('a'),animate=spyAnimate(a),handle=mock(a.querySelector('.dashboard-widget-drag-handle'));
  let box={left:0,top:0,width:420,height:220};a.getBoundingClientRect=()=>box;
  pointer(handle,'pointerdown',10,10);pointer(handle,'pointermove',60,10,{altKey:true});
  expect(a.style.transform).toBe('translate3d(50px,0px,0)');
  let reads=0;a.getBoundingClientRect=()=>(reads++===0?{left:50,top:0,width:420,height:220}:{left:0,top:0,width:420,height:220});
  pointer(handle,'pointerup',60,10,{altKey:true});
  expect(animate).toHaveBeenCalledTimes(1);
  expect(animate.mock.calls[0][0][0]).toMatchObject({transform:'translate(50px,0px)'});
  const running=a.lastAnimation;
  a.getBoundingClientRect=()=>box;
  pointer(handle,'pointerdown',10,10);
  expect(running.cancel).toHaveBeenCalled();
  pointer(handle,'pointercancel',10,10);
 });

 it('girar não espera transição nem animação: o ângulo vai no mesmo evento',async()=>{
  boot([obj('o',{x:0,y:0})]);await settle();edit();
  const o=card('o');rect(o,{left:0,top:0,width:200,height:120});
  pointer(o,'pointerdown',100,60);
  const turn=mock(o.querySelector('.dashboard-widget-rotate-handle'));
  pointer(turn,'pointerdown',100,-40);pointer(turn,'pointermove',200,60,{altKey:true});
  expect(o.style.getPropertyValue('--widget-rotation')).toBe('90deg');
  pointer(turn,'pointerup',200,60,{altKey:true});
 });
});

describe('Lousa — desmarcar e alças (req-362 CA-6)',()=>{
 it('clicar fora da lousa desmarca; menu de opções e pop-up aberto não desmarcam',async()=>{
  boot([w('a',{x:0,y:0})]);await settle();edit();
  const a=card('a');
  pointer(a.querySelector('.dashboard-widget-title'),'pointerdown',10,10);
  expect(a.classList.contains('is-selected')).toBe(true);
  pointer(document.querySelector('#dashboard-options summary'),'pointerdown',5,5);
  expect(a.classList.contains('is-selected')).toBe(true);
  const fora=document.createElement('header');document.body.appendChild(fora);
  pointer(fora,'pointerdown',5,5);
  expect(a.classList.contains('is-selected')).toBe(false);
 });

 it('folha: setinha legada some no card não selecionado da lousa e fica na grade; ícone de rotação 18 px centralizado',()=>{
  const s=css('pt-br');
  expect(s).toContain('#dashboard-widgets-grid.is-board.is-editing .dashboard-widget-card:not(.is-selected) .dashboard-widget-resize-handle { display: none; }');
  expect(s).toMatch(/\.dashboard-widget-rotate-handle svg \{[^}]*width: 18px; height: 18px;/);
  expect(s).toMatch(/is-selected \.dashboard-widget-rotate-handle \{ display: flex; align-items: center; justify-content: center; \}/);
  expect(s).toMatch(/@media \(pointer: coarse\) \{ \.dashboard-widget-rotate-handle svg \{ width: 22px; height: 22px; \} \}/);
  expect(s).toContain('.dashboard-widget-card.is-dragging, .dashboard-widget-card.is-resizing, .dashboard-widget-card.is-rotating { transition: none; }');
  // A grade sem lousa continua com a setinha (só a regra da lousa a esconde).
  expect(s).not.toMatch(/#dashboard-widgets-grid\.is-editing \.dashboard-widget-resize-handle \{ display: none/);
 });

 it('barra Módulos | Widgets ganha o indicador deslizante (proposta 1C) sem sublinhado duplicado, nas duas línguas',()=>{
  for(const lang of ['pt-br','en']){
   const html=readFileSync(`gestor/modulos/dashboard/resources/${lang}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`,'utf8');
   // Sem `.c2fc-abas-lista`: ela exige `data-c2f-abas` (guarda da REQ-352) e entregaria a troca ao controle de abas.
   expect(html).toMatch(/<nav class="dashboard-tabs-nav -mb-px flex gap-6" role="tablist"/);
   expect(css(lang)).toContain('.dashboard-tabs-nav.c2fc-com-indicador > .dashboard-tab-trigger.active { border-bottom-color: transparent !important; }');
   expect(css(lang)).toMatch(/\.dashboard-tabs-nav > \.c2fc-indicador-deslizante \{[^}]*height: 2px;/);
  }
 });

 it('trocar de aba chama o indicador da camada de movimento (carga inicial sem animar); sem a camada, nada quebra',()=>{
  const from=source.indexOf('\tfunction initDashboardTabs() {');
  const tabs=source.slice(from,source.indexOf('\n\tinitDashboardTabs();',from));
  const html=readFileSync('gestor/modulos/dashboard/resources/pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html','utf8');
  document.body.innerHTML=html.slice(html.indexOf('<!-- dashboard-tabs < -->'),html.indexOf('<!-- dashboard-tabs > -->'))+'<div id="dashboard-tab-modulos" class="dashboard-tab-panel"></div><div id="dashboard-tab-widgets" class="dashboard-tab-panel hidden"></div>';
  const run=()=>new Function('getLocalStorage','setLocalStorage','dashboardSalvarPreferenciaBackend',tabs+'\ninitDashboardTabs();')(()=>null,()=>{},()=>{});
  const slide=vi.fn();window.c2fControles={movimento:{deslizarIndicador:slide}};
  run();
  const nav=document.querySelector('.dashboard-tabs-nav');
  expect(slide).toHaveBeenLastCalledWith(nav,document.getElementById('dashboard-tab-btn-modulos'),{instantaneo:true});
  document.getElementById('dashboard-tab-btn-widgets').click();
  expect(slide).toHaveBeenLastCalledWith(nav,document.getElementById('dashboard-tab-btn-widgets'),{instantaneo:false});
  delete window.c2fControles;
  expect(()=>document.getElementById('dashboard-tab-btn-modulos').click()).not.toThrow();
  expect(document.getElementById('dashboard-tab-btn-modulos').getAttribute('aria-selected')).toBe('true');
 });

 it('pt-br e en têm o mesmo bloco REQ-362',()=>{
  const tail=t=>t.slice(t.indexOf('/* REQ-362 (CA-6): o ícone'));
  expect(tail(css('pt-br')).length).toBeGreaterThan(100);
  expect(tail(css('en'))).toBe(tail(css('pt-br')));
 });
});
