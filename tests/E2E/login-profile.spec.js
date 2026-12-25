import { test, expect } from '@playwright/test';
import { CREDENCIAIS, LAB_COM_LOGIN, desfazer, entrar, exigirInstalacaoLocal, sair } from './apoio/instalacao.js';

test.use(LAB_COM_LOGIN);

const limpeza = [];
// No afterEach a saída acontece mesmo se o teste estourar o tempo.
test.afterEach(() => desfazer(limpeza));

test.describe('fluxo de login e perfil', () => {
  test.skip(!CREDENCIAIS, 'Defina C2F_E2E_USER e C2F_E2E_PASSWORD para rodar este fluxo.');

  test('login no painel e acesso ao perfil do usuario', async ({ page }) => {
    exigirInstalacaoLocal();
    // Sem sessão, o painel leva ao login: o que vem depois só abre por causa da entrada.
    await page.goto('/dashboard/');
    await expect(page).toHaveURL(/\/signin\/?$/);

    limpeza.push(() => sair(page));
    await entrar(page);
    await page.getByRole('link', { name: 'Perfil Usuário', exact: true }).first().click();
    await expect(page).toHaveURL(/\/perfil-usuario\/$/);
    await expect(page.getByRole('heading', { name: 'Perfil Usuário' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Dados cadastrais' })).toBeVisible();
  });
});
