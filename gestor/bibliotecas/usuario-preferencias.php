<?php
/**
 * REQ-364: preferências por usuário (`usuarios_preferencias`) e avatar canônico.
 *
 * Carregada sempre, junto da biblioteca `gestor` (require no fim de bibliotecas/gestor.php), porque
 * `gestor_usuario()` (gestor/gestor.php) expõe o avatar e o gate da Editbar lê `editbar_ativa`.
 *
 * Contrato para o Core e os projetos (conn2flow-site REQ-258):
 * - `usuario_preferencia_obter($chave, $padrao = null, $usuarioId = null)`: valor validado pela allowlist
 *   (chave desconhecida ou valor fora da lista = `$padrao`, ou o padrão do catálogo quando `$padrao` é null).
 * - `usuario_preferencia_salvar($chave, $valor, $usuarioId = null)`: só chave e valor da allowlist; o
 *   identificador vem da sessão quando omitido. Endpoints NUNCA repassam id vindo do cliente.
 * - `gestor_usuario_avatar($usuario = null)`: ['url' => string|null, 'origem' => 'arquivo'|'gravatar'|'nenhum',
 *   'caminho' => string|null]. `origem = gravatar` pede `onerror` no <img> (o Gravatar responde 404 com d=404).
 */

if(!function_exists('usuario_preferencias_catalogo')){
	/** Allowlist de chaves e valores aceitos, com o padrão de cada uma. */
	function usuario_preferencias_catalogo(){
		return Array(
			'editbar_ativa' => Array('padrao' => '1', 'valores' => Array('0', '1')),
			'avatar_usar_gravatar' => Array('padrao' => '1', 'valores' => Array('0', '1')),
			'admin_content_width' => Array('padrao' => 'normal', 'valores' => Array('normal', 'expanded', 'full')),
			'ui_reduzir_animacoes' => Array('padrao' => '0', 'valores' => Array('0', '1')),
			'dashboard_densidade' => Array('padrao' => 'm', 'valores' => Array('p', 'm', 'g')),
			'dashboard_widgets_primeiro' => Array('padrao' => '0', 'valores' => Array('0', '1')),
			'dashboard_widgets_modo' => Array('padrao' => 'grade', 'valores' => Array('grade', 'lousa')),
		);
	}
}

if(!function_exists('usuario_preferencia_normalizar')){
	/**
	 * Valor da preferência como string da allowlist, ou null se a chave ou o valor não forem aceitos.
	 * Booleanos e inteiros 0/1 (o dashboard grava `1` decodificado de JSON) viram '0'/'1'.
	 */
	function usuario_preferencia_normalizar($chave, $valor){
		$catalogo = usuario_preferencias_catalogo();
		if(!is_string($chave) || !isset($catalogo[$chave])) return null;
		if(is_bool($valor)) $valor = $valor ? '1' : '0';
		if(is_int($valor)) $valor = (string)$valor;
		if(!is_string($valor)) return null;
		$valor = trim($valor);
		return in_array($valor, $catalogo[$chave]['valores'], true) ? $valor : null;
	}
}

if(!function_exists('usuario_preferencias_usuario_id')){
	/** Id numérico do usuário da sessão (0 = anônimo ou delegado distribuído). */
	function usuario_preferencias_usuario_id(){
		global $_GESTOR;
		return isset($_GESTOR['usuario-id']) ? (int)$_GESTOR['usuario-id'] : 0;
	}
}

if(!function_exists('usuario_preferencias_disponivel')){
	/** A tabela pode chegar depois dos arquivos no update-all: sem ela tudo cai para o padrão. */
	function usuario_preferencias_disponivel(){
		global $_GESTOR;
		// Cache por requisição (evita SHOW COLUMNS repetido); os testes zeram `usuario-preferencias-schema`.
		if(isset($_GESTOR['usuario-preferencias-schema']['preferencias'])) return $_GESTOR['usuario-preferencias-schema']['preferencias'];
		$disponivel = false;
		if(function_exists('banco_campo_existe')){
			try {
				$disponivel = banco_campo_existe('chave', 'usuarios_preferencias') && banco_campo_existe('valor', 'usuarios_preferencias');
			} catch(\Throwable $e){
				$disponivel = false;
			}
		}
		$_GESTOR['usuario-preferencias-schema']['preferencias'] = (bool)$disponivel;
		return (bool)$disponivel;
	}
}

