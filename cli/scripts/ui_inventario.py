#!/usr/bin/env python3
"""Inventário reproduzível de aparência (REQ-387 / BATCH-397).

Somente leitura por padrão: lê a autoria do repositório (gestor/ e gestor/modulos/*) e nunca escreve em gestor/.
Só grava relatório com --saida <pasta> (ou linha de base com --gravar-base <arquivo>), fora de gestor/.
Não lê dev-environment, .env, vendor, node_modules nem banco. Apenas biblioteca padrão.

Uso rápido:
  python cli/scripts/ui_inventario.py --formato md
  python cli/scripts/ui_inventario.py --saida memory/raw/active/req387
  python cli/scripts/ui_inventario.py --simular
  python cli/scripts/ui_inventario.py --sentinela --base linha-de-base.json   (código 1 se surgir cor literal nova)
"""
import argparse
import colorsys
import difflib
import fnmatch
import hashlib
import json
import os
import re
import subprocess
import sys
from collections import Counter, defaultdict
from pathlib import Path

VERSAO = 2
ASSINATURA = "ui_inventario v2"
RE_MARCA = re.compile(r"(?i)(?<![a-z0-9])(?:logo|marca|brand)(?![a-z])")
ESCOPO_GLOBAL = ("assets", "bibliotecas", "controladores", "gestor")
AQUI = Path(__file__).resolve().parent
EXCECOES_PADRAO = AQUI / "ui_inventario.excecoes.json"

PALETA = "slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose"
UTIL = r"bg|text|border(?:-[xytrblse])?|ring(?:-offset)?|outline|fill|stroke|from|to|via|shadow|divide|placeholder|accent|caret|decoration"
SEMANTICAS = {"red": "erro", "rose": "erro", "green": "sucesso", "emerald": "sucesso", "lime": "sucesso",
              "amber": "aviso", "yellow": "aviso", "orange": "aviso"}

RE_CLASSE = re.compile(
    r"(?<![^\s\"'`>(,{])(?P<pre>(?:[\w\-\[\]&>*.=@%()/]+:)*)(?P<imp>!?)(?P<util>" + UTIL + r")-"
    r"(?P<cor>white|black|(?:" + PALETA + r")-(?:50|[1-9]00|950))(?P<op>/(?:\d{1,3}|\[[\d.]+\]))?(?![\w\-\[(/])")
RE_DIN = re.compile(
    r"(?<![^\s\"'`>(,{])(?:[\w\-\[\]&>*.=@%()/]+:)*(?:" + UTIL + r")-(?:(?:" + PALETA + r")-)?"
    r"(?:\$\{|\{\$|\$\w|@\[\[|\{\{|<\?)")
RE_DIN_FIM = re.compile(
    r"(?<![^\s\"'`>(,{])(?:[\w\-\[\]&>*.=@%()/]+:)*(?:" + UTIL + r")-(?:(?:" + PALETA + r")-)?$")
RE_HEX = re.compile(r"(?i)(?<![\w&/#\-])#(?P<h>[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{4}|[0-9a-f]{3})(?![\w\-])")
RE_FUNC = re.compile(r"(?i)(?<![\w-])(?:rgba?|hsla?|oklch|oklab|hwb|lab|lch)\([^()]*\)")
NOMES_COR = ("aliceblue antiquewhite aqua aquamarine azure beige bisque black blanchedalmond blue blueviolet brown burlywood cadetblue "
             "chartreuse chocolate coral cornflowerblue cornsilk crimson cyan darkblue darkcyan darkgoldenrod darkgray darkgreen darkgrey "
             "darkkhaki darkmagenta darkolivegreen darkorange darkorchid darkred darksalmon darkseagreen darkslateblue darkslategray "
             "darkturquoise darkviolet deeppink deepskyblue dimgray dimgrey dodgerblue firebrick floralwhite forestgreen fuchsia gainsboro "
             "ghostwhite gold goldenrod gray green greenyellow grey honeydew hotpink indianred indigo ivory khaki lavender lavenderblush "
             "lawngreen lemonchiffon lightblue lightcoral lightcyan lightgoldenrodyellow lightgray lightgreen lightgrey lightpink "
             "lightsalmon lightseagreen lightskyblue lightslategray lightsteelblue lightyellow lime limegreen linen magenta maroon "
             "mediumaquamarine mediumblue mediumorchid mediumpurple mediumseagreen mediumslateblue mediumspringgreen mediumturquoise "
             "mediumvioletred midnightblue mintcream mistyrose moccasin navajowhite navy oldlace olive olivedrab orange orangered orchid "
             "palegoldenrod palegreen paleturquoise palevioletred papayawhip peachpuff peru pink plum powderblue purple rebeccapurple red "
             "rosybrown royalblue saddlebrown salmon sandybrown seagreen seashell sienna silver skyblue slateblue slategray snow springgreen "
             "steelblue tan teal thistle tomato turquoise violet wheat white whitesmoke yellow yellowgreen").split()
RE_NOME_COR = re.compile(r"(?i)(?<![\w#.-])(?:" + "|".join(sorted(NOMES_COR, key=len, reverse=True)) + r")(?![\w-])")
RE_PROP_COR = re.compile(r"(?i)^(?:color|background(?:-color|-image)?|background|border(?:-[a-z]+)*|outline(?:-color)?|fill|stroke|"
                         r"box-shadow|text-shadow|caret-color|accent-color|text-decoration(?:-color)?|column-rule(?:-color)?|stop-color|flood-color)$")
RE_DECL = re.compile(r"(?P<p>[\w-]+)\s*:\s*(?P<v>[^;{}]*)")
RE_REGEX_JS = (r"(?:(?<=[(,=:\[!&|?{};])|(?<=return))[ \t]*(?P<re>/(?![/*])(?:\\.|\[(?:\\.|[^\]\\\n])*\]|[^/\\\n\[])+/[a-z]*)")
RE_ARBITRARIA = re.compile(r"\[[^\[\]\s]*\]")
RE_HEX_ARB = re.compile(r"(?i)(?<![A-Za-z0-9&/#\-])#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{4}|[0-9a-f]{3})(?![\w-])")
RE_MANIP = re.compile(r"classList|\.(?:addClass|removeClass|toggleClass|hasClass)\(|\.replace\(|\.concat\(")
RE_MANIP_DECL = re.compile(r"(?:^|[\s(])(?:const|let|var)\s+[\w$]+\s*=|[\w$]+\s*[:=]\s*\[|\[\s*$|\b(?:cor|texto|largura|classe|classes|cls|class)\w*\s*:\s*$")
RE_ATTR = re.compile(r"(?P<n>[\w:@.\-]+)\s*=\s*(?:\"(?P<d>[^\"]*)\"|'(?P<s>[^']*)')")
RE_FALLBACK = re.compile(r"var\(\s*--[\w-]+\s*,\s*(?:[^()]|\([^()]*\))*$")
RE_COMENT_HTML = re.compile(r"<!--.*?-->", re.S)
RE_COMENT_CSS = re.compile(r"/\*.*?\*/", re.S)
RE_STYLE = re.compile(r"(?is)<style\b[^>]*>(.*?)</style>")
RE_SCRIPT = re.compile(r"(?is)<script\b[^>]*>(.*?)</script>")
RE_TOKENS_COD = {
    "js": re.compile(r"//[^\n]*|/\*.*?\*/|" + RE_REGEX_JS + r"|'(?:\\.|[^'\\\n])*'|\"(?:\\.|[^\"\\\n])*\"|`(?:\\.|[^`\\])*`", re.S),
    "php": re.compile(r"//[^\n]*|/\*.*?\*/|#(?!\[)[^\n]*|'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\""
                      r"|<<<['\"]?(?P<h>\w+)['\"]?\r?\n.*?\r?\n[ \t]*(?P=h)\b", re.S),
}
RE_PHP_TAG = re.compile(r"<\?(?:php|=)?(.*?)(?:\?>|\Z)", re.S)
RE_SELETOR_FN = re.compile(r"(?:querySelector(?:All)?|getElementById|closest|matches|\$|jQuery|\.find|\.is|\.not|\.on|\.off|"
                           r"\.hasClass|\.trigger|\.filter|\.children|\.siblings|location\.hash|href|url)\s*\(?\s*[=:]?\s*$")
RE_ANCORA_ANTES = re.compile(r"""(?:(?<![\w-])(?:href|id|for|target|toggle|selector|data-[\w-]+|aria-[\w-]+)\s*=\s*["']?|url\(\s*["']?)$""")
RE_CONTEXTO_COR = re.compile(r"(?i)colou?r|background|\bbg\b|fill|stroke|border|shadow|outline|style|gradient|accent|caret|"
                             r"theme|paleta|borda|fundo|\bcor\b|bgcolor")
