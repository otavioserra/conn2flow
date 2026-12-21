"""Testes do inventário de aparência (REQ-387). Rodar: python -m unittest tests/Unit/Python/test_ui_inventario.py"""
import contextlib
import hashlib
import io
import json
import sys
import tempfile
import unittest
from pathlib import Path

sys.dont_write_bytecode = True  # não deixa __pycache__ na árvore
RAIZ_REPO = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(RAIZ_REPO / "cli" / "scripts"))
import ui_inventario as ui  # noqa: E402

EXCECOES = {"versao": 1, "excecoes": []}
LAYOUT_ADMIN = '<html lang="pt-br" data-c2f-aparencias="1"><body class="bg-[var(--c2fc-fundo,var(--color-slate-100))]"></body></html>'


def escrever(base, rel, conteudo):
    p = Path(base) / rel
    p.parent.mkdir(parents=True, exist_ok=True)
    dados = conteudo if isinstance(conteudo, bytes) else conteudo.encode("utf-8")
    p.write_bytes(dados)


def hash_arvore(base):
    h = hashlib.sha256()
    for p in sorted(Path(base).rglob("*")):
        if p.is_file():
            h.update(p.relative_to(base).as_posix().encode() + p.read_bytes())
    return h.hexdigest()


class Base(unittest.TestCase):
    def setUp(self):
        self._tmp = tempfile.TemporaryDirectory()
        self.raiz = Path(self._tmp.name) / "repo"
        self.raiz.mkdir()
        self.exc = Path(self._tmp.name) / "excecoes.json"
        self.exc.write_text(json.dumps(EXCECOES), encoding="utf-8")
        self.addCleanup(self._tmp.cleanup)
        escrever(self.raiz, "gestor/resources/pt-br/layouts/layout-administrativo-tailwind/layout-administrativo-tailwind.html", LAYOUT_ADMIN)

    def pagina(self, html, modulo="m1", pid="p1", lang="pt-br", css=None, layout="layout-administrativo-tailwind", extra_meta=None):
        mod = self.raiz / "gestor" / "modulos" / modulo
        meta = mod / (modulo + ".json")
        atual = json.loads(meta.read_text(encoding="utf-8")) if meta.exists() else {"resources": {}}
        res = atual["resources"].setdefault(lang, {"pages": [], "components": []})
        res["pages"].append(dict({"id": pid, "layout": layout, "path": pid + "/", "type": "system", "tailwind_dependencies": []}, **(extra_meta or {})))
        escrever(self.raiz, "gestor/modulos/%s/%s.json" % (modulo, modulo), json.dumps(atual))
        escrever(self.raiz, "gestor/modulos/%s/resources/%s/pages/%s/%s.html" % (modulo, lang, pid, pid), html)
        if css is not None:
            escrever(self.raiz, "gestor/modulos/%s/resources/%s/pages/%s/%s.css" % (modulo, lang, pid, pid), css)

    def rel(self, **kw):
        return ui.construir(self.raiz, self.exc, **kw)

    def achados(self, arquivo_parte=None):
        r = self.rel()
        return [a for a in r["_achados_internos"] if not arquivo_parte or arquivo_parte in a["arquivo"]]

    def valores(self, parte=None):
        return [a["valor"] for a in self.achados(parte)]

    def executar(self, *args):
        out, err = io.StringIO(), io.StringIO()
        with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            codigo = ui.main(["--raiz", str(self.raiz), "--excecoes", str(self.exc)] + list(args))
        return codigo, out.getvalue(), err.getvalue()


