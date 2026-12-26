<?php
/**
 * Biblioteca de rotinas automáticas (REQ-032 / BATCH-026).
 *
 * Concentra o que a engine de linha de comando (gestor/cron.php) e o painel administrativo
 * (modulos/admin-cron) precisam compartilhar: vocabulário de frequências, validação de
 * expressões, resolução do callback, execução instrumentada e gravação das métricas.
 *
 * A engine é um script standalone que termina chamando cron_start(); incluí-la a partir do
 * módulo dispararia um tick inteiro só para reaproveitar uma função. Por isso o executor vive
 * aqui, e ambos os consumidores chamam o mesmo código.
 *
 * @package Conn2Flow
 * @subpackage Cron
 * @version 1.1.0
 */

/**
 * Frequências aceitas no despacho e na chave "cron" dos manifestos de módulo.
 *
 * Espelha cronFrequenciasValidas() do compilador de recursos: uma frequência fora desta lista
 * vira órfã na compilação e nunca chega ao banco.
 */
function cron_frequencias_validas(){
	return Array('minutario','horario','diario','mensal','customizado');
}

/**
 * Resultados possíveis de uma execução.
 */
function cron_status_validos(){
	return Array('sucesso','erro','aviso');
}

/**
 * Valida a FORMA de uma expressão cron de 5 campos.
 *
 * Checagem estrutural, não semântica: garante 5 campos compostos apenas de dígitos e dos
 * operadores * , - / — suficiente para impedir que texto arbitrário vindo do painel chegue ao
 * `v-add-cron-job` do HestiaCP ou ao crontab.
 *
 * @param string $expressao
 * @return bool
 */
function cron_expressao_valida($expressao){
	$campos = preg_split('#\s+#', trim((string)$expressao));
	if(!is_array($campos) || count($campos) !== 5) return false;
	foreach($campos as $campo){
		if($campo === '' || !preg_match('#^[-0-9*,/]+$#', $campo)) return false;
	}
	return true;
}

/**
 * Expressão cron padrão de cada janela, usada quando a tarefa não declara uma.
 *
 * @param string $frequencia
 * @return string|null null para 'customizado', que não tem forma derivável.
 */
function cron_expressao_padrao($frequencia){
	switch($frequencia){
		case 'minutario': return '*/10 * * * *';
		case 'horario': return '0 * * * *';
		case 'diario': return '0 3 * * *';
		case 'mensal': return '0 4 1 * *';
	}
	return null;
}

/**
 * Resolve a expressão cron de 5 campos de uma tarefa declarada.
 *
 * Precedência: `expressao_cron` explícita vence. Sem ela, a expressão é derivada da frequência
 * mais os campos opcionais `hora` ("HH:MM") e `dia` (1-31, apenas para 'mensal'). A frequência
 * 'customizado' não tem forma derivável — sem `expressao_cron` a declaração é inválida, em vez
 * de virar silenciosamente um agendamento que ninguém pediu.
 *
 * Consumida pelo compilador de recursos (chave "cron" dos manifestos) e pelo painel
 * administrativo, para que disco e interface derivem a mesma expressão.
 *
 * @param array $tarefa
 * @param string $frequencia
 * @return string|null null quando a declaração é inválida.
 */
function cron_expressao_declarada($tarefa, $frequencia){
	$explicita = isset($tarefa['expressao_cron']) ? trim((string)$tarefa['expressao_cron']) : '';
	if($explicita !== ''){
		return cron_expressao_valida($explicita) ? $explicita : null;
	}

	if($frequencia === 'customizado') return null;
	if($frequencia === 'minutario') return cron_expressao_padrao('minutario');

	// "hora": "HH:MM". Ausente, cada janela tem um horário padrão fora do pico de acesso.
	$padraoHora = ($frequencia === 'mensal') ? '04:00' : '03:00';
	$hora = trim((string)(isset($tarefa['hora']) ? $tarefa['hora'] : $padraoHora));
	if($hora === '') $hora = $padraoHora;
	if(!preg_match('#^([01][0-9]|2[0-3]):([0-5][0-9])$#', $hora, $m)) return null;
	$hh = (int)$m[1];
	$mm = (int)$m[2];

	if($frequencia === 'horario') return $mm.' * * * *';
	if($frequencia === 'diario')  return $mm.' '.$hh.' * * *';

	if($frequencia === 'mensal'){
		$dia = (int)(isset($tarefa['dia']) ? $tarefa['dia'] : 1);
		if($dia < 1 || $dia > 31) return null;
		return $mm.' '.$hh.' '.$dia.' * *';
	}

	return null;
}

/**
 * Garante que o callback declarado exista antes de invocá-lo.
 *
 * A função pode já ter sido definida por uma biblioteca carregada no bootstrap. Quando não,
 * inclui `modulos/<modulo>/<modulo>.cron.php` — mesma convenção do `<modulo>.hooks.php` já
 * usado pelo sistema de hooks. O controlador principal do módulo (`<modulo>.php`) NUNCA é
 * incluído aqui: ele termina chamando `<modulo>_start()`, que dispararia a renderização de
 * interface dentro de uma rotina de fundo.
 *
 * @param array $tarefa Linha de cron_tarefas.
 * @return string|null Mensagem de erro, ou null quando o callback está disponível.
 */
function cron_callback_preparar($tarefa){
	global $_GESTOR;

	$callback = isset($tarefa['funcao_callback']) ? trim((string)$tarefa['funcao_callback']) : '';

	if($callback === ''){
		return 'Tarefa sem funcao de callback declarada.';
	}

	if(!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $callback)){
		return 'Nome de callback invalido: '.$callback;
	}

	if(function_exists($callback)) return null;

	$modulo = isset($tarefa['modulo']) ? trim((string)$tarefa['modulo']) : '';
	if($modulo !== '' && preg_match('/^[a-z0-9][a-z0-9-]*$/i', $modulo) && isset($_GESTOR['modulos-path'])){
		$arquivo = $_GESTOR['modulos-path'].$modulo.'/'.$modulo.'.cron.php';
		if(file_exists($arquivo)) require_once($arquivo);
	}

	if(function_exists($callback)) return null;

	return 'Callback nao encontrado: '.$callback.' (esperado em modulos/'.$modulo.'/'.$modulo.'.cron.php).';
}