RE_DADO = re.compile(r"(?i)chart|gr[aá]fico|series|sparkline|heatmap")
SVG_ATTRS = {"fill", "stroke", "stop-color", "flood-color", "lighting-color", "color", "bgcolor", "bordercolor"}
RE_LANG = re.compile(r"^[a-z]{2}(?:-[a-z]{2})?$")
LIBS_TERCEIROS = {"PHPMailer", "SimpleImage", "fpdf184", "vendor", "node_modules"}
ASSETS_PROPRIOS = ("global", "interface", "interface-v2", "dashboard", "configuracao", "widgets")
TIER1 = ("admin-atualizacoes", "admin-environment", "admin-cron", "variables")
TIER2 = ("admin-comunicacao", "admin-arquivos")

# Tokens do contrato (calibrados no commit 5b49d12a). Chaves: (grupo, cor) -> token.
MAPA_CLASSE = {
    ("bg", "white"): "superficie", ("bg", "slate-50"): "pg-superficie-2", ("bg", "slate-100"): "pg-superficie-3",
    ("bg", "sky-600"): "pg-acao", ("bg", "sky-700"): "pg-acao-escuro", ("bg", "sky-50"): "pg-selecao",
    ("text", "slate-900"): "pg-tx-forte", ("text", "slate-800"): "pg-tx", ("text", "slate-700"): "pg-tx-medio",
    ("text", "slate-600"): "pg-tx-2", ("text", "slate-500"): "pg-tx-3", ("text", "slate-400"): "pg-tx-4",
    ("borda", "slate-100"): "pg-borda-suave", ("borda", "slate-200"): "pg-borda-base",
    ("borda", "slate-300"): "pg-borda-forte", ("borda", "sky-200"): "pg-acao-borda",
    ("foco", "sky-600"): "foco", ("accent", "sky-600"): "pg-acao",
}
MAPA_CAMPO = {("borda", "slate-300"): "pg-campo-borda", ("borda", "slate-200"): "pg-campo-borda-suave"}
MAPA_CSS = {
    "texto": {"0f172a": "tx-forte", "1e293b": "tx", "334155": "tx-medio", "475569": "tx-2", "64748b": "tx-3",
              "94a3b8": "tx-4", "0284c7": "acao-painel", "0369a1": "acao-painel-escuro"},
    "superficie": {"ffffff": "superficie", "f8fafc": "superficie-2", "f1f5f9": "superficie-3", "f0f9ff": "selecao",
                   "0284c7": "acao-painel"},
    "borda": {"e2e8f0": "borda-base", "cbd5e1": "borda-forte", "f1f5f9": "borda-suave", "0284c7": "acao-painel"},
    "foco": {"0284c7": "acao-painel"},
}


# ---------------------------------------------------------------- utilidades
def norm(p):
    return str(p).replace("\\", "/")


def ler(path):
    dados = Path(path).read_bytes()
    return dados, dados.decode("utf-8-sig", errors="replace")


def mascarar(texto, rx):
    """Troca comentários por espaços (preserva quebras e deslocamentos)."""
    return rx.sub(lambda m: re.sub(r"[^\n]", " ", m.group(0)), texto)


def linha_coluna(texto, off):
    linha = texto.count("\n", 0, off) + 1
    ini = texto.rfind("\n", 0, off) + 1
    return linha, off - ini + 1


def hex6(h):
    h = h.lower()
    if len(h) in (3, 4):
        h = "".join(c * 2 for c in h)
    return h[:6] if len(h) == 6 else h


def rgb_de(valor):
    v = valor.lower()
    if v.startswith("#"):
        h = hex6(v[1:])
        return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))
    m = re.match(r"rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)", v)
    return tuple(int(x) for x in m.groups()) if m else None


def semantica_de(valor):
    rgb = rgb_de(valor)
    if not rgb:
        return None
    h, l, s = colorsys.rgb_to_hls(*(c / 255 for c in rgb))
    if s < .4 or l < .15 or l > .97:
        return None
    h *= 360
    if h >= 345 or h <= 15:
        return "erro"
    if 90 <= h <= 160:
        return "sucesso"
    if 30 <= h <= 60:
        return "aviso"
    return None


# ---------------------------------------------------------------- detecção bruta
def hit(off, valor, kind, ctx, **extra):
    d = {"off": off, "valor": valor, "kind": kind, "ctx": ctx}
    d.update(extra)
    return d


def hits_classes(conteudo, base, ctx, tag=None):
    out = []
    for m in RE_CLASSE.finditer(conteudo):
        pre = [p for p in m.group("pre").split(":") if p]
        out.append(hit(base + m.start(), m.group(0), "classe", ctx, pre=pre, imp=m.group("imp"), util=m.group("util"),
                       cor=m.group("cor"), op=m.group("op") or "", classctx=conteudo, tag=tag))
    for m in RE_DIN.finditer(conteudo):
        out.append(hit(base + m.start(), m.group(0), "dinamica", ctx))
    for g in RE_ARBITRARIA.finditer(conteudo):
        for h in list(RE_HEX_ARB.finditer(g.group(0))) + list(RE_FUNC.finditer(g.group(0))):
            out.append(hit(base + g.start() + h.start(), h.group(0), "hex" if h.group(0)[0] == "#" else "func", "classe-arbitraria"))
    return out


def _bloco(m, ini):
    a = max(m.rfind("{", 0, ini), m.rfind("}", 0, ini))
    b = m.find("}", ini)
    seletor = m[max(m.rfind("}", 0, a) + 1, 0):a] if a >= 0 and m[a] == "{" else ""
    return seletor, m[a + 1:b if b >= 0 else len(m)]


def hits_css(texto, base=0, ctx="css"):
    m = mascarar(texto, RE_COMENT_CSS)
    out = []
    for rx, kind in ((RE_HEX, "hex"), (RE_FUNC, "func")):
        for h in rx.finditer(m):
            ini = h.start()
            prox = re.search(r"[{;}]", m[h.end():])
            if prox and prox.group() == "{":
                continue  # seletor (#id, #abc {)
            if re.search(r"url\(\s*[\"']?$", m[max(0, h.start() - 12):h.start()]):
                continue  # referência SVG url(#id)
            decl = re.split(r"[;{}]", m[max(0, ini - 400):ini])[-1]
            pm = re.match(r"\s*([\w-]+)\s*:", decl)
            prop = pm.group(1).lower() if pm else ""
            estado = ""
            if prop.startswith(("--c2fc-", "--c2f-")):
                estado = "token"
            elif RE_FALLBACK.search(decl):
                estado = "fallback"
            seletor, bloco = _bloco(m, ini)
            out.append(hit(base + ini, h.group(0).strip(), kind, ctx, prop=prop, estado=estado, seletor=seletor.strip(), bloco=bloco))
    out += hits_nomeadas(m, base, ctx)
    for ap in re.finditer(r"@apply\s+[^;}]*", m):
        for d in hits_classes(ap.group(0), base + ap.start(), "css"):
            out.append(d)
    return out


def hits_nomeadas(m, base, ctx):
    """Nomes de cor (red, white...) como valor de propriedade de cor, fora de var()/url()."""
    out = []
    for d in RE_DECL.finditer(m):
        prop = d.group("p").lower()
        if not RE_PROP_COR.match(prop) or prop.startswith("--"):
            continue
        prox = re.search(r"[{;}]", m[d.end("v"):d.end("v") + 1])
        if prox and prox.group() == "{":
            continue
        v = d.group("v")
        for n in RE_NOME_COR.finditer(v):
            antes = v[:n.start()]
            if antes.count("(") > antes.count(")") and not RE_FALLBACK.search(antes):
                continue  # dentro de url() ou outra função
            estado = "fallback" if RE_FALLBACK.search(antes) else ""
            out.append(hit(base + d.start("v") + n.start(), n.group(0), "nome", ctx, prop=prop, estado=estado, seletor="", bloco=""))
    return out


def hits_html(texto, base=0):
    m = mascarar(texto, RE_COMENT_HTML)
    out, ocupado = [], list(m)
    for rx, fn in ((RE_STYLE, lambda c, o: hits_css(c, o, "css")), (RE_SCRIPT, lambda c, o: hits_codigo(c, "js", o))):
        for b in rx.finditer(m):
            out += fn(b.group(1), base + b.start(1))
            for i in range(b.start(), b.end()):
                if ocupado[i] != "\n":
                    ocupado[i] = " "
    livre = "".join(ocupado)
    for a in RE_ATTR.finditer(livre):
        nome = a.group("n").lower()
        grp = "d" if a.group("d") is not None else "s"
        val, ini = a.group(grp), base + a.start(grp)
        if nome == "style":
            out += hits_css(val, ini, "style")
            continue
        tag = re.findall(r"<([a-zA-Z][\w-]*)", livre[max(0, a.start() - 800):a.start()])
        out += hits_classes(val, ini, "class" if nome == "class" else "atributo", tag[-1].lower() if tag else None)
        if nome in SVG_ATTRS:
            for h in list(RE_HEX.finditer(val)) + list(RE_FUNC.finditer(val)):
                out.append(hit(ini + h.start(), h.group(0), "hex" if h.group(0)[0] == "#" else "func", "svg"))
        if nome in SVG_ATTRS:
            for n in RE_NOME_COR.finditer(val):
                out.append(hit(ini + n.start(), n.group(0), "nome", "svg", prop=nome))
    return out


