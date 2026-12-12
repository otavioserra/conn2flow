<?php

declare(strict_types=1);

namespace Conn2Flow\Cli\Support\Docs;

/**
 * Classes Tailwind do conteúdo das docs (req-178), no visual do conn2flow-site: fundo
 * azul-marinho, destaque ciano rgb(29,170,198), texto claro. Ficam explícitas no HTML do
 * recurso para o compilador de CSS do projeto enxergá-las.
 */
final class DocsTheme
{
    public const ELEMENTS = [
        'h1' => 'scroll-mt-24 text-3xl md:text-4xl font-black tracking-tight text-white mb-6',
        'h2' => 'scroll-mt-24 text-2xl font-bold text-white mt-12 mb-4 pb-2 border-b border-white/10',
        'h3' => 'scroll-mt-24 text-xl font-semibold text-white mt-8 mb-3',
        'h4' => 'text-lg font-semibold text-white mt-6 mb-2',
        'p' => 'text-gray-300 leading-7 my-4',
        'ul' => 'list-disc pl-6 my-4 space-y-2 text-gray-300 marker:text-[rgb(29,170,198)]',
        'ol' => 'list-decimal pl-6 my-4 space-y-2 text-gray-300 marker:text-[rgb(29,170,198)]',
        'li' => 'leading-7',
        'a' => 'text-[rgb(29,170,198)] underline decoration-[rgb(29,170,198)]/40 underline-offset-4 hover:decoration-[rgb(29,170,198)] transition-colors',
        'strong' => 'font-semibold text-white',
        'em' => 'italic',
        'code' => 'rounded bg-white/10 px-1.5 py-0.5 font-mono text-[0.875em] text-[rgb(125,220,240)]',
        'pre' => 'overflow-x-auto rounded-xl border border-white/10 bg-[rgb(13,22,38)] p-4 text-sm leading-6',
        'pre code' => 'font-mono text-gray-200',
        'blockquote' => 'my-6 border-l-4 border-[rgb(29,170,198)]/60 pl-4 text-gray-400 italic',
        'table' => 'w-full text-left text-sm',
        'thead' => 'border-b border-white/20',
        'th' => 'px-3 py-2 font-semibold text-white',
        'td' => 'px-3 py-2 align-top text-gray-300 border-t border-white/5',
        'hr' => 'my-10 border-white/10',
        'img' => 'my-6 rounded-xl border border-white/10',
    ];

    public const CODE_FRAME = 'relative group my-6';
    public const COPY_BUTTON = 'absolute top-2 right-2 rounded-md border border-white/10 bg-white/5 p-1.5 text-gray-400 opacity-0 group-hover:opacity-100 hover:text-white transition';
    public const COPY_ICON = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
    public const TABLE_FRAME = 'my-6 overflow-x-auto rounded-xl border border-white/10';
    public const CALLOUT_BODY = 'text-sm text-gray-200';

    public const CALLOUTS = [
        'NOTE' => ['box' => 'my-6 rounded-xl border border-sky-400/30 bg-sky-400/10 px-4 py-3', 'title' => 'text-xs font-bold uppercase tracking-wider text-sky-300'],
        'TIP' => ['box' => 'my-6 rounded-xl border border-emerald-400/30 bg-emerald-400/10 px-4 py-3', 'title' => 'text-xs font-bold uppercase tracking-wider text-emerald-300'],
        'IMPORTANT' => ['box' => 'my-6 rounded-xl border border-violet-400/30 bg-violet-400/10 px-4 py-3', 'title' => 'text-xs font-bold uppercase tracking-wider text-violet-300'],
        'WARNING' => ['box' => 'my-6 rounded-xl border border-amber-400/30 bg-amber-400/10 px-4 py-3', 'title' => 'text-xs font-bold uppercase tracking-wider text-amber-300'],
        'CAUTION' => ['box' => 'my-6 rounded-xl border border-rose-400/30 bg-rose-400/10 px-4 py-3', 'title' => 'text-xs font-bold uppercase tracking-wider text-rose-300'],
    ];

    public const TOC_LINK = 'block py-1 text-gray-400 hover:text-white transition-colors';
    public const TOC_LINK_L3 = 'block py-1 pl-3 text-gray-500 hover:text-white transition-colors';
    public const NAV_CARD = 'flex-1 rounded-xl border border-white/10 bg-white/5 p-4 hover:border-[rgb(29,170,198)]/60 transition-colors';
    public const NAV_LABEL = 'text-xs uppercase tracking-wider text-gray-500';
    public const NAV_TITLE = 'mt-1 font-semibold text-white';
    public const BADGE = 'inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-400/10 px-3 py-1 text-xs text-emerald-300';
    public const CODE_PATH = 'not-prose mb-6 flex flex-wrap items-center gap-2 text-sm';
    public const CODE_PATH_LABEL = 'text-xs uppercase tracking-wider text-gray-500';
    public const SOURCE_LINK = 'break-all font-mono text-xs text-gray-400 hover:text-[rgb(29,170,198)] transition-colors';

