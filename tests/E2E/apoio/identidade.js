/**
 * REQ-397: a tela aberta é mesmo a pedida? HTTP 200 e URL igual não bastam: página genérica, lista no lugar da edição,
 * login ou registro errado reprovam. Serve ao Lab, às montagens locais e a cada estado de interação.
 *
 *   const esperado = esperadoDaRota(rotasDoCore(RAIZ), 'https://lab/en/menus/editar/?id=topo');
 *   const tela = await exigirTela(page, esperado, { resposta });          // depois do goto
 *   await exigirEstado(page, esperado, { exige: 'dialog[open]' });        // depois da interação
 *
 * O que a tela declara: `gestor.moduloId`, `gestor.moduloOpcao`, `gestor.language` e o registro, em `gestor.moduloRegistroId` e no
 * campo `_gestor-registro-id`. Clonar não declara o registro: a tela só passa com `marca`, um texto ou valor visível que só a origem tem.
 * Mais de um parâmetro sem prova: `marcas: { parametro: marca }`, uma para cada.
 * O painel e um título têm de estar à vista, sem mensagem de erro do PHP no texto. A exceção é declarada: `dispensa: ['painel', 'titulo', 'erro']`.
 */
import fs from 'node:fs';
import path from 'node:path';

export const IDIOMAS = ['pt-br', 'en'];
const PADRAO = 'pt-br';

/** URL em partes comparáveis: `/x`, `/x/`, `/pt-br/x/` e a ordem dos parâmetros não são diferença; o idioma e o valor são. */
export function normalizarUrl(url, { idiomas = IDIOMAS } = {}) {
    const u = new URL(url);
    let partes = u.pathname.split('/').filter(Boolean).map((p) => decodeURIComponent(p));
    const idioma = idiomas.includes(partes[0]) ? partes[0] : PADRAO;
    if (idiomas.includes(partes[0])) partes = partes.slice(1);
    const params = {};
    for (const [k, v] of u.searchParams) (params[k] ??= []).push(v);
    for (const v of Object.values(params)) v.sort();
    return { origem: u.origin, idioma, caminho: partes.length ? `/${partes.join('/')}/` : '/', params };
}

/** Diferenças entre a URL pedida e a final, já normalizadas. Parâmetro a mais também conta, salvo em `tolera`. */
export function desviosUrl(pedida, final, { tolera = [], ...opcoes } = {}) {
    const a = normalizarUrl(pedida, opcoes), b = normalizarUrl(final, opcoes), saida = [];
    if (a.origem !== b.origem) saida.push(`origem: pedida ${a.origem}, aberta ${b.origem}`);
    if (a.idioma !== b.idioma) saida.push(`idioma: pedido ${a.idioma}, aberto ${b.idioma}`);
    if (a.caminho !== b.caminho) saida.push(`caminho: pedido ${a.caminho}, aberto ${b.caminho}`);
    for (const k of new Set([...Object.keys(a.params), ...Object.keys(b.params)])) {
        if (tolera.includes(k)) continue;
        const p = a.params[k]?.join(','), f = b.params[k]?.join(',');
        if (p !== f) saida.push(`parametro ${k}: pedido ${p ?? '(ausente)'}, aberto ${f ?? '(ausente)'}`);
    }
    return saida;
}

/** Rota => módulo e opção que a fonte do Core declara (`pages` dos módulos), sem banco. Vale o mesmo caminho nos dois idiomas. */
export function rotasDoCore(raiz) {
    const rotas = {}, base = path.join(raiz, 'gestor/modulos');
    for (const modulo of fs.readdirSync(base)) {
        const arquivo = path.join(base, modulo, `${modulo}.json`);
        if (!fs.existsSync(arquivo)) continue;
        for (const p of JSON.parse(fs.readFileSync(arquivo, 'utf8')).resources?.[PADRAO]?.pages ?? []) {
            if (p.path) rotas[`/${p.path.replace(/^\/|\/$/g, '')}/`] = { modulo, opcao: p.option ?? null };
        }
    }
    return rotas;
}