/**
 * REQ-386: eleva o `wait_timeout` da sessão do cron.
 *
 * Uma tarefa que espera a rede deixa a conexão parada. Com o limite curto do servidor (10 s no modelo
 * do HestiaCP) o MySQL a encerrava, e com ela a trava GET_LOCK: "MySQL server has gone away" em tudo o
 * que vinha depois. Eleva só a sessão e nunca reduz o valor do servidor. SQLite/Demo: não faz nada.
 *
 * @param int $segundos
 * @return bool true quando a sessão foi ajustada.
 */
function cron_banco_sessao_longa($segundos = 28800){
	global $_BANCO;

	if(($_BANCO['tipo'] ?? '') !== 'mysqli' || !empty($_BANCO['distribuido'])) return false;

	$segundos = max(60, (int)$segundos);
	// A conexão PDO do canal distribuído é outra; ela lê este valor ao ser aberta.
	$_BANCO['sessao-wait-timeout'] = $segundos;

	// REQ-442: sem o CAST, o MySQL 8 recusa a expressão (erro 1232); o MariaDB aceita as duas formas.
	return banco_query('SET SESSION wait_timeout = CAST(GREATEST(@@SESSION.wait_timeout, '.$segundos.') AS SIGNED)') !== false;
}

/**
 * REQ-386: acrescenta uma linha ao log da engine, sem reler o arquivo.
 *
 * Vários ticks gravam no mesmo arquivo; ler tudo e regravar apagava trechos escritos nesse meio-tempo.
 *
 * @param string $arquivo
 * @param string $linha
 * @return bool
 */
function cron_log_gravar($arquivo, $linha){
	return file_put_contents($arquivo, $linha."\n", FILE_APPEND | LOCK_EX) !== false;
}

/**
 * REQ-386: renova o estado da conta distribuída no fim do tick, fora de qualquer trava de tarefa.
 *
 * Só consulta o Central quando alguma tarefa deste processo usou um estado vencido.
 *
 * @return bool|null null: nada a renovar; false: o Central não respondeu (o estado anterior continua valendo).
 */
function cron_distribuido_renovar(){
	if(!function_exists('modulo_distribuido_conta_renovar')) return null;
	try {
		return modulo_distribuido_conta_renovar();
	} catch (Throwable $e) {
		error_log('CRON: renovacao do estado distribuido falhou: '.get_class($e));
		return false;
	}
}

/**
 * Executa uma tarefa e devolve o resultado normalizado.
 *
 * A saída impressa pelo callback é capturada e vira o log da execução. Exceções e erros são
 * convertidos em status 'erro' para que UMA tarefa quebrada não interrompa as demais do tick.
 *
 * Contrato opcional do callback: devolver ['status' => 'sucesso|erro|aviso', 'log' => '...']
 * para sinalizar um aviso sem lançar exceção. Um retorno `false` também vira erro.
 *
 * REQ-386: a tarefa roda sob a trava, então o estado da conta distribuída vem do último valor conhecido,
 * mesmo vencido, sem rede. A renovação fica para cron_distribuido_renovar(). Sem nenhum estado conhecido,
 * o Central é consultado normalmente.
 *
 * @param array $tarefa Linha de cron_tarefas.
 * @return array{status: string, duracao: int, log: string}
 */
function cron_tarefa_executar($tarefa){
	$anterior = $GLOBALS['_MODULO_DISTRIBUIDO_CONTA_SEM_REDE'] ?? false;
	$GLOBALS['_MODULO_DISTRIBUIDO_CONTA_SEM_REDE'] = true;
	try {
		return cron_tarefa_executar_callback($tarefa);
	} finally {
		$GLOBALS['_MODULO_DISTRIBUIDO_CONTA_SEM_REDE'] = $anterior;
	}
}

/**
 * Corpo de cron_tarefa_executar(): contratação, callback e captura da saída.
 *
 * @param array $tarefa Linha de cron_tarefas.
 * @return array{status: string, duracao: int, log: string}
 */
function cron_tarefa_executar_callback($tarefa){
	$inicio = microtime(true);

	// req-215: tarefa de cópia de execução de módulo que esta instalação não contratou não roda, e
	// isso não é erro: todo host distribuído recebe as tarefas de todos os módulos.
	$moduloTarefa = isset($tarefa['modulo']) ? trim((string)$tarefa['modulo']) : '';
	if($moduloTarefa !== ''){
		if(!function_exists('modulo_distribuido_execucao_ativa') && function_exists('gestor_incluir_biblioteca')) gestor_incluir_biblioteca('modulo-distribuido');
		if(function_exists('modulo_distribuido_execucao_ativa') && !modulo_distribuido_execucao_ativa($moduloTarefa)){
			return Array('status' => 'aviso', 'duracao' => 0, 'log' => 'Modulo nao contratado nesta instalacao: '.$moduloTarefa);
		}
	}

	$erro = cron_callback_preparar($tarefa);
	if($erro !== null){
		return Array('status' => 'erro', 'duracao' => (int)round((microtime(true)-$inicio)*1000), 'log' => $erro);
	}

	$callback = $tarefa['funcao_callback'];
	$parametros = Array();
	if(!empty($tarefa['parametros'])){
		$decodificado = json_decode((string)$tarefa['parametros'], true);
		if(is_array($decodificado)) $parametros = $decodificado;
	}

	$status = 'sucesso';
	$log = '';

	ob_start();
	try {
		$retorno = call_user_func($callback, $parametros);

		if(is_array($retorno)){
			if(isset($retorno['status']) && in_array($retorno['status'], cron_status_validos(), true)){
				$status = $retorno['status'];
			}
			if(isset($retorno['log'])) $log .= (string)$retorno['log'];
		} else if($retorno === false){
			$status = 'erro';
		}
	} catch (Throwable $e) {
		$status = 'erro';
		$log .= '[' . get_class($e) . '] ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine();
	}
	$saida = ob_get_contents();
	ob_end_clean();

	if($saida !== '' && $saida !== false) $log = $saida . ($log !== '' ? "\n".$log : '');

	return Array(
		'status' => $status,
		'duracao' => (int)round((microtime(true)-$inicio)*1000),
		'log' => $log,
	);
}

