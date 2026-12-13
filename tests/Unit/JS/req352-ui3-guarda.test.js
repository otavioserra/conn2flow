import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

/**
 * Ui3ComplianceGuard — REQ-352 (BATCH-362), guarda inicial da conformidade UI 3.0.
 *
 * 1. O `<select>` nativo por trás do `.c2fc-select` fica blindado (sr-only estrito com !important, também
 *    em `@layer theme`, para vencer utilitários Tailwind como `w-full!`).
 * 2. Nenhum JS de `gestor/assets/interface/` nem de `gestor/modulos/` chama `alert(`/`confirm(`/`prompt(`
 *    nativos, a não ser na lista abaixo. Cada entrada diz por quê. A lista só pode diminuir: a Fase 2 da
 *    REQ-352 tira os módulos daqui ao trocá-los por `c2fControles.dialogo`.
 */

const raiz = process.cwd();
const ler = (arquivo) => readFileSync(resolve(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');

const PERMITIDOS = {
  // Reserva: só cai no nativo quando `c2fControles` não existe (barra de edição em página pública).
  'gestor/assets/interface/html-editor.js': 'reserva sem c2fControles',
  'gestor/assets/interface/html-editor-interface.js': 'reserva sem c2fControles',
  // Fase 2 da REQ-352 (módulos): migrar para c2fControles.dialogo e remover daqui.
  'gestor/modulos/admin-comunicacao/admin-comunicacao.js': 'Fase 2',
  'gestor/modulos/admin-cron/admin-cron.js': 'Fase 2',
  'gestor/modulos/admin-environment/admin-environment.js': 'Fase 2',
  'gestor/modulos/dashboard/dashboard.demo-toolbar.js': 'Fase 2',
  'gestor/modulos/dashboard/dashboard.toolbar.js': 'Fase 2',
  'gestor/modulos/equipe/equipe.js': 'Fase 2',
  'gestor/modulos/perfil-usuario/perfil-usuario.js': 'Fase 2',
};

function arquivosJs(dir) {
  const saida = [];
  for (const nome of readdirSync(resolve(raiz, dir))) {
    const caminho = join(dir, nome);
    const st = statSync(resolve(raiz, caminho));
    if (st.isDirectory()) { if (nome !== 'node_modules' && nome !== 'vendor') saida.push(...arquivosJs(caminho)); continue; }
    if (nome.endsWith('.js') && !nome.endsWith('.min.js')) saida.push(relative(raiz, resolve(raiz, caminho)).replace(/\\/g, '/'));
  }
  return saida;
}

// Sem comentários (inclusive `//` de linha) e sem o conteúdo de strings simples, para não contar texto.
function codigo(fonte) {
  return fonte
    .replace(/\/\*[\s\S]*?\*\//g, '')
    .replace(/(^|[^:\\])\/\/.*$/gm, '$1')
    .replace(/'(?:[^'\\\n]|\\.)*'|"(?:[^"\\\n]|\\.)*"/g, "''");
}

const NATIVO = /(^|[^.\w$])(?:window\.)?(alert|confirm|prompt)\s*\(|window\.(alert|confirm|prompt)\s*\(/;

describe('Ui3ComplianceGuard', () => {
  it('select nativo do .c2fc-select fica blindado, também em @layer theme', () => {
    const css = ler('gestor/assets/interface/controles.css');
    const exigidos = ['position: absolute !important', 'width: 1px !important', 'height: 1px !important',
      'margin: -1px !important', 'overflow: hidden !important', 'clip: rect(0 0 0 0) !important', 'clip-path: inset(50%) !important',
      'white-space: nowrap !important', 'border: 0 !important', 'opacity: 0 !important', 'pointer-events: none !important'];
    const sem = css.replace(/\/\*[\s\S]*?\*\//g, '');
    const fora = sem.slice(sem.indexOf('.c2fc-select select.c2fc-nativo'));
    const regraFora = fora.slice(0, fora.indexOf('}'));
    const tema = sem.slice(sem.indexOf('@layer theme {'));
    const regraTema = tema.slice(0, tema.indexOf('}'));
    expect(regraTema).toContain('.c2fc-select select.c2fc-nativo');
    exigidos.forEach((d) => { expect(regraFora).toContain(d); expect(regraTema).toContain(d); });
  });

  it('sem alert/confirm/prompt nativos fora da lista de permitidos', () => {
    const achados = [...arquivosJs('gestor/assets/interface'), ...arquivosJs('gestor/modulos')]
      .filter((arquivo) => NATIVO.test(codigo(readFileSync(resolve(raiz, arquivo), 'utf8'))));
    const novos = achados.filter((arquivo) => !(arquivo in PERMITIDOS));
    expect(novos, 'use c2fControles.dialogo (alerta/confirmar/perguntar)').toEqual([]);
  });

  it('a lista de permitidos aponta para arquivos que existem', () => {
    Object.keys(PERMITIDOS).forEach((arquivo) => {
      expect(() => statSync(resolve(raiz, arquivo)), arquivo).not.toThrow();
    });
  });

  it('controles.js não usa diálogo nativo', () => {
    expect(NATIVO.test(codigo(ler('gestor/assets/interface/controles.js')))).toBe(false);
  });
});
