#!/bin/bash
# Safe synchronization of the manager (Core) with a test environment.
# Copies only new or modified files; never deletes anything from the source.
#
# Usage:
#   bash ./ai-workspace/en/scripts/dev-environment/synchronize-manager.sh [default|checksum|force]
#        [--project ID] [--skip-resources] [--skip-css]
#
# Transport (REQ-314):
#   - `--project ID` (or devEnvironment.deploy_mode = "ssh"): the target of that environment.json entry,
#     over SSH (HestiaCP) or in a local folder, through sync-core-to-project.sh.
#   - without a project: devEnvironment.source -> devEnvironment.target. devEnvironment.dockerPath is
#     optional; ownership inside conn2flow-app is only adjusted when that container is running.

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../../../.." && pwd)"
ENV_JSON="$REPO_ROOT/dev-environment/data/environment.json"

# shellcheck source=../lib/project-transport.sh
. "$SCRIPT_DIR/../lib/project-transport.sh"

MODO=default
PROJECT_ID=""
SKIP_RESOURCES=false
RESOURCE_ARGS=()

while [[ $# -gt 0 ]]; do
  case "$1" in
    default|checksum|force) MODO="$1"; shift ;;
    "") shift ;;
    --project|-p) PROJECT_ID="${2:?--project requires an id}"; shift 2 ;;
    --skip-resources) SKIP_RESOURCES=true; shift ;;
    --skip-css) RESOURCE_ARGS+=(--skip-css); shift ;;
    *)
      echo "❌ Invalid argument '$1'. Use: default | checksum | force [--project ID] [--skip-resources] [--skip-css]"
      exit 1
      ;;
  esac
done

if [ ! -f "$ENV_JSON" ]; then
  echo "Error: environment.json not found at $ENV_JSON"
  exit 1
fi

read_dev_environment() {
  if command -v jq >/dev/null 2>&1; then
    jq -r --arg k "$1" '.devEnvironment[$k] // empty' "$ENV_JSON" | tr -d '\r'
  else
    grep "\"$1\"" "$ENV_JSON" | head -n1 | sed -E 's/^[^:]*: *"([^"]*)".*/\1/' || true
  fi
}

if [ -z "$PROJECT_ID" ] && [ "$(read_dev_environment deploy_mode)" = "ssh" ]; then
  PROJECT_ID="__core__"
fi

if [ -n "$PROJECT_ID" ]; then
  ARGS=(--project "$PROJECT_ID" --core-only "${RESOURCE_ARGS[@]}")
  if [ "$SKIP_RESOURCES" = true ]; then
    ARGS+=(--skip-resources)
  fi
  exec bash "$SCRIPT_DIR/../projects/sync-core-to-project.sh" "${ARGS[@]}"
fi

ORIGEM=$(project_transport_local_path "$(read_dev_environment source)")
DESTINO=$(project_transport_local_path "$(read_dev_environment target)")
PATH_DOCKER=$(read_dev_environment dockerPath)
TAILWIND_CLI=$(read_dev_environment tailwindcss/cli)

if [ -z "$ORIGEM" ]; then
  echo "Error: 'source' not set in environment.json (devEnvironment.source)"
  exit 1
fi
if [ -z "$DESTINO" ]; then
  echo "Error: 'target' not set in environment.json (devEnvironment.target); use --project <ID> for an SSH target"
  exit 1
fi

case "$MODO" in
  default)
    echo "🔄 Mode: default (date/time, does not overwrite newer files in target)"
    CMD=(rsync -avu "$ORIGEM" "$DESTINO")
    ;;
  checksum)
    echo "🔄 Mode: checksum (compares file content)"
    CMD=(rsync -av --checksum "$ORIGEM" "$DESTINO")
    ;;
  force)
    echo "🔄 Mode: force overwrite of all files (ignores date/time)"
    CMD=(rsync -av --ignore-times "$ORIGEM" "$DESTINO")
    ;;
esac

echo "📤 Source: $ORIGEM"
echo "📥 Target: $DESTINO"

# Gera recursos, Tailwind incremental e tokens de cache antes da cópia.
if [ "$SKIP_RESOURCES" = true ]; then
  echo "🎨 Recursos já compilados nesta execução (--skip-resources)."
else
  RESOURCE_SCRIPT="$REPO_ROOT/gestor/controladores/agents/arquitetura/atualizacao-dados-recursos.php"
  echo "🎨 Atualizando recursos e assets do Core..."
  if [ -n "$TAILWIND_CLI" ]; then
    TAILWINDCSS_COMMAND="$TAILWIND_CLI" php "$RESOURCE_SCRIPT" "${RESOURCE_ARGS[@]}"
  else
    php "$RESOURCE_SCRIPT" "${RESOURCE_ARGS[@]}"
  fi
fi

# O destino precisa existir antes do rsync: só um caminho real é convertido para o cwRsync.
mkdir -p "$DESTINO"
_pt_detect_rsync_runtime
project_transport_run_rsync "${CMD[@]}"

if [ -n "$PATH_DOCKER" ] && project_transport_docker_running; then
  echo "🐳 Docker Path: $PATH_DOCKER"
  MSYS_NO_PATHCONV=1 docker exec conn2flow-app chown -R www-data:www-data "$PATH_DOCKER"
else
  echo "ℹ️  Docker inativo ou não configurado: ajuste de dono no contêiner dispensado."
fi

echo "✅ Synchronization completed successfully!"
