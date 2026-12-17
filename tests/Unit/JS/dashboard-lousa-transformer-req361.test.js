import {readFileSync} from 'node:fs';
import {beforeEach, describe, expect, it, vi} from 'vitest';

// REQ-361 (BATCH-371) / BL-087 — moldura Transformer da Lousa do Dashboard: seleção, 8 alças, rotação de objeto,
// snap magnético (6 px, Alt desliga) com guias de 1 px, selo de geometria e teclado (setas / Shift+setas / Esc).
// O modelo continua de grade: o snap age em pixels durante o gesto e o fim converte para coluna e linha de 20 px.
const source=readFileSync('gestor/modulos/dashboard/dashboard.js','utf8');
const start=source.indexOf('\tfunction initDashboardWidgets() {');
const init=source.slice(start,source.indexOf('\n\tinitDashboardWidgets();',start));
const component=readFileSync('gestor/modulos/dashboard/resources/pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html','utf8');
const block=(from,to)=>component.slice(component.indexOf(from),component.indexOf(to));
const menu=block('<details id="dashboard-options"','<!-- density-selector < -->')+'</div></details>';
const panel=block('<div id="dashboard-tab-widgets"','<!-- tab-content-widgets > -->').replace('class="dashboard-tab-panel space-y-6 hidden"','class="dashboard-tab-panel"');

// Funções puras do bloco marcado `lousa-transformer` (dentro de initDashboardWidgets).
const pure=init.slice(init.indexOf('// lousa-transformer <'),init.indexOf('// lousa-transformer >'));
const fn=new Function(pure+'\nreturn {normalizeRotation,snapLines,snapAxis,snapRotation,arrowStep,SNAP};')();

let saved, saves=0;
async function settle(){for(let i=0;i<10;i++)await Promise.resolve();}
function boot(layout,width=1300,access={pode_editar:true,modo:'lousa',layout_perfil:[],salvos:[]}){
 const grid=document.getElementById('dashboard-widgets-grid');
 Object.defineProperty(grid,'clientWidth',{configurable:true,get:()=>grid.boardWidth});
 grid.boardWidth=width;
 grid.getBoundingClientRect=()=>({left:0,top:0,width:grid.boardWidth,height:600});
 const gestor={raiz:'/', dashboard_user_prefs:{widgets_layout:layout,widgets:access}};
 const fetch=vi.fn(async()=>({ok:true,json:async()=>({status:'Ok',data:{html:'<p>ok</p>',css:''}})}));
 new Function('document','gestor','fetch','getLocalStorage','setLocalStorage','dashboardSalvarPreferenciaBackend','sessionStorage','ResizeObserver',init+'\ninitDashboardWidgets();')(document,gestor,fetch,()=>null,()=>{},(key,value)=>{saves++;saved[key]=structuredClone(value);},sessionStorage,undefined);
}
const grid=()=>document.getElementById('dashboard-widgets-grid');
const cards=()=>[...document.querySelectorAll('.dashboard-widget-card')];
const card=id=>document.querySelector(`[data-widget-instance="${id}"]`);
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
const key=(el,k,extra={})=>el.dispatchEvent(new KeyboardEvent('keydown',Object.assign({key:k,bubbles:true,cancelable:true},extra)));
const guides=()=>[...grid().querySelectorAll('.dashboard-board-guide')];

beforeEach(()=>{
 saved={};sessionStorage.clear();document.documentElement.className='';
 document.body.innerHTML=menu+panel;
});