class DeteccaoHtml(Base):
    def test_positivos(self):
        self.pagina('<div class="bg-white hover:text-slate-700 border-slate-200/50">x</div>'
                    '<svg><path fill="#ff0000"/></svg><p style="color:#0f172a">a</p><i class="bg-[#fafafa]"></i>'
                    '<style>.a{color:#334155} #fff{margin:0}</style>')
        v = self.valores()
        for esperado in ("bg-white", "hover:text-slate-700", "border-slate-200/50", "#ff0000", "#0f172a", "#fafafa", "#334155"):
            self.assertIn(esperado, v)
        self.assertNotIn("#fff", v, "seletor por id em <style> não é cor")

    def test_negativos(self):
        self.pagina('<a href="#abc">ancora</a><a href="#fade">x</a><p>Item #123 &#123; &#xfff;</p>'
                    '<svg><rect fill="url(#grad)"/></svg><!-- bg-white #fff text-slate-900 -->'
                    '<div id="bad" data-alvo="#cafe" class="p-4 text-gray-5000">u</div><a href="https://x.com/#fff">l</a>'
                    '<style>#abc, #def { color: inherit } a#fff:hover { margin: 0 } .x { background: url(#fff) }</style>')
        self.assertEqual(self.valores(), [])

    def test_variantes_e_papel(self):
        self.pagina('<button class="dark:bg-slate-800 focus-visible:ring-sky-600 text-slate-500">b</button>')
        por = {a["valor"]: a for a in self.achados()}
        self.assertEqual(por["focus-visible:ring-sky-600"]["variantes"], ["focus-visible"])
        self.assertEqual(por["focus-visible:ring-sky-600"]["papel"], "foco")
        self.assertEqual(por["dark:bg-slate-800"]["classificacao"], "ambiguo")
        self.assertEqual(por["text-slate-500"]["token"], "pg-tx-3")
        self.assertEqual(por["text-slate-500"]["papel"], "texto-secundario")

    def test_campo_e_contexto_escuro(self):
        self.pagina('<input class="border-slate-300 bg-white"><div class="bg-slate-800 text-slate-300">x</div>')
        por = {a["valor"]: a for a in self.achados()}
        self.assertEqual(por["border-slate-300"]["token"], "pg-campo-borda")
        self.assertEqual(por["bg-white"]["classificacao"], "ambiguo")
        self.assertEqual(por["text-slate-300"]["classificacao"], "ambiguo")

    def test_semantico_marca_autoral_dado(self):
        self.exc.write_text(json.dumps({"versao": 1, "excecoes": [
            {"arquivo": "gestor/modulos/m1/resources/pt-br/pages/p2/*", "classificacao": "marca", "motivo": "logo de terceiro"}]}))
        self.pagina('<p class="text-red-600 bg-emerald-50">e</p><i class="border-sky-200 bg-sky-50 text-sky-800">info</i>')
        self.pagina('<svg fill="#4285f4"></svg>', pid="p2")
        escrever(self.raiz, "gestor/modulos/m1/resources/pt-br/templates/t1/t1.html", '<div class="bg-white text-slate-700"></div>')
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "const chart = {datasets: [{backgroundColor: '#ff0000'}]};\nconst k = {color: '#00ff00'};")
        por = {(a["arquivo"].split("/")[-1], a["valor"]): a for a in self.achados()}
        self.assertEqual(por[("p1.html", "text-red-600")]["classificacao"], "semantico")
        self.assertEqual(por[("p1.html", "text-sky-800")]["classificacao"], "semantico")
        self.assertEqual(por[("p2.html", "#4285f4")]["classificacao"], "marca")
        self.assertTrue(por[("p2.html", "#4285f4")]["excecao"])
        self.assertEqual(por[("t1.html", "bg-white")]["classificacao"], "autoral")
        self.assertEqual(por[("m1.js", "#ff0000")]["classificacao"], "dado")
        self.assertEqual(por[("m1.js", "#00ff00")]["classificacao"], "semantico")

    def test_fallback_e_token_nao_sao_candidatos(self):
        self.pagina('<p class="p-1">x</p>', css=":root{--c2fc-x: #123456}\n.a{color: var(--c2fc-tx, #64748b); background: #fff}")
        cls = {a["valor"]: a["classificacao"] for a in self.achados(".css")}
        self.assertEqual(cls["#64748b"], "estado-fallback")
        self.assertEqual(cls["#123456"], "estado-token")
        self.assertEqual(cls["#fff"], "tema")

    def test_crlf_e_bom(self):
        self.pagina("")
        escrever(self.raiz, "gestor/modulos/m1/resources/pt-br/pages/p1/p1.html", b"\xef\xbb\xbf<div>\r\n<p>\r\n  <i class=\"bg-white\"></i>\r\n</p></div>")
        a = self.achados("p1.html")[0]
        self.assertEqual((a["linha"], a["coluna"]), (3, 13))