/**
 * Persiste o resultado da execução na própria linha da tarefa.
 *
 * O log é truncado para não transformar a tabela de agendamento em depósito de saída: o
 * histórico completo continua no arquivo de log diário da engine.
 *
 * @param string $id
 * @param string $status
 * @param int $duracaoMs
 * @param string $log
 * @param int|null $disparo Timestamp (relógio do PHP) do início da execução; null = agora.
 * @return bool false quando o UPDATE falhou (REQ-386).
 */
function cron_tarefa_registrar($id, $status, $duracaoMs, $log, $disparo = null){
	$log = (string)$log;
	if(strlen($log) > 4000) $log = substr($log, 0, 4000).' [...]';

	// BL-021 (M3): `ultimo_disparo` é gravado pelo relógio do PHP — o mesmo que decide a agenda —
	// com o INÍCIO da execução. Gravar NOW() do banco fazia um banco atrasado repetir a tarefa.
	$disparo = ($disparo === null) ? time() : (int)$disparo;

	// banco_update_campo() já escapa por padrão; escapar antes geraria escape duplo. Os campos
	// com $sem_aspas_simples=true recebem $escape_field=false por serem função SQL ou inteiro.
	// REQ-442: o instante não anda para trás se outra execução mais nova já gravou o seu. Data no futuro
	// (legado de banco em outro fuso) continua sendo corrigida.
	$inicio = date('Y-m-d H:i:s', $disparo);
	$agora = date('Y-m-d H:i:s');
	banco_update_campo('ultimo_disparo', "CASE WHEN ultimo_disparo > '".$inicio."' AND ultimo_disparo <= '".$agora."' THEN ultimo_disparo ELSE '".$inicio."' END", true, false);
	banco_update_campo('ultima_duracao_ms', (int)$duracaoMs, true, false);
	banco_update_campo('ultimo_status', $status);
	banco_update_campo('ultimo_log', $log);
	banco_update_campo('data_modificacao', 'NOW()', true, false);
	return banco_update_executar('cron_tarefas', "WHERE id='".banco_escape_field($id)."'") !== false;
}

/**
 * REQ-442: registra que a tarefa NÃO rodou por falha da trava, para o painel mostrar a causa.
 *
 * Não toca em `ultimo_disparo` nem na duração: a tarefa continua devida.
 *
 * @param string $id
 * @param string $log
 * @return bool
 */
function cron_tarefa_registrar_nao_executada($id, $log){
	banco_update_campo('ultimo_status', 'erro');
	banco_update_campo('ultimo_log', (string)$log);
	banco_update_campo('data_modificacao', 'NOW()', true, false);
	return banco_update_executar('cron_tarefas', "WHERE id='".banco_escape_field($id)."'") !== false;
}

/**
 * REQ-442: grava sem deixar uma falha de conexão interromper o tick.
 *
 * banco_conectar() lança exceção quando o servidor recusa a conexão (limite por usuário, por exemplo).
 *
 * @param callable $gravar Devolve bool.
 * @return bool false quando nada foi gravado.
 */
function cron_gravar_protegido($gravar){
	try {
		return (bool)call_user_func($gravar);
	} catch (Throwable $e) {
		// Campos já acumulados iriam parar no próximo UPDATE, de outra tabela ou tarefa.
		unset($GLOBALS['_BANCO']['update-campos']);
		error_log('CRON: gravacao em cron_tarefas falhou ('.get_class($e).' '.$e->getCode().').');
		return false;
	}
}

/**
 * Carrega as tarefas elegíveis do banco.
 *
 * @param string|null $frequencia Janela do tick; null quando o alvo é uma tarefa específica.
 * @param string|null $tarefaId   Disparo avulso, que ignora a janela mas não o estado ativo.
 * @param bool $todas             Listagem administrativa: traz inclusive as pausadas.
 * @param array $campos           Colunas desejadas; o padrão cobre o despacho.
 * @return array
 */
function cron_tarefas_carregar($frequencia = null, $tarefaId = null, $todas = false, $campos = null){
	if(!is_array($campos) || !$campos){
		$campos = Array('id','nome','modulo','frequencia','expressao_cron','funcao_callback','parametros','ativo','origem','ultimo_disparo');
	}

	$condicoes = Array("status!='D'");

	if(!$todas) $condicoes[] = "ativo=1";

	if($tarefaId !== null && $tarefaId !== ''){
		$condicoes[] = "id='".banco_escape_field($tarefaId)."'";
	} else if($frequencia !== null && $frequencia !== ''){
		$condicoes[] = "frequencia='".banco_escape_field($frequencia)."'";
	}

	$registros = banco_select_name(
		banco_campos_virgulas($campos),
		'cron_tarefas',
		'WHERE '.implode(' AND ', $condicoes).' ORDER BY modulo ASC, id ASC'
	);

	return is_array($registros) ? $registros : Array();
}

// ============================================================================
// BL-021: AGENDA (expressao_cron / hora) E TRAVA ANTI-SOBREPOSIÇÃO
// ============================================================================

/**
 * Testa um campo de expressão cron contra um valor.
 *
 * Aceita `*`, `*\/n`, `a`, `a-b`, `a-b/n`, `a/n` e listas separadas por vírgula.
 *
 * @param string $campo
 * @param int $valor
 * @param int $minimo
 * @param int $maximo
 * @param bool $diaSemana Trata 7 como domingo (0).
 * @return bool|null null quando o campo é inválido.
 */