def hits_codigo(texto, lang, base=0):
    out = []
    for t in RE_TOKENS_COD[lang].finditer(texto):
        tok = t.group(0)
        if lang == "js" and t.group("re"):
            continue  # literal de regex
        if tok.lstrip()[:1] in "/#" and not tok.startswith("<<<"):
            continue  # comentário
        if tok.startswith("<<<"):
            ini, conteudo = t.start(), tok[tok.index("\n") + 1:]
            ini += tok.index("\n") + 1
        else:
            ini, conteudo = t.start() + 1, tok[1:-1]
        antes = texto[max(0, t.start() - 40):t.start()]
        for d in hits_classes(conteudo, base + ini, "string", None):
            if lang == "js" and d["kind"] == "classe":
                loc = ini + (d["off"] - base - ini)
                stmt = re.split(r"[;{}]", texto[max(0, loc - 400):loc])[-1]
                fim = texto.find("\n", loc)
                d["manip"] = bool(RE_MANIP.search(stmt + texto[loc:fim if fim >= 0 else len(texto)]) or ("<" not in conteudo and RE_MANIP_DECL.search(stmt)))
            out.append(d)
        if RE_DIN_FIM.search(conteudo) and texto[t.end():t.end() + 8].lstrip()[:1] in (".", "+"):
            m = RE_DIN_FIM.search(conteudo)
            out.append(hit(base + ini + m.start(), m.group(0) + " ...", "dinamica", "string"))
        ctx_linha = texto[texto.rfind("\n", 0, t.start()) + 1:texto.find("\n", t.end()) if "\n" in texto[t.end():] else len(texto)]
        if re.search(r"[\w-]+\s*:\s*[^;]*", conteudo) and ":" in conteudo:
            for n in hits_nomeadas(conteudo, base + ini, "string"):
                out.append(n)
        for h in list(RE_HEX.finditer(conteudo)) + list(RE_FUNC.finditer(conteudo)):
            valor = h.group(0)
            if RE_SELETOR_FN.search(antes) and h.start() == 0:
                continue
            if RE_ANCORA_ANTES.search(conteudo[max(0, h.start() - 25):h.start()]):
                continue
            if valor[0] == "#" and len(valor) in (4, 5):  # 3 ou 4 dígitos: exige contexto de cor
                linha = texto[texto.rfind("\n", 0, t.start()) + 1:t.end()]
                if not RE_CONTEXTO_COR.search(linha + conteudo[:h.start()]):
                    continue
            out.append(hit(base + ini + h.start(), valor, "hex" if valor[0] == "#" else "func", "string",
                           prop=_prop_codigo(conteudo[:h.start()], ctx_linha), linha_src=ctx_linha[:200]))
    return out


def _prop_codigo(antes, linha):
    m = re.findall(r"([\w-]+)\s*[:=]\s*[^;:=]*$", antes)
    return (m[-1].lower() if m else "")


def hits_arquivo(texto, tipo):
    if tipo == "html":
        return hits_html(texto)
    if tipo == "css":
        return hits_css(texto)
    out = []
    if tipo == "js":
        return hits_codigo(texto, "js")
    pos = 0
    for t in RE_PHP_TAG.finditer(texto):
        if t.start() > pos:
            out += hits_html(texto[pos:t.start()], pos)
        out += hits_codigo(t.group(1), "php", t.start(1))
        pos = t.end()
    if pos < len(texto):
        out += hits_html(texto[pos:], pos)
    return out


def contar_bruto(texto):
    """Contagem simples para derivados (nunca candidatos)."""
    return len(RE_CLASSE.findall(texto)), len(RE_HEX.findall(texto)) + len(RE_FUNC.findall(texto))


# ---------------------------------------------------------------- descoberta
class Fonte:
    def __init__(self, rel, procedencia, modulo, tipo=None, id=None, idioma=None, arquivo_tipo=None):
        self.rel, self.procedencia, self.modulo = rel, procedencia, modulo
        self.tipo, self.id, self.idioma, self.arquivo_tipo = tipo, id, idioma, arquivo_tipo

    @property
    def chave(self):
        return "/".join(str(x) for x in (self.idioma, self.modulo, self.tipo, self.id)) if self.id else None


def _ext(nome):
    n = nome.lower()
    if n.endswith((".min.js", ".min.css", ".precompiled.css")):
        return "derivado"
    for e, t in ((".html", "html"), (".css", "css"), (".js", "js"), (".php", "php")):
        if n.endswith(e):
            return t
    return None


def _listar(pasta, ignorar=()):
    if not pasta.is_dir():
        return
    for dp, dn, fn in os.walk(pasta):
        dn[:] = sorted(d for d in dn if d not in ignorar and d not in LIBS_TERCEIROS)
        for f in sorted(fn):
            yield Path(dp) / f


def descobrir(raiz):
    """Devolve (fontes, derivados). Só gestor/ e gestor/modulos/*."""
    g = raiz / "gestor"
    fontes, derivados = [], []

    def rel(p):
        return norm(p.relative_to(raiz))

    bases = [("gestor", g)]
    if (g / "modulos").is_dir():
        bases += [(m.name, m) for m in sorted((g / "modulos").iterdir()) if m.is_dir()]
    for nome, base in bases:
        res = base / "resources"
        if res.is_dir():
            for f in _listar(res):
                partes = f.relative_to(res).parts
                tipo_a = _ext(f.name)
                if tipo_a == "derivado":
                    derivados.append(rel(f))
                    continue
                if tipo_a is None:
                    continue
                if RE_LANG.match(partes[0]) and len(partes) == 4 and f.stem == partes[2]:
                    arq = {"html": "autoria-html", "css": "autoria-css", "js": "consumidor-js", "php": "consumidor-php"}[tipo_a]
                    fontes.append(Fonte(rel(f), arq, nome, partes[1], partes[2], partes[0], tipo_a))
                elif partes[0] == "themes" and tipo_a == "css":
                    fontes.append(Fonte(rel(f), "autoria-css", nome, "themes", partes[-1][:-4], "raiz", tipo_a))
        if nome != "gestor":
            for f in _listar(base, ignorar=("resources",)):
                t = _ext(f.name)
                if t in ("js", "php"):
                    fontes.append(Fonte(rel(f), "consumidor-" + t, nome, arquivo_tipo=t))
                elif t == "derivado":
                    derivados.append(rel(f))
    for f in sorted(g.glob("*.php")):
        fontes.append(Fonte(rel(f), "consumidor-php", "gestor", arquivo_tipo="php"))
    for sub in ("bibliotecas", "controladores"):
        for f in _listar(g / sub):
            if _ext(f.name) == "php":
                fontes.append(Fonte(rel(f), "consumidor-php", sub, arquivo_tipo="php"))
    for sub in ASSETS_PROPRIOS:
        for f in _listar(g / "assets" / sub):
            t = _ext(f.name)
            if t == "css":
                fontes.append(Fonte(rel(f), "css-compartilhado", "assets", arquivo_tipo="css"))
            elif t == "js":
                fontes.append(Fonte(rel(f), "consumidor-js", "assets", arquivo_tipo="js"))
            elif t == "derivado":
                derivados.append(rel(f))
    for f in _listar(g / "db" / "data"):
        if f.suffix.lower() == ".json":
            derivados.append(rel(f))
    permitidos = arquivos_git(raiz)
    if permitidos is not None:
        fontes = [fo for fo in fontes if fo.rel in permitidos]
        derivados = [d for d in derivados if d in permitidos]
    vistos, unicas = set(), []
    for fo in fontes:
        if fo.rel not in vistos:
            vistos.add(fo.rel)
            unicas.append(fo)
    return sorted(unicas, key=lambda x: x.rel), sorted(set(derivados))


def arquivos_git(raiz):
    """Arquivos rastreados ou não ignorados pelo Git (None sem Git): lixo local ignorado não entra no inventário."""
    try:
        r = subprocess.run(["git", "-C", str(raiz), "ls-files", "-co", "--exclude-standard", "-z", "--", "gestor"],
                           capture_output=True, timeout=60)
    except (OSError, subprocess.SubprocessError):
        return None
    if r.returncode != 0:
        return None
    return {x.decode("utf-8", "replace") for x in r.stdout.split(b"\0") if x}