if(!function_exists('usuario_preferencias_carregar')){
	/**
	 * Todas as preferências da allowlist de um usuário, uma consulta por requisição.
	 * Cache em `$_GESTOR['usuario-preferencias-cache'][id]` (também é a costura dos testes).
	 */
	function usuario_preferencias_carregar($usuarioId){
		global $_GESTOR;
		$usuarioId = (int)$usuarioId;
		if($usuarioId <= 0) return Array();
		if(isset($_GESTOR['usuario-preferencias-cache'][$usuarioId])) return $_GESTOR['usuario-preferencias-cache'][$usuarioId];

		$valores = Array();
		if(usuario_preferencias_disponivel()){
			try {
				$chaves = Array();
				foreach(array_keys(usuario_preferencias_catalogo()) as $chave) $chaves[] = "'".$chave."'";
				$linhas = banco_sql("SELECT chave, valor FROM usuarios_preferencias WHERE id_usuarios=".$usuarioId
					." AND chave IN (".implode(',', $chaves).")");
				foreach((array)$linhas as $linha){
					$valor = usuario_preferencia_normalizar((string)($linha['chave'] ?? ''), (string)($linha['valor'] ?? ''));
					if($valor !== null) $valores[$linha['chave']] = $valor;
				}
			} catch(\Throwable $e){
				$valores = Array();
			}
		}

		$_GESTOR['usuario-preferencias-cache'][$usuarioId] = $valores;
		return $valores;
	}
}

if(!function_exists('usuario_preferencia_obter')){
	function usuario_preferencia_obter($chave, $padrao = null, $usuarioId = null){
		$catalogo = usuario_preferencias_catalogo();
		if(!is_string($chave) || !isset($catalogo[$chave])) return $padrao;
		if($padrao === null) $padrao = $catalogo[$chave]['padrao'];
		$usuarioId = $usuarioId === null ? usuario_preferencias_usuario_id() : (int)$usuarioId;
		$valores = usuario_preferencias_carregar($usuarioId);
		return array_key_exists($chave, $valores) ? $valores[$chave] : $padrao;
	}
}

if(!function_exists('usuario_preferencia_salvar')){
	/** @return bool false para chave/valor fora da allowlist, usuário anônimo, tabela ausente ou erro de banco. */
	function usuario_preferencia_salvar($chave, $valor, $usuarioId = null){
		global $_GESTOR;
		$valor = usuario_preferencia_normalizar($chave, $valor);
		if($valor === null) return false;
		$usuarioId = $usuarioId === null ? usuario_preferencias_usuario_id() : (int)$usuarioId;
		if($usuarioId <= 0 || !usuario_preferencias_disponivel()) return false;
		try {
			// Chave e valor já passaram pela allowlist; o escape fica como segunda barreira.
			$ok = banco_query("INSERT INTO usuarios_preferencias (id_usuarios, chave, valor) VALUES ("
				.$usuarioId.", '".banco_escape_field($chave)."', '".banco_escape_field($valor)."') ON DUPLICATE KEY UPDATE valor=VALUES(valor)");
		} catch(\Throwable $e){
			return false;
		}
		if($ok === false) return false;
		if(isset($_GESTOR['usuario-preferencias-cache'][$usuarioId])) $_GESTOR['usuario-preferencias-cache'][$usuarioId][$chave] = $valor;
		return true;
	}
}

if(!function_exists('usuario_editbar_ativa')){
	/** A Editbar segue ligada por padrão; só o valor '0' gravado pelo usuário a desliga. */
	function usuario_editbar_ativa($usuarioId = null){
		return usuario_preferencia_obter('editbar_ativa', '1', $usuarioId) !== '0';
	}
}