function cron_campo_corresponde($campo, $valor, $minimo, $maximo, $diaSemana = false){
	foreach(explode(',', (string)$campo) as $parte){
		if($parte === '') return null;
		$passo = 1;
		if(strpos($parte, '/') !== false){
			list($parte, $passoTxt) = explode('/', $parte, 2);
			if(!ctype_digit($passoTxt) || (int)$passoTxt < 1) return null;
			$passo = (int)$passoTxt;
		}

		if($parte === '*'){
			$inicio = $minimo; $fim = $maximo;
		} else if(preg_match('/^(\d+)-(\d+)$/', $parte, $m)){
			$inicio = (int)$m[1]; $fim = (int)$m[2];
		} else if(ctype_digit($parte)){
			$inicio = (int)$parte;
			// "a/n" = de a até o máximo, de n em n.
			$fim = ($passo > 1) ? $maximo : $inicio;
		} else {
			return null;
		}

		if($inicio < $minimo || $fim > $maximo || $inicio > $fim) return null;

		for($v = $inicio; $v <= $fim; $v += $passo){
			$comparado = ($diaSemana && $v === 7) ? 0 : $v;
			if($comparado === $valor) return true;
		}
	}
	return false;
}

/**
 * A expressão cron de 5 campos casa com o minuto do timestamp (hora local do PHP)?
 *
 * Semântica do cron clássico: quando dia-do-mês E dia-da-semana são restritos, basta um deles.
 *
 * @param string $expressao
 * @param int $timestamp
 * @return bool|null null para expressão inválida.
 */
function cron_expressao_corresponde($expressao, $timestamp){
	if(!cron_expressao_valida($expressao)) return null;
	$c = preg_split('#\s+#', trim((string)$expressao));

	$minuto = cron_campo_corresponde($c[0], (int)date('i', $timestamp), 0, 59);
	$hora   = cron_campo_corresponde($c[1], (int)date('G', $timestamp), 0, 23);
	$dia    = cron_campo_corresponde($c[2], (int)date('j', $timestamp), 1, 31);
	$mes    = cron_campo_corresponde($c[3], (int)date('n', $timestamp), 1, 12);
	$semana = cron_campo_corresponde($c[4], (int)date('w', $timestamp), 0, 7, true);

	if($minuto === null || $hora === null || $dia === null || $mes === null || $semana === null) return null;
	if(!$minuto || !$hora || !$mes) return false;

	$diaRestrito = ($c[2] !== '*');
	$semanaRestrita = ($c[4] !== '*');
	if($diaRestrito && $semanaRestrita) return ($dia || $semana);
	return ($dia && $semana);
}

/**
 * Período de cada frequência, em segundos: limite do retroativo da agenda e, nas tarefas sem
 * agenda própria, base da proteção contra disparo duplo no mesmo período.
 *
 * @param string $frequencia
 * @return int
 */
function cron_frequencia_periodo($frequencia){
	switch((string)$frequencia){
		case 'minutario': return 600;
		case 'horario': return 3600;
		case 'diario': return 86400;
		case 'mensal': return 31 * 86400;
	}
	return 86400;
}

/**
 * Expressão efetiva de uma linha de cron_tarefas: `expressao_cron` gravada, senão a padrão da
 * frequência (o compilador já converte `hora`/`dia` do manifesto em `expressao_cron`).
 *
 * @param array $tarefa
 * @return string|null
 */
function cron_tarefa_expressao_efetiva($tarefa){
	$expressao = isset($tarefa['expressao_cron']) ? trim((string)$tarefa['expressao_cron']) : '';
	if($expressao !== '') return cron_expressao_valida($expressao) ? $expressao : null;
	return cron_expressao_padrao(isset($tarefa['frequencia']) ? (string)$tarefa['frequencia'] : '');
}

/**
 * A tarefa tem agenda própria (expressão diferente da padrão da frequência, ou 'customizado')?
 *
 * Sem agenda própria, o tick da frequência É a agenda — o operador escolhe o horário no crontab,
 * como antes. Com agenda própria, a expressão decide.
 *
 * @param array $tarefa
 * @return bool
 */
function cron_tarefa_agenda_propria($tarefa){
	$frequencia = isset($tarefa['frequencia']) ? (string)$tarefa['frequencia'] : '';
	$expressao = isset($tarefa['expressao_cron']) ? preg_replace('#\s+#', ' ', trim((string)$tarefa['expressao_cron'])) : '';
	if($frequencia === 'customizado') return true;
	if($expressao === '') return false;
	return $expressao !== cron_expressao_padrao($frequencia);
}

/**
 * Conjunto de valores aceitos por um campo de expressão cron.
 *
 * @return array<int,bool>|null
 */
function cron_campo_valores($campo, $minimo, $maximo, $diaSemana = false){
	$valores = Array();
	for($v = $minimo; $v <= $maximo; $v++){
		$r = cron_campo_corresponde($campo, $v, $minimo, $maximo, $diaSemana);
		if($r === null) return null;
		if($r) $valores[($diaSemana && $v === 7) ? 0 : $v] = true;
	}
	return $valores;
}

/**
 * Última ocorrência da expressão no intervalo (inicio, fim], em hora local do PHP.
 *
 * Percorre dia a dia, do fim para o início, testando só as horas e minutos aceitos — barato
 * mesmo no retroativo mensal.
 *
 * @param string $expressao
 * @param int $inicioExclusivo
 * @param int $fim
 * @return int|null
 */
