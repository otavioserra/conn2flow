# Validação Chromium — REQ-361 / BATCH-371

Scripts Playwright (headless) reexecutáveis da Onda 3. Eles leem os jars de sessão `cookies-local.txt` e `cookies-dist.txt` na mesma pasta, gerados por:

```bash
./c2f auth:cookie --project=conn2flow-site-local --out=<pasta>/cookies-local.txt
./c2f auth:cookie --project=conn2flow-site-distribuido-lab --out=<pasta>/cookies-dist.txt
```

Os jars não são versionados.

| Script | O que mede |
|---|---|
| `v1.cjs [tag]` | Lab distribuído `/products/`: sombra única, fade, contorno e luminância do Excluir (listagem e edição); Ctrl+K; picker (M5); console. Tags: `1280-normal`, `1280-reduce`, `390-normal`, `390-reduce`, `1280-normal-dpr125`, `1280-normal-dpr110` |
| `v1-fresta-dpr.cjs` | Luminância por linha de dispositivo na borda superior do iframe, em DPR 1,1 / 1,25 / 1,5 / 1,75 |
| `v2-dash.cjs [w h 0/1]` | Lousa: seleção, 8 alças, rotação, guias, selo, Alt, Tab, setas, Esc, Ctrl+K, long tasks |
| `v2-restaura2.cjs` | Reaplica o layout original da Lousa (rode depois de qualquer teste que mova cards) |
| `v2-vazio.cjs`, `v2-modelos.cjs`, `v2-abas.cjs` | Empty states, grade de Modelos e prévia, A2 |
| `px.cjs`, `lib.cjs` | Auxiliares: leitura de pixels de PNG e abertura com cookies |

`evidencias-*.json` guarda os resultados da rodada de 2026-12-16. Os PNGs ficaram no scratchpad da sessão. Os caminhos absolutos dentro dos scripts (o `node_modules` do Playwright e a pasta dos jars) podem precisar de ajuste.
