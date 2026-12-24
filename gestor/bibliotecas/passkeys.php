<?php

/**
 * Chaves de acesso (passkeys, WebAuthn) da conta (REQ-384).
 *
 * Quem confere assinatura, origem, RP ID, desafio, verificação da pessoa e contador é a biblioteca `web-auth/webauthn-lib`.
 * Aqui ficam as regras do Conn2Flow: quando o recurso existe, a quem a credencial pertence, o uso único do desafio e a
 * gravação condicional. As telas e as respostas são do módulo `perfil-usuario`.
 *
 * A chave é mais um jeito de entrar: nunca substitui a senha nem conta como única entrada da instalação ou da conta.
 */

use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

require_once __DIR__ . '/administracao-vinculo.php';

const PASSKEYS_TABELA = 'usuarios_passkeys';
/** Validade do desafio, em segundos. */
const PASSKEYS_PRAZO = 300;
const PASSKEYS_NOME_LIMITE = 60;
/** Chaves ativas por conta. */
const PASSKEYS_CONTA_LIMITE = 20;
/** Resposta real do navegador fica bem abaixo disto. */
const PASSKEYS_RESPOSTA_LIMITE = 32768;

/** A chave geral está ligada? Só `true` liga. */
function passkeys_ligado(): bool
{
    return ($GLOBALS['_CONFIG']['usuario-passkeys-ativo'] ?? false) === true;
}

/**
 * RP ID: o host exato desta instalação em que a pessoa está, ou vazio.
 *
 * `SERVER_NAME` pode repetir o `Host` do pedido, conforme o servidor web; por isso só vale o que está no parque de domínios.
 */
function passkeys_rp_id(): string
{
    $host = gestor_dominio_normalizar((string)($_SERVER['SERVER_NAME'] ?? ''));

    return $host !== '' && in_array($host, gestor_dominios_parque(), true) ? $host : '';
}

/** O que falta nesta instalação para o recurso funcionar, esteja a chave geral ligada ou não. */
function passkeys_faltas(): array
{
    return array_keys(array_filter([
        'instalacao' => admin_instalacao_id() === '',
        'segredo' => admin_segredo() === '',
        'dominio' => passkeys_rp_id() === '',
        'tabela' => !gestor_schema_tabela_existe(PASSKEYS_TABELA),
        'biblioteca' => !class_exists(CeremonyStepManagerFactory::class),
    ]));
}

/**
 * O recurso pode ser usado neste pedido? Qualquer parte que falte o deixa indisponível, sem afetar as outras entradas.
 * No iframe distribuído o endereço da página é o do Central: não aparece.
 */
function passkeys_disponivel(): bool
{
    global $_GESTOR;

    return passkeys_ligado()
        && empty($_GESTOR['distributed-frame']) && empty($_GESTOR['distributed-context'])
        && !(function_exists('demo_ativo') && demo_ativo())
        && passkeys_faltas() === [];
}

// ===== Desafio: uma vez só, por fluxo, preso à sessão do navegador

/** Grava o desafio do fluxo (`cadastro` ou `login`) e devolve os bytes. */
function passkeys_desafio_criar(string $fluxo, array $vinculo = []): string
{
    $desafio = random_bytes(32);
    gestor_sessao_variavel('passkey_' . $fluxo, [
        'desafio' => bin2hex($desafio),
        'expira' => time() + PASSKEYS_PRAZO,
        'rp' => passkeys_rp_id(),
        'instalacao' => admin_instalacao_id(),
    ] + $vinculo);

    return $desafio;
}

/**
 * Retira o desafio da sessão e o devolve se ainda vale para este fluxo, endereço e vínculo.
 *
 * O `DELETE` condicionado ao valor lido é o consumo: de dois pedidos simultâneos, só um apaga a linha. Acontece antes de
 * qualquer conferência, então uma resposta recusada também gasta o desafio.
 *
 * @return string|null Bytes do desafio.
 */
function passkeys_desafio_consumir(string $fluxo, array $vinculo = []): ?string
{
    $onde = "WHERE id_sessoes='" . gestor_sessao_id() . "' AND variavel='passkey_" . $fluxo . "'";
    $linhas = banco_select_name('valor', 'sessoes_variaveis', $onde);
    if (!$linhas) return null;

    $valor = (string)$linhas[0]['valor'];
    if (banco_delete('sessoes_variaveis', $onde . " AND valor='" . banco_escape_field($valor) . "'") === false || banco_linhas_afetadas() < 1) return null;
    // Dois pedidos de opções simultâneos podem ter criado duas linhas.
    banco_delete('sessoes_variaveis', $onde);

    $dados = json_decode($valor, true);
    if (!is_array($dados) || (int)($dados['expira'] ?? 0) < time()) return null;
    foreach (['rp' => passkeys_rp_id(), 'instalacao' => admin_instalacao_id()] + $vinculo as $chave => $esperado) {
        if ((string)$esperado === '' || (string)($dados[$chave] ?? '') !== (string)$esperado) return null;
    }

    return hex2bin((string)$dados['desafio']) ?: null;
}