function cron_expressao_ocorrencia_entre($expressao, $inicioExclusivo, $fim){
	if(!cron_expressao_valida($expressao) || $fim <= $inicioExclusivo) return null;
	$c = preg_split('#\s+#', trim((string)$expressao));

	$minutos = cron_campo_valores($c[0], 0, 59);
	$horas = cron_campo_valores($c[1], 0, 23);
	$dias = cron_campo_valores($c[2], 1, 31);
	$meses = cron_campo_valores($c[3], 1, 12);
	$semana = cron_campo_valores($c[4], 0, 7, true);
	if($minutos === null || $horas === null || $dias === null || $meses === null || $semana === null) return null;

	$diaRestrito = ($c[2] !== '*');
	$semanaRestrita = ($c[4] !== '*');
	krsort($horas);
	krsort($minutos);

	$dia = mktime(0, 0, 0, (int)date('n', $fim), (int)date('j', $fim), (int)date('Y', $fim));
	while($dia + 86399 > $inicioExclusivo){
		$d = (int)date('j', $dia);
		$m = (int)date('n', $dia);
		$w = (int)date('w', $dia);
		$y = (int)date('Y', $dia);

		$okDia = isset($dias[$d]);
		$okSemana = isset($semana[$w]);
		$casaDia = ($diaRestrito && $semanaRestrita) ? ($okDia || $okSemana) : ($okDia && $okSemana);

		if(isset($meses[$m]) && $casaDia){
			foreach($horas as $h => $_){
				foreach($minutos as $mi => $_2){
					$ts = mktime($h, $mi, 0, $m, $d, $y);
					if($ts > $fim) continue;
					if($ts <= $inicioExclusivo) return null;
					return $ts;
				}
			}
		}

		$dia = mktime(0, 0, 0, $m, $d - 1, $y);
	}

	return null;
}

/**
 * Decide se a tarefa está devida neste tick (semântica de recuperação).
 *
 * - Agenda própria: devida se existe ocorrência da expressão em (ultimo_disparo, agora], com o
 *   retroativo limitado a um período da frequência (nunca executada: só a janela de um período,
 *   sem rodar fora do horário). Assim um tick diário
 *   às 03:00 roda no dia seguinte a tarefa de 03:30, e o tick minutário a roda às 03:30.
 * - Sem agenda própria: o tick da frequência é a agenda. Minutário roda a cada tick; as demais
 *   rodam uma vez por período (não repetem se já rodaram há menos de meio período). Ticks de outra
 *   frequência não as executam.
 *
 * @param array $tarefa Linha de cron_tarefas (frequencia, expressao_cron).
 * @param int $agora Timestamp do tick.
 * @param int|null $ultimoDisparo Timestamp do último disparo (null = nunca).
 * @param string|null $tick Frequência do tick em curso (null = a da própria tarefa).
 * @return array{devida:bool,motivo:string,ocorrencia:?int}
 */
function cron_tarefa_devida($tarefa, $agora, $ultimoDisparo = null, $tick = null){
	$frequencia = isset($tarefa['frequencia']) ? (string)$tarefa['frequencia'] : '';
	$tick = ($tick === null || $tick === '') ? $frequencia : (string)$tick;
	$expressao = cron_tarefa_expressao_efetiva($tarefa);
	if($expressao === null){
		return Array('devida' => false, 'motivo' => 'expressao-invalida', 'ocorrencia' => null);
	}

	$periodo = cron_frequencia_periodo($frequencia);

	// B3: `ultimo_disparo` no futuro (legado gravado pelo NOW() de um banco em outro fuso) é
	// tratado como ausente — senão a tarefa ficaria parada até o relógio alcançá-lo.
	if($ultimoDisparo !== null && (int)$ultimoDisparo > $agora) $ultimoDisparo = null;

	if(!cron_tarefa_agenda_propria($tarefa)){
		if($tick !== $frequencia){
			return Array('devida' => false, 'motivo' => 'outra-frequencia', 'ocorrencia' => null);
		}
		if($frequencia === 'minutario' || $ultimoDisparo === null){
			return Array('devida' => true, 'motivo' => 'tick-da-frequencia', 'ocorrencia' => $agora);
		}
		if(($agora - $ultimoDisparo) < intdiv($periodo, 2)){
			return Array('devida' => false, 'motivo' => 'ja-executada', 'ocorrencia' => null);
		}
		return Array('devida' => true, 'motivo' => 'tick-da-frequencia', 'ocorrencia' => $agora);
	}

	// N2: sem disparo anterior não há o que recuperar: conta só a janela do tick em curso (o período
	// dele, limitado ao da tarefa). Uma mensal "dia 5, 04:00" ativada no dia 20 às 14:07 (tick
	// minutário, janela de 10 min) espera o próximo dia 5, em vez de rodar fora do horário.
	$inicio = ($ultimoDisparo === null)
		? ($agora - min($periodo, cron_frequencia_periodo($tick)))
		: max((int)$ultimoDisparo, $agora - $periodo);
	$ocorrencia = cron_expressao_ocorrencia_entre($expressao, $inicio, $agora);
	if($ocorrencia === null){
		return Array('devida' => false, 'motivo' => 'fora-da-agenda', 'ocorrencia' => null);
	}
	return Array('devida' => true, 'motivo' => 'agendada', 'ocorrencia' => $ocorrencia);
}

/**
 * Tarefas que o tick de uma frequência avalia.
 *
 * O tick minutário também avalia as tarefas de agenda própria das outras frequências, para que a
 * `hora` declarada seja respeitada com precisão de minutos; o tick da própria frequência continua
 * avaliando-as como recuperação. Não há disparo duplo: `ultimo_disparo` (relido sob a trava)
 * mostra que a ocorrência já foi atendida.
 *
 * @param string $tick
 * @param array $tarefas Linhas ativas (todas, ou só as da frequência).
 * @return array
 */
function cron_tarefas_do_tick($tick, $tarefas){
	$selecionadas = Array();
	foreach($tarefas as $t){
		$frequencia = isset($t['frequencia']) ? (string)$t['frequencia'] : '';
		if($frequencia === $tick || ($tick === 'minutario' && cron_tarefa_agenda_propria($t))){
			$selecionadas[] = $t;
		}
	}
	return $selecionadas;
}

/**
 * Converte `ultimo_disparo` (DATETIME gravado pelo relógio do PHP) em timestamp.
 *
 * @param string|null $ultimoDisparo
 * @return int|null
 */
