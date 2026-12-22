/**
 * REQ-399: o único lugar que decide quais temas as suítes de navegador medem. A lista sai do catálogo do Core
 * (gestor/resources/themes/themes.json): um tema novo entra em todas elas sem mudar arquivo nenhum de teste.
 *
 *   for (const tema of COM_TEMA) ...            todo tema do Core menos o Original, mais o fictício de projeto
 *   const medidos = cobertura('Alerta');        medidos.anotar(tema) a cada medida; medidos.cobrar() no fim reprova o que faltou
 *
 * C2F_TEMA_CSS="light=<arquivo.css>;dark=<arquivo.css>" troca a folha de um tema ou acrescenta um que ainda não está no
 * catálogo. Serve para medir uma paleta em estudo e para provar que os testes falham com uma folha estragada.
 */
import { expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const RAIZ = path.resolve(__dirname, '../../..');
const PASTA = path.join(RAIZ, 'gestor/resources/themes');
const ler = (p) => fs.readFileSync(p, 'utf8').replace(/\r\n/g, '\n');
const json = (p) => (fs.existsSync(p) ? JSON.parse(ler(p)) : []);
const TROCAS = Object.fromEntries((process.env.C2F_TEMA_CSS || '').split(';').filter(Boolean).map((t) => [t.slice(0, t.indexOf('=')), t.slice(t.indexOf('=') + 1)]));

/** Há folha em estudo: quem recebe os temas do servidor precisa trocá-los no HTML. */
export const EM_ESTUDO = Object.keys(TROCAS).length > 0;

function catalogo() {
    const base = json(path.join(PASTA, 'themes.json')).filter((t) => t.owner === 'core' && t.status === 'A' && t.contexts.split(',').map((c) => c.trim()).includes('admin'));
    const pastas = fs.readdirSync(PASTA, { withFileTypes: true }).filter((d) => d.isDirectory()).map((d) => d.name);
    const soltas = pastas.filter((p) => !json(path.join(PASTA, 'themes.json')).some((t) => t.id === p));
    if (soltas.length) throw new Error(`Tema com pasta e fora do catálogo: ${soltas.join(', ')}`);
    for (const id of Object.keys(TROCAS)) if (!base.some((t) => t.id === id)) base.push({ id, name: id });
    const nomes = Object.fromEntries(json(path.join(RAIZ, 'gestor/resources/pt-br/themes/themes.json')).map((t) => [t.id, t.name]));
    const temas = base.map(({ id, name }) => {
        const folha = TROCAS[id] ? path.resolve(RAIZ, TROCAS[id]) : path.join(PASTA, id, `${id}.css`);
        if (!fs.existsSync(folha)) throw new Error(`Tema do catálogo sem folha: ${id}`);
        return { id, nome: nomes[id] ?? name, name, css: ler(folha) };
    });
    if (temas[0]?.id !== 'original') throw new Error('O catálogo do Core precisa começar pelo Original');
    return temas;
}

export const CATALOGO = catalogo();
export const FICTICIO = 'ficticio:marca';
/** Temas do Core que mudam cores: o que toda família tem de medir. */
export const DO_CORE = CATALOGO.map((t) => t.id).filter((t) => t !== 'original');
export const COM_TEMA = [...DO_CORE, FICTICIO];
/** `null` é o recurso desligado: o atributo ausente no navegador, não a flag do servidor (essa é a req399-servidor.spec.js). */
export const COLUNAS = [null, 'original', ...COM_TEMA];
export const nomeDoTema = (tema) => (tema === null ? 'desligado' : tema === FICTICIO ? 'Projeto fictício' : CATALOGO.find((t) => t.id === tema)?.nome ?? tema);

const MARCA = ler(path.join(RAIZ, 'tests/Fixtures/req373/marca.css'));
/** Folha de um tema, sem as outras. */
export const cssDoTema = (tema) => (tema === FICTICIO ? MARCA : CATALOGO.find((t) => t.id === tema).css);
/** Todas de uma vez, na ordem do servidor: é assim que o painel as recebe, e um tema não pode vazar no outro. */
export const CSS_TEMAS = [...CATALOGO.map((t) => t.css), MARCA].join('\n');

/** Papéis declarados pela folha, por nome sem `--c2fc-`. Só o bloco do próprio tema, como na tela: a impressão fica de fora. Não segue `var()`. */
export function papeis(tema) {
    const css = cssDoTema(tema).replace(/\/\*[^]*?\*\//g, '').replace(/@media print\s*\{(?:[^{}]*\{[^{}]*\})*\s*\}/g, ''), abre = `html[data-c2f-appearance="${tema}"] {`, saida = {};
    for (let i = css.indexOf(abre); i >= 0; i = css.indexOf(abre, i + 1)) {
        for (const [, nome, valor] of css.slice(i + abre.length, css.indexOf('}', i)).matchAll(/--c2fc-([\w-]+)\s*:\s*([^;}]+)/g)) saida[nome] = valor.trim();
    }
    return saida;
}
const canais = (hex) => (hex.length === 4 ? [...hex.slice(1)].map((c) => c + c) : hex.slice(1).match(/../g)).map((c) => parseInt(c, 16));
/** Papel no formato de getComputedStyle(): `rgb(r, g, b)`; medidas voltam como estão. */
export function papel(tema, nome, reserva) {
    const valor = papeis(tema)[nome] ?? reserva;
    if (valor === undefined) throw new Error(`${tema} não define --c2fc-${nome} e não há reserva`);
    return /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.test(valor) ? `rgb(${canais(valor).join(', ')})` : valor;
}

const DO_TIPO = { texto: /^(tx|acao)/, fundo: /^(fundo|superficie|selecao|acao|campo-bg)/, borda: /^(borda|campo-borda|acao)/ };
/**
 * A cor é do próprio tema? O Claro usa de propósito alguns tons do Original: nele, cor igual à do Original só é ilha quando
 * nenhum papel do mesmo tipo (texto, fundo ou borda) a declara. O valor fixo que coincide com o papel aparece no fictício.
 */
export const corDoTema = (tema, tipo, cor) => Object.entries(papeis(tema)).some(([nome, valor]) => DO_TIPO[tipo].test(nome) && valor.startsWith('#') && papel(tema, nome) === cor);

/** Quem mede anota; no fim, tema do Core sem medida reprova a família. Lista escrita à mão não passa por aqui. */
export function cobertura(familia) {
    const medidos = new Map();
    return {
        anotar: (tema) => medidos.set(tema, (medidos.get(tema) ?? 0) + 1),
        cobrar: () => expect(DO_CORE.filter((t) => !medidos.get(t)), `${familia}: tema do Core sem medida`).toEqual([]),
    };
}
