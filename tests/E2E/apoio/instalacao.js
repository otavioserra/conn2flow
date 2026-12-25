/**
 * Apoio aos testes que rodam contra uma instalação no ar (`C2F_E2E_BASE_URL`), e não contra o Gestor em SQLite.
 */
import { expect } from '@playwright/test';

/** O Lab usa certificado próprio. Só nomes `.local` dispensam a conferência; qualquer outro endereço continua conferido. */
export const LAB = { ignoreHTTPSErrors: /^https:\/\/[a-z0-9.-]+\.local(?::\d+)?(?:\/|$)/i.test(process.env.C2F_E2E_BASE_URL || '') };

/** Para quem entra no painel: o trace da falha guardaria a senha digitada em arquivo. */
export const LAB_COM_LOGIN = { ...LAB, trace: 'off' };

export const CREDENCIAIS = Boolean(process.env.C2F_E2E_USER && process.env.C2F_E2E_PASSWORD);

/**
 * Estes testes gravam na instalação (sessão, bloco, página). Só vale na própria máquina ou num Lab `.local`, pelo host exato do
 * endereço: `lab.local.exemplo.com` e `https://lab.local@exemplo.com` são recusados.
 */
export function exigirInstalacaoLocal(endereco = process.env.C2F_E2E_BASE_URL || 'http://127.0.0.1') {
  const { hostname } = new URL(endereco);
  if (!['localhost', '127.0.0.1'].includes(hostname) && !/^[a-z0-9-]+(?:\.[a-z0-9-]+)*\.local$/.test(hostname)) {
    throw new Error(`Este teste grava dados e só roda em localhost, 127.0.0.1 ou *.local; recusado em "${hostname}".`);
  }
}

/** Desfaz do último para o primeiro. Um passo que falha não impede os seguintes; no fim, todas as falhas aparecem. */
export async function desfazer(passos) {
  const falhas = [];
  while (passos.length) {
    try {
      await passos.pop()();
    } catch (erro) {
      falhas.push(erro);
    }
  }
  if (falhas.length) throw new Error(`Limpeza incompleta:\n${falhas.map((erro) => erro.message).join('\n')}`);
}

/** Entra pela tela de login. Antes, quem chama deixa `sair()` marcado para o fim: cada entrada cria uma sessão na conta. */
export async function entrar(page) {
  exigirInstalacaoLocal();
  await page.goto('/signin/');
  exigirInstalacaoLocal(page.url());
  await page.getByLabel('Usuário', { exact: true }).fill(process.env.C2F_E2E_USER);
  await page.getByLabel('Senha', { exact: true }).fill(process.env.C2F_E2E_PASSWORD);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/dashboard\/$/);
}

/** Encerra a sessão no servidor e confere que o painel voltou a pedir login. */
export async function sair(page) {
  await page.goto('/signout/');
  await page.goto('/dashboard/');
  await expect(page).toHaveURL(/\/signin\/?$/);
}