class DeteccaoCodigo(Base):
    def test_js_php(self):
        escrever(self.raiz, "gestor/modulos/m1/m1.js",
                 "// #fff comentario\nconst a = document.querySelector('#abc');\nel.style.color = '#0f172a';\n"
                 "el.className = 'text-slate-500 hover:bg-slate-100';\nconst d = 'bg-' + cor;\nconst e = `text-${tom}-500`;\n"
                 "const href = 'a.html#fade';\n")
        escrever(self.raiz, "gestor/modulos/m1/m1.php",
                 "<?php\n# #fff comentario\n$x = '<div class=\"border-slate-200\"></div>';\n$y = 'text-' . $cor;\n$z = \"bg-$v\";\n"
                 "$ok = ['cor' => '#1e293b'];\n?>\n<p class=\"bg-white\">t</p> <a href=\"#abc\">\n")
        v = [(a["valor"], a["dinamica"]) for a in self.achados("m1.")]
        valores = [x[0] for x in v]
        for esperado in ("#0f172a", "text-slate-500", "hover:bg-slate-100", "border-slate-200", "#1e293b", "bg-white"):
            self.assertIn(esperado, valores)
        for ausente in ("#fff", "#abc", "#fade"):
            self.assertNotIn(ausente, valores)
        self.assertEqual(sum(d for _, d in v), 4, "bg-' + cor, text-${...}, text-' . $cor, bg-$v")

    def test_derivados_a_parte(self):
        self.pagina("<p>x</p>", css=".a{color:#111}")
        escrever(self.raiz, "gestor/modulos/m1/resources/pt-br/pages/p1/p1.precompiled.css", ".bg-white{color:#fff}")
        escrever(self.raiz, "gestor/modulos/m1/m1.min.js", "var a='#abcdef'")
        escrever(self.raiz, "gestor/db/data/PaginasData.json", '{"html":"<i class=\\"bg-white\\">#fff</i>"}')
        r = self.rel()
        self.assertEqual(r["derivados"]["arquivos"], 3)
        self.assertGreaterEqual(r["derivados"]["literais"], 3)
        self.assertEqual([a["arquivo"] for a in r["_achados_internos"] if "precompiled" in a["arquivo"] or "min" in a["arquivo"]], [])

    def test_ignora_vendor_e_node_modules(self):
        escrever(self.raiz, "gestor/modulos/m1/vendor/x.js", "var a='#abcdef'")
        escrever(self.raiz, "gestor/vendor/y.php", "<?php $a='#abcdef';")
        escrever(self.raiz, "gestor/bibliotecas/PHPMailer/z.php", "<?php $a='#abcdef';")
        self.assertEqual(self.valores(), [])


class Estrutura(Base):
    def test_layouts_rotas_e_divergencia(self):
        escrever(self.raiz, "gestor/resources/pt-br/layouts/layout-pagina-simples/layout-pagina-simples.html", "<html></html>")
        self.pagina('<i class="bg-white"></i>', pid="adm")
        self.pagina('<i class="bg-white"></i>', pid="pub", layout="layout-pagina-simples")
        self.pagina('<i class="bg-white"></i>', pid="adm", lang="en")
        self.pagina('<i class="bg-white text-slate-500"></i>', pid="so-ptbr")
        r = self.rel()
        self.assertTrue(r["layouts"]["layout-administrativo-tailwind"]["adere"])
        self.assertEqual(r["layouts"]["layout-pagina-simples"]["categoria"], "publico-ou-compartilhado")
        rotas = {(m["rota"], m["idioma"]) for m in r["matriz"]}
        self.assertIn(("/adm/", "pt-br"), rotas)
        self.assertIn(("/adm/", "en"), rotas)
        self.assertNotIn(("/pub/", "pt-br"), rotas)
        self.assertEqual([d["id"] for d in r["divergencia_idiomas"]], ["so-ptbr"])
        self.assertEqual(r["recursos"]["pt-br/m1/pages/adm"]["rotas"], ["/adm/"])

    def test_dependencia_componente_na_matriz(self):
        escrever(self.raiz, "gestor/resources/pt-br/components/cmp-lista/cmp-lista.html", '<i class="bg-white text-slate-700"></i>')
        escrever(self.raiz, "gestor/resources/pt-br/components.json", json.dumps([{"id": "cmp-lista"}]))
        self.pagina("<p>x</p>", extra_meta={"tailwind_dependencies": [{"type": "components", "id": "cmp-lista", "scope": "global"}]})
        r = self.rel()
        linha = [m for m in r["matriz"] if m["pagina"] == "p1"][0]
        self.assertEqual((linha["inequivocos"], linha["dep_inequivocos"], linha["prioridade"]), (0, 2, "P3"))
        self.assertEqual(r["recursos"]["pt-br/gestor/components/cmp-lista"]["rotas"], ["/p1/"])

    def test_excecao_exige_motivo(self):
        self.exc.write_text(json.dumps({"versao": 1, "excecoes": [{"arquivo": "x", "classificacao": "marca", "motivo": " "}]}))
        with self.assertRaises(SystemExit):
            self.rel()


