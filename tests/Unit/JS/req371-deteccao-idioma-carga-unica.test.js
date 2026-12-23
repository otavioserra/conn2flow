import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { describe, expect, it } from 'vitest';

// REQ-371: simula navegador E servidor e conta as cargas de cada visita.
const script = readFileSync('gestor/assets/global/global.js', 'utf8');
const COOKIE = '_C2FCL';
const LIMITE = 12; // acima disto é laço

// Espelho de gestor_config() (gestor.php): padrão -> prefixo da URL -> cookie, se ativo e sem prefixo.
function servidor(url, cookie, { padrao, ativos, base }) {
	const relativo = url.pathname.slice(base.length);
	const prefixo = relativo.toLowerCase().split('/')[0];
	const naUrl = ativos.includes(prefixo);
	const language = naUrl ? prefixo : (ativos.includes(cookie) ? cookie : padrao);
	return {
		raiz: naUrl ? `${base}${prefixo}/` : base,
		raizSemLang: base,
		language,
		languageSystem: padrao,
		languageCookie: COOKIE,
	};
}

function navegador(opcoes) {
	const cfg = { padrao: 'pt-br', ativos: ['pt-br', 'en'], base: '/', detectar: true, widget: false, cookies: true, sessao: true, traducoes: {}, ...opcoes };
	const jar = new Map();
	if (cfg.cookie) jar.set(COOKIE, cfg.cookie);
	const guardado = new Map();
	const area = (ativa) => ({
		getItem: (k) => { if (!ativa) throw new Error('SecurityError'); return guardado.has(k) ? guardado.get(k) : null; },
		setItem: (k, v) => { if (!ativa) throw new Error('SecurityError'); guardado.set(k, String(v)); },
	});
	const sessionStorage = area(cfg.sessao);
	const localStorage = area(true);
	const aba = { cfg, jar, cargas: 0, idioma: '', url: null, ouvintes: {} };

	function carregar(url) {
		aba.cargas++;
		aba.url = url;
		const gestor = servidor(url, cfg.servidorIgnoraCookie ? undefined : jar.get(COOKIE), cfg);
		aba.idioma = gestor.language;
		gestor.pageLanguages = cfg.ativos;
		gestor.pageLanguageUrls = cfg.traducoes;
		if (cfg.semRaizSemLang) delete gestor.raizSemLang;
		if (cfg.detectar || cfg.widget) gestor.languages = { codigos: cfg.ativos.map((codigo) => ({ codigo })), widgetActive: cfg.widget, autoDetect: cfg.detectar };
		let proxima = null;
		const ir = (destino) => { proxima = new URL(destino, url); };
		const location = {
			origin: url.origin, protocol: url.protocol, pathname: url.pathname, search: url.search, hash: url.hash,
			get href() { return url.href; }, set href(d) { ir(d); }, assign: ir, reload: () => ir(url.href),
		};
		const iframe = { style: {}, contentWindow: {} };
		const ouvintes = {};
		const window = { gestor, location, sessionStorage, localStorage, addEventListener: (t, f) => { ouvintes[t] = f; } };
		const document = {
			createElement: () => iframe, body: { appendChild() {} }, addEventListener() {}, querySelector: () => null,
			get cookie() { return cfg.cookies ? [...jar].map(([k, v]) => `${k}=${v}`).join('; ') : ''; },
			set cookie(texto) {
				if (!cfg.cookies) return;
				const [, nome, valor] = /^([^=]+)=([^;]*)/.exec(texto);
				if (/expires=Thu, 01 Jan 1970/.test(texto)) jar.delete(nome); else jar.set(nome, valor);
			},
		};
		const $ = () => ({ length: 0, on() {}, ajaxError() {}, ready: (f) => f() });
		$.ajaxPrefilter = () => {};
		vm.runInNewContext(script, { window, document, location, gestor, $, URL, sessionStorage, localStorage, navigator: { language: cfg.lingua } });
		aba.window = window;
		aba.escolher = (lang) => {
			proxima = null;
			ouvintes.message({ source: iframe.contentWindow, origin: url.origin, data: { type: 'changeLang', lang } });
			aba.cargas = 0;
			if (proxima) carregar(proxima);
			return aba;
		};
		if (proxima && aba.cargas < LIMITE) carregar(proxima);
	}

	aba.visitar = (caminho) => { aba.cargas = 0; carregar(new URL(caminho, 'https://exemplo.test')); return aba; };
	return aba;
}

