import { readFileSync } from 'node:fs';
import { beforeEach, expect, it, vi } from 'vitest';

const jquerySource = readFileSync('gestor/assets/vendor/jquery/3.7.1/jquery.min.js', 'utf8');
const $ = new Function('module', 'exports', jquerySource + '\nreturn module.exports;')({ exports: {} }, {});
const script = readFileSync('gestor/modulos/admin-environment/admin-environment.js', 'utf8');

beforeEach(async () => {
  document.body.innerHTML = `
    <div id="language-active-list">
      <label><input class="language-active-option" type="checkbox" value="pt-br" data-language-label="Português" checked disabled>
        <small class="language-default-badge">Padrão</small></label>
      <label><input class="language-active-option" type="checkbox" value="en" data-language-label="English" checked>
        <small class="language-default-badge" hidden>Padrão</small></label>
      <label><input class="language-active-option" type="checkbox" value="es" data-language-label="Español">
        <small class="language-default-badge" hidden>Padrão</small></label>
    </div>
    <select id="language_default">
      <option value="pt-br" selected>Português</option><option value="en">English</option>
    </select>
    <input type="checkbox" id="language_widget_active" checked>
    <input type="checkbox" class="auth-api-profile" value="42" checked>
    <button type="button" id="btn-salvar">Salvar</button>`;
  new Function('$', 'gestor', script)($, { moduloId: 'admin-environment' });
  await new Promise(resolve => $(resolve));
});

it('preserves checkbox values and posts the CSV including the disabled default', () => {
  expect($('.language-active-option').map((_, input) => input.value).get()).toEqual(['pt-br', 'en', 'es']);
  expect($('#language_widget_active').val()).toBe('true');
  expect($('.auth-api-profile').val()).toBe('42');

  // happy-dom não aplica o `selected` de um select montado por innerHTML.
  document.getElementById('language_default').value = 'pt-br';
  const ajax = vi.spyOn($, 'ajax').mockImplementation(() => {});
  document.querySelectorAll('.language-active-option')[2].click();
  $('#btn-salvar').trigger('click');
  // REQ-407: só a lista mudou; o idioma padrão vai junto porque os dois são validados em conjunto.
  expect(ajax.mock.calls[0][0]).toMatchObject({ type: 'POST', data: { ajaxOpcao: 'salvar', languages: 'pt-br,en,es', language_default: 'pt-br' } });
  expect(ajax.mock.calls[0][0].data.alteracoes.sort()).toEqual(['language_default', 'languages']);
  expect(ajax.mock.calls[0][0].data).not.toHaveProperty('language_widget_active');
});

it('adds active choices and transfers the lock and badge when the default changes', () => {
  const select = document.getElementById('language_default');
  const codes = () => Array.from(select.options, option => option.value);
  const [portuguese, english, spanish] = document.querySelectorAll('.language-active-option');
  const badge = input => input.closest('label').querySelector('small');

  expect(portuguese.disabled).toBe(true);
  expect(codes()).toEqual(['pt-br', 'en']);
  spanish.click();
  expect(codes()).toEqual(['pt-br', 'en', 'es']);
  expect(select.value).toBe('pt-br');
  expect(spanish.value).toBe('es');

  select.value = 'es';
  select.dispatchEvent(new Event('change', { bubbles: true }));
  expect(spanish.checked).toBe(true);
  expect(spanish.disabled).toBe(true);
  expect(badge(spanish).hidden).toBe(false);
  expect(portuguese.disabled).toBe(false);
  expect(badge(portuguese).hidden).toBe(true);

  portuguese.click();
  english.click();
  spanish.click();
  expect(codes()).toEqual(['es']);
  expect(select.value).toBe('es');
  expect(spanish.checked).toBe(true);
});