if(!function_exists('gestor_html_movimento_reduzido_aplicar')){
	/** Acrescenta `data-c2f-reduced-motion="1"` à tag <html> (uma vez; não duplica se a tag já o tiver). */
	function gestor_html_movimento_reduzido_aplicar($html){
		if(!is_string($html)) return $html;
		return preg_replace_callback('/<html\b[^>]*>/i', function($m){
			if(stripos($m[0], 'data-c2f-reduced-motion') !== false) return $m[0];
			return preg_replace('/^<html\b/i', '<html data-c2f-reduced-motion="1"', $m[0]);
		}, $html, 1);
	}
}

// =========================== Avatar

if(!function_exists('gestor_usuario_avatar_extensoes')){
	function gestor_usuario_avatar_extensoes(){
		return Array('jpg', 'jpeg', 'png', 'webp', 'gif');
	}
}

if(!function_exists('gestor_usuario_avatar_caminho_seguro')){
	/**
	 * Caminho relativo seguro de uma foto de perfil sob contents/, ou null.
	 * Aceita os nomes que o admin-arquivos grava (`arquivo_nome_sanitizar`): letras com acento, vírgula,
	 * espaço, parênteses, `&+;=@!'[]~$#%` etc. — a URL sai com `rawurlencode` por segmento.
	 * Recusa protocolo/unidade (`:`), caminho absoluto e `//`, `.`/`..`, segmento oculto (`.x`), barra
	 * invertida, os proibidos do admin-arquivos (`*?"<>|`), bytes de controle, controles Unicode e
	 * marcas bidirecionais, UTF-8 inválido e extensão que não seja de imagem raster.
	 */
	function gestor_usuario_avatar_caminho_seguro($caminho){
		if(!is_string($caminho)) return null;
		$caminho = trim($caminho);
		if($caminho === '' || strlen($caminho) > 512) return null;
		// /u devolve false com UTF-8 inválido: também é recusa.
		if(preg_match('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\\\\:*?"<>|]/u', $caminho) !== 0) return null;
		if($caminho[0] === '/') return null;
		$segmentos = explode('/', $caminho);
		foreach($segmentos as $segmento){
			if($segmento === '' || $segmento === '.' || $segmento === '..') return null;
			if($segmento[0] === '.' || trim($segmento) !== $segmento) return null;
		}
		$extensao = strtolower(pathinfo(end($segmentos), PATHINFO_EXTENSION));
		if(!in_array($extensao, gestor_usuario_avatar_extensoes(), true)) return null;
		return implode('/', $segmentos);
	}
}

if(!function_exists('gestor_usuario_gravatar_url')){
	/** URL oficial do Gravatar (hash SHA-256 do e-mail normalizado), ou null sem e-mail válido. */
	function gestor_usuario_gravatar_url($email, $tamanho = 160){
		if(!is_string($email)) return null;
		$email = strtolower(trim($email));
		if($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) return null;
		return 'https://www.gravatar.com/avatar/'.hash('sha256', $email).'?s='.(int)$tamanho.'&d=404';
	}
}

if(!function_exists('gestor_usuario_avatar_resolver')){
	/**
	 * Função pura da prioridade: arquivo local seguro (existente, quando `$contentsPath` é informado)
	 * → Gravatar (se `$usarGravatar`) → nenhum.
	 *
	 * @param array       $usuario      Precisa de `avatar` e/ou `email`.
	 * @param bool        $usarGravatar Preferência `avatar_usar_gravatar` do dono do avatar.
	 * @param string      $urlBase      URL base absoluta e sem idioma dos conteúdos
	 *                                  (`$_GESTOR['url-full-http-sem-lang']`; `url-full` não serve: sem protocolo e com `en/`).
	 * @param string|null $contentsPath Raiz física de conteúdos para conferir que o arquivo existe.
	 */
	function gestor_usuario_avatar_resolver(array $usuario, $usarGravatar, $urlBase, $contentsPath = null){
		$caminho = gestor_usuario_avatar_caminho_seguro($usuario['avatar'] ?? null);
		if($caminho !== null && $contentsPath !== null){
			$base = rtrim(str_replace('\\', '/', (string)$contentsPath), '/');
			if($base === '' || !is_file($base.'/'.$caminho)) $caminho = null;
		}
		if($caminho !== null){
			$url = rtrim((string)$urlBase, '/').'/'.implode('/', array_map('rawurlencode', explode('/', $caminho)));
			return Array('url' => $url, 'origem' => 'arquivo', 'caminho' => $caminho);
		}
		if($usarGravatar){
			$gravatar = gestor_usuario_gravatar_url($usuario['email'] ?? null);
			if($gravatar !== null) return Array('url' => $gravatar, 'origem' => 'gravatar', 'caminho' => null);
		}
		return Array('url' => null, 'origem' => 'nenhum', 'caminho' => null);
	}
}

