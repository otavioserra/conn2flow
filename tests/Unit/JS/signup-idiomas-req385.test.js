import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

// REQ-385: as variáveis do cadastro público (REQ-374) foram gravadas com PT-BR e EN trocados. Este teste
// impede a volta e cobre as variáveis novas do convite.
const modulos = ['admin-environment', 'perfil-usuario'];
const recursos = Object.fromEntries(modulos.map((m) => [m, JSON.parse(readFileSync(`gestor/modulos/${m}/${m}.json`, 'utf8')).resources]));
const mapa = (modulo, idioma) => Object.fromEntries(recursos[modulo][idioma].variables.map((v) => [v.id, v.value]));
const PREFIXOS = /^(env-switch-)?signup-(public|invite|closed)-/;

// Palavras que só existem em um dos idiomas.
const SO_PT = /[ãõçáéíóúâêô]|\b(de|da|do|não|você|com|uma|para|sem|em|ou|os|dias|horas|cadastro|senha)\b/i;
const SO_EN = /\b(the|of|and|with|your|you|is|are|not|sign|link sign|days|hours|password)\b/i;

// Rótulos curtos, sem palavra reconhecível: fixados um a um.
const CURTOS = {
  'signup-public-title': ['Cadastro público', 'Public sign-up'],
  'signup-public-switch': ['Permitir cadastro público', 'Allow public sign-up'],
  'signup-public-state-open': ['Aberto', 'Open'],
  'signup-public-state-closed': ['Fechado', 'Closed'],
  'signup-public-label-state': ['Estado efetivo', 'Effective state'],
  'signup-public-label-origin': ['Origem da configuração', 'Setting source'],
  'signup-public-label-language': ['Idioma', 'Language'],
  'signup-public-label-profile': ['Perfil inicial', 'Initial profile'],
  'signup-public-label-permissions': ['Permissões relevantes', 'Relevant permissions'],
  'signup-public-label-preview': ['O que o visitante verá', 'What the visitor will see'],
};

describe.each(modulos)('idiomas de %s', (modulo) => {
  const pt = mapa(modulo, 'pt-br');
  const en = mapa(modulo, 'en');
  const ids = Object.keys(pt).filter((id) => PREFIXOS.test(id));

  it('os dois idiomas têm as mesmas variáveis', () => {
    expect(ids.length).toBeGreaterThan(0);
    expect(Object.keys(en).filter((id) => PREFIXOS.test(id)).sort()).toEqual([...ids].sort());
  });

  it('nenhum valor está no idioma errado', () => {
    expect(ids.filter((id) => SO_PT.test(en[id]))).toEqual([]);
    expect(ids.filter((id) => SO_EN.test(pt[id]))).toEqual([]);
  });
});

it('os rótulos curtos do cadastro público estão no bloco certo', () => {
  const pt = mapa('admin-environment', 'pt-br');
  const en = mapa('admin-environment', 'en');
  for (const [id, [valorPt, valorEn]] of Object.entries(CURTOS)) expect([pt[id], en[id]], id).toEqual([valorPt, valorEn]);
});

it('toda variável usada nas telas do convite existe nos dois idiomas, e o rótulo visível nomeia a chave', () => {
  const telas = [['admin-environment', 'admin-environment'], ['perfil-usuario', 'cadastro-convite']];
  for (const [modulo, pagina] of telas) {
    for (const idioma of ['pt-br', 'en']) {
      const html = readFileSync(`gestor/modulos/${modulo}/resources/${idioma}/pages/${pagina}/${pagina}.html`, 'utf8');
      const valores = mapa(modulo, idioma);
      const usadas = [...html.matchAll(/@\[\[(signup-[\w-]+)\]\]@/g)].map((m) => m[1]);
      expect(usadas.filter((id) => !valores[id]), `${pagina} ${idioma}`).toEqual([]);
      // Valores que entram em atributos não podem ter aspas.
      expect(usadas.filter((id) => valores[id].includes('"'))).toEqual([]);
      if (pagina === 'admin-environment') {
        expect(html).toMatch(/id="signup_public_enabled" aria-labelledby="signup-public-switch-label"/);
      }
    }
  }
});