class Execucao(Base):
    def setUp(self):
        super().setUp()
        self.pagina('<i class="bg-white text-slate-700 hover:bg-slate-100"></i><b style="color:#64748b"></b>', css=".a{border:1px solid #e2e8f0}")
        escrever(self.raiz, "gestor/modulos/m1/m1.php", "<?php $a = 'border-slate-200';")

    def test_reexecucao_identica_e_sem_dados_volateis(self):
        a, b = ui.json_texto(self.rel()), ui.json_texto(self.rel())
        self.assertEqual(a, b)
        self.assertNotIn("\\\\", a)
        self.assertNotIn(str(self.raiz).replace("\\", "/"), a)
        self.assertNotIn("\\", json.dumps(json.loads(a)["arquivos"].keys().__iter__().__next__()))

    def test_somente_leitura_e_saida(self):
        antes = hash_arvore(self.raiz)
        codigo, out, _ = self.executar("--formato", "json")
        self.assertEqual(codigo, 0)
        json.loads(out)
        destino = Path(self._tmp.name) / "saida"
        self.assertEqual(self.executar("--saida", str(destino))[0], 0)
        for nome in ("inventario.json", "inventario.md", "matriz.md", "simulacao.diff"):
            self.assertTrue((destino / nome).is_file())
        self.assertEqual(hash_arvore(self.raiz), antes)
        d1 = (destino / "inventario.json").read_bytes()
        self.executar("--saida", str(destino))
        self.assertEqual((destino / "inventario.json").read_bytes(), d1)

    def test_recusa_escrita_em_gestor(self):
        antes = hash_arvore(self.raiz)
        for alvo in (self.raiz / "gestor" / "rel", str(self.raiz / "gestor" / "modulos").replace("/", "\\") + "\\rel"):
            codigo, _, err = self.executar("--saida", str(alvo))
            self.assertEqual(codigo, 2)
            self.assertIn("gestor/", err)
        self.assertEqual(self.executar("--gravar-base", str(self.raiz / "gestor" / "base.json"))[0], 2)
        self.assertEqual(hash_arvore(self.raiz), antes)

    def test_simulacao_nao_toca_a_arvore(self):
        antes = hash_arvore(self.raiz)
        codigo, diff, _ = self.executar("--simular")
        self.assertEqual(hash_arvore(self.raiz), antes)
        self.assertIn("-<i class=\"bg-white text-slate-700 hover:bg-slate-100\">", diff.replace("\r", ""))
        self.assertIn("bg-[var(--c2fc-superficie,var(--color-white))]", diff)
        self.assertIn("hover:bg-[var(--c2fc-pg-superficie-3,var(--color-slate-100))]", diff)
        self.assertIn("color:var(--c2fc-tx-3, #64748b)", diff)
        self.assertIn("border:1px solid var(--c2fc-borda-base, #e2e8f0)", diff)
        self.assertNotIn("m1.php", diff, "consumidor PHP não entra na simulação")

    def test_sentinela(self):
        base = Path(self._tmp.name) / "base.json"
        self.assertEqual(self.executar("--gravar-base", str(base))[0], 0)
        self.assertEqual(self.executar("--sentinela", "--base", str(base))[0], 0)
        escrever(self.raiz, "gestor/modulos/m1/resources/pt-br/pages/p1/p1.html", '<i class="bg-white text-slate-700 hover:bg-slate-100 bg-pink-500"></i>')
        codigo, out, _ = self.executar("--sentinela", "--base", str(base))
        self.assertEqual(codigo, 1)
        self.assertIn("NOVO", out)
        self.assertEqual(self.executar("--sentinela")[0], 2)

    def test_filtros(self):
        r = self.rel(filtro_modulo="inexistente")
        self.assertEqual(r["arquivos"], {})
        r = self.rel(filtro_papel="borda")
        self.assertTrue(all(a["papel"] == "borda" for b in r["arquivos"].values() for a in b["achados"]))
        self.assertTrue(r["arquivos"])