    // ===================================================================== seletor de perfil do leitor

    /**
     * Perfis do leitor, na ordem do seletor. O `index.md` de cada idioma liga cada perfil a um título
     * `###` da página pelo frontmatter (`profile_business: <âncora>` etc.).
     */
    public const PROFILE_KEYS = ['business', 'agencies', 'developers'];

    /** Chave do `localStorage` com o perfil escolhido. */
    public const PROFILE_STORAGE_KEY = 'c2f-docs-profile';

    public const PROFILE_BOX = 'not-prose my-8 rounded-2xl border border-[rgb(29,170,198)]/30 bg-[rgb(29,170,198)]/5 p-5';
    public const PROFILE_BAR = 'not-prose mb-8 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-sm';
    public const PROFILE_TITLE = 'text-base font-bold text-white';
    public const PROFILE_HINT = 'mt-1 mb-4 text-sm text-gray-400';
    public const PROFILE_LABEL = 'text-xs font-bold uppercase tracking-wider text-gray-500';
    public const PROFILE_BUTTON = 'rounded-full border border-white/15 bg-white/5 px-3 py-1 text-sm text-gray-300 hover:border-[rgb(29,170,198)]/60 hover:text-white transition aria-pressed:border-[rgb(29,170,198)] aria-pressed:bg-[rgb(29,170,198)]/20 aria-pressed:text-white';
    public const PROFILE_BUTTON_SMALL = 'rounded-full border border-white/15 bg-white/5 px-2.5 py-0.5 text-xs text-gray-300 hover:border-[rgb(29,170,198)]/60 hover:text-white transition aria-pressed:border-[rgb(29,170,198)] aria-pressed:bg-[rgb(29,170,198)]/20 aria-pressed:text-white';
    public const PROFILE_PANEL = 'mt-3 flex flex-wrap items-baseline gap-x-4 gap-y-1';
    public const PROFILE_LINK = 'text-[rgb(29,170,198)] underline decoration-[rgb(29,170,198)]/40 underline-offset-4 hover:decoration-[rgb(29,170,198)]';
    /** Moldura que o script põe em volta de cada trilha da página inicial; a escolhida ganha destaque. */
    public const PROFILE_GROUP = 'my-2 -mx-4 rounded-xl border border-transparent px-4 py-1 transition-colors data-[active=true]:border-[rgb(29,170,198)]/40 data-[active=true]:bg-[rgb(29,170,198)]/5';

    /** Textos padrão do seletor; `labels.<idioma>.profiles` na configuração das docs sobrepõe. */
    public const PROFILE_TEXTS = [
        'pt-br' => [
            'title' => 'Qual é o seu perfil?',
            'hint' => 'Escolha uma trilha e esta página passa a mostrá-la primeiro, em destaque. Nenhuma página fica escondida: todas continuam abertas para qualquer perfil.',
            'bar' => 'Seu perfil',
            'recommended' => 'Recomendado para você',
            'empty' => 'Escolha um perfil para ver atalhos recomendados.',
        ],
        'en' => [
            'title' => 'What is your profile?',
            'hint' => 'Pick a track and this page shows it first, highlighted. Nothing is hidden: every page stays open to every profile.',
            'bar' => 'Your profile',
            'recommended' => 'Recommended for you',
            'empty' => 'Pick a profile to see recommended shortcuts.',
        ],
    ];