describe('Lousa transformer — funções puras (req-361)',()=>{
 it('normaliza a rotação em graus inteiros de (-180, 180] e trata o que não é número como 0',()=>{
  const r=fn.normalizeRotation;
  expect([r(undefined),r(null),r(''),r('abc'),r(Infinity),r(0),r(-0)]).toEqual([0,0,0,0,0,0,0]);
  expect([r('45'),r(44.6),r(190),r(-190),r(180),r(-180),r(360),r(725)]).toEqual([45,45,-170,170,180,180,0,5]);
 });
 it('snap encosta a borda mais próxima dentro do limiar e devolve a linha da guia',()=>{
  expect(fn.SNAP).toBe(6);
  expect(fn.snapAxis([100,150,200],[0,205,500],6)).toEqual({delta:5,line:205});
  expect(fn.snapAxis([100,150,200],[96,203],6)).toEqual({delta:3,line:203});
  expect(fn.snapAxis([100,150,200],[0,93,207,500],6)).toEqual({delta:0,line:null});
  expect(fn.snapLines([{left:10,top:20,width:100,height:40}],1000,600)).toEqual({x:[0,500,1000,10,60,110],y:[0,300,600,20,40,60]});
 });
 it('rotação encosta em múltiplos de 90° (Alt livra) e Shift prende em 15°',()=>{
  expect([fn.snapRotation(87,false,false),fn.snapRotation(87,false,true),fn.snapRotation(84,false,false)]).toEqual([90,87,84]);
  expect([fn.snapRotation(22,true,false),fn.snapRotation(23,true,false),fn.snapRotation(-178,false,false)]).toEqual([15,30,180]);
 });
 it('setas andam 1 unidade da grade e Shift, 10',()=>{
  expect(fn.arrowStep('ArrowRight',false)).toEqual({dx:1,dy:0});
  expect(fn.arrowStep('ArrowUp',true)).toEqual({dx:0,dy:-10});
  expect(fn.arrowStep('Enter',false)).toBeNull();
 });
});

describe('Lousa transformer — seleção e alças (req-361)',()=>{
 it('seleciona com o ponteiro no modo de edição, desmarca no vazio e com Esc',async()=>{
  boot([w('a',{x:0,y:0}),w('b',{x:6,y:0})]);await settle();
  pointer(card('a').querySelector('.dashboard-widget-title'),'pointerdown',10,10);
  expect(card('a').classList.contains('is-selected')).toBe(false);
  edit();
  pointer(card('a').querySelector('.dashboard-widget-title'),'pointerdown',10,10);
  expect(card('a').classList.contains('is-selected')).toBe(true);
  expect([card('a').tabIndex,card('a').getAttribute('role'),card('a').getAttribute('aria-keyshortcuts')]).toEqual([0,'group',expect.stringContaining('Shift+ArrowUp')]);
  expect(card('a').hasAttribute('aria-description')).toBe(true);
  // Revisão I-1: a dica "Selecionado…" só fica no card de fato selecionado.
  expect(card('b').hasAttribute('aria-description')).toBe(false);
  expect(document.activeElement).toBe(card('a'));
  pointer(card('b').querySelector('.dashboard-widget-card-body'),'pointerdown',700,10);
  expect([card('a').classList.contains('is-selected'),card('b').classList.contains('is-selected')]).toEqual([false,true]);
  pointer(grid(),'pointerdown',600,500);
  expect(cards().some(c=>c.classList.contains('is-selected'))).toBe(false);
  pointer(card('a'),'pointerdown',10,10);
  // Revisão M6: com a paleta (<dialog open>) ou outro modal aberto, o Esc é dele e a seleção fica.
  const paleta=document.createElement('dialog');paleta.className='c2fc-paleta';paleta.setAttribute('open','');document.body.appendChild(paleta);
  document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  expect(card('a').classList.contains('is-selected')).toBe(true);
  paleta.remove();
  const aria=document.createElement('div');aria.setAttribute('aria-modal','true');document.body.appendChild(aria);
  document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  expect(card('a').classList.contains('is-selected')).toBe(true);
  aria.remove();
  document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  expect(card('a').classList.contains('is-selected')).toBe(false);
  // Saindo da edição o card deixa de ser focável.
  edit();expect(card('a').hasAttribute('tabindex')).toBe(false);
 });

 it('Esc ignora modais fantasmas fechados e respeita só diálogo renderizado (validação Chromium)',async()=>{
  boot([w('a',{x:0,y:0})]);await settle();edit();
  const esc=()=>document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  const selectA=()=>{pointer(card('a'),'pointerdown',10,10);expect(card('a').classList.contains('is-selected')).toBe(true);};
  // Fantasmas do painel real: alertdialog dentro de overlay `.hidden` e redator com display:none.
  const overlay=document.createElement('div');overlay.className='hidden';overlay.innerHTML='<div role="alertdialog" aria-modal="true"></div>';document.body.appendChild(overlay);
  const redator=document.createElement('div');redator.id='ai-fields-redator';redator.setAttribute('aria-modal','true');redator.style.display='none';document.body.appendChild(redator);
  selectA();esc();
  expect(card('a').classList.contains('is-selected')).toBe(false);
  // Paleta Ctrl+K aberta e visível: o Esc é dela.
  const paleta=document.createElement('dialog');paleta.className='c2fc-paleta';paleta.setAttribute('open','');document.body.appendChild(paleta);
  selectA();esc();
  expect(card('a').classList.contains('is-selected')).toBe(true);
  paleta.remove();
  // Modal com aria-modal visível também bloqueia.
  const modalVivo=document.createElement('div');modalVivo.setAttribute('role','dialog');modalVivo.setAttribute('aria-modal','true');document.body.appendChild(modalVivo);
  esc();
  expect(card('a').classList.contains('is-selected')).toBe(true);
  modalVivo.remove();esc();
  expect(card('a').classList.contains('is-selected')).toBe(false);
  overlay.remove();redator.remove();
 });

 it('tem 8 alças por card (4 cantos + 4 arestas) e a de rotação só no objeto livre',async()=>{
  boot([w('a',{x:0,y:0}),obj('o',{x:6,y:0})]);await settle();
  const corners=c=>[...c.querySelectorAll('.dashboard-widget-resize-handle, .dashboard-widget-edge-handle')].map(h=>h.dataset.corner).sort();
  expect(corners(card('a'))).toEqual(['e','n','ne','nw','s','se','sw','w']);
  // A alça de sempre continua única por card (req-236).
  expect(document.querySelectorAll('.dashboard-widget-resize-handle')).toHaveLength(2);
  expect(card('a').querySelector('.dashboard-widget-rotate-handle')).toBeNull();
  const turn=card('o').querySelector('.dashboard-widget-rotate-handle');
  expect(turn).not.toBeNull();
  expect(turn.getAttribute('aria-label')).toBe('@[[widgets-label-rotate]]@');
  expect(card('a').querySelector('.dashboard-widget-edge-handle').tabIndex).toBe(-1);
 });
});

