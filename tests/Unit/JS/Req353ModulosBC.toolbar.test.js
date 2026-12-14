import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import fs from 'node:fs';

// REQ-353 (C-CSRF-002): a restauração de backup do Live Editor grava estado na sessão e passou a
// ir por POST (o token CSRF entra pelo interceptor de `fetch` do `global.js`).
describe('REQ-353 — dashboard.toolbar.js restaura backup por POST', () => {
  let chamadas;

  beforeEach(() => {
    chamadas = [];
    window.fetch = vi.fn((url, init) => {
      chamadas.push({ url: String(url), init: init || {} });
      return Promise.resolve({ json: () => Promise.resolve({ status: 'Erro', message: 'teste' }) });
    });
    window.alert = vi.fn();

    let code = fs.readFileSync('gestor/modulos/dashboard/dashboard.toolbar.js', 'utf8');
    const idx = code.lastIndexOf('})();');
    if (idx < 0) throw new Error('IIFE close não encontrado em dashboard.toolbar.js');
    code = code.slice(0, idx) + 'window.__req353Restore=function(id,type){return restoreBackup(id,type);};\n' + code.slice(idx);
    (0, eval)(code);
  });

  afterEach(() => {
    delete window.__req353Restore;
    document.body.innerHTML = '';
  });

  it('envia POST com id, tipo e página no corpo, não na URL', async () => {
    window.__req353Restore('15', 'layout');
    await new Promise((r) => setTimeout(r, 0));

    expect(chamadas).toHaveLength(1);
    const { url, init } = chamadas[0];
    expect(init.method).toBe('POST');
    expect(url).toContain('ajaxOpcao=site-toolbar-backup-restore');
    expect(url).not.toContain('id=15');
    expect(String(init.body)).toContain('id=15');
    expect(String(init.body)).toContain('type=layout');
    expect(String(init.body)).toContain('page_id=');
    expect(window.alert).toHaveBeenCalledWith('teste');
  });
});