// ===== Biblioteca

/** Peças da biblioteca para o endereço atual. */
function passkeys_cerimonias(): CeremonyStepManagerFactory
{
    $cerimonias = new CeremonyStepManagerFactory();
    $cerimonias->setAttestationStatementSupportManager(passkeys_atestados());
    $cerimonias->setAllowedOrigins(['https://' . passkeys_rp_id()]);

    return $cerimonias;
}

/** Pedimos `none`, mas o navegador pode repassar o autoatestado `packed`. Nenhum dos dois identifica o aparelho. */
function passkeys_atestados(): AttestationStatementSupportManager
{
    return new AttestationStatementSupportManager([new PackedAttestationStatementSupport(Manager::create()->add(ES256::create(), RS256::create()))]);
}

function passkeys_serializador(): SerializerInterface
{
    static $serializador = null;

    return $serializador ??= (new Webauthn\Denormalizer\WebauthnSerializerFactory(passkeys_atestados()))->create();
}

/** Opções no formato JSON do navegador (`PublicKeyCredential.parse*OptionsFromJSON`), que leria um campo nulo como o texto "null". */
function passkeys_opcoes_json(PublicKeyCredentialOptions $opcoes): array
{
    return json_decode(passkeys_serializador()->serialize($opcoes, 'json', [AbstractObjectNormalizer::SKIP_NULL_VALUES => true]), true, 32, JSON_THROW_ON_ERROR);
}

/** Lê a resposta do navegador. Resposta de iframe de outra origem não é aceita. */
function passkeys_resposta_ler($json, string $classe): PublicKeyCredential
{
    if (!is_string($json) || $json === '' || strlen($json) > PASSKEYS_RESPOSTA_LIMITE) throw new UnexpectedValueException('resposta');
    $credencial = passkeys_serializador()->deserialize($json, PublicKeyCredential::class, 'json');
    if (!$credencial->response instanceof $classe) throw new UnexpectedValueException('resposta');

    // A biblioteca compara a origem normalizada e só confere `crossOrigin` quando vem `topOrigin`.
    $cliente = $credencial->response->clientDataJSON;
    if ($cliente->origin !== 'https://' . passkeys_rp_id() || $cliente->crossOrigin || $cliente->topOrigin !== null) throw new UnexpectedValueException('origem');

    return $credencial;
}

/** Identificador opaco da conta entregue ao aparelho. Não revela o número nem o e-mail, e muda de instalação para instalação. */
function passkeys_usuario_handle(int $idUsuarios): string
{
    return hash_hmac('sha256', 'passkey-conta:' . admin_instalacao_id() . ':' . $idUsuarios, admin_segredo(), true);
}

function passkeys_credencial_hash(string $id): string
{
    return hash('sha256', $id);
}

// ===== Credenciais da conta

/** Condição das chaves ativas da conta nesta instalação. */
function passkeys_onde(int $idUsuarios): string
{
    return "WHERE id_usuarios='" . $idUsuarios . "' AND instalacao_id='" . admin_instalacao_id() . "' AND revogado_em IS NULL";
}

/**
 * Chaves ativas da conta nesta instalação, da mais antiga para a mais nova.
 *
 * `criada` e `ultimo_uso` são os instantes em texto, convertidos pelo banco: o relógio é o mesmo do `NOW()` das outras datas
 * da conta. O fuso do PHP pode ser outro.
 */
function passkeys_listar(int $idUsuarios): array
{
    if ($idUsuarios <= 0) return [];

    $datas = ['criada' => 'FROM_UNIXTIME(criado_em)', 'ultimo_uso' => 'FROM_UNIXTIME(ultimo_uso_em)'];
    $linhas = banco_select_name('uid,rp_id,nome,registro,' . implode(',', $datas), PASSKEYS_TABELA, passkeys_onde($idUsuarios) . ' ORDER BY id_usuarios_passkeys') ?: [];
    // `banco_select_name()` indexa a coluna calculada pela expressão.
    foreach ($linhas as &$linha) {
        foreach ($datas as $nome => $expressao) {
            $linha[$nome] = $linha[$expressao];
            unset($linha[$expressao]);
        }
    }

    return $linhas;
}