describe('Lousa transformer — snap, guias e selo (req-361)',()=>{
 it('o arraste encosta na borda do vizinho, mostra guias e selo e converte para coluna no fim',async()=>{
  boot([w('a',{x:0,y:0}),w('b',{x:6,y:0})]);await settle();edit();
  const a=card('a'),b=card('b'),handle=mock(a.querySelector('.dashboard-widget-drag-handle'));
  rect(a,{left:0,top:0,width:420,height:220});rect(b,{left:660,top:0,width:420,height:220});
  pointer(handle,'pointerdown',10,10);
  expect(guides()).toHaveLength(2);
  // Borda esquerda de `a` em 657 px: encosta na esquerda de `b` (660, coluna 6); a de cima já está na linha 0.
  pointer(handle,'pointermove',667,10);
  expect(a.style.transform).toBe('translate3d(660px,0px,0)');
  const [gx,gy]=guides();
  expect([gx.hidden,gx.style.transform,gy.hidden,gy.style.transform]).toEqual([false,'translateX(660px)',false,'translateY(0px)']);
  expect(a.getAttribute('data-geometry')).toBe('X 6 · Y 0');
  // Alt desliga o snap: o card acompanha o ponteiro e as guias somem.
  pointer(handle,'pointermove',667,10,{altKey:true});
  expect(a.style.transform).toBe('translate3d(657px,0px,0)');
  expect(guides().every(g=>g.hidden)).toBe(true);
  // Revisão M5: borda direita em 656 px não encosta em 660, porque a coluna arredondada (2) deixaria a borda em 640:
  // a guia mentiria e o card saltaria ao soltar.
  pointer(handle,'pointermove',246,10);
  expect(a.style.transform).toBe('translate3d(236px,0px,0)');
  expect(guides()[0].hidden).toBe(true);
  pointer(handle,'pointermove',667,10);
  pointer(handle,'pointerup',667,10);
  expect(guides()).toHaveLength(0);
  expect(a.hasAttribute('data-geometry')).toBe(false);
  // A posição gravada é a da guia: nenhum salto.
  expect(last().find(x=>x.instance_id==='a').x).toBe(6);
 });

 it('alça da esquerda muda largura e coluna, com selo W × H durante o gesto',async()=>{
  boot([w('a',{x:4,y:0})]);await settle();edit();
  const a=card('a');rect(a,{left:440,top:0,width:420,height:220});
  pointer(a,'pointerdown',500,100);
  const west=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="w"]'));
  pointer(west,'pointerdown',440,110);pointer(west,'pointermove',220,110);
  expect(a.getAttribute('data-geometry')).toBe('6 × 220 px');
  // REQ-362 (CA-6b): a célula de destino vai na sombra; o card segue o ponteiro (largura e deslocamento em px).
  expect(document.querySelector('.dashboard-board-ghost').style.gridColumn.replace(/\s+/g,' ')).toBe('3 / span 6');
  expect([a.style.width,a.style.transform]).toEqual(['640px','translate3d(-220px,0px,0)']);
  pointer(west,'pointerup',220,110);
  expect(a.hasAttribute('data-geometry')).toBe(false);
  expect(last().map(x=>[x.x,x.width,x.height_px])).toEqual([[2,6,220]]);
 });

 it('alça de cima muda altura e linha; a de baixo só a altura; a da direita só a largura',async()=>{
  boot([w('a',{x:0,y:10}),w('b',{x:8,y:0})]);await settle();edit();
  const a=card('a');rect(a,{left:0,top:200,width:420,height:220});
  pointer(a,'pointerdown',10,250);
  const north=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="n"]'));
  pointer(north,'pointerdown',210,200);pointer(north,'pointermove',210,100);pointer(north,'pointerup',210,100);
  let saveA=last().find(x=>x.instance_id==='a');
  expect([saveA.y,saveA.height_px,saveA.width]).toEqual([5,320,4]);
  const south=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="s"]'));
  rect(a,{left:0,top:100,width:420,height:320});
  pointer(south,'pointerdown',210,420);pointer(south,'pointermove',900,480);pointer(south,'pointerup',900,480);
  saveA=last().find(x=>x.instance_id==='a');
  expect([saveA.y,saveA.height_px,saveA.width]).toEqual([5,380,4]);
  const east=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="e"]'));
  pointer(east,'pointerdown',420,250);pointer(east,'pointermove',640,900);pointer(east,'pointerup',640,900);
  saveA=last().find(x=>x.instance_id==='a');
  expect([saveA.x,saveA.width,saveA.height_px]).toEqual([0,6,380]);
 });

 it('as alças de aresta não agem na grade nem fora da edição',async()=>{
  boot([w('a')],1300,{pode_editar:true,modo:'grade',layout_perfil:[],salvos:[]});await settle();edit();
  const a=card('a'),west=mock(a.querySelector('.dashboard-widget-edge-handle[data-corner="w"]'));
  rect(a,{left:0,top:0,width:400,height:220});
  pointer(west,'pointerdown',0,100);pointer(west,'pointermove',-200,100);pointer(west,'pointerup',-200,100);
  expect(a.classList.contains('is-resizing')).toBe(false);
  expect(saved.dashboard_widgets_layout).toBeUndefined();
 });
});

