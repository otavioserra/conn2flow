<?php
declare(strict_types=1);

/** REQ-407: completa um pedido de teste como a tela faz: o que mudou (`alteracoes`) e a versão que ela mostrou. */
final class AmbienteFormulario
{
    private const CONTROLE = ['email_pass', 'turnstile_secret_key', 'usuario_recaptcha_server', 'usuario_recaptcha_v2_server',
        'oauth_google_client_secret', 'oauth_meta_app_secret', 'segredos_limpar', 'reautenticacao_senha', 'redirecionamento_confirmacao', 'mudanca_confirmacao',
        'app_env_confirmado', 'signup_public_confirmado', 'auth_api_profiles_add', 'auth_api_profiles_remove', 'auth_api_profiles_version',
        'auth_api_allowed_profiles', 'versoes', 'alteracoes', 'ajax', 'ajaxOpcao'];

    /** @param array<string,string> $versoes Seção => versão. O que já vier em `$campos` prevalece. */
    public static function salvar(array $campos, array $versoes): array
    {
        $declarados = array_values(array_filter(array_keys($campos), static fn($campo) => !in_array($campo, self::CONTROLE, true) && !str_starts_with((string)$campo, 'auth_api_')));

        return $campos + ($declarados ? ['alteracoes' => $declarados] : []) + ['versoes' => $versoes];
    }

    /**
     * REQ-412: a mudança crítica volta primeiro com o resumo. Aqui a pessoa o aceita e o mesmo pedido vai de novo.
     * O próprio resumo é testado em `AmbienteCriticasReq412IntegracaoTest`.
     *
     * @param callable $enviar `fn(array $campos): CadastroHttpResposta`
     */
    public static function confirmando(array $campos, callable $enviar): CadastroHttpResposta
    {
        $resposta = $enviar($campos);
        $corpo = json_decode($resposta->html, true);

        return ($corpo['code'] ?? '') === 'MUDANCA_CONFIRMAR' ? $enviar($campos + ['mudanca_confirmacao' => $corpo['confirmacao']]) : $resposta;
    }

    /** @return array<string,string> Versões do Ambiente publicadas na página. */
    public static function versoes(string $html): array
    {
        return preg_match('/id="admin-environment-versoes" hidden data-versoes="([^"]*)"/', $html, $m)
            ? (array)json_decode(html_entity_decode($m[1], ENT_QUOTES), true) : [];
    }
}