class Revisao387(Base):
    """Correções da revisão independente (A1 a A5, M1 a M5 e baixas)."""

    def chaves(self, parte=None):
        return {(a["valor"], a["classificacao"]) for a in self.achados(parte)}

    # A1
    def test_a1_solid_nao_e_ancora(self):
        self.pagina("<p>x</p>")
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "el.style.cssText='border:1px solid #ff00aa;color:#ff00ab';\nvar a = 'id#abcdef';")
        v = self.valores("m1.js")
        self.assertIn("#ff00aa", v)
        self.assertIn("#ff00ab", v)
        self.assertNotIn("#abcdef", v, "id# colado continua sendo seletor, não cor")
        antigo = __import__("re").compile(r"""(?:href|url\(|data-[\w-]*|aria-[\w-]*|for|id|target|toggle|selector)\s*=?\s*["'(]?$""")
        self.assertTrue(antigo.search("border:1px solid "), "a regra antiga engolia a cor depois de 'solid '")

    def test_a1_ancoras_reais_continuam_ignoradas(self):
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "a.innerHTML = '<a href=\"#abcdef\">x</a>'; b = 'url(#abcdef)'; c = \"data-x='#abcdef'\";")
        self.assertEqual(self.valores("m1.js"), [])

    # A2
    def test_a2_sentinela_acusa_tudo(self):
        self.pagina('<i class="p-1"></i>', css=".a{color:var(--c2fc-tx, #112233)}")
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "var x = 1;")
        base = Path(self._tmp.name) / "base.json"
        self.assertEqual(self.executar("--gravar-base", str(base))[0], 0)
        casos = {
            "classe semântica": ("p1.html", '<i class="text-red-500"></i>'),
            "style inline": ("p1.html", '<i style="color:#ff0000"></i>'),
            "nome de cor": ("p1.css", ".a{color:red}"),
            "cor em JS": ("m1.js", "el.style.cssText='border:1px solid #ff00aa'"),
            "reserva de variável inexistente": ("p1.css", ".a{color:var(--c2fc-inventado, #ff00aa)}"),
            "token inventado no módulo": ("p1.css", ".a{--c2fc-inventado:#ff00aa}"),
        }
        for nome, (arq, conteudo) in casos.items():
            with self.subTest(nome):
                caminho = "gestor/modulos/m1/m1.js" if arq == "m1.js" else "gestor/modulos/m1/resources/pt-br/pages/p1/" + arq
                original = (self.raiz / caminho).read_bytes()
                escrever(self.raiz, caminho, conteudo)
                self.assertEqual(self.executar("--sentinela", "--base", str(base))[0], 1)
                escrever(self.raiz, caminho, original)
                self.assertEqual(self.executar("--sentinela", "--base", str(base))[0], 0)

    def test_sentinela_aceita_token_oficial_e_a_reserva_dele(self):
        controles = "gestor/assets/interface/controles.css"
        escrever(self.raiz, controles, "/* --c2fc-comentado: #000; */\n:root {\n --c2fc-tx: #1e293b;\n}\n:root:where([data-t]:not([data-t=\"o\"])) {\n --c2fc-so-tema: #1e293b;\n}\n:root:where([data-t]) .y { --c2fc-de-y: #123456; }\n.x { --c2fc-local: #123456; }\n")
        self.pagina("<p>x</p>", css=".a{margin:0}")
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "var x = 1;")
        base = Path(self._tmp.name) / "base.json"
        self.assertEqual(self.executar("--gravar-base", str(base))[0], 0)
        pasta = "gestor/modulos/m1/resources/pt-br/pages/p1/"
        aceitos = [(pasta + "p1.css", ".a{color:var(--c2fc-tx, #ff00aa)}"), (pasta + "p1.css", ".a{color:var(--c2fc-tx, white)}"),
                   (pasta + "p1.css", ".a{border:1px solid var(--c2fc-tx, var(--color-x, rgba(1, 2, 3, .5)))}"),
                   (pasta + "p1.html", '<i class="bg-[var(--c2fc-tx,#ff00aa)]" style="color:var(--c2fc-tx, #ff00aa)"></i>'),
                   ("gestor/modulos/m1/m1.js", "el.style.color = 'var(--c2fc-tx, #ff00aa)';"),
                   (controles, ":root {\n --c2fc-tx: #ff00aa;\n --c2fc-novo: #ff00ab;\n}\n")]
        acusados = [(pasta + "p1.css", ".a{color:var(--c2fc-%s, #ff00aa)}" % nome) for nome in ("inventado", "comentado", "local", "de-y", "so-tema")]
        acusados += [(pasta + "p1.css", ".a{background:linear-gradient(var(--c2fc-tx, #fff), #ff00aa)}"), (pasta + "p1.css", ".a{color:var(--meu, #ff00aa)}"),
                     (pasta + "p1.html", '<i class="bg-[var(--c2fc-inventado,#ff00aa)]"></i>'), (controles, ".y { color: #ff00aa; }")]
        for esperado, casos in ((0, aceitos), (1, acusados)):
            for caminho, conteudo in casos:
                with self.subTest(conteudo):
                    original = (self.raiz / caminho).read_bytes()
                    escrever(self.raiz, caminho, conteudo)
                    self.assertEqual(self.executar("--sentinela", "--base", str(base))[0], esperado)
                    escrever(self.raiz, caminho, original)

    def test_base_aninhada_sem_sha_e_recusa_formato_antigo(self):
        self.pagina('<i class="text-red-500 bg-white text-red-500"></i>')
        base = Path(self._tmp.name) / "base.json"
        self.executar("--gravar-base", str(base))
        dados = json.loads(base.read_text(encoding="utf-8"))
        self.assertEqual(set(dados), {"ferramenta", "versao", "contagem"})
        self.assertEqual(dados["contagem"]["gestor/modulos/m1/resources/pt-br/pages/p1/p1.html"], {"semantico": {"text-red-500": 2}, "tema": {"bg-white": 1}})
        self.assertNotIn(b"\r", base.read_bytes())
        dados["contagem"] = {"a.html|tema|bg-white": 1}
        base.write_text(json.dumps(dados), encoding="utf-8")
        self.assertEqual(self.executar("--sentinela", "--base", str(base))[0], 2)

    def test_a2_arquivo_de_marca_novo_e_acusado(self):
        self.pagina("<p>x</p>")
        base = Path(self._tmp.name) / "base.json"
        self.executar("--gravar-base", str(base))
        self.pagina('<i class="bg-pink-500"></i>', pid="logo-x")
        self.assertEqual(self.executar("--sentinela", "--base", str(base))[0], 1)

    def test_a2_marca_so_com_fronteira_de_palavra(self):
        self.pagina('<i class="bg-pink-500"></i>', pid="catalogo")
        self.pagina('<i class="bg-pink-500"></i>', pid="dialogo")
        self.pagina('<i class="bg-pink-500"></i>', pid="site-logo")
        por = {a["arquivo"].split("/")[-1]: a["classificacao"] for a in self.achados()}
        self.assertEqual(por["catalogo.html"], "ambiguo")
        self.assertEqual(por["dialogo.html"], "ambiguo")
        self.assertEqual(por["site-logo.html"], "marca")

    def test_a2_dataset_solto_nao_e_dado(self):
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "el.dataset.cor = '#ff00aa';")
        self.assertEqual(self.achados("m1.js")[0]["classificacao"], "ambiguo")

    def test_a2_gravar_base_com_sentinela_e_recusado(self):
        self.pagina("<p>x</p>")
        self.assertEqual(self.executar("--sentinela", "--gravar-base", str(Path(self._tmp.name) / "b.json"), "--base", "x")[0], 2)

    # A3
    def test_a3_classes_alternadas_por_js(self):
        self.pagina('<div class="h-2 bg-sky-600"></div><p class="text-slate-600 border-slate-200 bg-white"></p>')
        escrever(self.raiz, "gestor/modulos/m1/m1.js",
                 "barra.classList.toggle('bg-sky-600', ok);\nvar OFF = ['text-slate-600'];\n"
                 "x.className = 'border-slate-200';\nvar html = '<i class=\"bg-white\"></i>';\n")
        por = {a["valor"]: a for a in self.achados("p1.html")}
        self.assertEqual(por["bg-sky-600"]["classificacao"], "ambiguo")
        self.assertEqual(por["bg-sky-600"]["alternada_por_js"], "gestor/modulos/m1/m1.js:1")
        self.assertEqual(por["text-slate-600"]["alternada_por_js"], "gestor/modulos/m1/m1.js:2")
        self.assertNotIn("alternada_por_js", por["border-slate-200"], "className de elemento criado no JS não alterna o HTML")
        self.assertNotIn("alternada_por_js", por["bg-white"], "string de marcação não é alternância")
        diff = self.executar("--simular")[1]
        self.assertNotIn("bg-[var(--c2fc-pg-acao", diff)
        self.assertIn("border-[var(--c2fc-pg-borda-base", diff)

    def test_a3_jquery_e_replace(self):
        self.pagina('<i class="text-slate-500 bg-slate-100"></i>')
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "$el.removeClass('text-slate-500');\ncls = cls.replace('bg-slate-100', '');\n")
        por = {a["valor"]: a for a in self.achados("p1.html")}
        self.assertTrue(all(por[v].get("alternada_por_js") for v in por))

    def test_a3_outro_modulo_nao_alterna_mas_global_sim(self):
        self.pagina('<i class="text-slate-500"></i>')
        escrever(self.raiz, "gestor/modulos/outro/outro.js", "x.classList.add('text-slate-500');")
        self.assertNotIn("alternada_por_js", self.achados("p1.html")[0])
        escrever(self.raiz, "gestor/assets/global/g.js", "x.classList.add('text-slate-500');")
        self.assertEqual(self.achados("p1.html")[0]["alternada_por_js"], "gestor/assets/global/g.js:1")

    # A4
    def test_a4_fora_do_contrato_e_compartilhado(self):
        escrever(self.raiz, "gestor/resources/pt-br/layouts/layout-pagina-simples/layout-pagina-simples.html", "<html></html>")
        escrever(self.raiz, "gestor/resources/pt-br/components.json", json.dumps([{"id": "cmp-publico"}, {"id": "cmp-misto"}]))
        escrever(self.raiz, "gestor/resources/pt-br/components/cmp-publico/cmp-publico.html", '<i class="bg-white text-slate-700"></i>')
        escrever(self.raiz, "gestor/resources/pt-br/components/cmp-misto/cmp-misto.html", '<i class="bg-white"></i>')
        dep = lambda c: {"tailwind_dependencies": [{"type": "components", "id": c, "scope": "global"}]}  # noqa: E731
        self.pagina('<i class="bg-white"></i>', pid="login", layout="layout-pagina-simples", extra_meta=dep("cmp-publico"))
        self.pagina('<i class="bg-white"></i>', pid="adm", extra_meta=dep("cmp-misto"))
        self.pagina("<p>x</p>", pid="pub2", layout="layout-pagina-simples", extra_meta=dep("cmp-misto"))
        por = {(a["arquivo"].split("/")[-1], a["valor"]): a for a in self.achados()}
        self.assertEqual(por[("login.html", "bg-white")]["classificacao"], "fora-do-contrato")
        self.assertEqual(por[("cmp-publico.html", "bg-white")]["classificacao"], "fora-do-contrato")
        self.assertEqual(por[("adm.html", "bg-white")]["classificacao"], "tema")
        misto = por[("cmp-misto.html", "bg-white")]
        self.assertEqual(misto["classificacao"], "ambiguo")
        self.assertTrue(misto["compartilhado_publico"])
        diff = self.executar("--simular")[1]
        self.assertIn("adm.html", diff)
        self.assertNotIn("login.html", diff)
        self.assertNotIn("cmp-misto.html", diff)
        r = self.rel()
        self.assertEqual(r["por_modulo"]["m1"]["tema"], 1)
        self.assertEqual(r["por_modulo"]["m1"]["fora"], 1)
        self.assertEqual([m["pagina"] for m in r["matriz"]], ["adm"])

    # A5
    def test_a5_papeis(self):
        self.pagina('<span class="rounded bg-sky-50 text-sky-700">2FA</span><iframe class="bg-white"></iframe>')
        escrever(self.raiz, "gestor/assets/interface/controles.css",
                 ".c2fc-nota { border: 1px solid #bae6fd; background: #f0f9ff; color: #075985; }\n"
                 ".c2fc-chave-trilho::after { background: #fff; }\n.c2fc-card { background: #fff; }")
        por = {(a["arquivo"].split("/")[-1], a["valor"], a["linha"]): a for a in self.achados()}
        self.assertEqual(por[("p1.html", "bg-sky-50", 1)]["classificacao"], "semantico")
        self.assertEqual(por[("p1.html", "text-sky-700", 1)]["papel"], "info")
        self.assertEqual(por[("p1.html", "bg-white", 1)]["classificacao"], "autoral")
        self.assertEqual(por[("controles.css", "#f0f9ff", 1)]["classificacao"], "semantico")
        self.assertEqual(por[("controles.css", "#fff", 2)]["papel"], "controle-sobre-acao")
        self.assertEqual(por[("controles.css", "#fff", 2)]["classificacao"], "ambiguo")
        self.assertEqual(por[("controles.css", "#fff", 3)]["classificacao"], "tema")

    def test_a5_e_m5_excecoes_por_glob(self):
        self.exc.write_text(json.dumps({"versao": 1, "excecoes": [
            {"arquivo": "gestor/*html-editor-publisher-simulation*", "classificacao": "autoral", "motivo": "simula o site do autor"},
            {"arquivo": "gestor/assets/interface/html-editor*.js", "classificacao": "adiado", "motivo": "mistura interface e conteúdo"}]}))
        escrever(self.raiz, "gestor/resources/pt-br/components/html-editor-publisher-simulation-tailwind/html-editor-publisher-simulation-tailwind.html", '<i class="bg-slate-100"></i>')
        escrever(self.raiz, "gestor/assets/interface/html-editor.js", "x.style.color='#ff00aa';")
        por = {a["arquivo"].split("/")[-1]: a for a in self.achados()}
        self.assertEqual(por["html-editor-publisher-simulation-tailwind.html"]["classificacao"], "autoral")
        self.assertEqual(por["html-editor.js"]["classificacao"], "adiado")

    # M1, M2
    def test_m1_nao_sobrescreve_arquivo_sem_assinatura(self):
        self.pagina("<p>x</p>")
        destino = Path(self._tmp.name) / "temas"
        escrever(destino, "inventario.md", "# normativo")
        self.assertEqual(self.executar("--saida", str(destino))[0], 2)
        self.assertEqual((destino / "inventario.md").read_text(), "# normativo")
        self.assertFalse((destino / "inventario.json").exists(), "nada é gravado quando um alvo é recusado")
        (destino / "inventario.md").unlink()
        self.assertEqual(self.executar("--saida", str(destino))[0], 0)
        self.assertEqual(self.executar("--saida", str(destino))[0], 0, "arquivo da própria ferramenta pode ser regravado")
        base = Path(self._tmp.name) / "base.json"
        base.write_text('{"x": 1}')
        self.assertEqual(self.executar("--gravar-base", str(base))[0], 2)
        self.assertEqual(base.read_text(), '{"x": 1}')

    def test_m1_diff_assinado_continua_aplicavel(self):
        self.pagina('<i class="bg-white"></i>')
        diff = self.executar("--simular")[1]
        self.assertTrue(diff.startswith("# ui_inventario"))
        self.assertIn("--- a/gestor/modulos/m1", diff)

    def test_m2_raiz_sem_gestor(self):
        vazio = Path(self._tmp.name) / "vazio"
        vazio.mkdir()
        out, err = io.StringIO(), io.StringIO()
        with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            codigo = ui.main(["--raiz", str(vazio), "--excecoes", str(self.exc)])
        self.assertEqual(codigo, 2)

    # M3
    def test_m3_componente_citado_no_php(self):
        escrever(self.raiz, "gestor/resources/pt-br/components.json", json.dumps([{"id": "cmp-citado"}]))
        escrever(self.raiz, "gestor/resources/pt-br/components/cmp-citado/cmp-citado.html", '<i class="bg-white text-slate-700"></i>')
        self.pagina("<p>x</p>")
        escrever(self.raiz, "gestor/modulos/m1/m1.php", "<?php $c = gestor_componente(['id' => 'cmp-citado']);")
        linha = [m for m in self.rel()["matriz"] if m["pagina"] == "p1"][0]
        self.assertEqual((linha["dependencias"], linha["citados_php"], linha["cit_inequivocos"]), (0, 1, 2))
        self.assertEqual(linha["prioridade"], "P3")

    # baixas
    def test_baixas_formas_de_cor(self):
        self.pagina('<svg fill="white" stroke="currentColor"></svg><i class="shadow-[0_0_4px_#fa0b0b] bg-[linear-gradient(#112233,#445566)] [--x:#778899]"></i>',
                    css=".a{color:red;border:1px solid blue;background:url(red.png);color:var(--c2fc-tx, green)}")
        v = [(a["valor"], a["classificacao"]) for a in self.achados()]
        for esperado in ("white", "#fa0b0b", "#112233", "#445566", "#778899", "red", "blue"):
            self.assertIn(esperado, [x[0] for x in v])
        self.assertIn(("green", "estado-fallback"), v)
        self.assertEqual([x for x in v if x[0] == "red"].__len__(), 1, "red.png não é cor")

    def test_regex_js_com_aspas_nao_engole_a_cor(self):
        escrever(self.raiz, "gestor/modulos/m1/m1.js", "var r = /['\"]/g;\nel.style.color = '#ff00aa';\nvar q = 'texto';")
        self.assertIn("#ff00aa", self.valores("m1.js"))

    def test_so_arquivos_do_git(self):
        import subprocess
        if subprocess.run(["git", "--version"], capture_output=True).returncode != 0:
            self.skipTest("sem git")
        self.pagina('<i class="bg-white"></i>')
        escrever(self.raiz, "gestor/modulos/m1/lixo.js", "x.style.color='#ff00aa';")
        escrever(self.raiz, ".gitignore", "gestor/modulos/m1/lixo.js\n")
        for cmd in (["init", "-q"], ["config", "user.email", "t@t"], ["config", "user.name", "t"]):
            subprocess.run(["git", "-C", str(self.raiz)] + cmd, check=True, capture_output=True)
        self.assertNotIn("#ff00aa", self.valores())
        self.assertIn("bg-white", self.valores())