describe('REQ-371 — detecção de idioma recarrega no máximo uma vez', () => {
	const ES = ['pt-br', 'en', 'es'];
	it.each([
		// nome, opções, URL, cargas, idioma exibido, cookie final
		['en-US, padrão pt-br', { lingua: 'en-US' }, '/', 2, 'en', 'en'],
		['en-US no signin', { lingua: 'en-US' }, '/signin/', 2, 'en', 'en'],
		['en exato', { lingua: 'en' }, '/', 2, 'en', 'en'],
		['pt-BR, padrão pt-br', { lingua: 'pt-BR' }, '/', 1, 'pt-br', undefined],
		['pt-BR, padrão en (conn2flow.com)', { lingua: 'pt-BR', padrao: 'en' }, '/', 2, 'pt-br', 'pt-br'],
		['en-US, padrão en', { lingua: 'en-US', padrao: 'en' }, '/', 1, 'en', undefined],
		['es-MX com es ativo', { lingua: 'es-MX', ativos: ES }, '/', 2, 'es', 'es'],
		['es-ES com es ativo', { lingua: 'es-ES', ativos: ES }, '/', 2, 'es', 'es'],
		['es-419 com es ativo', { lingua: 'es-419', ativos: ES }, '/', 2, 'es', 'es'],
		['es-MX, padrão es', { lingua: 'es-MX', ativos: ES, padrao: 'es' }, '/', 1, 'es', undefined],
		['es-MX sem es', { lingua: 'es-MX' }, '/', 1, 'pt-br', undefined],
		['fr-FR não suportado', { lingua: 'fr-FR' }, '/', 1, 'pt-br', undefined],
		['navegador sem idioma', { lingua: undefined }, '/', 1, 'pt-br', undefined],
		['en-US em /en/', { lingua: 'en-US' }, '/en/contato/', 1, 'en', undefined],
		['en-US em /EN/', { lingua: 'en-US' }, '/EN/contato/', 1, 'en', undefined],
		['en-US em /en sem barra', { lingua: 'en-US' }, '/en', 1, 'en', undefined],
		['en-US em /pt-br/', { lingua: 'en-US' }, '/pt-br/contato/', 1, 'pt-br', undefined],
		['fr-FR em /en/', { lingua: 'fr-FR' }, '/en/contato/', 1, 'en', undefined],
		['en-US em slug que começa com en', { lingua: 'en-US' }, '/entrega/', 2, 'en', 'en'],
		['en-US em subpasta', { lingua: 'en-US', base: '/site/' }, '/site/contato/', 2, 'en', 'en'],
		['en-US em subpasta com prefixo', { lingua: 'en-US', base: '/site/' }, '/site/pt-br/contato/', 1, 'pt-br', undefined],
		['cookie antigo en', { lingua: 'en-US', cookie: 'en' }, '/', 1, 'en', 'en'],
		['cookie antigo pt-br', { lingua: 'pt-BR', padrao: 'en', cookie: 'pt-br' }, '/', 1, 'pt-br', 'pt-br'],
		['cookie antigo es', { lingua: 'es-MX', ativos: ES, cookie: 'es' }, '/', 1, 'es', 'es'],
		['preferência diferente do navegador', { lingua: 'en-US', cookie: 'pt-br' }, '/', 1, 'pt-br', 'pt-br'],
		['preferência com navegador não suportado', { lingua: 'fr-FR', cookie: 'en' }, '/', 1, 'en', 'en'],
		['preferência preservada em URL com prefixo', { lingua: 'en-US', cookie: 'pt-br' }, '/en/contato/', 1, 'en', 'pt-br'],
		['cookie de idioma desativado', { lingua: 'en-US', cookie: 'de' }, '/', 2, 'en', 'en'],
		['cookies bloqueados', { lingua: 'en-US', cookies: false }, '/', 1, 'pt-br', undefined],
		['cookies bloqueados, es-MX', { lingua: 'es-MX', ativos: ES, cookies: false }, '/', 1, 'pt-br', undefined],
		['cookies bloqueados, não suportado', { lingua: 'fr-FR', cookies: false }, '/', 1, 'pt-br', undefined],
		['sem sessionStorage', { lingua: 'en-US', sessao: false }, '/', 1, 'pt-br', 'en'],
		['servidor ou cache que ignora o cookie', { lingua: 'en-US', servidorIgnoraCookie: true }, '/', 2, 'pt-br', 'en'],
		['sem raizSemLang', { lingua: 'en-US', semRaizSemLang: true }, '/en/contato/', 1, 'en', undefined],
		['detecção desligada', { lingua: 'en-US', detectar: false, widget: true }, '/', 1, 'pt-br', undefined],
	])('%s', (_nome, opcoes, url, cargas, idioma, cookie) => {
		const aba = navegador(opcoes).visitar(url);
		expect({ cargas: aba.cargas, idioma: aba.idioma, cookie: aba.jar.get(COOKIE) }).toEqual({ cargas, idioma, cookie });
		// A página seguinte, na mesma aba, nunca recarrega.
		if (url !== '/en') expect(aba.visitar(url).cargas).toBe(1);
	});

	it('trava por aba: cookies apagados a cada resposta não reabrem o laço', () => {
		const aba = navegador({ lingua: 'en-US' }).visitar('/');
		expect(aba.cargas).toBe(2);
		aba.jar.clear();
		expect(aba.visitar('/').cargas).toBe(1);
	});
});