if(!function_exists('gestor_usuario_avatar')){
	/**
	 * Avatar de um usuário (padrão: o da sessão, via gestor_usuario()).
	 * O Gravatar respeita a preferência `avatar_usar_gravatar` DO DONO do avatar (`id_usuarios`).
	 */
	function gestor_usuario_avatar($usuario = null){
		global $_GESTOR;
		if($usuario === null) $usuario = function_exists('gestor_usuario') ? gestor_usuario() : null;
		if(!is_array($usuario)) return Array('url' => null, 'origem' => 'nenhum', 'caminho' => null);
		$id = (int)($usuario['id_usuarios'] ?? 0);
		$usarGravatar = $id > 0 ? usuario_preferencia_obter('avatar_usar_gravatar', '1', $id) !== '0' : false;
		return gestor_usuario_avatar_resolver(
			$usuario,
			$usarGravatar,
			(string)($_GESTOR['url-full-http-sem-lang'] ?? ($_GESTOR['url-raiz-sem-lang'] ?? ($_GESTOR['url-raiz'] ?? '/'))),
			$_GESTOR['contents-path'] ?? null
		);
	}
}

if(!function_exists('gestor_usuario_avatar_html_aplicar')){
	/**
	 * Preenche os blocos `<!-- $bloco < --> … <!-- $bloco > -->` de um template (o <img> do avatar vive no
	 * recurso, não no PHP). Com URL: tira os marcadores e troca `#c2f-avatar-url#` / `#c2f-avatar-origem#`;
	 * sem URL: remove os blocos e o ícone padrão do template aparece. Vale para todas as ocorrências.
	 */
	function gestor_usuario_avatar_html_aplicar($html, $bloco, $avatar){
		if(!is_string($html)) return $html;
		$url = is_array($avatar) ? ($avatar['url'] ?? null) : null;
		$temUrl = is_string($url) && $url !== '';
		$origem = is_array($avatar) && ($avatar['origem'] ?? '') === 'gravatar' ? 'gravatar' : 'arquivo';
		$padrao = '/'.preg_quote('<!-- '.$bloco.' < -->', '/').'(.*?)'.preg_quote('<!-- '.$bloco.' > -->', '/').'/s';
		return preg_replace_callback($padrao, function($m) use ($temUrl, $url, $origem){
			if(!$temUrl) return '';
			return strtr($m[1], Array(
				'#c2f-avatar-url#' => htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
				'#c2f-avatar-origem#' => $origem,
			));
		}, $html);
	}
}

if(!function_exists('gestor_usuario_avatar_atualizar')){
	/**
	 * Grava no cache da sessão (`$_GESTOR['usuario']`) o caminho do avatar e as chaves derivadas
	 * `avatar_url`/`avatar_origem`. Chamada por gestor_usuario() e depois de trocar/remover a foto.
	 */
	function gestor_usuario_avatar_atualizar($avatar){
		global $_GESTOR;
		if(!isset($_GESTOR['usuario']) || !is_array($_GESTOR['usuario'])) return null;
		$_GESTOR['usuario']['avatar'] = gestor_usuario_avatar_caminho_seguro($avatar);
		$resolvido = gestor_usuario_avatar($_GESTOR['usuario']);
		$_GESTOR['usuario']['avatar_url'] = $resolvido['url'];
		$_GESTOR['usuario']['avatar_origem'] = $resolvido['origem'];
		return $resolvido;
	}
}