describe('Lousa transformer — rotação (req-361)',()=>{
 it('gira o objeto pela alça, mostra o ângulo, encosta em 90° e grava só no fim',async()=>{
  boot([obj('o',{x:0,y:0}),w('b',{x:6,y:0})]);await settle();edit();
  const o=card('o');rect(o,{left:0,top:0,width:200,height:100});
  pointer(o,'pointerdown',10,10);
  const turn=mock(o.querySelector('.dashboard-widget-rotate-handle'));
  // Centro em (100, 50); a alça começa em cima (-90°).
  pointer(turn,'pointerdown',100,-30);
  pointer(turn,'pointermove',180,46);   // ≈ 87°: encosta em 90°
  expect(o.style.getPropertyValue('--widget-rotation')).toBe('90deg');
  expect(o.getAttribute('data-geometry')).toBe('90°');
  expect(o.classList.contains('is-rotated')).toBe(true);
  expect(saved.dashboard_widgets_layout).toBeUndefined();
  pointer(turn,'pointermove',180,46,{altKey:true});
  expect(o.getAttribute('data-geometry')).toBe('87°');
  pointer(turn,'pointerup',180,46,{altKey:true});
  expect(o.hasAttribute('data-geometry')).toBe(false);
  expect(last().find(x=>x.instance_id==='o').rotation).toBe(87);
  // Cancelar volta ao ângulo gravado.
  pointer(turn,'pointerdown',100,-30);pointer(turn,'pointermove',20,50);pointer(turn,'pointercancel',20,50);
  expect(o.style.getPropertyValue('--widget-rotation')).toBe('87deg');
  // Voltar a 0° tira a chave do item.
  pointer(turn,'pointerdown',180,50);pointer(turn,'pointermove',100,-30);pointer(turn,'pointerup',100,-30);
  expect('rotation' in last().find(x=>x.instance_id==='o')).toBe(false);
  expect(o.classList.contains('is-rotated')).toBe(false);
 });
});

