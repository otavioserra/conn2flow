import path from 'node:path';
import { describe, expect, it } from 'vitest';
import { DA_SESSAO, desviosUrl, esperadoDaRota, motivosDaTela, normalizarUrl, rotasDoCore } from '../../E2E/apoio/identidade.js';
import { motivoDoBloqueio } from '../../E2E/apoio/rede.js';

const LAB = 'https://lab.exemplo';
const rotas = rotasDoCore(path.resolve(__dirname, '../../..'));

describe('REQ-397: URL pedida e final', () => {
    it.each([
        ['idioma padrão implícito', '/equipe/', '/pt-br/equipe/'],
        ['barra final e barra dupla', '/equipe', '//equipe/'.slice(1)],
        ['ordem dos parâmetros', '/x/?a=1&b=2', '/x/?b=2&a=1'],
        ['codificação', '/x/?id=a%20b', '/x/?id=a+b'],
        ['âncora', '/x/#aba', '/x/'],
    ])('iguala %s', (_, a, b) => expect(desviosUrl(LAB + a, LAB + b)).toEqual([]));
    it.each([
        ['idioma', '/en/equipe/', '/equipe/', 'idioma'],
        ['caminho', '/menus/editar/?id=a', '/menus/?id=a', 'caminho'],
        ['valor', '/menus/editar/?id=a', '/menus/editar/?id=b', 'parametro id'],
        ['parâmetro perdido', '/menus/editar/?id=a', '/menus/editar/', 'parametro id'],
        ['parâmetro a mais', '/menus/', '/menus/?erro=1', 'parametro erro'],
        ['parâmetro repetido', '/x/?id=a', '/x/?id=a&id=b', 'parametro id'],
    ])('acusa %s', (_, a, b, motivo) => expect(desviosUrl(LAB + a, LAB + b).join()).toContain(motivo));
    it('acusa a origem e só tolera o que foi declarado', () => {
        expect(desviosUrl(`${LAB}/x/`, 'https://outro.exemplo/x/').join()).toContain('origem');
        expect(desviosUrl(`${LAB}/x/`, `${LAB}/x/?v=1&w=2`, { tolera: ['v'] })).toHaveLength(1);
    });
    it('normaliza o idioma sem engolir caminho parecido', () => {
        expect(normalizarUrl(`${LAB}/en/`)).toMatchObject({ idioma: 'en', caminho: '/' });
        expect(normalizarUrl(`${LAB}/entrada/`)).toMatchObject({ idioma: 'pt-br', caminho: '/entrada/' });
    });
});

describe('REQ-397: tela exibida', () => {
    const esperado = esperadoDaRota(rotas, `${LAB}/en/dashboard-pages/editar/?id=a`);
    const certa = { url: esperado.url, modulo: 'dashboard-pages', opcao: 'editar', idioma: 'en', registroJs: 'a', registroCampo: 'a', login: false, painel: true, titulo: 'Editar' };
    it('deriva módulo, opção, idioma e registro da fonte', () => expect(esperado).toMatchObject({ modulo: 'dashboard-pages', opcao: 'editar', idioma: 'en', registro: 'a' }));
    it('aprova a tela certa', () => expect(motivosDaTela(esperado, certa, { status: 200 })).toEqual([]));
    it.each([
        ['status', {}, { status: 500 }, 'status 500'],
        ['login na mesma URL', { login: true, modulo: null, opcao: null }, {}, 'login'],
        ['genérica na mesma URL', { modulo: null, opcao: null, idioma: null, registroJs: null, registroCampo: null }, {}, 'generica'],
        ['outro módulo', { modulo: 'menus' }, {}, 'modulo'],
        ['lista no lugar da edição', { opcao: 'raiz', registroJs: null, registroCampo: null }, {}, 'opcao'],
        ['idioma errado', { idioma: 'pt-br' }, {}, 'idioma'],
        ['registro errado', { registroJs: 'b', registroCampo: 'b' }, {}, 'registro'],
        ['campo e script discordantes', { registroCampo: 'b' }, {}, 'registro'],
        ['registro que a tela não declara', { registroJs: null, registroCampo: null }, {}, 'registro sem prova'],
        ['marca ausente', {}, { marca: false }, 'marca ausente'],
        ['erro fatal no lugar do painel', { painel: false, titulo: null }, {}, 'painel ausente'],
        ['painel sem título', { titulo: null }, {}, 'titulo ausente'],
    ])('reprova %s', (_, muda, extra, motivo) => expect(motivosDaTela(esperado, { ...certa, ...muda }, { status: 200, ...extra }).join()).toContain(motivo));
    it('aceita a marca onde a tela não declara o registro e recusa esperado incompleto', () => {
        expect(motivosDaTela(esperado, { ...certa, registroJs: null, registroCampo: null }, { marca: true })).toEqual([]);
        expect(() => motivosDaTela({ url: esperado.url, modulo: 'x' }, certa)).toThrow('incompleto');
        expect(() => esperadoDaRota(rotas, `${LAB}/rota-que-nao-existe/`)).toThrow('Rota sem fonte');
    });
});