if(!function_exists('gestor_usuario_avatar_coluna_existe')){
	/** A coluna `usuarios.avatar` chega pela migration, depois dos arquivos: só lida/gravada após conferir. */
	function gestor_usuario_avatar_coluna_existe(){
		global $_GESTOR;
		if(isset($_GESTOR['usuario-preferencias-schema']['avatar'])) return $_GESTOR['usuario-preferencias-schema']['avatar'];
		$existe = false;
		if(function_exists('banco_campo_existe')){
			try {
				$existe = (bool)banco_campo_existe('avatar', 'usuarios');
			} catch(\Throwable $e){
				$existe = false;
			}
		}
		$_GESTOR['usuario-preferencias-schema']['avatar'] = $existe;
		return $existe;
	}
}

// =========================== Envio direto de foto (GD)

if(!function_exists('usuario_avatar_upload_limite_bytes')){
	function usuario_avatar_upload_limite_bytes(){ return 3 * 1024 * 1024; }
}

if(!function_exists('usuario_avatar_pasta')){
	/** Pasta dedicada, relativa a contents/. */
	function usuario_avatar_pasta(){ return 'avatares'; }
}

if(!function_exists('usuario_avatar_envio_proprio')){
	/** O caminho é uma foto enviada direto (nome aleatório na pasta dedicada)? Só essas são apagadas. */
	function usuario_avatar_envio_proprio($caminho){
		// Aceita o formato novo `u<id>-<hex32>.<ext>` e o antigo `<hex32>.<ext>` (já gravado nos Labs).
		return is_string($caminho) && preg_match('#^'.preg_quote(usuario_avatar_pasta(), '#').'/(u[0-9]+-)?[a-f0-9]{32}\.(webp|jpg|png)$#D', $caminho) === 1;
	}
}

if(!function_exists('usuario_avatar_arquivo_apagavel')){
	/**
	 * Decide se o arquivo anterior pode ser apagado do disco ao trocar/remover o avatar do usuário `$usuarioId`.
	 * Exige (1) envio direto (`avatares/…`), (2) prefixo `u<id>-`, quando houver, igual ao do usuário e
	 * (3) nenhum outro usuário referenciando o arquivo (`$outrosUsam($caminho, $usuarioId)` > 0 bloqueia).
	 * Erro ao consultar os outros registros também bloqueia: na dúvida, o arquivo fica.
	 */
	function usuario_avatar_arquivo_apagavel($caminho, $usuarioId, callable $outrosUsam){
		if(!usuario_avatar_envio_proprio($caminho)) return false;
		$usuarioId = (int)$usuarioId;
		if($usuarioId <= 0) return false;
		$nome = substr($caminho, strlen(usuario_avatar_pasta()) + 1);
		if(preg_match('#^u([0-9]+)-#', $nome, $m) === 1 && (int)$m[1] !== $usuarioId) return false;
		try {
			return (int)$outrosUsam($caminho, $usuarioId) === 0;
		} catch(\Throwable $e){
			return false;
		}
	}
}