describe('Lousa transformer — teclado (req-361)',()=>{
 it('setas movem 1 coluna / 1 linha, Shift move 10, campo de texto não perde as setas e o selo some no keyup',async()=>{
  boot([w('a',{x:2,y:0}),w('b',{x:10,y:0,width:2})]);await settle();edit();
  vi.useFakeTimers();
  const a=card('a');
  pointer(a,'pointerdown',10,10);
  key(a,'ArrowRight');
  vi.advanceTimersByTime(400);
  expect(last().find(x=>x.instance_id==='a').x).toBe(3);
  expect(a.getAttribute('data-geometry')).toBe('X 3 · Y 0');
  a.dispatchEvent(new KeyboardEvent('keyup',{key:'ArrowRight',bubbles:true}));
  expect(a.hasAttribute('data-geometry')).toBe(false);
  key(a,'ArrowDown',{shiftKey:true});vi.advanceTimersByTime(400);
  expect(last().find(x=>x.instance_id==='a').y).toBe(10);
  key(a,'ArrowLeft',{shiftKey:true});vi.advanceTimersByTime(400);
  expect(last().find(x=>x.instance_id==='a').x).toBe(0);
  const input=document.createElement('input');a.querySelector('.dashboard-widget-card-body').appendChild(input);
  const before=JSON.stringify(last());
  const event=new KeyboardEvent('keydown',{key:'ArrowRight',bubbles:true,cancelable:true});input.dispatchEvent(event);
  expect([event.defaultPrevented,JSON.stringify(last())]).toEqual([false,before]);
  // Sem seleção as setas não fazem nada.
  document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  key(a,'ArrowRight');vi.advanceTimersByTime(400);
  expect(JSON.stringify(last())).toBe(before);
  vi.useRealTimers();
 });

 it('revisão I-1: só teclado — Tab/focus no card seleciona e as setas movem, sem pointerdown; Enter reseleciona',async()=>{
  boot([w('a',{x:2,y:0}),w('b',{x:10,y:0,width:2})]);await settle();edit();
  vi.useFakeTimers();
  const a=card('a');
  a.focus();
  expect(a.classList.contains('is-selected')).toBe(true);
  expect(a.getAttribute('aria-description')).toBe('@[[widgets-transform-hint]]@');
  key(a,'ArrowRight');vi.advanceTimersByTime(400);
  expect(last().find(x=>x.instance_id==='a').x).toBe(3);
  document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  expect(a.classList.contains('is-selected')).toBe(false);
  key(a,' ');
  expect(a.classList.contains('is-selected')).toBe(true);
  vi.useRealTimers();
 });

 it('revisão I-2: segurar a seta grava uma vez só (400 ms depois) e desmarcar ou sair da edição grava na hora',async()=>{
  boot([w('a',{x:0,y:0}),w('b',{x:10,y:0,width:2})]);await settle();edit();
  vi.useFakeTimers();
  const a=card('a');a.focus();
  const before=saved.dashboard_widgets_layout;saves=0;
  for(let i=0;i<10;i++)key(a,'ArrowDown');
  // A posição na tela muda na hora; a gravação ainda não.
  expect(a.style.gridRow.replace(/\s+/g,' ')).toBe('11 / span 12');
  expect(saves).toBe(0);
  expect(saved.dashboard_widgets_layout).toBe(before);
  vi.advanceTimersByTime(399);expect(saved.dashboard_widgets_layout).toBe(before);
  vi.advanceTimersByTime(1);
  const first=saved.dashboard_widgets_layout;
  expect(first).not.toBe(before);
  vi.advanceTimersByTime(5000);expect(saved.dashboard_widgets_layout).toBe(first);
  // 10 setas, 1 gravação.
  expect(saves).toBe(1);
  // Pendência gravada ao desmarcar com Esc.
  key(a,'ArrowRight');
  document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape'}));
  expect(saved.dashboard_widgets_layout.find(x=>x.instance_id==='a').x).toBe(1);
  // E ao sair do modo de edição.
  key(a,'Enter');key(a,'ArrowRight');edit();
  expect(saved.dashboard_widgets_layout.find(x=>x.instance_id==='a').x).toBe(2);
  vi.useRealTimers();
 });
});

