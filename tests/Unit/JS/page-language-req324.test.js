import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { describe, expect, it, vi } from 'vitest';

const script = readFileSync('gestor/assets/global/global.js', 'utf8');

function selecionarIdioma(currentUrl, currentLanguage, target, pageLanguageUrls) {
	const gestor = {
		raiz: currentLanguage === 'en' ? '/en/' : '/',
		raizSemLang: '/',
		language: currentLanguage,
		languages: { widgetActive: true },
		pageLanguages: ['pt-br', 'en'],
		pageLanguageUrls,
	};
	const url = new URL(currentUrl);
	const location = {
		origin: url.origin,
		pathname: url.pathname,
		search: url.search,
		hash: url.hash,
		get href() { return url.href; },
		set href(destination) { url.href = new URL(destination, url).href; },
		assign: vi.fn(),
	};
	const iframe = { style: {}, contentWindow: {} };
	const listeners = {};
	const window = {
		gestor,
		location,
		addEventListener(type, listener) { listeners[type] = listener; },
	};
	const document = {
		createElement: () => iframe,
		body: { appendChild: vi.fn() },
		addEventListener: vi.fn(),
	};
	const $ = () => ({ length: 0, on: vi.fn(), ajaxError: vi.fn(), ready: (callback) => callback() });
	$.ajaxPrefilter = vi.fn();
	vm.runInNewContext(script, { window, document, gestor, $, URL });
	listeners.message({ source: iframe.contentWindow, origin: location.origin, data: { type: 'changeLang', lang: target } });
	return location;
}

describe('Troca de idioma com o slug da tradução', () => {
	const urls = {
		'pt-br': 'https://example.test/exclusao-de-dados/',
		en: 'https://example.test/en/data-deletion/',
	};

	it('abre o slug em inglês preservando query e âncora', () => {
		const location = selecionarIdioma('https://example.test/exclusao-de-dados/?code=123#status', 'pt-br', 'en', urls);
		expect(location.assign).toHaveBeenCalledWith('https://example.test/en/data-deletion/?code=123#status');
	});

	it('volta ao slug do idioma padrão sem prefixo', () => {
		const location = selecionarIdioma('https://example.test/en/data-deletion/?code=123#status', 'en', 'pt-br', urls);
		expect(location.assign).toHaveBeenCalledWith('https://example.test/exclusao-de-dados/?code=123#status');
	});

	it('preserva protocolo e porta da instalação ao seguir a URL canônica', () => {
		const location = selecionarIdioma('http://example.test:8080/exclusao-de-dados/?code=123#status', 'pt-br', 'en', urls);
		expect(location.assign).toHaveBeenCalledWith('http://example.test:8080/en/data-deletion/?code=123#status');
	});

	it('preserva a navegação anterior quando não há URL para o idioma', () => {
		const location = selecionarIdioma('https://example.test/pricing/?ref=123#plans', 'pt-br', 'en', {});
		expect(location.assign).not.toHaveBeenCalled();
		expect(location.href).toBe('https://example.test/en/pricing/?ref=123#plans');
	});
});