/** A conta tem uma chave ativa que ainda entra em algum endereço desta instalação? */
function passkeys_utilizavel(int $idUsuarios): bool
{
    return passkeys_disponivel() && array_intersect(array_column(passkeys_listar($idUsuarios), 'rp_id'), gestor_dominios_parque()) !== [];
}

/** A conta já tem o máximo de chaves ativas? Pedidos simultâneos podem passar do teto por poucas unidades, sem outro efeito. */
function passkeys_limite_atingido(int $idUsuarios): bool
{
    return count(passkeys_listar($idUsuarios)) >= PASSKEYS_CONTA_LIMITE;
}

/**
 * Opções para criar uma chave. O chamador já confirmou a identidade da pessoa.
 *
 * @param string $login `pubID` da sessão: a resposta só vale no mesmo login.
 */
function passkeys_cadastro_opcoes(int $idUsuarios, string $usuario, string $nome, string $login): array
{
    $existentes = [];
    foreach (passkeys_listar($idUsuarios) as $chave) {
        if ($chave['rp_id'] === passkeys_rp_id()) $existentes[] = passkeys_registro_ler($chave['registro'])->getPublicKeyCredentialDescriptor();
    }

    return passkeys_opcoes_json(passkeys_cadastro_pedido($idUsuarios, passkeys_desafio_criar('cadastro', passkeys_cadastro_vinculo($idUsuarios, $login)), $usuario, $nome, $existentes));
}

function passkeys_cadastro_vinculo(int $idUsuarios, string $login): array
{
    return ['conta' => $idUsuarios > 0 ? $idUsuarios : '', 'login' => $login === '' ? '' : hash('sha256', $login)];
}

function passkeys_cadastro_pedido(int $idUsuarios, string $desafio, string $usuario = '-', string $nome = '-', array $existentes = []): PublicKeyCredentialCreationOptions
{
    return PublicKeyCredentialCreationOptions::create(
        PublicKeyCredentialRpEntity::create('', passkeys_rp_id()),
        PublicKeyCredentialUserEntity::create($usuario, passkeys_usuario_handle($idUsuarios), $nome),
        $desafio,
        [PublicKeyCredentialParameters::createPk(ES256::ID), PublicKeyCredentialParameters::createPk(RS256::ID)],
        AuthenticatorSelectionCriteria::create(null, 'required', 'required'),
        'none',
        $existentes,
        PASSKEYS_PRAZO * 1000
    );
}

/**
 * Confere a resposta do navegador e grava a chave.
 *
 * @return array{ok:bool,code:string} `OK`, `DESAFIO`, `DUPLICADA`, `LIMITE` ou `RECUSADA`.
 */
function passkeys_cadastro_concluir(int $idUsuarios, string $login, $json, string $nome): array
{
    $desafio = passkeys_desafio_consumir('cadastro', passkeys_cadastro_vinculo($idUsuarios, $login));
    if ($desafio === null) return ['ok' => false, 'code' => 'DESAFIO'];

    try {
        $resposta = passkeys_resposta_ler($json, AuthenticatorAttestationResponse::class)->response;
        $registro = AuthenticatorAttestationResponseValidator::create(passkeys_cerimonias()->creationCeremony())
            ->check($resposta, passkeys_cadastro_pedido($idUsuarios, $desafio), passkeys_rp_id());
        $dados = passkeys_serializador()->serialize($registro, 'json');
    } catch (Throwable $e) {
        return ['ok' => false, 'code' => 'RECUSADA'];
    }

    $hash = passkeys_credencial_hash($registro->publicKeyCredentialId);
    if (banco_select_name('uid', PASSKEYS_TABELA, "WHERE credencial_hash='" . $hash . "'")) return ['ok' => false, 'code' => 'DUPLICADA'];
    if (passkeys_limite_atingido($idUsuarios)) return ['ok' => false, 'code' => 'LIMITE'];

    $campos = [];
    foreach ([
        'uid' => bin2hex(random_bytes(16)),
        'id_usuarios' => $idUsuarios,
        'instalacao_id' => admin_instalacao_id(),
        'rp_id' => passkeys_rp_id(),
        'credencial_hash' => $hash,
        'registro' => banco_escape_field($dados),
        'nome' => banco_escape_field($nome),
        'contador' => $registro->counter,
        'criado_em' => time(),
    ] as $campo => $valor) $campos[] = [$campo, $valor, null];

    return banco_insert_name($campos, PASSKEYS_TABELA) === false ? ['ok' => false, 'code' => 'RECUSADA'] : ['ok' => true, 'code' => 'OK'];
}

