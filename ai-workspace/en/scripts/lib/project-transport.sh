#!/bin/bash

# Library: Project deploy transport (req-034 / BATCH-155)
# -----------------------------------------------------------------------------
# Resolve ONDE um projeto do `environment.json` é publicado e COMO os comandos
# do pipeline alcançam esse destino.
#
# Até a req-152 existia um único transporte: um diretório do sistema de arquivos
# local (`devProjects.<id>.target` ou `.path_tests`), fosse ele um mirror em
# `dev-environment/data/sites/` (modo Docker) ou uma raiz de Gestor bare-metal
# (modo host). A migração do ambiente de desenvolvimento para a VM Ubuntu +
# HestiaCP removeu esse diretório: o Gestor de `conn2flow.local` passou a viver
# em `/home/admin/web/conn2flow.local/conn2flow-gestor/` DENTRO da VM, e nenhum
# caminho do Windows aponta para lá. O pipeline morria em "Target path for
# project '<id>' not defined" antes de tocar em qualquer arquivo.
#
# O contrato novo é declarativo, e não inferido: `deploy_mode: "ssh"` no projeto
# declara o transporte, e as chaves `ssh_*` declaram o endereço. Sem
# `deploy_mode`, ou com `deploy_mode: "local"`, nada muda — os projetos Docker e
# bare-metal existentes continuam resolvendo por `target`/`path_tests`.
#
# Uso:
#   source "<repo>/ai-workspace/en/scripts/lib/project-transport.sh"
#   project_transport_resolve "$ENV_FILE" "$PROJECT_ID" || exit 1
#   if project_transport_is_ssh; then ... fi
#
# Variáveis publicadas após `project_transport_resolve`:
#   PT_MODE              local | ssh
#   PT_SSH_USER          usuário SSH
#   PT_SSH_HOST          host ou IP
#   PT_SSH_PORT          porta (padrão 22)
#   PT_SSH_TARGET        "usuario@host"
#   PT_REMOTE_PATH       caminho absoluto do Gestor na VM, sem barra final
#   PT_DEST              destino pronto para rsync ("usuario@host:/caminho")
#   PT_SSH_RUN_AS        usuário para `sudo -u` na execução remota (opcional)
#   PT_SSH_CHOWN         "dono:grupo" aplicado após o rsync (opcional)
#   PT_SERVER_NAME       host da `url` do projeto, exportado como SERVER_NAME na
#                        execução remota (BL-063 / REQ-344); vazio sem `url`
#   PT_SSH_BIN           cliente SSH compatível com o runtime do rsync
#   PT_RSYNC_SSH_BIN     mesmo cliente no namespace aceito pelo rsync
#   PT_SSH_OPTS[]        opções do binário ssh
#   PT_RSYNC_OPTS[]      opções do rsync (transporte + privilégio)

# Evita redefinição quando dois scripts do mesmo pipeline dão source na lib.
if [ -n "${PROJECT_TRANSPORT_LOADED:-}" ]; then
  return 0 2>/dev/null || true
fi
PROJECT_TRANSPORT_LOADED=1

PT_MODE="local"
PT_SSH_USER=""
PT_SSH_HOST=""
PT_SSH_PORT=""
PT_SSH_TARGET=""
PT_REMOTE_PATH=""
PT_DEST=""
PT_SSH_RUN_AS=""
PT_SSH_CHOWN=""
PT_SSH_SUDO="false"
PT_SERVER_NAME=""
PT_SSH_BIN="ssh"
PT_RSYNC_SSH_BIN="ssh"
PT_SSH_KNOWN_HOSTS=""
PT_RSYNC_CYGWIN="false"
PT_SSH_OPTS=()
PT_RSYNC_OPTS=()

pt_log() { echo -e "\033[0;34m[transport]\033[0m $1"; }
pt_error() { echo -e "\033[0;31m[ERROR]\033[0m $1" >&2; }

# Git Bash/MSYS2/Cygwin share the Win32 descriptor layer that needs special
# handling when this library is reached through PHP proc_open() pipes.
_pt_is_windows_posix() {
  local kernel
  kernel=$(uname -s 2>/dev/null || true)
  case "${OSTYPE:-}:$kernel" in
    msys*:*|cygwin*:*|mingw*:*|*:MSYS*|*:MINGW*|*:CYGWIN*) return 0 ;;
    *) return 1 ;;
  esac
}