def ler_json(path):
    try:
        return json.loads(Path(path).read_bytes().decode("utf-8-sig", errors="replace"))
    except (OSError, ValueError):
        return None


def metadados(raiz):
    """Páginas (rota, layout, dependências) e ids de componentes por idioma."""
    g = raiz / "gestor"
    paginas, componentes = [], defaultdict(set)
    fontes = [("gestor", g / "resources")] + [(m.name, m / "resources") for m in sorted((g / "modulos").glob("*")) if m.is_dir()]
    for nome, _ in fontes:
        base = g if nome == "gestor" else g / "modulos" / nome
        for lang_dir in sorted((base / "resources").glob("*")) if (base / "resources").is_dir() else []:
            if not RE_LANG.match(lang_dir.name):
                continue
            lang = lang_dir.name
            if nome == "gestor":
                pgs, cps = ler_json(lang_dir / "pages.json") or [], ler_json(lang_dir / "components.json") or []
            else:
                mod = ler_json(base / (nome + ".json")) or {}
                r = (mod.get("resources") or {}).get(lang) or {}
                pgs, cps = r.get("pages") or [], r.get("components") or []
            for p in pgs:
                if isinstance(p, dict) and p.get("id"):
                    paginas.append({"idioma": lang, "modulo": nome, "id": p["id"], "layout": p.get("layout", ""),
                                    "rota": "/" + str(p.get("path", "")).lstrip("/"), "tipo": p.get("type", ""),
                                    "deps": sorted("%s:%s" % (d.get("type"), d.get("id")) for d in p.get("tailwind_dependencies") or [] if isinstance(d, dict))})
            for c in cps:
                if isinstance(c, dict) and c.get("id"):
                    componentes[lang].add(c["id"])
    return paginas, componentes


# ---------------------------------------------------------------- exceções
def carregar_excecoes(caminho):
    dados = ler_json(caminho)
    if dados is None:
        raise SystemExit("exceções inválidas ou ausentes: %s" % caminho)
    lista = dados.get("excecoes", [])
    for e in lista:
        if not e.get("arquivo") or not str(e.get("motivo", "")).strip():
            raise SystemExit("exceção sem arquivo ou sem motivo obrigatório: %s" % json.dumps(e, ensure_ascii=False))
        if e.get("classificacao") not in ("marca", "semantico", "autoral", "dado", "estrutural", "adiado"):
            raise SystemExit("classificação de exceção inválida: %s" % e.get("classificacao"))
    return lista


def excecao_para(excecoes, rel, valor, linha_src=""):
    for e in excecoes:
        if fnmatch.fnmatchcase(rel, e["arquivo"]) and (not e.get("valor") or e["valor"].lower() == valor.lower()) \
                and (not e.get("linha") or re.search(e["linha"], linha_src)):
            return e
    return None


# ---------------------------------------------------------------- classificação
def grupo_util(util):
    if util.startswith("border") or util == "divide":
        return "borda"
    if util in ("ring", "outline"):
        return "foco"
    return util


PAPEL_GRUPO = {"bg": "superficie", "text": "texto", "borda": "borda", "foco": "foco", "shadow": "sombra",
               "fill": "icone", "stroke": "icone", "placeholder": "campo", "accent": "acao", "caret": "campo",
               "from": "gradiente", "to": "gradiente", "via": "gradiente", "decoration": "texto", "ring-offset": "foco"}


def papel_do_token(tok):
    base = tok.replace("pg-", "")
    for pref, papel in (("tx-forte", "texto"), ("tx-medio", "texto"), ("tx-2", "texto-secundario"), ("tx-3", "texto-secundario"),
                        ("tx-4", "texto-secundario"), ("tx", "texto"), ("superficie", "superficie"), ("borda", "borda"),
                        ("campo", "campo"), ("acao", "acao"), ("foco", "foco"), ("sobreposicao", "sobreposicao"),
                        ("selecao", "superficie")):
        if base.startswith(pref):
            return papel
    return "desconhecido"


def classificar_classe(h):
    grupo, cor, pre = grupo_util(h["util"]), h["cor"], h["pre"]
    ctx = h["classctx"]
    papel = PAPEL_GRUPO.get(grupo, "desconhecido")
    if grupo == "bg" and re.match(r"(?:slate|gray|zinc)-(?:[789]00|950)$", cor):
        papel = "lateral-ou-sobreposicao"
    if grupo == "text" and cor in ("white", "black"):
        papel = "texto-sobre-acao-ou-marca"
    familia = cor.split("-")[0]
    if familia in SEMANTICAS:
        return "semantico", SEMANTICAS[familia], None, "família %s (%s)" % (familia, SEMANTICAS[familia])
    if "dark" in pre:
        return "ambiguo", papel, None, "variante dark: o tema já cobre o escuro"
    if familia == "sky" and "bg-sky-50" in ctx and re.search(r"border-sky-[23]00|text-sky-[6789]00", ctx):
        return "semantico", "info", None, "aviso ou selo informativo (fundo sky-50 com texto ou borda sky)"
    if h.get("tag") == "iframe" and cor in ("white", "slate-50"):
        return "autoral", "superficie", None, "fundo da prévia de conteúdo do autor (iframe)"
    escuro = re.search(r"(?<![\w:-])(?:bg-(?:slate|gray|zinc)-[789]00|bg-black|bg-sky-[67]00)(?![\w-])", ctx)
    if escuro and grupo in ("text", "borda") and cor != "sky-600":
        return "ambiguo", papel, None, "no mesmo elemento há fundo escuro/ação; pode ser lateral ou texto sobre ação"
    campo = h.get("tag") in ("input", "select", "textarea")
    if grupo == "bg" and cor == "white" and campo:
        return "ambiguo", "campo", None, "fundo de campo (--c2fc-pg-campo-bg)"
    if grupo == "bg" and re.match(r"slate-900$", cor) and h["op"] and re.search(r"fixed|inset-0", ctx + ":".join(pre)):
        return "tema", "sobreposicao", "pg-sobreposicao", ""
    if campo and (grupo, cor) in MAPA_CAMPO:
        tok = MAPA_CAMPO[(grupo, cor)]
        return "tema", "campo", tok, ""
    if (grupo, cor) in MAPA_CLASSE:
        tok = MAPA_CLASSE[(grupo, cor)]
        return "tema", papel_do_token(tok), tok, ""
    if grupo == "ring-offset":
        return "ambiguo", papel, None, "ring-offset acompanha o fundo da página"
    motivo = "sem mapa no contrato" if familia in ("slate", "white") or cor == "white" else "família %s fora do contrato" % familia
    if cor in ("white", "black") and grupo == "text":
        motivo = "branco/preto de texto: pode ser texto sobre ação, lateral ou marca"
    return "ambiguo", papel, None, motivo


def classificar_css(h):
    prop, valor = h["prop"], h["valor"]
    if prop in ("color", "caret-color", "text-decoration-color", "column-rule-color") or prop.endswith("-color") and prop.startswith(("text", "caret")):
        grupo = "texto"
    elif prop.startswith("background"):
        grupo = "superficie"
    elif prop.startswith("border"):
        grupo = "borda"
    elif prop.startswith("outline"):
        grupo = "foco"
    elif prop in ("fill", "stroke"):
        grupo = "icone"
    elif "shadow" in prop:
        grupo = "sombra"
    else:
        grupo = "desconhecido"
    papel = {"texto": "texto", "superficie": "superficie", "borda": "borda", "foco": "foco"}.get(grupo, grupo)
    bloco = h.get("bloco", "").lower()
    if h["kind"] == "hex" and sum(c in bloco for c in ("#f0f9ff", "#bae6fd", "#075985", "#e0f2fe")) >= 2:
        return "semantico", "info", None, "aviso informativo (fundo, borda ou texto sky na mesma regra)"
    if h["kind"] == "hex" and grupo == "superficie" and hex6(valor[1:]) == "ffffff" and re.search(r"chave|knob|thumb|handle|::?(?:after|before)", h.get("seletor", "")):
        return "ambiguo", "controle-sobre-acao", None, "peça branca de um controle sobre a ação (botão da chave)"
    if h["kind"] == "hex" and grupo in MAPA_CSS and len(valor) in (4, 7):
        tok = MAPA_CSS[grupo].get(hex6(valor[1:]))
        if tok:
            return "tema", papel_do_token(tok), tok, ""
    sem = semantica_de(valor) if h["kind"] in ("hex", "func") else None
    if sem:
        return "semantico", sem, None, "matiz de %s" % sem
    if h["kind"] == "func":
        return "ambiguo", papel, None, "função de cor (transparência)"
    if h["kind"] == "nome":
        return "ambiguo", papel, None, "palavra-chave de cor"
    return "ambiguo", papel, None, "valor sem mapa no contrato"