function cron_ultimo_disparo_timestamp($ultimoDisparo){
	$ultimoDisparo = trim((string)$ultimoDisparo);
	if($ultimoDisparo === '' || strpos($ultimoDisparo, '0000-00-00') === 0) return null;
	$ts = strtotime($ultimoDisparo);
	return ($ts === false) ? null : $ts;
}

/** REQ-442: a consulta de `ultimo_disparo` falhou; não é o mesmo que uma tarefa nunca executada. */
class CronConsultaFalhou extends RuntimeException {}

/**
 * Relê `ultimo_disparo` da tarefa (usado sob a trava, para não repetir o que outro tick acabou
 * de executar).
 *
 * @param string $tarefaId
 * @return int|null null quando a tarefa nunca foi executada.
 * @throws CronConsultaFalhou quando o banco não respondeu.
 */
function cron_tarefa_ultimo_disparo($tarefaId){
	try {
		$resultado = banco_query("SELECT ultimo_disparo FROM cron_tarefas WHERE id='".banco_escape_field((string)$tarefaId)."'");
	} catch (mysqli_sql_exception $e) {
		$resultado = false;
	}
	if($resultado === false) throw new CronConsultaFalhou('Consulta de ultimo_disparo falhou.');

	$linha = banco_num_rows($resultado) ? banco_row_array($resultado) : null;
	return is_array($linha) ? cron_ultimo_disparo_timestamp($linha[0] ?? null) : null;
}

/**
 * Nome da trava MySQL: `c2f.cron.` + 40 hex de SHA-256(banco|id) = 49 caracteres (limite 64).
 * O banco no nome separa instalações que dividem o mesmo servidor MySQL.
 *
 * @param string $banco Nome do banco (DATABASE()).
 * @param string $tarefaId
 * @return string
 */
function cron_trava_nome($banco, $tarefaId){
	return 'c2f.cron.'.substr(hash('sha256', (string)$banco.'|'.(string)$tarefaId), 0, 40);
}

/**
 * Pasta dos arquivos de trava: `temp/cron-travas/` do gestor (fora do Git); cai para `logs/` e,
 * em último caso, para o temp do sistema.
 *
 * @return string
 */
function cron_trava_diretorio(){
	global $_GESTOR;
	$candidatos = Array();
	if(!empty($_GESTOR['ROOT_PATH'])) $candidatos[] = rtrim((string)$_GESTOR['ROOT_PATH'], '/\\').DIRECTORY_SEPARATOR.'temp'.DIRECTORY_SEPARATOR.'cron-travas';
	if(!empty($_GESTOR['logs-path'])) $candidatos[] = rtrim((string)$_GESTOR['logs-path'], '/\\');
	foreach($candidatos as $dir){
		if(!is_dir($dir)) @mkdir($dir, 0775, true);
		if(is_dir($dir) && is_writable($dir)) return $dir;
	}
	return sys_get_temp_dir();
}

/**
 * REQ-442: abre a conexão que guarda a trava GET_LOCK, separada de `$_BANCO['conexao']`.
 *
 * A trava pertence à conexão. Na conexão comum, uma tarefa que a fecha e reabre (antes de uma espera de
 * rede longa, por exemplo) soltava a trava no meio da execução. Esta fica ociosa durante a tarefa, por isso
 * o `wait_timeout` da sessão sobe para 24 h. Se o processo morrer, o servidor a encerra e solta a trava, a
 * menos que um processo filho tenha herdado a conexão: aí ela dura até o filho sair ou o prazo vencer.
 *
 * `$_GESTOR['cron-trava-consulta']` (callable($sql): mixed, false = falha) substitui a conexão nos testes.
 *
 * @param string|null $causa Saída: classe e código do erro quando a conexão não abre.
 * @return mysqli|callable|null null quando não foi possível abrir a conexão.
 */
function cron_trava_conectar(&$causa = null){
	global $_BANCO, $_GESTOR;

	$causa = null;
	if(isset($_GESTOR['cron-trava-consulta']) && is_callable($_GESTOR['cron-trava-consulta'])){
		cron_trava_sessao_longa($_GESTOR['cron-trava-consulta']);
		return $_GESTOR['cron-trava-consulta'];
	}

	$conexao = null;
	try {
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		$conexao = mysqli_init();
		mysqli_options($conexao, MYSQLI_OPT_CONNECT_TIMEOUT, 10);
		// Todas as consultas daqui respondem na hora (GET_LOCK espera 0 s): 30 s sem resposta é conexão morta.
		mysqli_options($conexao, MYSQLI_OPT_READ_TIMEOUT, 30);
		// Nunca persistente ("p:"): a conexão precisa acabar junto com a trava.
		$host = preg_replace('/^p:/i', '', (string)$_BANCO['host']);
		mysqli_real_connect($conexao, $host, $_BANCO['usuario'], $_BANCO['senha'], $_BANCO['nome']);
	} catch (Throwable $e) {
		// Só o código: a mensagem do driver traz usuário e host.
		$causa = get_class($e).' '.$e->getCode();
		error_log('CRON: conexao da trava indisponivel ('.$causa.').');
		cron_trava_desconectar($conexao);
		return null;
	}

	cron_trava_sessao_longa($conexao);
	return $conexao;
}

/**
 * REQ-442: eleva o `wait_timeout` da conexão da trava.
 *
 * É uma proteção, não um requisito: se o servidor recusar, a tarefa roda assim mesmo, e
 * cron_trava_mantida() acusa a trava que cair.
 *
 * @param mysqli|callable $conexao
 * @return bool
 */
function cron_trava_sessao_longa($conexao){
	$sql = 'SET SESSION wait_timeout = CAST(GREATEST(@@SESSION.wait_timeout, 86400) AS SIGNED)';
	try {
		if($conexao instanceof mysqli) mysqli_query($conexao, $sql);
		else call_user_func($conexao, $sql);
		return true;
	} catch (Throwable $e) {
		error_log('CRON: wait_timeout da trava nao ajustado ('.get_class($e).' '.$e->getCode().').');
		return false;
	}
}