class CalibracaoPiloto(unittest.TestCase):
    """Roda no repositório real: nos arquivos migrados no commit do piloto, quase nada inequívoco deve restar."""

    @classmethod
    def setUpClass(cls):
        if not (RAIZ_REPO / "gestor" / "resources" / "pt-br" / "layouts" / "layout-administrativo-tailwind").is_dir():
            raise unittest.SkipTest("repositório sem o piloto")
        cls.r = ui.construir(RAIZ_REPO, ui.EXCECOES_PADRAO)

    def inequivocos(self, parte):
        return [a for a in self.r["_achados_internos"] if parte in a["arquivo"] and a["classificacao"] == "tema"]

    def test_arquivos_do_piloto(self):
        for parte in ("layouts/layout-administrativo-tailwind/", "components/admin-topbar-tailwind/", "modulos/admin-categorias/resources/pt-br/pages/admin-categorias-adicionar/",
                      "modulos/admin-categorias/resources/pt-br/pages/admin-categorias-editar/", "components/dashboard-cards-tailwind/dashboard-cards-tailwind.css"):
            self.assertEqual(self.inequivocos(parte), [], parte)

    def test_residuos_do_piloto_explicados(self):
        # dashboard-cards-tailwind.html: seletor de densidade, alternado por JS com as mesmas classes (exige_citacao).
        resto = self.inequivocos("pt-br/components/dashboard-cards-tailwind/dashboard-cards-tailwind.html")
        self.assertLessEqual(len(resto), 6)
        self.assertLessEqual(len(self.inequivocos("assets/interface/controles.css")), 4)

    def test_uso_ja_migrado_nao_vira_candidato(self):
        for a in self.r["_achados_internos"]:
            if a["valor"].startswith("var("):
                self.fail(a)


if __name__ == "__main__":
    unittest.main()