def classificar_outro(h):
    prop = h.get("prop", "")
    papel = {"color": "texto", "background": "superficie", "background-color": "superficie", "fill": "icone",
             "stroke": "icone"}.get(prop, "desconhecido")
    if prop.startswith("border"):
        papel = "borda"
    sem = semantica_de(h["valor"])
    if sem:
        return "semantico", sem, None, "matiz de %s" % sem
    return "ambiguo", papel, None, "cor literal em %s" % h["ctx"]


# ---------------------------------------------------------------- tokens oficiais
CONTROLES = "gestor/assets/interface/controles.css"


def tokens_oficiais(raiz):
    """Nomes --c2fc-* definidos em :root no controles.css: a reserva deles nunca aparece. A de --c2fc-pg-t-*, que só existe com tema ativo, é a cor do Original: conta."""
    caminho = raiz / CONTROLES
    if not caminho.is_file():
        return set()
    css = mascarar(ler(caminho)[1], RE_COMENT_CSS)
    return {n for b in re.finditer(r"(?m)^:root\s*\{([^}]*)\}", css) for n in re.findall(r"(--c2fc-[\w-]+)\s*:", b.group(1))}


def reserva_oficial(texto, off, oficiais):
    """A cor em `off` está no valor de reserva de um token oficial, em qualquer nível: var(--c2fc-x, #fff)."""
    antes = re.split(r"[;{}<>\"'`]", re.sub(r"/\*.*?\*/", "", texto[max(0, off - 400):off], flags=re.S))[-1]
    abertos = []
    for m in re.finditer(r"\(|\)", antes):
        if m.group() == "(":
            abertos.append(m.start())
        elif abertos:
            abertos.pop()
    for i in abertos:
        v = re.match(r"\(\s*(--[\w-]+)\s*,", antes[i:])
        if v and antes[:i].endswith("var") and v.group(1) in oficiais:
            return True
    return False


# ---------------------------------------------------------------- análise principal
def analisar(raiz, excecoes, filtro_modulo=None):
    fontes, derivados = descobrir(raiz)
    paginas, componentes = metadados(raiz)
    achados, hashes, arquivos = [], [], []
    classes_consumidor, alternadas, brutos = set(), {}, []
    oficiais = tokens_oficiais(raiz)
    for fo in fontes:
        dados, texto = ler(raiz / fo.rel)
        hashes.append((fo.rel, hashlib.sha256(dados).hexdigest()))
        arquivos.append(fo)
        for h in hits_arquivo(texto, fo.arquivo_tipo):
            brutos.append((fo, texto, h))
            if h["kind"] != "classe":
                continue
            if fo.procedencia.startswith("consumidor"):
                classes_consumidor.add("%s-%s" % (h["util"], h["cor"]))
            if h.get("manip"):
                loc = (fo.rel, linha_coluna(texto, h["off"])[0])
                chave = (h["valor"], fo.modulo if fo.arquivo_tipo == "js" else fo.rel)
                if chave not in alternadas or loc < alternadas[chave]:
                    alternadas[chave] = loc
    for fo, texto, h in brutos:
        linha, coluna = linha_coluna(texto, h["off"])
        valor = h["valor"]
        ini_l = texto.rfind("\n", 0, h["off"]) + 1
        fim_l = texto.find("\n", h["off"])
        linha_src = texto[ini_l:fim_l if fim_l >= 0 else len(texto)]
        e = excecao_para(excecoes, fo.rel, valor, linha_src)
        estado = h.get("estado", "")
        if h["kind"] == "classe":
            cls, papel, tok, nota = classificar_classe(h)
            variantes = h["pre"]
        elif h["kind"] == "dinamica":
            cls, papel, tok, nota, variantes = "ambiguo", "desconhecido", None, "classe montada por concatenação", []
        elif h["ctx"] in ("css", "style"):
            cls, papel, tok, nota = classificar_css(h)
            variantes = []
        else:
            cls, papel, tok, nota = classificar_outro(h)
            variantes = []
        alt = None
        if fo.tipo in ("templates",) or fo.id == "layout-emails":
            cls, nota, tok = "autoral", "conteúdo do usuário/e-mail", None
        elif RE_MARCA.search(Path(fo.rel).name):
            cls, nota, tok = "marca", "arquivo de marca", None
        elif RE_DADO.search(linha_src) and cls != "tema" and h["kind"] != "classe":
            cls, papel, tok, nota = "dado", "dado", None, "contexto de gráfico/série"
        elif cls == "tema" and h["kind"] == "classe" and fo.procedencia.startswith("autoria"):
            mods = [fo.modulo] + [m for m in ESCOPO_GLOBAL if m != fo.modulo]
            if fo.modulo == "gestor":  # componentes do Core são usados por qualquer módulo
                mods += sorted({m for (_, m) in alternadas} - set(mods))
            alt = next((alternadas[(valor, m)] for m in mods + [fo.rel] if (valor, m) in alternadas), None)
            if alt:
                cls, tok, nota = "ambiguo", None, "classe alternada por JS (%s:%d); trocar só com o JS" % alt
        if e:
            cls, tok, nota = e["classificacao"], None, "exceção: " + e["motivo"]
        if estado:
            cls, tok, nota = "estado-" + estado, None, {"fallback": "reserva dentro de var(--...)", "token": "definição de token --c2fc-*"}[estado]
        a = {"arquivo": fo.rel, "linha": linha, "coluna": coluna, "valor": valor, "kind": h["kind"],
             "procedencia": fo.procedencia, "modulo": fo.modulo, "tipo_recurso": fo.tipo, "id": fo.id,
             "idioma": fo.idioma, "contexto": h["ctx"], "variantes": variantes, "papel": papel,
             "classificacao": cls, "dinamica": h["kind"] == "dinamica", "token": tok, "nota": nota,
             "excecao": bool(e)}
        if alt:
            a["alternada_por_js"] = "%s:%d" % alt
        if tok and h["kind"] == "classe":
            a["exige_citacao"] = "%s-%s" % (h["util"], h["cor"]) in classes_consumidor
        a["_off"], a["_fim"] = h["off"], h["off"] + len(valor)
        a["_h"] = h
        a["_oficial"] = fo.rel == CONTROLES or h["prop"] in oficiais if estado == "token" else reserva_oficial(texto, h["off"], oficiais)
        achados.append(a)
    achados.sort(key=lambda a: (a["arquivo"], a["linha"], a["coluna"], a["valor"]))
    der = {"arquivos": 0, "classes": 0, "literais": 0}
    for rel in derivados:
        dados, texto = ler(raiz / rel)
        hashes.append((rel, hashlib.sha256(dados).hexdigest()))
        c, l = contar_bruto(texto)
        der["arquivos"] += 1
        der["classes"] += c
        der["literais"] += l
    hashes.sort()
    h = hashlib.sha256()
    for rel, sha in hashes:
        h.update(("%s\0%s\n" % (rel, sha)).encode())
    return {"fontes": arquivos, "achados": achados, "derivados": der, "hash": h.hexdigest(),
            "paginas": paginas, "componentes": componentes, "n_arquivos": len(hashes)}


# ---------------------------------------------------------------- rotas, layouts, divergência
def layouts_info(raiz, fontes, paginas):
    info = {}
    for fo in fontes:
        if fo.tipo == "layouts" and fo.arquivo_tipo == "html":
            texto = ler(raiz / fo.rel)[1]
            info.setdefault(fo.id, {"adere": False})["adere"] |= "data-c2f-aparencias" in texto
    por_layout = defaultdict(lambda: Counter())
    for p in paginas:
        por_layout[p["layout"]][p["tipo"] or "?"] += 1
    saida = {}
    for lid in sorted(set(info) | set(por_layout)):
        adere = info.get(lid, {}).get("adere", False)
        if adere:
            cat = "administrativo-com-temas"
        elif "administrativo" in lid:
            cat = "administrativo-legado"
        elif re.search(r"iframe|embed", lid):
            cat = "iframe"
        elif "email" in lid:
            cat = "email"
        elif "impressao" in lid:
            cat = "impressao"
        else:
            cat = "publico-ou-compartilhado"
        saida[lid] = {"adere": adere, "categoria": cat, "paginas_por_tipo": dict(sorted(por_layout[lid].items()))}
    return saida