# cwRsync/Chocolatey is linked against Cygwin, while Git Bash ships an ssh.exe
# linked against MSYS2. Spawning the latter from the former emits
# "dup() in/out/err failed". Pair cwRsync with the OpenSSH from the same package
# and fail early if that compatible client is missing.
#
# The detection half stands alone because a LOCAL rsync (no ssh at all) also needs
# it: cwRsync reads "C:/x" as host "C" and cannot open "/c/x" (REQ-314).
_pt_detect_rsync_runtime() {
  local rsync_bin
  PT_RSYNC_CYGWIN="false"
  _pt_is_windows_posix || return 0
  rsync_bin=$(command -v rsync 2>/dev/null || true)
  if [ -n "${ChocolateyInstall:-}" ] && command -v cygpath >/dev/null 2>&1; then
    case "$rsync_bin" in
      "$(cygpath -u "$ChocolateyInstall")"/bin/rsync*) PT_RSYNC_CYGWIN="true" ;;
    esac
  fi
  return 0
}

_pt_resolve_ssh_bin() {
  local choco_root choco_root_posix rsync_bin bundled
  PT_SSH_BIN="ssh"
  PT_RSYNC_SSH_BIN="ssh"
  PT_SSH_KNOWN_HOSTS=""
  PT_RSYNC_CYGWIN="false"

  _pt_is_windows_posix || return 0
  command -v cygpath >/dev/null 2>&1 || return 0

  rsync_bin=$(command -v rsync 2>/dev/null || true)
  choco_root="${ChocolateyInstall:-}"
  if [ -n "$choco_root" ]; then
    choco_root_posix=$(cygpath -u "$choco_root")
    bundled="$choco_root_posix/lib/rsync/tools/bin/ssh.exe"
    case "$rsync_bin" in
      "$choco_root_posix"/bin/rsync*)
        PT_RSYNC_CYGWIN="true"
        if [ -x "$bundled" ]; then
          PT_SSH_BIN="$bundled"
          PT_RSYNC_SSH_BIN="$(cygpath -m "$choco_root")/lib/rsync/tools/bin/ssh.exe"
          if [ -f "$HOME/.ssh/known_hosts" ]; then
            PT_SSH_KNOWN_HOSTS=$(cygpath -m "$HOME/.ssh/known_hosts")
          fi
          return 0
        fi
        pt_error "cwRsync detected but its compatible SSH client was not found at $bundled"
        return 1
        ;;
    esac
  fi

  return 0
}

# Converte um caminho local do Windows ("C:/x", "C:\x") para POSIX ("/c/x"). Sem isto
# o rsync lê "C:" como host remoto. Caminhos já POSIX passam intactos (REQ-314).
project_transport_local_path() {
  local path="${1:-}" drive
  if [[ "$path" =~ ^([a-zA-Z]):(.*)$ ]]; then
    drive="${BASH_REMATCH[1],,}"
    path="${BASH_REMATCH[2]//\\//}"
    path="/$drive/${path#/}"
  fi
  printf '%s' "$path"
}

# Docker é legado opcional: só conta quando o contêiner está comprovadamente ativo.
project_transport_docker_running() {
  command -v docker >/dev/null 2>&1 \
    && docker ps --filter 'name=^/conn2flow-app$' --format '{{.Names}}' 2>/dev/null | tr -d '\r' | grep -qx 'conn2flow-app'
}

# O id reservado `__core__` lê `devEnvironment` em vez de `devProjects` (REQ-314).
project_transport_target_exists() {
  jq -e --arg p "$2" 'if $p == "__core__" then .devEnvironment else .devProjects[$p] end | type == "object" and length > 0' \
    "$1" >/dev/null 2>&1
}

# Lê uma chave do projeto sem interpolar nada dentro da expressão jq.
_pt_read_key() {
  local env_file="$1" project_id="$2" key="$3" value
  value=$(jq -r --arg p "$project_id" --arg k "$key" '(if $p == "__core__" then .devEnvironment else .devProjects[$p] end)[$k] // empty' "$env_file" 2>/dev/null)
  [ "$value" = "null" ] && value=""
  printf '%s' "$value"
}