describe('REQ-397: o que não é registro e id', () => {
    const vista = (e, muda = {}) => ({ url: e.url, modulo: e.modulo, opcao: e.opcao, idioma: 'pt-br', registroJs: null, registroCampo: null, login: false, painel: true, titulo: 'x', ...muda });
    it('parâmetro que não identifica o registro exige marca ou tolerância', () => {
        const url = `${LAB}/admin-atualizacoes/detalhe/?log=a.log`, e = esperadoDaRota(rotas, url);
        expect(motivosDaTela(e, vista(e)).join()).toContain('parametro sem prova: log');
        expect(motivosDaTela(e, vista(e), { marca: false }).join()).toContain('marca ausente');
        expect(motivosDaTela(e, vista(e), { marca: true })).toEqual([]);
        const tolerado = esperadoDaRota(rotas, url, { tolera: ['log'] });
        expect(motivosDaTela(tolerado, vista(tolerado))).toEqual([]);
        const comoRegistro = esperadoDaRota(rotas, url, { registro: 'log' });
        expect(motivosDaTela(comoRegistro, vista(comoRegistro)).join()).toContain('registro sem prova');
        const comId = esperadoDaRota(rotas, `${LAB}/dashboard-pages/editar/?id=a&aba=b`);
        expect(motivosDaTela(comId, vista(comId, { registroJs: 'a' })).join()).toBe('parametro sem prova: aba não é o registro, não foi tolerado e não tem marca própria');
    });
    it('o registro prova o parâmetro pela chave, e cada um dos outros pede a própria marca', () => {
        const e = esperadoDaRota(rotas, `${LAB}/dashboard-pages/editar/?id=1&versao=1`), v = vista(e, { registroJs: '1' });
        expect(motivosDaTela(e, v).join()).toContain('parametro sem prova: versao');
        expect(motivosDaTela(e, v, { marca: true })).toEqual([]);
        const dois = esperadoDaRota(rotas, `${LAB}/dashboard-pages/editar/?id=1&a=1&b=2`), w = vista(dois, { registroJs: '1' });
        expect(motivosDaTela(dois, w, { marca: true })).toHaveLength(2);
        expect(motivosDaTela(dois, w, { marcas: { a: true } }).join()).toContain('parametro sem prova: b');
        expect(motivosDaTela(dois, w, { marcas: { a: true, b: false } })).toEqual(['marca ausente: b']);
        expect(motivosDaTela(dois, w, { marcas: { a: true, b: true } })).toEqual([]);
        const repetido = esperadoDaRota(rotas, `${LAB}/dashboard-pages/editar/?id=1&id=2`);
        expect(motivosDaTela(repetido, vista(repetido, { registroJs: '1' })).join()).toContain('registro sem prova');
        const sessao = esperadoDaRota(rotas, `${LAB}/perfil-usuario/?id=1`);
        expect(motivosDaTela(sessao, vista(sessao, { registroJs: '1' })).join()).toContain('parametro sem prova: id');
    });
    it('registro exibido onde a URL não pede nenhum reprova', () => {
        const e = esperadoDaRota(rotas, `${LAB}/dashboard-pages/`);
        expect(motivosDaTela(e, vista(e))).toEqual([]);
        expect(motivosDaTela(e, vista(e, { registroCampo: 'a' }))).toEqual(['registro: nenhum esperado, exibido a']);
    });
    it('Meu Perfil edita a conta da sessão: exige um registro, e um só', () => {
        const e = esperadoDaRota(rotas, `${LAB}/perfil-usuario/`);
        expect(e).toMatchObject({ opcao: 'editar', registro: DA_SESSAO });
        expect(motivosDaTela(e, vista(e, { registroJs: 'conta', registroCampo: 'conta' }))).toEqual([]);
        expect(motivosDaTela(e, vista(e)).join()).toContain('exibido nenhum');
        expect(motivosDaTela(e, vista(e, { registroJs: 'a', registroCampo: 'b' })).join()).toContain('exibido a e b');
    });
    it('tela sem painel ou título só passa com dispensa declarada', () => {
        const e = esperadoDaRota(rotas, `${LAB}/dashboard-pages/`), sem = { painel: false, titulo: null };
        expect(motivosDaTela(e, vista(e, sem))).toHaveLength(2);
        expect(motivosDaTela({ ...e, dispensa: ['titulo'] }, vista(e, sem))).toEqual(['painel ausente ou invisível']);
        expect(motivosDaTela({ ...e, dispensa: ['painel', 'titulo'] }, vista(e, sem))).toEqual([]);
    });
});