/**
 * Fecha a conexão da trava, mesmo que ela já tenha caído ou nem chegado a abrir.
 *
 * @param mixed $conexao
 * @return void
 */
function cron_trava_desconectar($conexao){
	if(!($conexao instanceof mysqli)) return;
	try {
		@mysqli_close($conexao);
	} catch (Throwable $e) {
		// Nada a fechar.
	}
}

/**
 * Primeira coluna da primeira linha, lida pela conexão da trava.
 *
 * @param mysqli|callable $conexao
 * @param string $sql
 * @return string|null null para falha da consulta ou valor NULL.
 */
function cron_trava_valor($conexao, $sql){
	try {
		if(!($conexao instanceof mysqli)){
			$valor = call_user_func($conexao, $sql);
			return ($valor === null || $valor === false) ? null : (string)$valor;
		}
		$linha = mysqli_fetch_row(mysqli_query($conexao, $sql));
		return isset($linha[0]) ? (string)$linha[0] : null;
	} catch (Throwable $e) {
		return null;
	}
}

/**
 * REQ-442: a trava ainda é deste processo?
 *
 * Só a trava do banco pode se perder com o processo vivo (conexão derrubada pelo servidor ou pela rede).
 *
 * @param array $trava
 * @return bool
 */
function cron_trava_mantida($trava){
	if($trava['driver'] !== 'mysql') return true;
	return cron_trava_valor($trava['conexao'], "SELECT IS_USED_LOCK('".$trava['nome']."') = CONNECTION_ID()") === '1';
}

/**
 * Tenta adquirir a trava exclusiva da tarefa, sem esperar.
 *
 * MySQL/MariaDB: GET_LOCK(nome, 0); só '1' é trava adquirida. '0' é trava ocupada; NULL ou consulta sem
 * resposta é falha do banco (REQ-386: `$motivo` separa os casos). Nenhum deles executa a tarefa
 * (o servidor libera a trava quando a conexão acaba). A trava vive numa conexão própria, ver
 * cron_trava_conectar(). SQLite/demo/distribuído: arquivo com
 * flock(LOCK_EX|LOCK_NB), liberado pelo sistema operacional quando o processo termina.
 *
 * @param string $tarefaId
 * @param string|null $driver 'mysql', 'arquivo' ou null (detecta).
 * @param string|null $diretorio Pasta do arquivo de trava; padrão cron_trava_diretorio().
 * @param string|null $motivo Saída, quando não adquirida: 'ocupada', 'banco' ou 'arquivo'.
 * @param string|null $causa Saída: classe e código do erro da conexão da trava, quando houver.
 * @return array|null Trava adquirida, ou null quando não foi possível (ver $motivo).
 */
function cron_trava_adquirir($tarefaId, $driver = null, $diretorio = null, &$motivo = null, &$causa = null){
	global $_BANCO;

	$motivo = null;
	$causa = null;

	if($driver === null){
		$driver = (isset($_BANCO['tipo']) && $_BANCO['tipo'] === 'mysqli' && empty($_BANCO['distribuido'])) ? 'mysql' : 'arquivo';
	}

	if($driver === 'mysql'){
		$conexao = cron_trava_conectar($causa);
		$banco = ($conexao === null) ? '' : (string)cron_trava_valor($conexao, 'SELECT DATABASE() AS banco');
		if($banco === ''){
			$motivo = 'banco';
			cron_trava_desconectar($conexao);
			return null;
		}

		// O nome é só `c2f.cron.` e hexadecimais: não precisa de escape.
		$nome = cron_trava_nome($banco, $tarefaId);
		$valor = cron_trava_valor($conexao, "SELECT GET_LOCK('".$nome."', 0) AS adquirida");
		if($valor !== '1'){
			$motivo = ($valor === '0') ? 'ocupada' : 'banco';
			cron_trava_desconectar($conexao);
			return null;
		}

		$trava = Array('driver' => 'mysql', 'id' => (string)$tarefaId, 'nome' => $nome, 'conexao' => $conexao, 'liberada' => false);
		cron_trava_registrar_liberacao($trava);
		return $trava;
	}

	$diretorio = ($diretorio === null || $diretorio === '') ? cron_trava_diretorio() : rtrim((string)$diretorio, '/\\');
	$caminho = $diretorio.DIRECTORY_SEPARATOR.'c2f-cron-'.cron_trava_nome(isset($GLOBALS['_GESTOR']['ROOT_PATH']) ? $GLOBALS['_GESTOR']['ROOT_PATH'] : __DIR__, $tarefaId).'.lock';
	$recurso = @fopen($caminho, 'c');
	if(!$recurso){
		$motivo = 'arquivo';
		return null;
	}
	if(!flock($recurso, LOCK_EX | LOCK_NB)){
		$motivo = 'ocupada';
		fclose($recurso);
		return null;
	}
	@ftruncate($recurso, 0);
	@fwrite($recurso, (string)getmypid().' '.date('c'));
	$trava = Array('driver' => 'arquivo', 'id' => (string)$tarefaId, 'recurso' => $recurso, 'caminho' => $caminho, 'liberada' => false);
	cron_trava_registrar_liberacao($trava);
	return $trava;
}

/**
 * Libera a trava. Idempotente: pode ser chamada no finally e de novo no shutdown.
 *
 * O arquivo de trava NÃO é apagado (DEC-136 e corrida entre unlink e flock): só destravado.
 *
 * @param array|null $trava
 * @return void
 */
function cron_trava_liberar(&$trava){
	if(!is_array($trava) || !empty($trava['liberada'])) return;
	$trava['liberada'] = true;
	$GLOBALS['_CRON_TRAVAS_ATIVAS'][$trava['driver'].':'.$trava['id']] = null;

	if($trava['driver'] === 'mysql'){
		cron_trava_valor($trava['conexao'], "SELECT RELEASE_LOCK('".$trava['nome']."') AS liberada");
		cron_trava_desconectar($trava['conexao']);
		return;
	}

	if(isset($trava['recurso']) && is_resource($trava['recurso'])){
		@flock($trava['recurso'], LOCK_UN);
		@fclose($trava['recurso']);
	}
}