def rotas_por_recurso(paginas, fontes, raiz):
    """Devolve (declaradas, citadas, citadas_pagina).

    declaradas/citadas: (idioma, tipo, id) -> {(rota, layout)}. citadas_pagina: (idioma, modulo, página) -> ids de
    componentes citados literalmente no HTML da página ou no PHP/JS do módulo (fora os declarados)."""
    declaradas, citadas = defaultdict(set), defaultdict(set)
    ids_comp = defaultdict(set)
    for fo in fontes:
        if fo.tipo == "components":
            ids_comp[fo.idioma].add(fo.id)
    pag_mod = defaultdict(list)
    for p in paginas:
        pag_mod[(p["idioma"], p["modulo"])].append(p)
        par = (p["rota"], p["layout"])
        declaradas[(p["idioma"], "pages", p["id"])].add(par)
        declaradas[(p["idioma"], "layouts", p["layout"])].add(par)
        for d in p["deps"]:
            t, _, i = d.partition(":")
            declaradas[(p["idioma"], t, i)].add(par)
    cit_pag = defaultdict(set)
    cache = {}
    for fo in fontes:
        if fo.arquivo_tipo not in ("html", "php", "js") or fo.tipo in ("components", "layouts") or fo.procedencia == "css-compartilhado":
            continue
        if fo.rel not in cache:
            cache[fo.rel] = ler(raiz / fo.rel)[1]
        tokens = set(re.findall(r"[\w-]+-[\w-]+", cache[fo.rel]))
        for lang, ids in ids_comp.items():
            achados_ids = sorted(ids & tokens)
            if not achados_ids:
                continue
            alvo = pag_mod.get((lang, fo.modulo), [])
            if fo.tipo == "pages":
                alvo = [p for p in alvo if p["id"] == fo.id]
            for p in alvo:
                for cid in achados_ids:
                    if "components:%s" % cid not in p["deps"]:
                        cit_pag[(lang, fo.modulo, p["id"])].add(cid)
                        citadas[(lang, "components", cid)].add((p["rota"], p["layout"]))
    return dict(declaradas), dict(citadas), dict(cit_pag)


def divergencia(achados):
    por = defaultdict(lambda: defaultdict(Counter))
    for a in achados:
        if a["idioma"] in ("pt-br", "en") and a["classificacao"] in ("tema", "ambiguo"):
            por[(a["modulo"], a["tipo_recurso"], a["id"])][a["idioma"]][a["valor"]] += 1
    out = []
    for k in sorted(por):
        pt, en = por[k].get("pt-br"), por[k].get("en")
        if pt is None or en is None or pt != en:
            out.append({"modulo": k[0], "tipo": k[1], "id": k[2], "pt-br": sum(pt.values()) if pt else None,
                        "en": sum(en.values()) if en else None})
    return out


# ---------------------------------------------------------------- relatório
def publicar(a):
    """Campos vazios, falsos ou nulos são omitidos para manter o JSON compacto."""
    return {k: v for k, v in a.items() if not k.startswith("_") and v not in (None, "", [], False)}


CAMPOS_ARQ = ("procedencia", "modulo", "tipo_recurso", "id", "idioma", "recurso", "rotas_n")


def agrupar(achados):
    """Um bloco por arquivo; cada achado traz só o que varia."""
    out = {}
    for a in achados:
        blk = out.setdefault(a["arquivo"], {k: a[k] for k in CAMPOS_ARQ if a.get(k) not in (None, "")})
        blk.setdefault("achados", []).append({k: v for k, v in publicar(a).items() if k not in CAMPOS_ARQ and k != "arquivo"})
    return out


def head_sha(raiz):
    try:
        r = subprocess.run(["git", "-C", str(raiz), "rev-parse", "HEAD"], capture_output=True, text=True, timeout=20)
        return r.stdout.strip() or None
    except (OSError, subprocess.SubprocessError):
        return None


def candidato(a):
    return a["classificacao"] in ("tema", "ambiguo")


def aplicar_contrato(achados, declaradas, citadas, layouts):
    """Páginas e layouts que não aderem a temas ficam fora do contrato; componente dos dois lados vira ambíguo."""
    status = {}
    for (lang, tipo, rid), pares in list(declaradas.items()) + list(citadas.items()):
        if tipo == "layouts":
            status[(lang, tipo, rid)] = "contrato" if layouts.get(rid, {}).get("adere") else "fora"
            continue
        adere = {bool(layouts.get(l, {}).get("adere")) for _, l in pares}
        novo = "misto" if adere == {True, False} else "contrato" if adere == {True} else "fora"
        anterior = status.get((lang, tipo, rid))
        status[(lang, tipo, rid)] = novo if anterior in (None, novo) else "misto"
    for (lang, tipo, rid) in {(a["idioma"], "layouts", a["id"]) for a in achados if a["tipo_recurso"] == "layouts"}:
        status.setdefault((lang, tipo, rid), "contrato" if layouts.get(rid, {}).get("adere") else "fora")
    for a in achados:
        if a["procedencia"] not in ("autoria-html", "autoria-css") or a["tipo_recurso"] not in ("pages", "layouts", "components"):
            continue
        st = status.get((a["idioma"], a["tipo_recurso"], a["id"]), "sem-rota")
        a["_contrato"] = st
        if a["classificacao"] not in ("tema", "ambiguo") or a["excecao"]:
            continue
        if st == "fora":
            a["classificacao"], a["token"], a["nota"] = "fora-do-contrato", None, "tela ou layout que não adere aos temas (login, público, 3D, iframe)"
        elif st == "misto":
            a["compartilhado_publico"] = True
            if a["classificacao"] == "tema":
                a["classificacao"], a["token"] = "ambiguo", None
            a["nota"] = "componente usado por layouts que aderem e que não aderem; não alterar sem separar"


def construir(raiz, excecoes_path, filtro_modulo=None, filtro_papel=None):
    if not (Path(raiz) / "gestor").is_dir():
        raise SystemExit("raiz sem gestor/: %s" % norm(raiz))
    excecoes = carregar_excecoes(excecoes_path)
    r = analisar(raiz, excecoes)
    achados = r["achados"]
    declaradas, citadas, cit_pag = rotas_por_recurso(r["paginas"], r["fontes"], raiz)
    layouts = layouts_info(raiz, r["fontes"], r["paginas"])
    aplicar_contrato(achados, declaradas, citadas, layouts)
    recursos, idx = {}, {}
    for a in achados:
        if a["id"]:
            k = "%s/%s/%s/%s" % (a["idioma"], a["modulo"], a["tipo_recurso"], a["id"])
            chave = (a["idioma"], a["tipo_recurso"], a["id"])
            pares = sorted(declaradas.get(chave, set()) | citadas.get(chave, set()))
            recursos.setdefault(k, {"idioma": a["idioma"], "modulo": a["modulo"], "tipo": a["tipo_recurso"], "id": a["id"],
                                    "rotas": sorted({x[0] for x in pares}), "contrato": a.get("_contrato", "")})
            idx[chave] = k
            a["recurso"] = k
    for p in r["paginas"]:
        k = "%s/%s/pages/%s" % (p["idioma"], p["modulo"], p["id"])
        if k in recursos:
            recursos[k]["layout"], recursos[k]["dependencias"] = p["layout"], p["deps"]
    for a in achados:
        a["rotas_n"] = len(recursos[a["recurso"]]["rotas"]) if a.get("recurso") in recursos else 0
    cont = defaultdict(Counter)
    for a in achados:
        k = a.get("recurso")
        if not k:
            continue
        if a["classificacao"] == "tema":
            cont[k]["ineq"] += 1
        elif a["classificacao"] == "ambiguo":
            cont[k]["alt" if a.get("alternada_por_js") else "amb"] += 1
        if candidato(a) and a["contexto"] in ("css", "style"):
            cont[k]["css"] += 1
    phpjs = defaultdict(int)
    for a in achados:
        if a["procedencia"] in ("consumidor-php", "consumidor-js") and candidato(a):
            phpjs[a["modulo"]] += 1

    def contagem(lang, tipo, rid):
        return cont[idx[(lang, tipo, rid)]] if (lang, tipo, rid) in idx else Counter()

    matriz = []
    for p in sorted(r["paginas"], key=lambda p: (p["idioma"], p["modulo"], p["rota"], p["id"])):
        lay = layouts.get(p["layout"], {"categoria": "?", "adere": False})
        if not lay["adere"]:
            continue
        c = cont["%s/%s/pages/%s" % (p["idioma"], p["modulo"], p["id"])]
        dep, cit = Counter(), Counter()
        for d in p["deps"]:
            t, _, i = d.partition(":")
            dep.update(contagem(p["idioma"], t, i))
        ids_cit = sorted(cit_pag.get((p["idioma"], p["modulo"], p["id"]), set()))
        for i in ids_cit:
            cit.update(contagem(p["idioma"], "components", i))
        total = sum(c[x] + dep[x] + cit[x] for x in ("ineq", "amb", "alt"))
        if p["modulo"] in TIER1 and total + phpjs[p["modulo"]] > 0:
            prio = "P1"
        elif p["modulo"] in TIER2 and total + phpjs[p["modulo"]] > 0:
            prio = "P2"
        elif c["ineq"] + dep["ineq"] + cit["ineq"] > 0:
            prio = "P3"
        else:
            prio = "P4"
        matriz.append({"rota": p["rota"], "idioma": p["idioma"], "modulo": p["modulo"], "pagina": p["id"],
                       "layout": p["layout"], "inequivocos": c["ineq"], "alternados_js": c["alt"], "ambiguos": c["amb"],
                       "css_literais": c["css"], "dependencias": len(p["deps"]), "dep_inequivocos": dep["ineq"],
                       "dep_alternados_js": dep["alt"], "dep_ambiguos": dep["amb"], "citados_php": len(ids_cit),
                       "cit_inequivocos": cit["ineq"], "cit_alternados_js": cit["alt"], "cit_ambiguos": cit["amb"],
                       "php_js_modulo": phpjs[p["modulo"]], "prioridade": prio})
    ordem = TIER1 + TIER2
    matriz.sort(key=lambda m: (m["prioridade"], ordem.index(m["modulo"]) if m["modulo"] in ordem else 9,
                               -(m["inequivocos"] + m["dep_inequivocos"] + m["cit_inequivocos"]), m["idioma"], m["rota"]))
    resumo = {"por_procedencia": _tabela(achados, "procedencia"), "por_classificacao": dict(sorted(Counter(a["classificacao"] for a in achados).items())),
              "por_papel": dict(sorted(Counter(a["papel"] for a in achados if candidato(a)).items())),
              "por_idioma": dict(sorted(Counter(str(a["idioma"]) for a in achados if candidato(a)).items())),
              "dinamicas": sum(a["dinamica"] for a in achados), "exigem_citacao": sum(bool(a.get("exige_citacao")) for a in achados),
              "alternadas_por_js": sum(bool(a.get("alternada_por_js")) for a in achados),
              "compartilhado_publico": sum(bool(a.get("compartilhado_publico")) for a in achados)}
    sel = [a for a in achados if (not filtro_modulo or a["modulo"] == filtro_modulo) and (not filtro_papel or a["papel"] == filtro_papel)]
    mod_t = defaultdict(Counter)
    for a in achados:
        if a["classificacao"] == "tema":
            mod_t[a["modulo"]]["tema"] += 1
        elif a["classificacao"] == "ambiguo":
            mod_t[a["modulo"]]["alternados" if a.get("alternada_por_js") else "ambiguo"] += 1
        elif a["classificacao"] == "fora-do-contrato":
            mod_t[a["modulo"]]["fora"] += 1
        if candidato(a) and a["procedencia"] in ("consumidor-php", "consumidor-js"):
            mod_t[a["modulo"]]["php_js"] += 1
        if candidato(a) and a["contexto"] in ("css", "style"):
            mod_t[a["modulo"]]["css"] += 1
    return {"ferramenta": ASSINATURA, "versao": VERSAO, "head": head_sha(raiz), "hash_conteudo": r["hash"], "arquivos_analisados": r["n_arquivos"],
            "hash_excecoes": hashlib.sha256(Path(excecoes_path).read_bytes()).hexdigest(),
            "resumo": resumo, "derivados": r["derivados"], "layouts": layouts, "divergencia_idiomas": divergencia(achados),
            "por_modulo": {m: dict(sorted(c.items())) for m, c in sorted(mod_t.items())},
            "excecoes": excecoes, "recursos": dict(sorted(recursos.items())), "matriz": matriz,
            "arquivos": agrupar(sel), "_achados_internos": achados, "_fontes": r["fontes"]}