describe('REQ-371 — a escolha no seletor vence a detecção', () => {
	// gestor_canonical_url() publica o idioma padrão SEM prefixo: sem guardar a escolha, o cookie da
	// detecção devolveria a página ao idioma do navegador.
	const traducoes = { 'pt-br': 'https://exemplo.test/contato/', en: 'https://exemplo.test/en/contact/' };

	it('volta ao idioma padrão e permanece nele', () => {
		const aba = navegador({ lingua: 'en-US', widget: true, traducoes }).visitar('/contato/');
		expect([aba.cargas, aba.idioma]).toEqual([2, 'en']);
		aba.escolher('pt-br');
		expect([aba.url.pathname, aba.cargas, aba.idioma, aba.jar.get(COOKIE)]).toEqual(['/contato/', 1, 'pt-br', 'pt-br']);
		aba.visitar('/');
		expect([aba.cargas, aba.idioma]).toEqual([1, 'pt-br']);
	});

	it('vale também sem URL traduzida', () => {
		const aba = navegador({ lingua: 'en-US', widget: true }).visitar('/contato/').escolher('pt-br');
		expect([aba.url.pathname, aba.cargas, aba.idioma]).toEqual(['/pt-br/contato/', 1, 'pt-br']);
		expect([aba.visitar('/').cargas, aba.idioma]).toEqual([1, 'pt-br']);
	});

	it('permite trocas manuais repetidas depois da recarga automática', () => {
		const aba = navegador({ lingua: 'en-US', widget: true, traducoes }).visitar('/contato/');
		for (const lang of ['pt-br', 'en', 'pt-br', 'en']) expect([aba.escolher(lang).cargas, aba.idioma]).toEqual([1, lang]);
	});

	it('topbar e perfil, que usam gestorUrlIdiomaPagina, também guardam a escolha', () => {
		const aba = navegador({ lingua: 'en-US', traducoes }).visitar('/contato/');
		aba.visitar(aba.window.gestorUrlIdiomaPagina('pt-br'));
		expect([aba.cargas, aba.idioma]).toEqual([1, 'pt-br']);
	});

	it('com a detecção desligada, atualiza um cookie antigo, mas não cria um novo', () => {
		const antigo = navegador({ lingua: 'en-US', detectar: false, widget: true, cookie: 'en', traducoes }).visitar('/contato/').escolher('pt-br');
		expect([antigo.cargas, antigo.idioma, antigo.jar.get(COOKIE)]).toEqual([1, 'pt-br', 'pt-br']);
		const novo = navegador({ lingua: 'en-US', detectar: false, widget: true, traducoes }).visitar('/contato/').escolher('en');
		expect([novo.idioma, novo.jar.size]).toEqual(['en', 0]);
	});
});