/** A tela abre um registro que a URL não pede e que ninguém escolheu: ela tem de declarar um, seja qual for. */
export const DA_SESSAO = Symbol('registro da sessão');

/**
 * O que a URL pede: módulo e opção da rota, idioma e registro (`registro` = nome do parâmetro que o identifica; `null` = nenhum).
 * Outro parâmetro não prova nada sozinho: precisa da própria marca ou de entrar em `tolera`. O Meu Perfil edita a conta da sessão
 * (`forcarId`, perfil-usuario.php) e por isso espera DA_SESSAO.
 */
export function esperadoDaRota(rotas, url, { registro = 'id', ...resto } = {}) {
    const n = normalizarUrl(url), rota = rotas[n.caminho];
    if (!rota) throw new Error(`Rota sem fonte no Core, declare módulo e opção: ${n.caminho}`);
    const daSessao = rota.modulo === 'perfil-usuario' && rota.opcao === 'editar';
    return { url, modulo: rota.modulo, opcao: rota.opcao, idioma: n.idioma, registro: daSessao ? DA_SESSAO : registro ? n.params[registro]?.[0] ?? null : null, parametro: daSessao ? null : registro, ...resto };
}

/** Roda no navegador, de uma vez só e sem escrever nada. */
export const lerNaPagina = () => {
    const g = window.gestor ?? {}, texto = (v) => (v === undefined || v === null || v === false || v === '' ? null : String(v));
    const avista = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) && el.getBoundingClientRect().width > 1 && el.getBoundingClientRect().height > 1;
    const painel = [...document.querySelectorAll('[data-admin-main]')].find(avista);
    return {
        url: location.href, modulo: texto(g.moduloId), opcao: texto(g.moduloOpcao), idioma: texto(g.language),
        registroJs: texto(g.moduloRegistroId), registroCampo: texto(document.querySelector('[name="_gestor-registro-id"]')?.value),
        painel: !!painel, login: !painel && [...document.querySelectorAll('input[type="password"]')].some(avista),
        titulo: [...(painel ?? document).querySelectorAll('h1')].filter(avista).map((el) => el.textContent.trim().slice(0, 80)).find(Boolean) ?? null,
        erro: /\b(?:Fatal|Parse) error: .{0,120}|\b(?:Warning|Notice|Deprecated): [^]{1,3000}? in [^]{1,300}? on line \d+/.exec(document.body?.innerText ?? '')?.[0].slice(0, 160) ?? null,
    };
};
/** O que a tela aberta diz de si. */
export const lerTela = (page) => page.evaluate(lerNaPagina);