def _tabela(achados, campo):
    t = defaultdict(Counter)
    for a in achados:
        t[a[campo]][a["classificacao"]] += 1
    return {k: dict(sorted(v.items())) for k, v in sorted(t.items())}


# ---------------------------------------------------------------- simulação
def substituicao(a):
    h = a["_h"]
    if h["kind"] == "classe":
        tok = a["token"]
        cor = "white" if h["cor"] == "white" else h["cor"]
        novo = "%s%s%s-[var(--c2fc-%s,var(--color-%s))]%s" % (":".join(h["pre"]) + ":" if h["pre"] else "", h["imp"], h["util"], tok, cor, h["op"])
        return novo
    return "var(--c2fc-%s, %s)" % (a["token"], a["valor"])


def simular(raiz, achados):
    por = defaultdict(list)
    for a in achados:
        if a["classificacao"] == "tema" and a["token"] and not a["dinamica"] and a["procedencia"] in ("autoria-html", "autoria-css", "css-compartilhado") \
                and a["contexto"] in ("class", "css", "style", "atributo"):
            por[a["arquivo"]].append(a)
    saida = []
    for rel in sorted(por):
        dados = (raiz / rel).read_bytes().decode("utf-8-sig", errors="replace")
        novo = dados
        for a in sorted(por[rel], key=lambda x: -x["_off"]):
            novo = novo[:a["_off"]] + substituicao(a) + novo[a["_fim"]:]
        for linha in difflib.unified_diff(dados.splitlines(True), novo.splitlines(True), "a/" + rel, "b/" + rel):
            saida.append(linha if linha.endswith("\n") else linha + "\n\\ No newline at end of file\n")
    return "# %s\n" % ASSINATURA + "".join(saida)


