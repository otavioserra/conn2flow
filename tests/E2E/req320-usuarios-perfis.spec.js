import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';

const ler = path => JSON.parse(readFileSync(path, 'utf8'));
const paginas = ler('gestor/db/data/PaginasData.json');
const variaveis = ler('gestor/db/data/VariaveisData.json');
const grupoHtml = /<!-- grupo < -->([\s\S]*?)<!-- grupo > -->/;
const moduloHtml = /<!-- items < -->([\s\S]*?)<!-- items > -->/;

for (const idioma of ['pt-br', 'en']) {
  for (const acao of ['adicionar', 'editar']) {
    test(`busca de módulos preserva o POST em ${acao}, ${idioma}`, async ({ page }) => {
      const recurso = paginas.find(p => p.id === `usuarios-perfis-${acao}` && p.language === idioma);
      const [, grupo] = recurso.html.match(grupoHtml);
      const [, modulo] = grupo.match(moduloHtml);
      const card = (nome, numero) => modulo.replace('#module-label#', nome)
        .replace('#num#', numero).replace('#checked#', 'checked').replace('#id#', 'modulo-' + numero)
        .replace('#operacao-num#', numero).replace('#operacao-id#', 'op-' + numero)
        .replace('#operacao-checked#', 'checked');
      const montarGrupo = (nome, cards) => grupo.replace('#module-grup-name#', nome).replace(moduloHtml, cards.join(''));
      const grupoPrincipal = idioma === 'pt-br' ? 'Conteúdo e Páginas' : 'Content and Pages';
      const buscaGrupo = idioma === 'pt-br' ? 'CONTEUDO' : 'CONTENT';
      const html = recurso.html.replace(grupoHtml, [
        montarGrupo(grupoPrincipal, [card('Edição', '1'), card('Menus', '2')]),
        montarGrupo('Sistema', [card('Ambiente', '3')]),
      ].join('')).replace(/@\[\[(module-filter-[\w-]+)\]\]@/g, (_, id) =>
        variaveis.find(v => v.modulo === 'usuarios-perfis' && v.language === idioma && v.id === id).valor);

      await page.setContent(`<form>${html}</form>`);
      await page.addStyleTag({ path: 'gestor/assets/interface/controles.css' });
      await page.addStyleTag({ content: recurso.css_precompiled });
      await page.addScriptTag({ path: 'gestor/assets/vendor/jquery/3.7.1/jquery.min.js' });
      await page.addScriptTag({ path: 'gestor/assets/interface/controles.min.js' });
      await page.addScriptTag({ path: 'gestor/modulos/usuarios-perfis/usuarios-perfis.min.js' });
      const busca = page.locator('[data-perfis-modulos-filtro]');
      await expect(busca).toHaveAttribute('placeholder', idioma === 'pt-br' ? 'Buscar grupo ou módulo' : 'Search for a group or module');

      await busca.fill(buscaGrupo);
      await expect(page.locator('[data-perfis-modulo]:visible')).toHaveCount(2);
      const enterCancelado = await busca.evaluate(campo =>
        !campo.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })));
      expect(enterCancelado).toBe(true);
      await busca.fill('EDICAO');
      await expect(page.locator('[data-perfis-modulo]:visible')).toHaveCount(1);
      await expect(page.getByRole('heading', { name: grupoPrincipal })).toBeVisible();
      await page.locator('.unselectAll:visible').click();
      const envio = await page.locator('form').evaluate(form =>
        Object.fromEntries([...new FormData(form)].filter(([chave]) => /^(modulo|operacao)-/.test(chave))));
      expect(envio).toEqual({ 'modulo-2': 'modulo-2', 'operacao-2': 'op-2', 'modulo-3': 'modulo-3', 'operacao-3': 'op-3' });

      await busca.fill('sem-correspondencia');
      await expect(page.getByRole('status')).toBeVisible();
      await page.locator('[data-perfis-modulos-limpar]').click();
      await expect(busca).toBeFocused();
      await expect(busca).toHaveValue('');
      await expect(page.getByRole('status')).toBeHidden();
      await expect(page.locator('[data-perfis-modulo]:visible')).toHaveCount(3);
    });
  }
}