/**
 * Garante a liberação mesmo em erro fatal (o finally não roda após um fatal).
 *
 * @param array $trava
 * @return void
 */
function cron_trava_registrar_liberacao($trava){
	if(!isset($GLOBALS['_CRON_TRAVAS_ATIVAS']) || !is_array($GLOBALS['_CRON_TRAVAS_ATIVAS'])){
		$GLOBALS['_CRON_TRAVAS_ATIVAS'] = Array();
		register_shutdown_function(function(){
			foreach((array)($GLOBALS['_CRON_TRAVAS_ATIVAS'] ?? Array()) as $chave => $ativa){
				if(is_array($ativa)) cron_trava_liberar($ativa);
			}
		});
	}
	$GLOBALS['_CRON_TRAVAS_ATIVAS'][$trava['driver'].':'.$trava['id']] = $trava;
}

/**
 * REQ-442: outro processo executou a tarefa depois que esta linha foi lida, e nada mais está devido?
 *
 * O tick avalia a agenda com o relógio do seu início. Se ele demora nas tarefas anteriores, o disparo
 * de outro tick fica posterior a esse relógio e cron_tarefa_devida() o descartaria como data no futuro,
 * repetindo a tarefa. Com o `ultimo_disparo` mudado desde a leitura, vale o relógio atual.
 *
 * @param array $tarefa Linha de cron_tarefas; sem a chave `ultimo_disparo` não há o que comparar.
 * @return bool
 */
function cron_tarefa_atendida_por_outro($tarefa){
	if(!array_key_exists('ultimo_disparo', $tarefa)) return false;

	$relido = cron_tarefa_ultimo_disparo($tarefa['id']);
	if($relido === null || $relido === cron_ultimo_disparo_timestamp($tarefa['ultimo_disparo'])) return false;

	return !cron_tarefa_devida($tarefa, time(), $relido)['devida'];
}

/**
 * Executa a tarefa sob a trava anti-sobreposição.
 *
 * `$opcoes['verificar']` (callable($tarefa): bool) roda JÁ com a trava: o tick reconfere a agenda
 * com o `ultimo_disparo` relido, para não repetir o que outro tick acabou de executar. Antes dela,
 * cron_tarefa_atendida_por_outro() cobre o tick que chegou atrasado à tarefa.
 * `$opcoes['registrar']` (bool): grava o resultado (cron_tarefa_registrar) AINDA sob a trava, para
 * que a reconferência de um processo seguinte já enxergue o novo `ultimo_disparo`.
 *
 * @param array $tarefa
 * @param array $opcoes driver/diretorio da trava (testes) e verificar.
 * REQ-386: sem trava por falha do banco ou do arquivo, devolve um resultado 'erro' com
 * 'executada' => false; o mesmo quando a reconferência não consegue ler o banco (REQ-442). Se a trava caiu
 * durante a execução, o resultado traz 'trava_perdida' => true, o log avisa e 'sucesso' vira 'aviso'.
 * Com 'registrar', 'registrada' diz se o UPDATE do resultado foi aceito; sem trava por falha, grava só o
 * status e a causa (cron_tarefa_registrar_nao_executada).
 *
 * @return array|null|false Resultado (com 'inicio'), null se a trava está ocupada, false se a
 *                          verificação sob a trava dispensou a execução.
 */
function cron_tarefa_executar_com_trava($tarefa, $opcoes = Array()){
	$motivo = null;
	$causa = null;
	$trava = cron_trava_adquirir($tarefa['id'], $opcoes['driver'] ?? null, $opcoes['diretorio'] ?? null, $motivo, $causa);
	if($trava === null){
		if($motivo === 'ocupada') return null;
		$resultado = Array(
			'status' => 'erro',
			'duracao' => 0,
			'log' => ($motivo === 'arquivo') ? 'Arquivo de trava indisponivel; tarefa nao executada.' : 'Banco de dados indisponivel ao obter a trava'.($causa !== null ? ' (conexao da trava recusada: '.$causa.')' : '').'; tarefa nao executada.',
			'inicio' => time(),
			'executada' => false,
		);
		if(!empty($opcoes['registrar'])){
			$resultado['registrada'] = cron_gravar_protegido(function() use ($tarefa, $resultado){
				return cron_tarefa_registrar_nao_executada($tarefa['id'], $resultado['log']);
			});
		}
		return $resultado;
	}

	try {
		if(isset($opcoes['verificar']) && is_callable($opcoes['verificar'])){
			if(cron_tarefa_atendida_por_outro($tarefa) || !call_user_func($opcoes['verificar'], $tarefa)) return false;
		}
		$inicio = time();
		$resultado = cron_tarefa_executar($tarefa);
		$resultado['inicio'] = $inicio;
		if(!cron_trava_mantida($trava)){
			$resultado['trava_perdida'] = true;
			if($resultado['status'] === 'sucesso') $resultado['status'] = 'aviso';
			// No começo: o log gravado é cortado em 4000 bytes.
			$resultado['log'] = 'A trava da tarefa caiu durante a execucao; outra execucao pode ter ocorrido ao mesmo tempo.'.($resultado['log'] !== '' ? "\n".$resultado['log'] : '');
		}
		if(!empty($opcoes['registrar'])){
			$resultado['registrada'] = cron_gravar_protegido(function() use ($tarefa, $resultado, $inicio){
				return cron_tarefa_registrar($tarefa['id'], $resultado['status'], $resultado['duracao'], $resultado['log'], $inicio);
			});
		}
		return $resultado;
	} catch (CronConsultaFalhou $e) {
		return Array(
			'status' => 'erro',
			'duracao' => 0,
			'log' => 'Banco de dados indisponivel ao conferir o ultimo disparo; tarefa nao executada.',
			'inicio' => time(),
			'executada' => false,
		);
	} finally {
		cron_trava_liberar($trava);
	}
}

?>