/** Compara o que foi pedido com o que a tela diz. Pura: `vista` vem de lerTela(). */
export function motivosDaTela(esperado, vista, { status = null, marca = null, marcas = {}, tolera = esperado?.tolera ?? [] } = {}) {
    if (!esperado?.url || !esperado.modulo || esperado.opcao === undefined || esperado.registro === undefined) throw new Error('Esperado incompleto: url, modulo, opcao e registro são obrigatórios (use null para "não há")');
    const motivos = desviosUrl(esperado.url, vista.url, { tolera }).map((m) => `url ${m}`);
    if (status !== null && status !== 200) motivos.push(`status ${status}`);
    if (vista.login) motivos.push('login: a tela pede senha');
    for (const parte of ['painel', 'titulo']) if (!vista[parte] && !esperado.dispensa?.includes(parte)) motivos.push(`${parte} ausente ou invisível`);
    if (vista.erro && !esperado.dispensa?.includes('erro')) motivos.push(`erro do PHP na tela: ${vista.erro}`);
    if (!vista.modulo) motivos.push('generica: a tela não declara módulo');
    else if (vista.modulo !== esperado.modulo) motivos.push(`modulo: esperado ${esperado.modulo}, exibido ${vista.modulo}`);
    if (esperado.opcao !== null && vista.opcao !== esperado.opcao) motivos.push(`opcao: esperada ${esperado.opcao}, exibida ${vista.opcao}`);
    if (esperado.idioma && vista.idioma !== esperado.idioma) motivos.push(`idioma: esperado ${esperado.idioma}, exibido ${vista.idioma}`);
    const registros = [...new Set([vista.registroJs, vista.registroCampo].filter((r) => r !== null))];
    if (esperado.registro === DA_SESSAO) {
        if (registros.length !== 1) motivos.push(`registro da sessão: esperado um, exibido ${registros.join(' e ') || 'nenhum'}`);
    } else if (esperado.registro !== null) {
        if (registros.some((r) => r !== String(esperado.registro))) motivos.push(`registro: esperado ${esperado.registro}, exibido ${registros.join(' e ')}`);
    } else if (registros.length) motivos.push(`registro: nenhum esperado, exibido ${registros.join(' e ')}`);
    if (marca === false) motivos.push('marca ausente');
    // O registro declarado prova só o parâmetro que o identifica, pela chave; valor igual em outro parâmetro é coincidência.
    const { parametro = 'id' } = esperado, temRegistro = esperado.registro !== null && esperado.registro !== DA_SESSAO;
    const pendentes = new Set(Object.entries(normalizarUrl(esperado.url).params).filter(([k, v]) => !tolera.includes(k) && !(temRegistro && k === parametro && v.length === 1 && registros.length)).map(([k]) => k));
    if (temRegistro && !registros.length) pendentes.add(parametro);
    for (const k of pendentes) {
        const prova = marcas[k] ?? (pendentes.size === 1 ? marca : null);
        if (prova === null) motivos.push(temRegistro && k === parametro ? 'registro sem prova: a tela não o declara e não foi dada uma marca' : `parametro sem prova: ${k} não é o registro, não foi tolerado e não tem marca própria`);
    }
    for (const [k, achou] of Object.entries(marcas)) if (!achou) motivos.push(`marca ausente: ${k}`);
    return motivos;
}

/** `marca`: seletor, `{ seletor, valor }` (valor do campo) ou `{ seletor, texto }`, sempre num elemento visível. Devolve null quando não foi pedida. */
async function temMarca(page, marca) {
    if (!marca) return null;
    const { seletor, valor, texto } = typeof marca === 'string' ? { seletor: marca } : marca;
    return page.locator(seletor).filter({ visible: true }).evaluateAll((els, [v, t]) => els.some((el) => (v === undefined || el.value === v) && (t === undefined || el.textContent.includes(t))), [valor, texto]);
}

/** Verifica a tela inteira. `resposta` é a do page.goto(). Devolve `{ ok, motivos, vista }`. */
export async function verificarTela(page, esperado, { resposta = null, marca = esperado.marca, marcas = esperado.marcas ?? {}, tolera } = {}) {
    const vista = await lerTela(page), achadas = {};
    for (const [k, m] of Object.entries(marcas)) achadas[k] = await temMarca(page, m);
    const motivos = motivosDaTela(esperado, vista, { status: resposta?.status() ?? null, marca: await temMarca(page, marca), marcas: achadas, tolera });
    return { ok: motivos.length === 0, motivos, vista };
}

/** Um estado só conta com a tela ainda certa e o componente dele visível. Estado sem `exige` é erro do roteiro, não aprovação. */
export async function verificarEstado(page, esperado, { exige, ...opcoes } = {}) {
    if (!exige) throw new Error('Estado sem componente declarado: informe `exige`');
    const r = await verificarTela(page, esperado, opcoes);
    for (const seletor of [].concat(exige)) if (!(await page.locator(seletor).filter({ visible: true }).count())) r.motivos.push(`componente ausente: ${seletor}`);
    return { ...r, ok: r.motivos.length === 0 };
}

const exigir = (r, esperado) => { if (!r.ok) throw new Error(`Tela errada em ${esperado.url}: ${r.motivos.join('; ')}`); return r; };
export const exigirTela = async (page, esperado, opcoes) => exigir(await verificarTela(page, esperado, opcoes), esperado);
export const exigirEstado = async (page, esperado, opcoes) => exigir(await verificarEstado(page, esperado, opcoes), esperado);
