---
id: "INV-UI-TEMAS"
title: "Inventário inicial de cores no Core"
status: "measured"
date: "2026-12-17"
author: "architect"
target_repo: "conn2flow"
summary_short: "Busca determinística nas fontes pt-br, sem alterar o produto."
---

# Inventário de aparência • REQ-373 R3

Leitura local da árvore de trabalho em 17/12/2026, branch feat/req-372-editbar-embed-e-widgets-mobile com alterações anteriores. Repetir sobre a base do executor. Os recortes se sobrepõem. Contar apenas arquivos canônicos com o mesmo nome da pasta em resources/pt-br do Core e dos módulos. Excluir minificados, derivados, outros idiomas e renderizadores. Uma ocorrência é candidata a revisão e pode ser texto, SVG, seletor, comentário ou valor com papel legítimo. A expressão não cobre toda sintaxe CSS/Tailwind.

| Recorte | Fontes | Arquivos com utilitário de cor | Ocorrências | Arquivos com hexadecimal ou função de cor | Ocorrências |
| --- | ---: | ---: | ---: | ---: | ---: |
| Todos HTML | 421 | 218 | 4577 | 103 | 1185 |
| Todos CSS | 114 | 1 | 1 | 45 | 550 |
| Páginas HTML vinculadas ao layout-administrativo-tailwind | 107 | 72 | 1364 | 25 | 73 |
| CSS dessas páginas | 54 | 0 | 0 | 20 | 139 |
| Amostra piloto HTML | 8 | 5 | 198 | 1 | 2 |
| Amostra piloto CSS | 2 | 0 | 0 | 2 | 111 |

No piloto, dashboard-cards-tailwind.html tem 101 ocorrências Tailwind, admin-topbar-tailwind.html tem 75 e o layout tem 20. As outras duas aparecem em adicionar e editar de admin-categorias. No CSS, 104 ocorrências de cores estão em dashboard-cards-tailwind e 7 no layout. O HTML de dashboard e da listagem de categorias não tem correspondências nessa busca. O manifesto do Dashboard aponta para dashboard.php na compilação. Uma página sem ocorrências pode depender de componentes, PHP ou JS. Medir também Personalizações e os controles antes de fechar a cobertura.

Nas páginas administrativas, border-slate-200 aparece 364 vezes, bg-white 139 e text-slate-700 130. Automatizar identificação e agrupamento. O mesmo branco pode pertencer a cartão, texto sobre botão ou marca. Classificar primeiro por papel, simular diffs e revisar exceções antes de editar.

## Reprodução com Python 3 na raiz do Core

A saída mostra recorte, extensão, fontes, arquivos com utilitários, ocorrências desses utilitários, arquivos com literais, ocorrências desses literais e arquivos com qualquer indicador. Depois exibe frequências e a amostra do piloto.

~~~python
from pathlib import Path
import re,json,collections
root=Path('gestor')
tw=re.compile(r'(?<![\w-])(?:bg|text|border(?:-[xytrblse])?|ring(?:-offset)?|outline|fill|stroke|from|to|via|shadow|divide|placeholder|accent|caret|decoration)-(?:white|black|(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-(?:50|[1-9]00|950))(?![\w-])')
raw=re.compile(r'(?i)(?<![\w-])#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})(?![\w-])|(?:rgba?|hsla?|oklch|oklab)\(')
read=lambda p:p.read_text(encoding='utf-8-sig')
rows=[]
for base in [root,*sorted((root/'modulos').iterdir())]:
    src=base/'resources'/'pt-br'
    if not src.is_dir(): continue
    meta=base/(base.name+'.json')
    pages=json.loads(read(src/'pages.json')) if base==root else (json.loads(read(meta)).get('resources',{}).get('pt-br',{}).get('pages',[]) if meta.exists() else [])
    admin={p['id'] for p in pages if p.get('layout')=='layout-administrativo-tailwind'}
    for f in sorted(src.glob('*/*/*')):
        if f.suffix not in ('.css','.html') or f.stem!=f.parent.name: continue
        kind,key,_=f.relative_to(src).parts
        pilot=(base.name=='admin-categorias' and key in admin) or key in ('layout-administrativo-tailwind','admin-topbar-tailwind','dashboard','dashboard-cards-tailwind')
        s=read(f)
        rows.append((f,kind=='pages' and key in admin,pilot,tw.findall(s),raw.findall(s)))
for name,subset in [('all',rows),('admin',[x for x in rows if x[1]]),('pilot',[x for x in rows if x[2]])]:
    for ext in ['.html','.css']:
        r=[x for x in subset if x[0].suffix==ext]
        print(name,ext,len(r),sum(bool(x[3]) for x in r),sum(len(x[3]) for x in r),sum(bool(x[4]) for x in r),sum(len(x[4]) for x in r),sum(bool(x[3] or x[4]) for x in r))
    print(collections.Counter(v for x in subset for v in x[3]).most_common(6))
for f,a,p,t,c in rows:
    if p: print(f.name,len(t),len(c))
~~~