/**
 * Revoga uma chave ativa da conta. A linha fica, sem poder ser usada de novo.
 *
 * @return array{ok:bool,code:string} `OK` ou `INEXISTENTE`.
 */
function passkeys_revogar(int $idUsuarios, string $uid): array
{
    if (!preg_match('/^[0-9a-f]{32}$/D', $uid)) return ['ok' => false, 'code' => 'INEXISTENTE'];
    $revogou = banco_query('UPDATE ' . PASSKEYS_TABELA . " SET revogado_em='" . time() . "' " . passkeys_onde($idUsuarios) . " AND uid='" . $uid . "'") !== false
        && banco_linhas_afetadas() === 1;

    return ['ok' => $revogou, 'code' => $revogou ? 'OK' : 'INEXISTENTE'];
}

function passkeys_registro_ler(string $json): CredentialRecord
{
    return passkeys_serializador()->deserialize($json, CredentialRecord::class, 'json');
}

// ===== Entrada

/** Opções da entrada. Sem lista de credenciais: a resposta é a mesma com ou sem conta. */
function passkeys_login_opcoes(): array
{
    return passkeys_opcoes_json(passkeys_login_pedido(passkeys_desafio_criar('login')));
}

function passkeys_login_pedido(string $desafio): PublicKeyCredentialRequestOptions
{
    return PublicKeyCredentialRequestOptions::create($desafio, passkeys_rp_id(), [], 'required', PASSKEYS_PRAZO * 1000);
}

/**
 * Confere a resposta do navegador e registra o uso da chave. Não abre sessão.
 *
 * @return array{ok:bool,code:string,conta:int} `DESAFIO` (vencido, usado ou ausente: não é tentativa), `RECUSADA` ou `CONTA`
 *               (inativa ou bloqueada). Para a pessoa, toda recusa é a mesma.
 */
function passkeys_login_concluir($json): array
{
    $recusa = static fn(string $code) => ['ok' => false, 'code' => $code, 'conta' => 0];
    $desafio = passkeys_desafio_consumir('login');
    if ($desafio === null) return $recusa('DESAFIO');

    try {
        $credencial = passkeys_resposta_ler($json, AuthenticatorAssertionResponse::class);
        $linhas = banco_select_name('id_usuarios_passkeys,id_usuarios,registro,contador', PASSKEYS_TABELA,
            "WHERE credencial_hash='" . passkeys_credencial_hash($credencial->rawId) . "' AND rp_id='" . banco_escape_field(passkeys_rp_id())
            . "' AND instalacao_id='" . admin_instalacao_id() . "' AND revogado_em IS NULL");
        if (!$linhas) return $recusa('RECUSADA');

        $linha = $linhas[0];
        $registro = passkeys_registro_ler($linha['registro']);
        $registro->counter = (int)$linha['contador'];
        // `null`: o aparelho precisa dizer de quem é a chave, e a biblioteca compara com o dono gravado.
        $registro = AuthenticatorAssertionResponseValidator::create(passkeys_cerimonias()->requestCeremony())
            ->check($registro, $credencial->response, passkeys_login_pedido($desafio), passkeys_rp_id(), null);
        $dados = passkeys_serializador()->serialize($registro, 'json');
    } catch (Throwable $e) {
        return $recusa('RECUSADA');
    }

    gestor_incluir_biblioteca('usuario');
    $conta = (int)$linha['id_usuarios'];
    if (!banco_select_name('id_usuarios', 'usuarios', "WHERE id_usuarios='" . $conta . "' AND status='A'") || usuario_hierarquia_bloqueado($conta)) return $recusa('CONTA');

    // Condicionada ao contador lido e à chave ainda ativa: revogação ou uso simultâneo no meio do caminho recusa a entrada.
    $gravou = banco_query('UPDATE ' . PASSKEYS_TABELA . " SET registro='" . banco_escape_field($dados) . "', contador='" . $registro->counter . "', usos=usos+1, ultimo_uso_em='" . time() . "'"
        . " WHERE id_usuarios_passkeys='" . (int)$linha['id_usuarios_passkeys'] . "' AND revogado_em IS NULL AND contador='" . (int)$linha['contador'] . "'") !== false
        && banco_linhas_afetadas() === 1;

    return $gravou ? ['ok' => true, 'code' => 'OK', 'conta' => $conta] : $recusa('RECUSADA');
}
