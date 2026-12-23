<?php
/**
 * REQ-374 / BATCH-384: política do cadastro público (fechado por padrão).
 *
 * Chave do `.env` (editada em Ambiente → Usuário → Cadastro público):
 * - `SIGNUP_PUBLIC_ENABLED=true|false` — abre a criação pública de contas. Ausente, vazio ou inválido
 *   significa FECHADO. Só o texto exato `true` abre.
 *
 * Decisão central por finalidade (`cadastro_publico_decidir`):
 * - Finalidades públicas (`nativo`, `oauth-novo`): exigem política aberta OU canal autorizado validado
 *   no servidor (filtro `cadastro-publico` / `canal.autorizado`, padrão `false`).
 * - Finalidades que não criam conta pública (`login`, `recuperacao`, `convite`, `administrativo`,
 *   `contratacao`): sempre liberadas por esta política, com suas próprias travas.
 * - `convite` aqui só diz que a política pública não se aplica; NÃO comprova convite. No convite de grupo
 *   (REQ-385) a prova é o contexto validado por `cadastro-convite.php` na transação que cria a conta.
 * - Qualquer outra finalidade: recusada (falha fechada).
 *
 * Elegibilidade de perfil público (`cadastro_publico_perfil_privilegiado` / `cadastro_publico_perfil_resolver`):
 * - Compartilhada entre `perfil-usuario` (cadastro/fallback/plano) e `admin-environment` (exibição).
 * - Recusa perfil inativo, ambíguo (>1 no idioma), idioma divergente ou privilegiado (nome `administradores`,
 *   listado em `AUTH_API_ALLOWED_PROFILES`, qualquer módulo `admin-*` ou de governança do core, ou qualquer
 *   operação em `usuarios_perfis_modulos_operacoes`).
 */