    /**
     * Seletor de perfil do leitor (HTML + script). Sai com `hidden`: sem JavaScript a página fica como
     * o Markdown a escreveu, completa e legível. Com JavaScript o script mostra o seletor, lembra a
     * escolha no `localStorage` e:
     *   - na página inicial (`$home`), põe a trilha escolhida primeiro e a destaca;
     *   - nas demais páginas, mostra os atalhos recomendados do perfil escolhido.
     *
     * @param list<array{key: string, label: string, anchor: string, links: list<array{href: string, text: string}>}> $profiles
     *        `label` em texto puro; `href` e `text` dos atalhos já em HTML (vêm do Markdown renderizado).
     * @param array<string, string> $texts
     */
    public static function profileSelector(array $profiles, array $texts, bool $home): string
    {
        if (count($profiles) < 2) {
            return '';
        }
        $e = static fn (string $s): string => str_replace(['@[[', ']]@'], ['&#64;[[', ']]&#64;'], htmlspecialchars($s, ENT_QUOTES, 'UTF-8'));
        $buttons = '';
        foreach ($profiles as $p) {
            $buttons .= '<button type="button" class="' . ($home ? self::PROFILE_BUTTON : self::PROFILE_BUTTON_SMALL) . '" data-docs-profile="' . $e($p['key']) . '"'
                . ($home ? ' data-docs-profile-anchor="' . $e($p['anchor']) . '"' : '') . ' aria-pressed="false">' . $e($p['label']) . '</button>';
        }

        if ($home) {
            $html = '<section class="' . self::PROFILE_BOX . '" data-docs-profiles hidden>'
                . '<p class="' . self::PROFILE_TITLE . '">' . $e($texts['title'] ?? '') . '</p>'
                . '<p class="' . self::PROFILE_HINT . '">' . $e($texts['hint'] ?? '') . '</p>'
                . '<div class="flex flex-wrap gap-2" role="group" aria-label="' . $e($texts['title'] ?? '') . '">' . $buttons . '</div>'
                . '</section>';
        } else {
            $panels = '';
            foreach ($profiles as $p) {
                if ($p['links'] === []) {
                    continue;
                }
                $items = '';
                foreach ($p['links'] as $l) {
                    $items .= '<a href="' . $l['href'] . '" class="' . self::PROFILE_LINK . '">' . $l['text'] . '</a>';
                }
                $panels .= '<div class="' . self::PROFILE_PANEL . '" data-docs-profile-panel="' . $e($p['key']) . '" hidden>'
                    . '<span class="' . self::PROFILE_LABEL . '">' . $e($texts['recommended'] ?? '') . '</span>' . $items . '</div>';
            }
            $html = '<section class="' . self::PROFILE_BAR . '" data-docs-profiles hidden>'
                . '<div class="flex flex-wrap items-center gap-2" role="group" aria-label="' . $e($texts['bar'] ?? '') . '">'
                . '<span class="' . self::PROFILE_LABEL . '">' . $e($texts['bar'] ?? '') . '</span>' . $buttons . '</div>'
                . '<p class="mt-2 text-xs text-gray-500" data-docs-profile-empty>' . $e($texts['empty'] ?? '') . '</p>'
                . $panels . '</section>';
        }

        return $html . self::profileScript();
    }

    /** Comportamento do seletor. Idempotente: com dois seletores na página, roda uma vez só. */
    public static function profileScript(): string
    {
        return '<script>(function(){if(window.c2fDocsProfiles)return;window.c2fDocsProfiles=1;'
            // Barras sem escape: o compilador de CSS precisa ler as classes da moldura como estão.
            . 'var K=' . json_encode(self::PROFILE_STORAGE_KEY) . ',G=' . json_encode(self::PROFILE_GROUP, JSON_UNESCAPED_SLASHES) . ';'
            . 'function go(){var roots=document.querySelectorAll("[data-docs-profiles]");if(!roots.length)return;'
            . 'var saved=null;try{saved=localStorage.getItem(K);}catch(e){}'
            . 'var groups={},order=[],end=null;'
            . 'document.querySelectorAll("[data-docs-profile-anchor]").forEach(function(b){var k=b.getAttribute("data-docs-profile"),h=document.getElementById(b.getAttribute("data-docs-profile-anchor"));'
            . 'if(!h||groups[k]||!h.parentNode)return;var w=document.createElement("div");w.className=G;h.parentNode.insertBefore(w,h);var n=h;'
            . 'do{var nx=n.nextSibling;w.appendChild(n);n=nx;}while(n&&!(n.nodeType===1&&/^H[1-3]$/.test(n.tagName)));groups[k]=w;order.push(k);});'
            . 'if(order.length){var last=groups[order[order.length-1]];end=document.createComment("docs-profiles");last.parentNode.insertBefore(end,last.nextSibling);}'
            . 'function apply(k){document.querySelectorAll("[data-docs-profile]").forEach(function(b){b.setAttribute("aria-pressed",b.getAttribute("data-docs-profile")===k?"true":"false");});'
            . 'document.querySelectorAll("[data-docs-profile-panel]").forEach(function(p){p.hidden=p.getAttribute("data-docs-profile-panel")!==k;});'
            . 'document.querySelectorAll("[data-docs-profile-empty]").forEach(function(p){p.hidden=!!k;});'
            . 'if(end){var seq=order.slice();if(k&&groups[k]){seq.splice(seq.indexOf(k),1);seq.unshift(k);}'
            . 'seq.forEach(function(x){groups[x].setAttribute("data-active",x===k?"true":"false");end.parentNode.insertBefore(groups[x],end);});}}'
            . 'document.querySelectorAll("[data-docs-profile]").forEach(function(b){b.addEventListener("click",function(){var k=b.getAttribute("data-docs-profile");try{localStorage.setItem(K,k);}catch(e){}apply(k);});});'
            . 'roots.forEach(function(r){r.hidden=false;});'
            . 'apply(saved&&document.querySelector("[data-docs-profile=\""+saved.replace(/[^a-z-]/g,"")+"\"]")?saved:null);}'
            . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",go,{once:true});else go();})();</script>';
    }
}
