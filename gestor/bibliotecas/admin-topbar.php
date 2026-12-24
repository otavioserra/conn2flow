<?php

/** REQ-228: cabeçalho administrativo. Nenhum identificador de usuário vem do cliente. */
function admin_topbar_escape($valor){
    // REQ-438: a página ainda passa pela troca de variáveis; marcador vindo de dado é só texto.
    return str_replace('[', '&#91;', htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

function admin_topbar_catalogo(){
    global $_GESTOR;
    $language = banco_escape_field($_GESTOR['linguagem-codigo']);
    $iconeCampo = banco_campo_existe('icone_tailwind', 'modulos') ? 'm.icone_tailwind' : "'star' AS icone_tailwind";
    $paginas = banco_sql("SELECT p.id, p.nome, p.caminho, p.modulo, p.opcao, p.raiz, ".$iconeCampo
        . " FROM paginas p INNER JOIN modulos m ON m.id=p.modulo AND m.language=p.language AND m.status='A'"
        . " WHERE p.status='A' AND p.language='".$language."' AND COALESCE(p.sem_permissao,0)=0"
        . " AND (p.raiz IS NOT NULL OR p.opcao='adicionar' OR p.modulo IN ('dashboard','perfil-usuario'))"
        . " ORDER BY p.nome, p.id");
    $catalogo = [];
    $permissoes = [];
    foreach((array)$paginas as $pagina){
        $modulo = $pagina['modulo'];
        if(!isset($permissoes[$modulo])) $permissoes[$modulo] = admin_consultar(fn() => gestor_permissao_modulo(false, $modulo));
        if(!$permissoes[$modulo] || !admin_topbar_caminho_seguro($pagina['caminho'])) continue;
        // Favoritos são navegação, nunca gatilhos de alteração ou telas com identificador dinâmico.
        if(!in_array($pagina['opcao'], ['', null, 'listar', 'adicionar', 'inicio'], true)
            && !($modulo === 'perfil-usuario' && $pagina['caminho'] === 'perfil-usuario/')) continue;
        if($pagina['opcao'] === 'adicionar' && !admin_consultar(fn() => gestor_acesso('adicionar', $modulo))) continue;
        $icone = (string)($pagina['icone_tailwind'] ?? '');
        $catalogo[$pagina['id']] = [
            'id' => $pagina['id'], 'nome' => $pagina['nome'],
            'url' => $_GESTOR['url-raiz'].ltrim($pagina['caminho'], '/'),
            'caminho' => $pagina['caminho'],
            'icone' => preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $icone) ? $icone : 'star',
            // REQ-352: a paleta Ctrl+K separa "ações" (páginas de adicionar) das telas.
            'tipo' => $pagina['opcao'] === 'adicionar' ? 'acao' : 'modulo',
        ];
    }
    return $catalogo;
}

/**
 * REQ-352: módulos distribuídos (REQ-315) que o usuário atual pode abrir — a MESMA lista que o menu lateral
 * recebe (`modulo_distribuido_modulos_menu()`: plano do Central ∩ módulos locais, perfil e filtros). Sem a
 * biblioteca ou sem o site ligado a um Central, lista vazia.
 */
function admin_topbar_paleta_distribuidos(){
    try {
        if(!function_exists('modulo_distribuido_modulos_menu') && function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('modulo-distribuido');
        if(!function_exists('modulo_distribuido_modulos_menu')) return [];
        $itens = modulo_distribuido_modulos_menu();
        return is_array($itens) ? $itens : [];
    } catch(\Throwable $e){
        return [];
    }
}

/**
 * REQ-352: itens da paleta de comandos (Ctrl+K / ⌘K). Tudo sai daqui, já autorizado: o catálogo da topbar (RBAC
 * por `gestor_permissao_modulo` e `gestor_acesso('adicionar')`), os distribuídos do menu lateral e as ações da
 * conta. O cliente só filtra o que recebeu; nunca monta item próprio. Caminho inseguro ou nome vazio fica de fora.
 *
 * @return array [['id','nome','url','icone','tipo' => modulo|acao|distribuido|conta, 'grupo'], ...]
 */
function admin_topbar_paleta_montar(array $catalogo, array $distribuidos, array $acoes, $urlRaiz){
    $itens = [];
    $urls = [];
    $icone = function($nome, $padrao){
        $nome = (string)$nome;
        return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $nome) ? $nome : $padrao;
    };
    $somar = function($id, $nome, $caminho, $iconeNome, $tipo, $grupo = '') use (&$itens, &$urls, $urlRaiz){
        $nome = trim((string)$nome);
        if($nome === '' || !admin_topbar_caminho_seguro($caminho)) return;
        $url = (string)$urlRaiz . ltrim((string)$caminho, '/');
        if(isset($urls[$url])) return;
        $urls[$url] = true;
        $itens[] = ['id' => (string)$id, 'nome' => mb_substr($nome, 0, 120), 'url' => $url, 'icone' => $iconeNome, 'tipo' => $tipo,
            'grupo' => mb_substr(trim((string)$grupo), 0, 64)];
    };
    foreach($catalogo as $item){
        if(!is_array($item)) continue;
        $somar('p:' . ($item['id'] ?? ''), $item['nome'] ?? '', $item['caminho'] ?? '', $icone($item['icone'] ?? '', 'star'),
            ($item['tipo'] ?? 'modulo') === 'acao' ? 'acao' : 'modulo');
    }
    foreach($distribuidos as $item){
        if(!is_array($item) || ($item['origin'] ?? null) !== 'distributed') continue;
        $somar('d:' . ($item['id'] ?? ''), $item['nome'] ?? '', $item['caminho'] ?? '', $icone($item['icone'] ?? '', 'package'), 'distribuido', $item['grupo'] ?? '');
    }
    foreach($acoes as $item){
        if(!is_array($item)) continue;
        $somar('c:' . ($item['id'] ?? ''), $item['nome'] ?? '', $item['caminho'] ?? '', $icone($item['icone'] ?? '', 'circle'), 'conta');
    }
    return $itens;
}

function admin_topbar_paleta($catalogo){
    global $_GESTOR;
    $acoes = [
        ['id' => 'perfil', 'nome' => gestor_variaveis(['id' => 'topbar-my-profile']), 'caminho' => 'perfil-usuario/', 'icone' => 'user-round'],
        ['id' => 'sair', 'nome' => gestor_variaveis(['id' => 'topbar-signout']), 'caminho' => 'signout/', 'icone' => 'log-out'],
    ];
    return admin_topbar_paleta_montar($catalogo, admin_topbar_paleta_distribuidos(), $acoes, $_GESTOR['url-raiz'] ?? '/');
}

function admin_topbar_caminho_seguro($caminho){
    return is_string($caminho) && $caminho !== ''
        && !preg_match('/[\\\\?#<>@\[\]\x00-\x20]|(^|\/)\.\.?(\/|$)|:|^\/\//', $caminho);
}

function admin_topbar_favoritos($catalogo){
    global $_GESTOR;
    $ordem = banco_campo_existe('ordem', 'usuarios_topbar_favoritos') ? 'ordem ASC, ' : '';
    $linhas = banco_sql('SELECT pagina_id FROM usuarios_topbar_favoritos WHERE id_usuarios='
        .(int)$_GESTOR['usuario-id'].' ORDER BY '.$ordem.'id_usuarios_topbar_favoritos');
    $favoritos = [];
    foreach((array)$linhas as $linha){
        if(isset($catalogo[$linha['pagina_id']])) $favoritos[] = $catalogo[$linha['pagina_id']];
    }
    return $favoritos;
}

function admin_topbar_largura_conteudo($usuarioId){
    return usuario_preferencia_obter('admin_content_width', 'normal', (int)$usuarioId);
}

function admin_topbar_renderizar(){
    global $_GESTOR;
    $usuario = gestor_usuario();
    if(empty($usuario['id_usuarios'])) return '';
    $html = gestor_componente(['id' => 'admin-topbar-tailwind']);
    $catalogo = admin_topbar_catalogo();
    $disponivel = banco_campo_existe('pagina_id', 'usuarios_topbar_favoritos');
    $favoritos = $disponivel ? admin_topbar_favoritos($catalogo) : [];
    $atual = null;
    $caminho = rtrim((string)($_GESTOR['caminho-total'] ?? ''), '/').'/';
    foreach($catalogo as $item){
        if(ltrim($item['caminho'], '/') === ltrim($caminho, '/')) $atual = $item['id'];
    }
    $avatar = ['url' => $usuario['avatar_url'] ?? null, 'origem' => $usuario['avatar_origem'] ?? 'nenhum'];
    $html = strtr($html, [
        '#topbar-nome#' => admin_topbar_escape($usuario['nome'] ?? ''),
        '#topbar-email#' => admin_topbar_escape($usuario['email'] ?? ''),
        '#topbar-perfil#' => admin_topbar_escape($usuario['perfil_nome'] ?? ''),
    ]);
    // REQ-364: o <img> vive no componente; sem foto/Gravatar o bloco sai e fica o ícone `user`. O
    // admin-topbar.js retira a imagem que falhar (arquivo removido, rede), sem `onerror` inline.
    $html = gestor_usuario_avatar_html_aplicar($html, 'topbar-avatar', $avatar);
    $estado = [
        'catalogo' => array_values($catalogo), 'favoritos' => $favoritos,
        'atual' => $atual, 'disponivel' => $disponivel,
        'larguraConteudo' => admin_topbar_largura_conteudo((int)$usuario['id_usuarios']),
        // REQ-352: paleta Ctrl+K, já filtrada pelo RBAC do usuário (ver admin_topbar_paleta_montar).
        'paleta' => admin_topbar_paleta($catalogo),
    ];
    // REQ-373: temas do seletor Aparência; a chave só existe na página que pode recebê-los.
    $aparencia = aparencia_pagina_estado((int)$usuario['id_usuarios']);
    if($aparencia !== null) $estado['aparencia'] = $aparencia;
    $html = str_replace('#topbar-state#', admin_topbar_escape(json_encode($estado)), $html);
    gestor_pagina_javascript_incluir(recursos_tag_js('global/admin-topbar.js', gestor_asset_version()));
    return $html;
}

/** Grava uma preferência do usuário da sessão; o valor precisa chegar exatamente como está no catálogo. */
function admin_topbar_preferencia_salvar($chave, $valor){
    global $_GESTOR;
    if(!is_string($valor) || trim($valor) !== $valor) return ['codigo' => 400, 'valor' => null];
    return usuario_preferencia_salvar_pedido($chave, $valor, (int)($_GESTOR['usuario-id'] ?? 0));
}

function admin_topbar_ajax(){
    global $_GESTOR;
    gestor_incluir_biblioteca('interface');
    interface_ajax_iniciar();
    $erro = function($codigo){
        global $_GESTOR;
        http_response_code($codigo);
        $_GESTOR['ajax-json'] = ['status' => 'Erro', 'message' => gestor_variaveis(['id' => $_GESTOR['ajax-opcao'] === 'admin-topbar-aparencia' ? 'topbar-appearance-error' : 'topbar-save-error'])];
    };
    if(empty($_GESTOR['usuario-id'])){ $erro(401); return; }
    if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'){ $erro(405); return; }
    if($_GESTOR['ajax-opcao'] === 'admin-topbar-largura'){
        $pedido = admin_topbar_preferencia_salvar('admin_content_width', $_POST['largura'] ?? null);
        if($pedido['codigo'] !== 200){ $erro($pedido['codigo']); return; }
        $_GESTOR['ajax-json'] = ['status' => 'Ok', 'data' => ['larguraConteudo' => $pedido['valor']]];
        interface_ajax_finalizar();
        return;
    }
    if($_GESTOR['ajax-opcao'] === 'admin-topbar-aparencia'){
        // Flag desligada ou catálogo indisponível: nada é gravado e o seletor volta ao último valor confirmado.
        if(aparencia_estado() === null){ $erro(503); return; }
        $pedido = admin_topbar_preferencia_salvar(USUARIO_APARENCIA_CHAVE, $_POST['aparencia'] ?? null);
        if($pedido['codigo'] !== 200){ $erro($pedido['codigo']); return; }
        $_GESTOR['ajax-json'] = ['status' => 'Ok', 'data' => ['aparencia' => $pedido['valor']]];
        interface_ajax_finalizar();
        return;
    }
    if(!banco_campo_existe('pagina_id', 'usuarios_topbar_favoritos')){ $erro(503); return; }
    $catalogo = admin_topbar_catalogo();
    $acao = $_GESTOR['ajax-opcao'];
    $usuarioId = (int)$_GESTOR['usuario-id'];
    if($acao === 'admin-topbar-ordenar'){
        if(!banco_campo_existe('ordem', 'usuarios_topbar_favoritos')){ $erro(503); return; }
        $paginaIds = json_decode((string)($_POST['paginaIds'] ?? ''), true);
        if(!is_array($paginaIds)){ $erro(400); return; }
        $favoritosAtuais = array_column(admin_topbar_favoritos($catalogo), 'id');
        $idsUnicos = array_unique($paginaIds);
        if(count($paginaIds) !== count($favoritosAtuais) || count($idsUnicos) !== count($paginaIds)
            || array_filter($paginaIds, function($id) use ($catalogo){ return !is_string($id) || !isset($catalogo[$id]); })){
            $erro(400); return;
        }
        $idsEsperados = $favoritosAtuais;
        $idsRecebidos = $paginaIds;
        sort($idsEsperados, SORT_STRING);
        sort($idsRecebidos, SORT_STRING);
        if($idsEsperados !== $idsRecebidos){ $erro(400); return; }
        if($paginaIds){
            $casos = [];
            $idsSql = [];
            foreach($paginaIds as $indice => $id){
                $idSql = banco_escape_field($id);
                $casos[] = "WHEN '".$idSql."' THEN ".($indice + 1);
                $idsSql[] = "'".$idSql."'";
            }
            $ok = banco_query('UPDATE usuarios_topbar_favoritos SET ordem = CASE pagina_id '
                .implode(' ', $casos).' ELSE ordem END WHERE id_usuarios='.$usuarioId
                .' AND pagina_id IN ('.implode(',', $idsSql).')');
        } else {
            $ok = true;
        }
    } else {
        $id = $_POST['paginaId'] ?? null;
        if(!in_array($acao, ['admin-topbar-adicionar', 'admin-topbar-remover'], true)
            || !is_string($id) || $id === '' || strlen($id) > 255){ $erro(400); return; }
        $paginaId = banco_escape_field($id);
        if($acao === 'admin-topbar-adicionar'){
            if(!isset($catalogo[$id])){ $erro(403); return; }
            if(banco_campo_existe('ordem', 'usuarios_topbar_favoritos')){
                $proximaOrdem = banco_sql('SELECT COALESCE(MAX(ordem), 0) + 1 AS proxima_ordem FROM usuarios_topbar_favoritos WHERE id_usuarios='.$usuarioId);
                $ordem = (int)($proximaOrdem[0]['proxima_ordem'] ?? 1);
                $ok = banco_query("INSERT INTO usuarios_topbar_favoritos (id_usuarios, pagina_id, ordem) VALUES ("
                    .$usuarioId.", '".$paginaId."', ".$ordem.") ON DUPLICATE KEY UPDATE pagina_id=VALUES(pagina_id)");
            } else {
                $ok = banco_query("INSERT INTO usuarios_topbar_favoritos (id_usuarios, pagina_id) VALUES ("
                    .$usuarioId.", '".$paginaId."') ON DUPLICATE KEY UPDATE pagina_id=VALUES(pagina_id)");
            }
        } else {
            $ok = banco_query("DELETE FROM usuarios_topbar_favoritos WHERE id_usuarios=".$usuarioId." AND pagina_id='".$paginaId."'");
        }
    }
    if($ok === false){ $erro(500); return; }
    $_GESTOR['ajax-json'] = ['status' => 'Ok', 'data' => ['favoritos' => admin_topbar_favoritos($catalogo)]];
    interface_ajax_finalizar();
}