if(!function_exists('cadastro_publico_finalidades')){

/** Finalidades que dependem da política aberta. */
function cadastro_publico_finalidades_publicas(){
	return Array('nativo', 'oauth-novo');
}

/** Finalidades que não criam conta pública e nunca são barradas por esta política. */
function cadastro_publico_finalidades_livres(){
	return Array('login', 'recuperacao', 'convite', 'administrativo', 'contratacao');
}

/** Alias de leitura para documentação/testes. */
function cadastro_publico_finalidades(){
	return array_merge(cadastro_publico_finalidades_publicas(), cadastro_publico_finalidades_livres());
}

/**
 * Módulos de governança/administração do Core (além de todo prefixo `admin-*`) que tornam um perfil
 * privilegiado e inelegível para cadastro público.
 */
function cadastro_publico_modulos_privilegiados(){
	return Array(
		'usuarios',
		'usuarios-perfis',
		'usuarios-planos',
		'usuarios-hospedeiro-perfis-admin',
		'modulos',
		'modulos-grupos',
		'modulos-operacoes',
		'variables',
		'cookie-consent',
		'pages-index',
	);
}

/**
 * Estado efetivo da configuração. Função PURA quando `$env` é informado.
 *
 * @param array|null $env Mapa de variáveis (padrão `$_ENV`).
 * @return array{aberto:bool,origem:string} `origem`: `env` (explícito true/false), `ausente` ou `invalida`.
 */
function cadastro_publico_estado($env = null){
	if($env === null) $env = isset($_ENV) && is_array($_ENV) ? $_ENV : Array();

	if(!is_array($env) || !array_key_exists('SIGNUP_PUBLIC_ENABLED', $env)){
		return Array('aberto' => false, 'origem' => 'ausente');
	}

	$valor = $env['SIGNUP_PUBLIC_ENABLED'];
	if(is_string($valor)){
		$valor = trim($valor);
		if($valor === 'true') return Array('aberto' => true, 'origem' => 'env');
		if($valor === 'false') return Array('aberto' => false, 'origem' => 'env');
		if($valor === '') return Array('aberto' => false, 'origem' => 'ausente');
	}

	return Array('aberto' => false, 'origem' => 'invalida');
}

/** Política padrão: lê o `.env`. Devolve `true` somente quando aberto. */
function cadastro_publico_politica_env($finalidade, $contexto = Array()){
	return cadastro_publico_estado()['aberto'];
}

/**
 * Canal autorizado validado no servidor (ex.: funil de contratação do projeto).
 *
 * O filtro recebe `false` e só deve devolver `true` quando o projeto já validou, no servidor, o
 * fluxo corrente (nunca por parâmetro cru do cliente). Fora do filtro, nenhum canal é autorizado.
 */
function cadastro_publico_canal_autorizado($finalidade, $contexto = Array()){
	if(!function_exists('hook_apply_filters') && function_exists('gestor_incluir_biblioteca')){
		gestor_incluir_biblioteca('hooks');
	}
	if(!function_exists('hook_apply_filters')) return false;

	return hook_apply_filters('cadastro-publico', 'canal.autorizado', false, $finalidade, $contexto) === true;
}

/**
 * Decide se a finalidade pode prosseguir. Falha fechada.
 *
 * @param string $finalidade Uma de `cadastro_publico_finalidades()`.
 * @param array $contexto Dados auxiliares (sem segredos).
 * @param callable|null $politica `fn(string $finalidade, array $contexto): bool`; padrão: `.env`.
 * @param callable|null $canal `fn(string $finalidade, array $contexto): bool`; padrão: filtro de hooks.
 * @return array{permitido:bool,motivo:string,finalidade:string}
 */
function cadastro_publico_decidir($finalidade, $contexto = Array(), $politica = null, $canal = null){
	$finalidade = is_string($finalidade) ? $finalidade : '';
	$base = Array('permitido' => false, 'motivo' => 'finalidade-desconhecida', 'finalidade' => $finalidade);

	if(in_array($finalidade, cadastro_publico_finalidades_livres(), true)){
		$base['permitido'] = true;
		$base['motivo'] = 'finalidade-livre';
		return $base;
	}

	if(!in_array($finalidade, cadastro_publico_finalidades_publicas(), true)) return $base;

	$politica = is_callable($politica) ? $politica : 'cadastro_publico_politica_env';
	if($politica($finalidade, is_array($contexto) ? $contexto : Array()) === true){
		$base['permitido'] = true;
		$base['motivo'] = 'politica-aberta';
		return $base;
	}

	$canal = is_callable($canal) ? $canal : 'cadastro_publico_canal_autorizado';
	if($canal($finalidade, is_array($contexto) ? $contexto : Array()) === true){
		$base['permitido'] = true;
		$base['motivo'] = 'canal-autorizado';
		return $base;
	}

	$base['motivo'] = 'cadastro-fechado';
	return $base;
}

/** Atalho booleano de `cadastro_publico_decidir`. */
function cadastro_publico_permitido($finalidade, $contexto = Array(), $politica = null, $canal = null){
	return cadastro_publico_decidir($finalidade, $contexto, $politica, $canal)['permitido'];
}

/**
 * Registra a recusa sem dados pessoais nem segredos (somente finalidade, motivo e origem).
 */
function cadastro_publico_auditar($decisao, $canal = ''){
	if(!function_exists('log_disco') && function_exists('gestor_incluir_biblioteca')){
		gestor_incluir_biblioteca('log');
	}
	if(!function_exists('log_disco')) return;

	$linha = 'cadastro-publico recusado finalidade='.preg_replace('/[^a-z-]/', '', (string)($decisao['finalidade'] ?? '')).
		' motivo='.preg_replace('/[^a-z-]/', '', (string)($decisao['motivo'] ?? '')).
		' canal='.preg_replace('/[^a-z0-9_-]/i', '', (string)$canal);
	log_disco($linha, 'cadastro-publico');
}

/**
 * Critério explícito de privilégio para perfil público. Função PURA.
 *
 * Um perfil é considerado privilegiado (e recusado no cadastro público) se:
 * - seu `id` é `administradores`;
 * - seu `id_usuarios_perfis` consta em `AUTH_API_ALLOWED_PROFILES`;
 * - possui qualquer módulo `admin-*` ou módulo de governança do Core (`cadastro_publico_modulos_privilegiados()`);
 * - possui qualquer operação em `usuarios_perfis_modulos_operacoes` (todas as operações do Core são privilegiadas).
 *
 * @param array|null $perfil Linha de `usuarios_perfis`.
 * @param array $modulos Lista de ids de módulos concedidos ao perfil.
 * @param array $operacoes Lista de ids de operações concedidas ao perfil.
 * @param array|null $apiPermitidos Lista de ids numéricos de `AUTH_API_ALLOWED_PROFILES`.
 * @return bool true quando o perfil é privilegiado e deve ser recusado.
 */
function cadastro_publico_perfil_privilegiado($perfil, $modulos = Array(), $operacoes = Array(), $apiPermitidos = null){
	if(!is_array($perfil) || empty($perfil['id_usuarios_perfis'])) return true;

	if(isset($perfil['id']) && strtolower(trim((string)$perfil['id'])) === 'administradores'){
		return true;
	}

	if($apiPermitidos === null){
		$lista = isset($_ENV['AUTH_API_ALLOWED_PROFILES']) ? (string)$_ENV['AUTH_API_ALLOWED_PROFILES'] : '1';
		$apiPermitidos = array_values(array_filter(array_map('trim', explode(',', $lista)), static fn($v) => $v !== ''));
	}
	if(in_array((string)$perfil['id_usuarios_perfis'], array_map('strval', $apiPermitidos), true)){
		return true;
	}

	$privModulos = cadastro_publico_modulos_privilegiados();
	if(is_array($modulos)){
		foreach($modulos as $mod){
			$m = strtolower(trim((string)$mod));
			if($m === '') continue;
			if(strpos($m, 'admin-') === 0 || in_array($m, $privModulos, true)){
				return true;
			}
		}
	}

	if(is_array($operacoes)){
		foreach($operacoes as $op){
			if(trim((string)$op) !== ''){
				return true;
			}
		}
	}

	return false;
}

/**
 * Valida o perfil escolhido para o cadastro público. Função PURA.
 *
 * Recusa configuração ambígua (nenhum perfil), perfil inativo, perfil privilegiado (incluindo
 * módulos administrativos ou operações privilegiadas) e idioma divergente.
 *
 * @param array|null $perfil Linha de `usuarios_perfis` (`id_usuarios_perfis`, `id`, `status`, `language`).
 * @param string $idioma Idioma da requisição.
 * @param bool $privilegiado Sinalização explícita de privilégio (ou combinado com `$modulos`/`$operacoes`).
 * @param array $modulos Módulos concedidos ao perfil (opcional).
 * @param array $operacoes Operações concedidas ao perfil (opcional).
 * @param array|null $apiPermitidos Lista de perfis de API (opcional; `[]` para não ler `$_ENV`).
 * @return bool
 */
function cadastro_publico_perfil_elegivel($perfil, $idioma, $privilegiado = false, $modulos = Array(), $operacoes = Array(), $apiPermitidos = Array()){
	if(!is_array($perfil) || empty($perfil['id_usuarios_perfis'])) return false;
	if($privilegiado) return false;
	if(($perfil['status'] ?? '') !== 'A') return false;
	if(isset($perfil['language']) && $perfil['language'] !== '' && (string)$perfil['language'] !== (string)$idioma) return false;
	if(cadastro_publico_perfil_privilegiado($perfil, $modulos, $operacoes, $apiPermitidos)) return false;

	return true;
}

/**
 * Verifica se o pacote de permissões retornado representa uma leitura conclusiva das duas relações
 * (`usuarios_perfis_modulos` e `usuarios_perfis_modulos_operacoes`). Função PURA, fail-closed.
 *
 * Recusa `null`, não-array, `ok !== true` (quando presente) ou ausência de qualquer uma das listas.
 */
function cadastro_publico_permissoes_validas($perms){
	if(!is_array($perms)) return false;
	if(array_key_exists('ok', $perms) && $perms['ok'] !== true) return false;
	if(!array_key_exists('modulos', $perms) || !is_array($perms['modulos'])) return false;
	if(!array_key_exists('operacoes', $perms) || !is_array($perms['operacoes'])) return false;

	return true;
}

/**
 * Carrega módulos e operações de um perfil usando `banco_query` diretamente para distinguir
 * consulta bem-sucedida com 0 linhas (`ok=true`) de erro de consulta (`false` -> `ok=false`).
 * Não altera o contrato global de `banco.php`.
 *
 * @return array{ok:bool,modulos:array<int,string>,operacoes:array<int,string>}
 */
function cadastro_publico_perfil_permissoes_banco($perfilSlug){
	$falha = Array('ok' => false, 'modulos' => Array(), 'operacoes' => Array());
	$slug = trim((string)$perfilSlug);
	if($slug === '' || !function_exists('banco_query') || !function_exists('banco_fetch_assoc') || !function_exists('banco_escape_field')){
		return $falha;
	}

	$esc = banco_escape_field($slug);

	$resMods = banco_query("SELECT modulo FROM usuarios_perfis_modulos WHERE perfil='".$esc."'");
	if($resMods === false) return $falha;

	$modulos = Array();
	while($r = banco_fetch_assoc($resMods)){
		if(!empty($r['modulo'])) $modulos[] = (string)$r['modulo'];
	}

	$resOps = banco_query("SELECT operacao FROM usuarios_perfis_modulos_operacoes WHERE perfil='".$esc."'");
	if($resOps === false) return $falha;

	$operacoes = Array();
	while($r = banco_fetch_assoc($resOps)){
		if(!empty($r['operacao'])) $operacoes[] = (string)$r['operacao'];
	}

	return Array(
		'ok' => true,
		'modulos' => array_values(array_unique($modulos)),
		'operacoes' => array_values(array_unique($operacoes)),
	);
}

/**
 * Resolução compartilhada de perfil público (padrão, fallback ou plano).
 *
 * Usada por `perfil-usuario` (escrita) e `admin-environment` (exibição), garantindo paridade exata:
 * ambas consideram registros ativos e inativos (status != 'D') para detectar ambiguidade, aplicam o
 * mesmo fallback (`usuario-perfil-id-padrao`) e validam privilégios por módulos e operações.
 *
 * @param string $idioma Idioma alvo (`pt-br`, `en`, ...).
 * @param int $fallbackId Valor de `$_CONFIG['usuario-perfil-id-padrao']` (usado só quando não há padrão no idioma).
 * @param string|null $plano Slug de plano quando resolvendo um plano específico; `null` para o perfil padrão.
 * @param array|null $apiPermitidos Lista de `AUTH_API_ALLOWED_PROFILES` (`null` lê de `$_ENV`).
 * @param array|null $deps Injeção para testes: `padroes`, `fallback`, `planos`, `permissoes`.
 * @return array{valido:bool,motivo:string,perfil:?array,modulos:array,operacoes:array,privilegiado:bool,origem:string}
 */
function cadastro_publico_perfil_resolver($idioma, $fallbackId = 0, $plano = null, $apiPermitidos = null, $deps = null){
	$idioma = (string)$idioma;
	$campos = Array('id_usuarios_perfis', 'id', 'nome', 'status', 'language');
	$res = Array(
		'valido' => false,
		'motivo' => 'perfil-ausente',
		'perfil' => null,
		'modulos' => Array(),
		'operacoes' => Array(),
		'privilegiado' => false,
		'origem' => $plano !== null && $plano !== '' ? 'plano' : 'padrao',
	);

	if($plano !== null && $plano !== ''){
		if(is_array($deps) && isset($deps['planos']) && is_callable($deps['planos'])){
			$linhas = $deps['planos']($plano, $idioma);
		} else {
			$linhas = banco_select_name(
				banco_campos_virgulas($campos),
				'usuarios_perfis',
				"WHERE id='".banco_escape_field($plano)."' AND language='".banco_escape_field($idioma)."' AND status!='D'"
			);
		}

		if(is_array($linhas) && count($linhas) > 1){
			$res['motivo'] = 'plano-ambiguo';
			return $res;
		}
		if(!is_array($linhas) || count($linhas) === 0){
			$res['motivo'] = 'plano-inexistente';
			return $res;
		}
		$perfil = $linhas[0];
	} else {
		if(is_array($deps) && isset($deps['padroes']) && is_callable($deps['padroes'])){
			$padroes = $deps['padroes']($idioma);
		} else {
			$padroes = banco_select_name(
				banco_campos_virgulas($campos),
				'usuarios_perfis',
				"WHERE padrao IS NOT NULL AND language='".banco_escape_field($idioma)."' AND status!='D'"
			);
		}

		if(is_array($padroes) && count($padroes) > 1){
			$res['motivo'] = 'perfil-ambiguo';
			return $res;
		}

		if(is_array($padroes) && count($padroes) === 1){
			$perfil = $padroes[0];
			$res['origem'] = 'padrao';
		} else {
			$fallbackId = (int)$fallbackId;
			if($fallbackId <= 0) return $res;

			$res['origem'] = 'fallback';
			if(is_array($deps) && isset($deps['fallback']) && is_callable($deps['fallback'])){
				$perfil = $deps['fallback']($fallbackId);
			} else {
				$perfil = banco_select(Array(
					'unico' => true,
					'tabela' => 'usuarios_perfis',
					'campos' => $campos,
					'extra' => "WHERE id_usuarios_perfis='".$fallbackId."' AND status!='D'",
				));
			}
			if(!is_array($perfil) || empty($perfil['id_usuarios_perfis'])) return $res;
		}
	}

	$res['perfil'] = $perfil;

	$perfilSlug = trim((string)($perfil['id'] ?? ''));
	if($perfilSlug === ''){
		$res['motivo'] = 'permissoes-indisponiveis';
		$res['privilegiado'] = true;
		return $res;
	}

	if(is_array($deps) && isset($deps['permissoes']) && is_callable($deps['permissoes'])){
		$perms = $deps['permissoes']($perfilSlug);
	} else {
		$perms = cadastro_publico_perfil_permissoes_banco($perfilSlug);
	}

	if(!cadastro_publico_permissoes_validas($perms)){
		$res['motivo'] = 'permissoes-indisponiveis';
		$res['privilegiado'] = true;
		return $res;
	}

	$res['modulos'] = $perms['modulos'];
	$res['operacoes'] = $perms['operacoes'];
	$res['privilegiado'] = cadastro_publico_perfil_privilegiado($perfil, $res['modulos'], $res['operacoes'], $apiPermitidos);

	if(($perfil['status'] ?? '') !== 'A'){
		$res['motivo'] = 'perfil-inativo';
		return $res;
	}
	if(isset($perfil['language']) && $perfil['language'] !== '' && (string)$perfil['language'] !== $idioma){
		$res['motivo'] = 'perfil-idioma-invalido';
		return $res;
	}
	if($res['privilegiado']){
		$res['motivo'] = 'perfil-privilegiado';
		return $res;
	}

	$res['valido'] = true;
	$res['motivo'] = 'ok';
	return $res;
}

// ===== Perfil padrão por idioma (REQ-410)

/** Linhas marcadas como padrão (não excluídas), de um idioma ou de todos. `false` quando a leitura falha. */
function cadastro_publico_perfis_padrao_linhas($idioma = null){
	$res = banco_query("SELECT id_usuarios_perfis, id, nome, status, language FROM usuarios_perfis WHERE padrao IS NOT NULL AND status!='D'"
		.($idioma === null ? '' : " AND language='".banco_escape_field((string)$idioma)."'")." ORDER BY id_usuarios_perfis");
	if($res === false) return false;

	$linhas = Array();
	while(is_array($linha = banco_fetch_assoc($res))) $linhas[] = $linha;

	return $linhas;
}

/**
 * Padrão vigente de um idioma, para mostrar na tela e detectar troca obsoleta. Só leitura.
 *
 * `valido` e `motivo` são do resolvedor, sem o fallback de configuração. `versao` identifica o que foi mostrado.
 *
 * @return array{ok:bool,idioma:string,situacao:string,perfis:array,versao:string,valido:bool,motivo:string}
 *         `situacao`: `unico`, `ausente`, `ambiguo` ou `indisponivel`.
 */
function cadastro_publico_perfil_padrao_estado($idioma, $apiPermitidos = null){
	$idioma = (string)$idioma;
	$linhas = cadastro_publico_perfis_padrao_linhas($idioma);
	if($linhas === false){
		return Array('ok' => false, 'idioma' => $idioma, 'situacao' => 'indisponivel', 'perfis' => Array(), 'versao' => '', 'valido' => false, 'motivo' => 'leitura-falhou');
	}
	$resolvido = cadastro_publico_perfil_resolver($idioma, 0, null, $apiPermitidos, Array('padroes' => static function() use ($linhas){ return $linhas; }));

	return Array(
		'ok' => true,
		'idioma' => $idioma,
		'situacao' => count($linhas) === 1 ? 'unico' : ($linhas ? 'ambiguo' : 'ausente'),
		'perfis' => $linhas,
		'versao' => $idioma.':'.implode(',', array_column($linhas, 'id_usuarios_perfis')),
		'valido' => $resolvido['valido'],
		'motivo' => $resolvido['motivo'],
	);
}

/** Idiomas com um único padrão, e ativo: `idioma => id_usuarios_perfis`. Nenhuma escrita pode tirar um deles daqui. `false` se a leitura falha. */
function cadastro_publico_perfis_padrao_ativos(){
	$linhas = cadastro_publico_perfis_padrao_linhas();
	if($linhas === false) return false;

	$porIdioma = Array();
	foreach($linhas as $linha) $porIdioma[(string)$linha['language']][] = $linha;
	$ativos = Array();
	foreach($porIdioma as $idioma => $doIdioma){
		if(count($doIdioma) === 1 && $doIdioma[0]['status'] === 'A') $ativos[$idioma] = (int)$doIdioma[0]['id_usuarios_perfis'];
	}

	return $ativos;
}

/** Os mesmos idiomas, só quando o cadastro aceita o padrão vigente. `false` se a leitura falha. */
function cadastro_publico_perfis_padrao_aceitos($apiPermitidos = null){
	$ativos = cadastro_publico_perfis_padrao_ativos();
	if($ativos === false) return false;
	foreach(array_keys($ativos) as $idioma){
		$estado = cadastro_publico_perfil_padrao_estado($idioma, $apiPermitidos);
		if(!$estado['ok'] || $estado['motivo'] === 'permissoes-indisponiveis') return false;
		if(!$estado['valido']) unset($ativos[$idioma]);
	}

	return $ativos;
}

/**
 * Troca explícita do padrão de UM idioma, atômica e sob a trava da instalação.
 *
 * Não decide se o operador pode: chamar dentro da escrita de `autoridade_perfil_mudar()`, depois de gravar as
 * permissões, e devolver a recusa para desfazer tudo.
 *
 * @param int $idPerfil Linha que passa a ser o padrão.
 * @param string $versao `versao` do estado que a tela mostrou.
 * @param array|null $apiPermitidos Lista de publicação; `null` lê o `.env` em disco.
 * @return array{ok:bool,code:string,anteriores?:int[]} Recusas: `PADRAO_OBSOLETO`, `PADRAO_INELEGIVEL` ou as da trava.
 */
function cadastro_publico_perfil_padrao_trocar($idPerfil, $idioma, $versao, $apiPermitidos = null){
	require_once __DIR__.'/autoridade-administrativa.php';

	return autoridade_executar(static function() use ($idPerfil, $idioma, $versao, $apiPermitidos){
		$idPerfil = (int)$idPerfil;
		$idioma = (string)$idioma;
		$recusa = static function($code){ return Array('ok' => false, 'code' => $code); };

		$linhas = cadastro_publico_perfis_padrao_linhas($idioma);
		if($linhas === false) return $recusa('AUTORIDADE_INDISPONIVEL');
		$anteriores = array_map('intval', array_column($linhas, 'id_usuarios_perfis'));
		if($versao !== $idioma.':'.implode(',', $anteriores)) return $recusa('PADRAO_OBSOLETO');

		// Perfil de equipe pertence a uma conta: não serve a quem se cadastra.
		$perfil = autoridade_linhas("SELECT id_usuarios_perfis, id, status, language FROM usuarios_perfis WHERE id_usuarios_perfis=".$idPerfil." AND id_usuarios_dono IS NULL");
		if(!$perfil) return $recusa('PADRAO_INELEGIVEL');
		$permissoes = cadastro_publico_perfil_permissoes_banco($perfil[0]['id']);
		if(!cadastro_publico_permissoes_validas($permissoes)) return $recusa('AUTORIDADE_INDISPONIVEL');
		if((string)$perfil[0]['language'] !== $idioma || !cadastro_publico_perfil_elegivel($perfil[0], $idioma, false, $permissoes['modulos'],
			$permissoes['operacoes'], $apiPermitidos ?? autoridade_lista_publicacao())) return $recusa('PADRAO_INELEGIVEL');

		$gravou = banco_query("UPDATE usuarios_perfis SET padrao=NULL WHERE padrao IS NOT NULL AND language='".banco_escape_field($idioma)."' AND id_usuarios_perfis!=".$idPerfil) !== false
			&& banco_query("UPDATE usuarios_perfis SET padrao=1 WHERE id_usuarios_perfis=".$idPerfil) !== false;

		return $gravou ? Array('ok' => true, 'code' => 'OK', 'anteriores' => $anteriores) : $recusa('AUTORIDADE_INDISPONIVEL');
	}, Array());
}

}