# Host de uma URL (`https://exemplo.local:8443/x` -> `exemplo.local`), em
# minúsculas. Vazio quando o resultado não é um nome de host simples: o valor
# entra na linha de comando remota e no caminho de `autenticacoes/`.
_pt_host_from_url() {
  local host="$1"
  host="${host#*://}"
  host="${host%%/*}"
  host="${host%%\?*}"
  host="${host##*@}"
  host="${host%%:*}"
  host=$(printf '%s' "$host" | tr '[:upper:]' '[:lower:]' | tr -d '\r')
  if [[ "$host" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ ]]; then
    printf '%s' "$host"
  fi
}

project_transport_is_ssh() {
  [ "$PT_MODE" = "ssh" ]
}

# Resolve o transporte do projeto. Retorna 1 (com mensagem) em configuração
# incompleta — deixar passar produziria um rsync para um destino parcial.
project_transport_resolve() {
  local env_file="$1" project_id="$2" deploy_mode

  PT_MODE="local"
  PT_SSH_USER=""
  PT_SSH_HOST=""
  PT_SSH_PORT=""
  PT_SSH_TARGET=""
  PT_REMOTE_PATH=""
  PT_DEST=""
  PT_SSH_RUN_AS=""
  PT_SSH_CHOWN=""
  PT_SSH_SUDO="false"
  PT_SERVER_NAME=""
  PT_SSH_BIN="ssh"
  PT_RSYNC_SSH_BIN="ssh"
  PT_SSH_KNOWN_HOSTS=""
  PT_RSYNC_CYGWIN="false"
  PT_SSH_OPTS=()
  PT_RSYNC_OPTS=()

  if [ ! -f "$env_file" ]; then
    pt_error "environment.json not found at $env_file"
    return 1
  fi

  if ! command -v jq >/dev/null 2>&1; then
    pt_error "jq is required to resolve the project deploy transport"
    return 1
  fi

  deploy_mode=$(_pt_read_key "$env_file" "$project_id" "deploy_mode")
  # Transporte já decidido pelo pipeline do Core (REQ-314): vale sobre a inferência.
  case "${C2F_PROJECT_TRANSPORT:-}" in
    ssh) deploy_mode="ssh" ;;
    docker) deploy_mode="local" ;;
  esac
  [ "$deploy_mode" = "docker" ] && deploy_mode="local"

  if [ -z "$deploy_mode" ] || [ "$deploy_mode" = "local" ]; then
    PT_MODE="local"
    return 0
  fi

  if [ "$deploy_mode" != "ssh" ]; then
    pt_error "Unsupported deploy_mode '$deploy_mode' for project '$project_id' (use \"local\" or \"ssh\")"
    return 1
  fi

  PT_SSH_HOST=$(_pt_read_key "$env_file" "$project_id" "ssh_host")
  PT_SSH_USER=$(_pt_read_key "$env_file" "$project_id" "ssh_user")
  PT_REMOTE_PATH=$(_pt_read_key "$env_file" "$project_id" "ssh_target_path")
  PT_SSH_PORT=$(_pt_read_key "$env_file" "$project_id" "ssh_port")
  PT_SSH_RUN_AS=$(_pt_read_key "$env_file" "$project_id" "ssh_run_as")
  PT_SSH_CHOWN=$(_pt_read_key "$env_file" "$project_id" "ssh_chown")
  PT_SSH_SUDO=$(_pt_read_key "$env_file" "$project_id" "ssh_sudo")

  if [ -z "$PT_SSH_HOST" ] || [ -z "$PT_SSH_USER" ] || [ -z "$PT_REMOTE_PATH" ]; then
    pt_error "deploy_mode \"ssh\" requires ssh_host, ssh_user and ssh_target_path in devProjects.$project_id"
    return 1
  fi

  # O caminho remoto entra em `rsync` e em `mkdir -p`. Um valor relativo cairia
  # no home do usuário SSH e um "/" apagaria a raiz do convidado no primeiro
  # deploy com --delete. Ambos são recusados aqui, não no servidor.
  case "$PT_REMOTE_PATH" in
    /) pt_error "ssh_target_path cannot be the filesystem root"; return 1 ;;
    /*) : ;;
    *) pt_error "ssh_target_path must be an absolute path (got '$PT_REMOTE_PATH')"; return 1 ;;
  esac

  PT_REMOTE_PATH="${PT_REMOTE_PATH%/}"

  if [ -z "$PT_SSH_PORT" ]; then
    PT_SSH_PORT="22"
  fi
  if [[ ! "$PT_SSH_PORT" =~ ^[0-9]+$ ]]; then
    pt_error "ssh_port must be numeric (got '$PT_SSH_PORT')"
    return 1
  fi

  # BL-063 (REQ-344): sem SERVER_NAME o config.php remoto cai no fallback de
  # autenticacoes/ e podia carregar o `.env` de uma pasta de teste `*.invalid`.
  PT_SERVER_NAME=$(_pt_host_from_url "$(_pt_read_key "$env_file" "$project_id" "url")")

  PT_MODE="ssh"
  PT_SSH_TARGET="${PT_SSH_USER}@${PT_SSH_HOST}"
  PT_DEST="${PT_SSH_TARGET}:${PT_REMOTE_PATH}"
  _pt_resolve_ssh_bin || return 1

  # BatchMode: um pipeline que para num prompt de senha fica pendurado até o
  # timeout do chamador sem dizer por quê. Falhar na hora é o comportamento útil.
  # -T makes the binary rsync protocol explicitly PTY-free. Allocating a PTY
  # would transform the byte stream and can corrupt the transfer.
  PT_SSH_OPTS=(-T -o BatchMode=yes -o ConnectTimeout=15 -p "$PT_SSH_PORT")
  if [ -n "$PT_SSH_KNOWN_HOSTS" ]; then
    PT_SSH_OPTS+=(-o "UserKnownHostsFile=$PT_SSH_KNOWN_HOSTS")
  fi

  local identity
  identity=$(_pt_read_key "$env_file" "$project_id" "ssh_identity")
  if [ -n "$identity" ]; then
    PT_SSH_OPTS+=(-i "$identity")
  fi

  PT_RSYNC_OPTS=(-e "$PT_RSYNC_SSH_BIN ${PT_SSH_OPTS[*]}")

  # O usuário SSH normalmente NÃO é o dono do docroot no HestiaCP (lê, não
  # escreve). `--rsync-path` eleva apenas o processo remoto do rsync.
  if _pt_truthy "$PT_SSH_SUDO"; then
    PT_RSYNC_OPTS+=(--rsync-path "sudo rsync")
  fi
  # req-210: com `sudo rsync` o arquivo nasce como root e só o `chown` do fim da etapa devolvia a
  # posse. Nesse intervalo o PHP-FPM do site não lia o `gestor.php` ("Permission denied") e toda
  # requisição dava 500, antes de qualquer código do sistema rodar (inclusive a tela de
  # manutenção). `--chown` faz o próprio rsync gravar já com o dono certo; o `chown` final
  # continua, para o que foi criado por fora do rsync.
  # req-281 (BL-033): valia só com `ssh_sudo`. Entrando como root (`ssh_user: root`, sem sudo) o rsync
  # também grava como root — e ainda copia o UID da máquina de origem (197609 no Windows) — e o
  # temp.conn2flow.com deu 500 durante o envio (15/10).
  if { _pt_truthy "$PT_SSH_SUDO" || [ "$PT_SSH_USER" = "root" ]; } \
     && [[ "$PT_SSH_CHOWN" =~ ^[a-zA-Z0-9._-]+(:[a-zA-Z0-9._-]+)?$ ]]; then
    PT_RSYNC_OPTS+=(--chown="$PT_SSH_CHOWN")
  fi

  return 0
}

_pt_truthy() {
  case "$1" in
    true|TRUE|True|1|sim|Sim|SIM|yes|Yes|YES) return 0 ;;
    *) return 1 ;;
  esac
}

# Destino pronto para o rsync: caminho local ou "usuario@host:/caminho".
project_transport_dest() {
  if project_transport_is_ssh; then
    printf '%s' "$PT_DEST"
  else
    printf '%s' "${1:-}"
  fi
}

# Disable MSYS2 path conversion before rsync receives its arguments. Descriptor
# compatibility is handled by pairing cwRsync with its bundled Cygwin OpenSSH;
# stdin and rsync's I/O mode remain inherited for protocol setup.
project_transport_run_rsync() {
  local -a command=("$@")
  local index argument drive suffix

  # cwRsync uses Cygwin's /cygdrive/c namespace, while callers running in Git
  # Bash provide /c paths. Rewrite only arguments that are real local paths;
  # remote destinations and exclude patterns must remain byte-for-byte intact.
  if _pt_truthy "$PT_RSYNC_CYGWIN"; then
    for index in "${!command[@]}"; do
      argument="${command[$index]}"
      if [[ "$argument" =~ ^([a-zA-Z]):(/.*)?$ ]]; then
        drive="${BASH_REMATCH[1],,}"
        suffix="${BASH_REMATCH[2]:-}"
        if [ -e "/$drive$suffix" ]; then
          command[$index]="/cygdrive/$drive$suffix"
        fi
      elif [[ "$argument" =~ ^/([a-zA-Z])(/.*)?$ ]] && [ -e "$argument" ]; then
        drive="${BASH_REMATCH[1],,}"
        suffix="${BASH_REMATCH[2]:-}"
        command[$index]="/cygdrive/$drive$suffix"
      fi
    done
  fi

  MSYS_NO_PATHCONV=1 "${command[@]}"
}

# `assets/asset-versions.json` é entregue pelo Core E pelo projeto: copiar um por cima do outro perde os tokens
# de cache do outro (JS novo com `?v=` antigo até um Ctrl+F5). Traz a cópia do destino, troca só a camada desta
# entrega e devolve. Os rsyncs gerais excluem o arquivo; chamar DEPOIS deles, com os assets já no lugar (req-219).
# Uso: project_transport_merge_asset_versions <core|projeto> <gestor de origem> <destino>
PT_ASSET_VERSIONS="/assets/asset-versions.json"
project_transport_merge_asset_versions() {
  local layer="$1" source="${2%/}" dest="${3%/}" script temp rc=0 opt
  local -a pull=()
  [ -f "$source$PT_ASSET_VERSIONS" ] || return 0
  script="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)/gestor/controladores/agents/arquitetura/atualizacao-versoes-assets.php"
  temp=$(mktemp -d) || return 1
  # /tmp do Git Bash e o do cwRsync são pastas diferentes: usa o caminho com drive.
  if _pt_is_windows_posix && command -v cygpath >/dev/null 2>&1; then
    temp=$(project_transport_local_path "$(cygpath -m "$temp")")
  fi
  mkdir -p "$temp/assets"
  # A posse do servidor só vale na ida.
  for opt in "${PT_RSYNC_OPTS[@]}"; do [[ "$opt" == --chown=* ]] || pull+=("$opt"); done
  # Só o arquivo, sem filtro com curinga: o runtime do cwRsync expande `--exclude "*"` para os arquivos da pasta
  # atual e a cópia vira o repositório inteiro. Arquivo ausente no destino não é erro; falha de transporte é.
  { { ! project_transport_is_ssh && [ ! -f "$dest$PT_ASSET_VERSIONS" ]; } \
      || project_transport_run_rsync rsync -t --relative --ignore-missing-args "${pull[@]}" "$dest/.$PT_ASSET_VERSIONS" "$temp/"; } \
    && php "$script" --merge="$layer" --from="$source$PT_ASSET_VERSIONS" --into="$temp$PT_ASSET_VERSIONS" \
    && project_transport_run_rsync rsync -avc "${PT_RSYNC_OPTS[@]}" "$temp$PT_ASSET_VERSIONS" "$dest/assets/" \
    || rc=1
  rm -rf "$temp"
  [ "$rc" = 0 ] || pt_error "could not merge $PT_ASSET_VERSIONS ($layer) into $dest"
  return "$rc"
}

# Falha cedo e com diagnóstico: sem isto o erro aparece como um rsync 255 mudo.
project_transport_check() {
  project_transport_is_ssh || return 0

  if ! command -v "$PT_SSH_BIN" >/dev/null 2>&1; then
    pt_error "ssh client not found in PATH"
    return 1
  fi
  if ! command -v rsync >/dev/null 2>&1; then
    pt_error "rsync not found in PATH"
    return 1
  fi

  pt_log "Checking SSH transport to $PT_SSH_TARGET:$PT_SSH_PORT"
  if ! "$PT_SSH_BIN" "${PT_SSH_OPTS[@]}" "$PT_SSH_TARGET" true >/dev/null 2>&1; then
    pt_error "SSH connection to $PT_SSH_TARGET failed (BatchMode). Publish your key with ssh-copy-id."
    return 1
  fi

  if ! "$PT_SSH_BIN" "${PT_SSH_OPTS[@]}" "$PT_SSH_TARGET" "command -v rsync >/dev/null 2>&1"; then
    pt_error "rsync not available on the remote host $PT_SSH_HOST"
    return 1
  fi

  return 0
}

# Garante o diretório de destino remoto antes do primeiro rsync.
project_transport_ensure_dest() {
  project_transport_is_ssh || return 0

  project_transport_ensure_remote_path "$PT_REMOTE_PATH"
}

# Garante um caminho complementar no mesmo host do Gestor. Usado para artefatos
# do projeto que ficam ao lado da raiz publicada, como `gestor-distribuido/`.
project_transport_ensure_remote_path() {
  project_transport_is_ssh || return 0

  local remote_path="$1"
  case "$remote_path" in
    /) pt_error "refusing to create the filesystem root"; return 1 ;;
    /*) : ;;
    *) pt_error "remote path must be absolute (got '$remote_path')"; return 1 ;;
  esac

  local mkdir_cmd
  mkdir_cmd="mkdir -p $(printf '%q' "$remote_path")"
  if _pt_truthy "$PT_SSH_SUDO"; then
    mkdir_cmd="sudo $mkdir_cmd"
  fi

  "$PT_SSH_BIN" "${PT_SSH_OPTS[@]}" "$PT_SSH_TARGET" "$mkdir_cmd"
}

# Devolve a posse ao dono do docroot. Sem isto o rsync com sudo deixa arquivos
# novos como root:root e o pool PHP-FPM do tenant perde a leitura.
project_transport_finalize() {
  project_transport_is_ssh || return 0

  project_transport_finalize_path "$PT_REMOTE_PATH"
}

# Devolve a posse de um caminho complementar sincronizado pelo mesmo transporte.
project_transport_finalize_path() {
  project_transport_is_ssh || return 0
  [ -n "$PT_SSH_CHOWN" ] || return 0

  local remote_path="$1"
  case "$remote_path" in
    /) pt_error "refusing to chown the filesystem root"; return 1 ;;
    /*) : ;;
    *) pt_error "remote path must be absolute (got '$remote_path')"; return 1 ;;
  esac

  if [[ ! "$PT_SSH_CHOWN" =~ ^[a-zA-Z0-9._-]+(:[a-zA-Z0-9._-]+)?$ ]]; then
    pt_error "ssh_chown must be \"user\" or \"user:group\" (got '$PT_SSH_CHOWN')"
    return 1
  fi

  pt_log "Restoring ownership to $PT_SSH_CHOWN on $remote_path"
  "$PT_SSH_BIN" "${PT_SSH_OPTS[@]}" "$PT_SSH_TARGET" \
    "sudo chown -R $(printf '%q' "$PT_SSH_CHOWN") $(printf '%q' "$remote_path")"
}

# Executa um comando na raiz do Gestor remoto, opcionalmente sob outro usuário.
# Recebe o comando como argumentos separados e os cita um a um: interpolar a
# linha inteira deixaria qualquer valor do environment.json virar shell remoto.
project_transport_remote_exec() {
  project_transport_is_ssh || return 1

  local remote_cmd command_in_workdir
  remote_cmd=$(printf '%q ' "$@")
  # BL-063 (REQ-344): o PHP CLI lê SERVER_NAME do ambiente e escolhe por ele a
  # pasta de autenticacoes/. Fica dentro do `sh -c` para sobreviver ao `sudo -u`.
  if [ -n "$PT_SERVER_NAME" ]; then
    remote_cmd="SERVER_NAME=$(printf '%q' "$PT_SERVER_NAME") $remote_cmd"
  fi
  command_in_workdir="cd $(printf '%q' "$PT_REMOTE_PATH") && $remote_cmd"

  if [ -n "$PT_SSH_RUN_AS" ]; then
    if [[ ! "$PT_SSH_RUN_AS" =~ ^[a-zA-Z0-9._-]+$ ]]; then
      pt_error "ssh_run_as must be a plain user name (got '$PT_SSH_RUN_AS')"
      return 1
    fi
    command_in_workdir="sudo -u $(printf '%q' "$PT_SSH_RUN_AS") sh -c $(printf '%q' "$command_in_workdir")"
  fi

  "$PT_SSH_BIN" "${PT_SSH_OPTS[@]}" "$PT_SSH_TARGET" \
    "$command_in_workdir"
}