describe('Lousa transformer — gravação adiada (rechecagem req-361)',()=>{
 it('trocar para o layout do perfil antes de 400 ms grava antes a posição movida pelas setas',async()=>{
  boot([w('a',{x:0,y:0}),w('b',{x:10,y:0,width:2})],1300,{pode_editar:true,modo:'lousa',layout_perfil:[w('p',{x:0,y:0})],salvos:[]});await settle();edit();
  vi.useFakeTimers();
  const a=card('a');a.focus();
  key(a,'ArrowRight');key(a,'ArrowRight');
  document.getElementById('dashboard-widgets-source').click();
  expect(saved.dashboard_widgets_layout.find(x=>x.instance_id==='a').x).toBe(2);
  const depois=saved.dashboard_widgets_layout;
  vi.advanceTimersByTime(1000);
  expect(saved.dashboard_widgets_layout).toBe(depois);
  vi.useRealTimers();
 });

 it('a preferência vai com keepalive (flush do pagehide) só abaixo do limite de 64 KB',async()=>{
  const lf=source.replace(/\r\n/g,'\n');
  const from=lf.indexOf('\tfunction dashboardSalvarPreferenciaBackend(');
  const text=lf.slice(from,lf.indexOf('\n\t}\n',from)+3);
  const fetch=vi.fn(async()=>({json:async()=>({})}));
  const salvar=new Function('fetch','gestor',text+'\nreturn dashboardSalvarPreferenciaBackend;')(fetch,{raiz:'/'});
  await salvar('dashboard_widgets_layout',[{id:'menus',x:1}]);
  await salvar('dashboard_widgets_layout',[{id:'menus',name:'x'.repeat(70000)}]);
  expect(fetch.mock.calls.map(c=>c[1].keepalive)).toEqual([true,false]);
  expect(new URLSearchParams(fetch.mock.calls[0][1].body).get('chave')).toBe('dashboard_widgets_layout');
 });
});

