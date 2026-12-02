import { test, expect } from '@playwright/test';

for (const variante of ['página', 'dialog', 'modal legado']) {
  test(`select alinhado durante scroll e resize em ${variante}`, async ({ page }) => {
    const campos = '<div class="espaco"></div><select data-c2f-select data-c2f-busca name="grupo"><option value="1">Grupo</option><option value="2">Outro</option></select><div class="espaco"></div>';
    const html = variante === 'dialog' ? `<dialog>${campos}</dialog>`
      : variante === 'modal legado' ? `<div class="modal">${campos}</div>` : campos;

    await page.setViewportSize({ width: 900, height: 750 });
    await page.setContent(`<form>${html}</form><style>
      form { margin: 24px; width: 360px; }
      dialog, .modal {
        width: 340px; height: 300px; overflow: auto;
        transform: translate(25px, 20px) scale(.96); filter: opacity(.99);
        perspective: 800px; contain: paint;
      }
      dialog { top: 24px; bottom: auto; }
      .espaco { height: 130px; }
      .espaco:last-child { height: 900px; }
    </style>`);
    await page.addStyleTag({ path: 'gestor/assets/interface/controles.css' });
    if (variante === 'dialog') await page.locator('dialog').evaluate(dialog => dialog.showModal());
    await page.addScriptTag({ path: 'gestor/assets/interface/controles.min.js' });
    const gatilho = page.locator('.c2fc-select-gatilho');
    const painel = page.locator('.c2fc-select-painel');
    await gatilho.click();

    async function medir(etapa) {
      const a = await gatilho.boundingBox();
      const b = await painel.boundingBox();
      expect(a).toBeTruthy();
      expect(b).toBeTruthy();
      const distancia = b.y >= a.y ? b.y - (a.y + a.height) : a.y - (b.y + b.height);
      test.info().annotations.push({ type: etapa, description: `${distancia.toFixed(2)} px` });
      expect(distancia).toBeGreaterThanOrEqual(3);
      expect(distancia).toBeLessThanOrEqual(5);
      expect(Math.abs(a.x - b.x)).toBeLessThanOrEqual(1);
      expect(Math.abs(a.width - b.width)).toBeLessThanOrEqual(1);
    }

    await medir('abertura');
    const antes = await gatilho.boundingBox();
    await page.evaluate(() => (document.querySelector('dialog, .modal') || document.scrollingElement).scrollBy(0, 70));
    await expect.poll(async () => (await gatilho.boundingBox()).y).toBeLessThan(antes.y - 50);
    await expect(async () => medir('scroll')).toPass({ timeout: 2000 });
    await page.setViewportSize({ width: 760, height: 670 });
    await expect(async () => medir('resize')).toPass({ timeout: 2000 });

    await page.getByRole('option', { name: 'Outro' }).click();
    await expect(page.locator('select')).toHaveValue('2');
    await expect(painel).toBeHidden();
    if (variante === 'dialog') {
      await gatilho.click();
      await page.locator('dialog').evaluate(dialog => dialog.close());
      await expect(gatilho).toHaveAttribute('aria-expanded', 'false');
      await expect(painel).not.toHaveAttribute('popover', 'manual');
    }
  });
}
