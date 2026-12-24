import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const fonte = readFileSync(resolve('gestor/modulos/usuarios/usuarios.php'), 'utf8');
const trecho = fonte.match(/const USUARIOS_IDENTIFICADOR_REGEX = .*/)[0] + fonte.match(/function usuarios_identificador_regex\([\s\S]*?\n\}/)[0];

/** A regra que o PHP emite, lida como o validador da interface a lê. */
function regra(atual) {
  const emitida = execFileSync('php', ['-r', `${trecho} echo usuarios_identificador_regex($argv[1]);`, '--', atual], { encoding: 'utf8' });
  const partes = emitida.match(/^\/(.*)\/([a-z]*)$/);
  return (valor) => new RegExp(partes[1], partes[2]).test(valor);
}

describe('REQ-380 identificador fora do formato na edição', () => {
  it('aceita na hora o valor atual longo com hífen', () => {
    const longo = 'a'.repeat(60) + '-silva';
    const aceita = regra(longo);
    const inicio = performance.now();
    expect(aceita(longo)).toBe(true);
    expect(performance.now() - inicio).toBeLessThan(100);
  });

  it('o valor atual é literal, e os demais seguem a regra', () => {
    const aceita = regra('jo.o-si+va');
    expect(['jo.o-si+va', 'joaosilva', 'joxo-si+va', 'jo.o-siiva', 'jo.o-si+va2'].map(aceita)).toEqual([true, true, false, false, false]);
  });
});
