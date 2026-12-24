#!/bin/bash
# REQ-375 / BATCH-385 (dono B) - tipo de credencial usada pelos scripts da API (deploy e renovação).
#
# Dois tipos de Bearer chegam à API:
#   - PAT (token pessoal, prefixo "c2f_pat_"): gerado em Meu Perfil > Chaves de API. Não tem refresh, então
#     um 401 significa "troque à mão"; nunca se tenta renovar.
#   - OAuth antigo (JWT + refresh token): continua funcionando em instalações com Core anterior, inclusive a
#     renovação no 401. O Core novo o recusa, por isso o usuário recebe UM aviso curto em stderr com o guia de troca.
#
# Regras: nenhum valor de token é impresso (nem prefixo) e tudo vai para stderr, sem contaminar o stdout de
# quem chama (JSON ou o token renovado do renovar-token.sh).

C2F_PAT_PREFIX="c2f_pat_"
C2F_PAT_GUIDE="ai-workspace/pt-br/docs/guides/replace-oauth-with-pat.md"

c2f_token_is_pat() {
    case "$1" in
        "${C2F_PAT_PREFIX}"*) return 0 ;;
    esac
    return 1
}

c2f_token_oauth_notice_once() {
    # A marca é exportada: o renovar-token.sh e outros filhos não repetem o aviso.
    if [ -n "${C2F_OAUTH_NOTICE_SHOWN:-}" ]; then
        return 0
    fi
    export C2F_OAUTH_NOTICE_SHOWN=1
    echo "Aviso: este projeto usa o token OAuth antigo (api.access_token), que foi encerrado. Instalações com o Core novo o recusam: crie um token pessoal (PAT) em Meu Perfil > Chaves de API ANTES de atualizar o Core desta instalação. Em Core anterior ele continua funcionando. Guia: ${C2F_PAT_GUIDE}" >&2
}

c2f_token_pat_401_message() {
    echo "Token pessoal (PAT) recusado (401). Um PAT não é renovado: pode estar expirado, revogado ou ser de um usuário inativo. Gere outro em Meu Perfil > Chaves de API e troque api.access_token no environment.json. Guia: ${C2F_PAT_GUIDE}"
}

c2f_token_403_message() {
    echo "Acesso negado (403). O token é válido, mas o escopo dele ou o perfil do usuário não permite esta operação: publicar e atualizar o sistema exigem o escopo Publicação e um perfil de administrador (o token nunca pode mais do que o perfil). Gere uma chave com o escopo certo em Meu Perfil > Chaves de API. Guia: ${C2F_PAT_GUIDE}"
}

c2f_token_oauth_refused_message() {
    echo "O token OAuth antigo foi recusado e não haverá nova tentativa. Se esta instalação já tem o Core novo, esse fluxo foi encerrado sem volta: crie um token pessoal (PAT) em Meu Perfil > Chaves de API e coloque em api.access_token. Guia: ${C2F_PAT_GUIDE}"
}