describe('REQ-397: guarda do navegador', () => {
    const livres = ['http://127.0.0.1:8397'], local = 'http://127.0.0.1:8397', form = (o) => `ajax=sim&ajaxOpcao=${o}`;
    it.each([
        ['leitura', 'GET', `${local}/equipe/`, null, null],
        ['recurso embutido', 'GET', 'data:image/png;base64,AA', null, null],
        ['listagem', 'POST', `${local}/x/`, form('listar'), null],
        ['listagem em multipart', 'POST', `${local}/x/`, '--b\r\nContent-Disposition: form-data; name="ajaxOpcao"\r\n\r\nlistar\r\n--b--', null],
        ['outro host', 'GET', 'https://lab.exemplo/', null, 'externo'],
        ['outra porta', 'GET', 'http://127.0.0.1:9/', null, 'externo'],
        ['GET de ação', 'GET', `${local}/x/?opcao=excluir&id=1`, null, 'acao na url'],
        ['GET de AJAX', 'GET', `${local}/x/?ajaxOpcao=listar`, null, 'acao na url'],
        ['POST de leitura com ação na URL', 'POST', `${local}/x/?opcao=excluir&id=1`, form('listar'), 'acao na url'],
        ['POST com escrita na URL e leitura no corpo', 'POST', `${local}/x/?ajaxOpcao=salvar`, form('listar'), 'escrita salvar,listar'],
        ['POST na tela de execução', 'POST', `${local}/admin-plugins/executar/`, form('listar'), 'rota proibida'],
        ['rota proibida codificada', 'GET', `${local}/admin-plugins/%65xecutar/`, null, 'rota proibida'],
        ['rota proibida com barra dupla', 'GET', `${local}/admin-plugins//executar/`, null, 'rota proibida'],
        ['ação codificada na URL', 'GET', `${local}/x/?%6Fpcao=excluir`, null, 'acao na url'],
        ['ação em vetor na URL', 'GET', `${local}/x/?opcao[]=excluir`, null, 'acao na url'],
        ['escrita codificada no corpo', 'POST', `${local}/x/`, `${form('listar')}&ajax%4Fpcao=salvar`, 'escrita listar,salvar'],
        ['caminho com sequência inválida', 'GET', `${local}/x/%E0%A4%A/`, null, null],
        ['saída da conta', 'GET', `${local}/signout/`, null, 'rota proibida'],
        ['tela de execução de plugins', 'GET', `${local}/admin-plugins/executar/?id=p`, null, 'rota proibida'],
        ['escrita', 'POST', `${local}/x/`, form('salvar'), 'escrita salvar'],
        ['leitura e escrita juntas', 'POST', `${local}/x/`, `${form('listar')}&ajaxOpcao=salvar`, 'escrita listar,salvar'],
        ['envio sem opção', 'POST', `${local}/x/`, 'nome=a', 'escrita sem ajaxOpcao'],
        ['outro método', 'DELETE', `${local}/x/`, null, 'metodo DELETE'],
    ])('%s', (_, metodo, url, corpo, motivo) => expect(motivoDoBloqueio(metodo, url, corpo, livres, ['listar'])).toBe(motivo));
});