if(!function_exists('usuario_avatar_upload_processar')){
	/**
	 * Valida e re-encoda uma foto enviada: tamanho (1 byte a 3 MB), MIME real por finfo (JPEG/PNG/WebP;
	 * SVG, PHP, HTML e o resto são recusados), dimensões (até 8000 px por lado), decodificação GD com
	 * `\Throwable` capturado, recorte quadrado central em 320×320 e gravação atômica com nome aleatório.
	 *
	 * @param string $tmp       Arquivo recebido (tmp_name).
	 * @param string $pastaAbs  Pasta absoluta de destino (criada se faltar).
	 * @param string $erro      Código do erro: tamanho|tipo|dimensoes|gd|gravar.
	 * @param int    $usuarioId Dono do envio: o nome ganha o prefixo `u<id>-` (0 = sem prefixo).
	 * @return string|false Nome do arquivo gerado (sem pasta) ou false.
	 */
	function usuario_avatar_upload_processar($tmp, $pastaAbs, &$erro = null, $usuarioId = 0){
		$erro = null;
		if(!is_string($tmp) || $tmp === '' || !is_file($tmp)){ $erro = 'tipo'; return false; }
		$tamanho = @filesize($tmp);
		if($tamanho === false || $tamanho <= 0 || $tamanho > usuario_avatar_upload_limite_bytes()){ $erro = 'tamanho'; return false; }

		$mime = '';
		if(class_exists('finfo')){
			$finfo = new \finfo(FILEINFO_MIME_TYPE);
			// Arquivo ilegível (antivírus, permissão) devolve false: recusado como tipo desconhecido.
			$mime = (string)@$finfo->file($tmp);
		}
		$leitores = Array('image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp');
		if(!isset($leitores[$mime])){ $erro = 'tipo'; return false; }

		$info = @getimagesize($tmp);
		if(!$info || empty($info[0]) || empty($info[1]) || ($info['mime'] ?? '') !== $mime){ $erro = 'tipo'; return false; }
		$largura = (int)$info[0];
		$altura = (int)$info[1];
		if($largura > 8000 || $altura > 8000 || $largura * $altura > 40000000){ $erro = 'dimensoes'; return false; }

		$leitor = $leitores[$mime];
		if(!function_exists($leitor) || !function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')){ $erro = 'gd'; return false; }
		$saidas = Array('webp' => 'imagewebp', 'jpg' => 'imagejpeg', 'png' => 'imagepng');
		$extensao = null;
		foreach($saidas as $ext => $funcao){ if(function_exists($funcao)){ $extensao = $ext; break; } }
		if($extensao === null){ $erro = 'gd'; return false; }

		$origem = null;
		$destino = null;
		$temporario = null;
		try {
			$origem = @$leitor($tmp);
			if(!$origem){ $erro = 'tipo'; return false; }
			$lado = min($largura, $altura);
			$x = (int)floor(($largura - $lado) / 2);
			$y = (int)floor(($altura - $lado) / 2);
			$destino = imagecreatetruecolor(320, 320);
			if(!$destino){ $erro = 'gd'; return false; }
			if($extensao !== 'jpg'){
				imagealphablending($destino, false);
				imagesavealpha($destino, true);
				imagefill($destino, 0, 0, imagecolorallocatealpha($destino, 0, 0, 0, 127));
			} else {
				imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
			}
			if(!imagecopyresampled($destino, $origem, 0, 0, $x, $y, 320, 320, $lado, $lado)){ $erro = 'gd'; return false; }

			$pastaAbs = rtrim(str_replace('\\', '/', (string)$pastaAbs), '/');
			if(!is_dir($pastaAbs) && !@mkdir($pastaAbs, 0755, true) && !is_dir($pastaAbs)){ $erro = 'gravar'; return false; }
			$nome = ((int)$usuarioId > 0 ? 'u'.(int)$usuarioId.'-' : '').bin2hex(random_bytes(16)).'.'.$extensao;
			$temporario = $pastaAbs.'/.'.$nome.'.tmp';
			$gravou = $extensao === 'webp' ? imagewebp($destino, $temporario, 85)
				: ($extensao === 'jpg' ? imagejpeg($destino, $temporario, 85) : imagepng($destino, $temporario, 6));
			if(!$gravou || !is_file($temporario) || filesize($temporario) <= 0 || !@rename($temporario, $pastaAbs.'/'.$nome)){
				$erro = 'gravar';
				return false;
			}
			$temporario = null;
			return $nome;
		} catch(\Throwable $e){
			$erro = 'gd';
			return false;
		} finally {
			if($temporario !== null && is_file($temporario)) @unlink($temporario);
			if($origem && function_exists('imagedestroy') && PHP_VERSION_ID < 80000) imagedestroy($origem);
			if($destino && function_exists('imagedestroy') && PHP_VERSION_ID < 80000) imagedestroy($destino);
		}
	}
}