# ---------------------------------------------------------------- relatórios texto
def md_resumo(rel):
    r = rel["resumo"]
    L = ["<!-- %s -->" % ASSINATURA, "# Inventário de aparência (REQ-387)", "",
         "- HEAD: `%s`" % rel["head"], "- Hash do conteúdo analisado: `%s`" % rel["hash_conteudo"],
         "- Hash das exceções: `%s`" % rel["hash_excecoes"], "- Arquivos analisados (autoria, consumidores e derivados): %d" % rel["arquivos_analisados"], "",
         "## Classificação por procedência", "", "| Procedência | tema (inequívoco) | ambíguo | fora do contrato | semântico | marca | autoral | dado | estrutural | adiado | fallback | token |", "| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for k, v in r["por_procedencia"].items():
        L.append("| %s | %s |" % (k, " | ".join(str(v.get(c, 0)) for c in ("tema", "ambiguo", "fora-do-contrato", "semantico", "marca", "autoral", "dado", "estrutural", "adiado", "estado-fallback", "estado-token"))))
    d = rel["derivados"]
    L += ["", "Derivados (nunca candidatos): %d arquivos, %d utilitários de cor e %d literais." % (d["arquivos"], d["classes"], d["literais"]),
          "", "Classes dinâmicas sinalizadas: %d. Inequívocos que exigem citação (mesma classe usada por PHP/JS): %d. Classes alternadas por JS (ambíguas): %d. Componentes compartilhados com telas que não aderem: %d." % (r["dinamicas"], r["exigem_citacao"], r["alternadas_por_js"], r["compartilhado_publico"]),
          "", "## Candidatos por papel visual", "", "| Papel | Candidatos |", "| --- | ---: |"]
    L += ["| %s | %d |" % (k, v) for k, v in r["por_papel"].items()]
    L += ["", "## Candidatos por idioma", "", "| Idioma | Candidatos |", "| --- | ---: |"] + ["| %s | %d |" % kv for kv in r["por_idioma"].items()]
    L += ["", "## Por módulo (só o contrato: layouts que aderem a temas)", "", "| Módulo | inequívocos | alternados por JS | ambíguos | literais CSS | PHP/JS | fora do contrato |", "| --- | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for m, c in rel["por_modulo"].items():
        L.append("| %s | %d | %d | %d | %d | %d | %d |" % (m, c.get("tema", 0), c.get("alternados", 0), c.get("ambiguo", 0), c.get("css", 0), c.get("php_js", 0), c.get("fora", 0)))
    L += ["", "## Layouts", "", "| Layout | Categoria | Adere a temas | Páginas por tipo |", "| --- | --- | :-: | --- |"]
    for k, v in rel["layouts"].items():
        L.append("| %s | %s | %s | %s |" % (k, v["categoria"], "sim" if v["adere"] else "não", ", ".join("%s=%d" % kv for kv in v["paginas_por_tipo"].items())))
    L += ["", "## Divergência entre pt-br e en", "", "%d recursos divergem (candidatos de tema/ambíguos ou ausência de um idioma)." % len(rel["divergencia_idiomas"]), ""]
    L += ["- %s/%s/%s: pt-br=%s, en=%s" % (x["modulo"], x["tipo"], x["id"], x["pt-br"], x["en"]) for x in rel["divergencia_idiomas"][:40]]
    if len(rel["divergencia_idiomas"]) > 40:
        L.append("- ... (%d no JSON)" % (len(rel["divergencia_idiomas"]) - 40))
    L += ["", "## Exceções justificadas", "", "| Arquivo | Valor | Classificação | Motivo |", "| --- | --- | --- | --- |"]
    L += ["| `%s` | %s | %s | %s |" % (e["arquivo"], e.get("valor", "*"), e["classificacao"], e["motivo"]) for e in rel["excecoes"]]
    top = Counter((a["valor"], a["classificacao"]) for a in rel["_achados_internos"] if candidato(a))
    L += ["", "## Valores mais frequentes entre os candidatos", "", "| Valor | Classificação | Ocorrências |", "| --- | --- | ---: |"]
    L += ["| `%s` | %s | %d |" % (v[0], v[1], n) for v, n in sorted(top.items(), key=lambda x: (-x[1], x[0]))[:25]]
    return "\n".join(L) + "\n"


def md_matriz(rel, limite=None):
    L = ["<!-- %s -->" % ASSINATURA, "# Matriz por rota administrativa (REQ-387)", "",
         "Só páginas cujo layout adere a temas. Regra de prioridade: P1 = módulos da primeira frente (admin-atualizacoes, admin-environment, admin-cron, variables) com qualquer candidato na página, nas dependências, nos componentes citados ou no PHP/JS do módulo; "
         "P2 = admin-comunicacao e admin-arquivos nas mesmas condições; P3 = demais com ao menos um inequívoco na página, nas dependências ou nos citados; P4 = o resto. "
         "Dentro da faixa, ordem pelo número de inequívocos. Dependências declaradas em `tailwind_dependencies`; citados são componentes nomeados literalmente no HTML da página ou no PHP/JS do módulo e não declarados. "
         "Componentes compartilhados contam em cada rota. Cada célula: inequívocos / alternados por JS / ambíguos.", "",
         "| Prio | Rota | Idioma | Módulo | Layout | Página | CSS lit. | Dependências declaradas | Citados no PHP/JS | PHP/JS módulo |", "| --- | --- | --- | --- | --- | --- | ---: | --- | --- | ---: |"]
    for m in rel["matriz"][:limite]:
        L.append("| %s | %s | %s | %s | %s | %d / %d / %d | %d | %d (%d / %d / %d) | %d (%d / %d / %d) | %d |" % (
            m["prioridade"], m["rota"], m["idioma"], m["modulo"], m["layout"], m["inequivocos"], m["alternados_js"], m["ambiguos"],
            m["css_literais"], m["dependencias"], m["dep_inequivocos"], m["dep_alternados_js"], m["dep_ambiguos"],
            m["citados_php"], m["cit_inequivocos"], m["cit_alternados_js"], m["cit_ambiguos"], m["php_js_modulo"]))
    return "\n".join(L) + "\n"


def json_texto(rel):
    return json.dumps({k: v for k, v in rel.items() if not k.startswith("_")}, ensure_ascii=False, separators=(",", ":"), sort_keys=True) + "\n"


# ---------------------------------------------------------------- sentinela
def contagem_base(achados):
    """{arquivo: {classificação: {valor: n}}}. Toda classificação conta. Ficam de fora a exceção explícita do JSON, a
    definição de token oficial e a reserva dele: `var(--c2fc-papel, #fff)` é a migração correta."""
    c = {}
    for a in achados:
        if not a["excecao"] and not a["_oficial"]:
            valores = c.setdefault(a["arquivo"], {}).setdefault(a["classificacao"], Counter())
            valores[a["valor"].lower()] += 1
    return c


def pares_base(contagem):
    return {(arq, cls, v): n for arq, classes in contagem.items() for cls, valores in classes.items() for v, n in valores.items()}


def comparar_base(achados, base):
    antes = pares_base(base)
    return [("|".join(k), antes.get(k, 0), n) for k, n in sorted(pares_base(contagem_base(achados)).items()) if n > antes.get(k, 0)]


# ---------------------------------------------------------------- CLI
def dentro_de(pasta, ref):
    a, b = os.path.normcase(os.path.realpath(str(pasta))), os.path.normcase(os.path.realpath(str(ref)))
    return a == b or a.startswith(b + os.sep)


def assinado(caminho):
    """Arquivo que a própria ferramenta gerou (assinatura na 1ª linha ou no campo `ferramenta`)."""
    try:
        dados = Path(caminho).read_bytes()
    except OSError:
        return False
    if caminho.name.endswith(".json"):
        try:
            return json.loads(dados.decode("utf-8-sig")).get("ferramenta") == ASSINATURA
        except (ValueError, AttributeError):
            return False
    return ASSINATURA.encode() in dados.split(b"\n", 1)[0]


def escrever(destino, raiz, nome, texto):
    p = destino / nome
    p.write_bytes(texto.encode("utf-8"))


def main(argv=None):
    ap = argparse.ArgumentParser(description="Inventário reproduzível de aparência (somente leitura por padrão).")
    ap.add_argument("--raiz", default=str(AQUI.parent.parent), help="raiz do repositório")
    ap.add_argument("--formato", choices=("json", "md"), default="md")
    ap.add_argument("--saida", help="pasta (fora de gestor/) para inventario.json, inventario.md, matriz.md e simulacao.diff")
    ap.add_argument("--modulo")
    ap.add_argument("--papel")
    ap.add_argument("--simular", action="store_true", help="diff das substituições inequívocas (só na saída)")
    ap.add_argument("--sentinela", action="store_true")
    ap.add_argument("--base", help="linha de base da sentinela")
    ap.add_argument("--gravar-base", dest="gravar_base")
    ap.add_argument("--excecoes", default=str(EXCECOES_PADRAO))
    a = ap.parse_args(argv)
    raiz = Path(norm(a.raiz)).resolve()
    for destino in (a.saida, a.gravar_base):
        if destino and dentro_de(Path(norm(destino)).resolve(), raiz / "gestor"):
            print("recusado: não grava dentro de gestor/ (%s)" % norm(destino), file=sys.stderr)
            return 2
    if a.sentinela and not a.base:
        print("--sentinela exige --base <arquivo>", file=sys.stderr)
        return 2
    if a.sentinela and a.gravar_base:
        print("--sentinela e --gravar-base não combinam: grave a base num passo e compare em outro", file=sys.stderr)
        return 2
    if not (raiz / "gestor").is_dir():
        print("raiz sem gestor/: %s" % norm(raiz), file=sys.stderr)
        return 2
    alvos = []
    if a.saida:
        alvos += [Path(norm(a.saida)) / n for n in ("inventario.json", "inventario.md", "matriz.md", "simulacao.diff")]
    if a.gravar_base:
        alvos.append(Path(norm(a.gravar_base)))
    for alvo in alvos:
        if alvo.exists() and not alvo.is_dir() and not assinado(alvo):
            print("recusado: %s existe e não foi gerado por esta ferramenta (sem assinatura); nada foi gravado" % norm(alvo), file=sys.stderr)
            return 2
    rel = construir(raiz, Path(norm(a.excecoes)), a.modulo, a.papel)
    interno = rel["_achados_internos"]
    if a.gravar_base:
        contagem = contagem_base(interno)
        # Sem SHA nem data: a base só muda quando as cores mudam.
        texto = json.dumps({"ferramenta": ASSINATURA, "versao": VERSAO, "contagem": contagem}, ensure_ascii=False, indent=1, sort_keys=True)
        Path(norm(a.gravar_base)).write_bytes((texto + "\n").encode("utf-8"))
        print("linha de base gravada: %d valores em %d arquivos" % (len(pares_base(contagem)), len(contagem)))
    if a.sentinela:
        base = ler_json(norm(a.base))
        if base is None:
            print("linha de base ilegível: %s" % a.base, file=sys.stderr)
            return 2
        try:
            novos = comparar_base(interno, base["contagem"])
        except (AttributeError, KeyError, TypeError):
            print("linha de base em formato antigo ou inválido: grave de novo com --gravar-base", file=sys.stderr)
            return 2
        for k, antes, agora in novos:
            print("NOVO: %s (base %d, agora %d)" % (k, antes, agora))
        print("sentinela: %s" % ("falhou, %d valor(es) novo(s)" % len(novos) if novos else "ok"))
        return 1 if novos else 0
    if a.saida:
        d = Path(norm(a.saida))
        d.mkdir(parents=True, exist_ok=True)
        escrever(d, raiz, "inventario.json", json_texto(rel))
        escrever(d, raiz, "inventario.md", md_resumo(rel))
        escrever(d, raiz, "matriz.md", md_matriz(rel))
        escrever(d, raiz, "simulacao.diff", simular(raiz, interno))
        print("relatórios gravados em %s" % norm(a.saida))
        return 0
    if a.simular:
        sys.stdout.write(simular(raiz, [x for x in interno if (not a.modulo or x["modulo"] == a.modulo) and (not a.papel or x["papel"] == a.papel)]))
    elif a.formato == "json":
        sys.stdout.write(json_texto(rel))
    else:
        sys.stdout.write(md_resumo(rel) + "\n" + md_matriz(rel, 60))
    return 0


if __name__ == "__main__":
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", newline="\n")
    sys.exit(main())