describe('Lousa transformer — compatibilidade de JSON (req-361)',()=>{
 it('layout antigo sem rotation abre e grava igual; rotation só fica em objeto e normalizada',async()=>{
  boot([w('a',{x:0,y:0}),obj('o',{x:6,y:0,rotation:450}),w('c',{x:0,y:20,rotation:30})]);await settle();edit();
  expect(card('o').style.getPropertyValue('--widget-rotation')).toBe('90deg');
  expect(card('c').style.getPropertyValue('--widget-rotation')).toBe('');
  card('a').querySelector('.dashboard-widget-duplicate-btn').click();await settle();
  const list=last();
  expect(list.find(x=>x.instance_id==='o').rotation).toBe(90);
  expect('rotation' in list.find(x=>x.instance_id==='a')).toBe(false);
  expect('rotation' in list.find(x=>x.instance_id==='c')).toBe(false);
 });
});

describe('Lousa transformer — folhas, textos e widget público (req-361)',()=>{
 it('folha usa --c2fc-acao, tabular-nums, 24 px de toque e corta animações sob reduced motion',()=>{
  for(const lang of ['pt-br','en']){
   const css=readFileSync(`gestor/modulos/dashboard/resources/${lang}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.css`,'utf8');
   expect(css).toContain('outline: 1.5px solid var(--c2fc-acao');
   expect(css).toContain('font-variant-numeric: tabular-nums');
   expect(css).toMatch(/\.dashboard-widget-edge-handle \{[^}]*width: 24px; height: 24px/);
   expect(css).toMatch(/\.dashboard-board-guide\[data-axis="x"\] \{ width: 1px/);
   expect(css).toMatch(/prefers-reduced-motion: reduce\)\s*\{\s*\.dashboard-board-guide, \.dashboard-widget-card\[data-geometry\]::after \{ animation: none; \}/);
   expect(css).not.toContain('attr(data-resize-size)');
   // Revisão M7: na lousa em edição o iframe não engole o ponteiro (fora da edição continua interativo).
   expect(css).toContain('#dashboard-widgets-grid.is-board.is-editing .dashboard-widget-card iframe { pointer-events: none; }');
  }
 });
 it('textos novos existem nas duas línguas e entram pelo atributo da lousa',()=>{
  const json=JSON.parse(readFileSync('gestor/modulos/dashboard/dashboard.json','utf8'));
  for(const lang of ['pt-br','en']){
   const ids=json.resources[lang].variables.map(v=>v.id);
   expect(ids).toEqual(expect.arrayContaining(['widgets-label-rotate','widgets-transform-hint']));
   const html=readFileSync(`gestor/modulos/dashboard/resources/${lang}/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html`,'utf8');
   expect(html).toContain('data-label-rotate="@[[widgets-label-rotate]]@"');
   expect(html).toContain('data-label-transform-hint="@[[widgets-transform-hint]]@"');
  }
 });
 it('o widget público aplica data-rotation no conteúdo do item',()=>{
  document.body.innerHTML='<div class="c2f-lousa" data-c2f-lousa data-lousa="x" data-mode="grade">'+
   '<div class="c2f-lousa-item is-objeto" data-item="1" data-rotation="30"><div class="c2f-lousa-corpo"></div></div>'+
   '<div class="c2f-lousa-item is-objeto" data-item="2" data-rotation="0"><div class="c2f-lousa-corpo"></div></div>'+
   '<div class="c2f-lousa-item" data-item="3"><div class="c2f-lousa-corpo"></div></div></div>';
  new Function(readFileSync('gestor/modulos/dashboard/dashboard.widget.js','utf8'))();
  const items=[...document.querySelectorAll('.c2f-lousa-item')];
  expect(items.map(i=>[i.style.getPropertyValue('--c2f-r'),i.classList.contains('is-rotated')])).toEqual([['30deg',true],['',false],['',false]]);
  const css=readFileSync('gestor/modulos/dashboard/resources/pt-br/components/dashboard-lousa-widget/dashboard-lousa-widget.css','utf8');
  expect(css).toContain('.c2f-lousa-item.is-objeto.is-rotated > .c2f-lousa-corpo { rotate: var(--c2f-r, 0deg); }');
 });
});
