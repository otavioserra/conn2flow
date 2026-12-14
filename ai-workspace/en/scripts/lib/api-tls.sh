#!/bin/bash
# REQ-355 / BL-081 - TLS options for authenticated calls to a project API (deploy, token renewal).
#
# Certificate chain and host name are ALWAYS verified, for every destination, including local .local/.test
# Labs. There is no insecure mode (no -k / --insecure) and no fallback to one.
#
# Trust source, in order:
#   1. devProjects.<id>.api_ca_file in environment.json (CA of that environment, e.g. the Lab root CA).
#      A declared file that does not exist is an error, never a reason to skip verification.
#   2. Projects with "local": true: the legacy Lab CA at ~/.conn2flow-lab-ca.crt, when present
#      (migration path; prefer declaring api_ca_file).
#   3. The system CA store (local projects also get --ssl-no-revoke, see below).
# With a private CA (1, 2, or a local project) --ssl-no-revoke is added: Windows Schannel cannot reach a revocation list for a
# private root and would refuse the chain. It does not disable chain or name verification (other TLS
# backends ignore the flag).
#
# Redirects are never followed by the callers (no -L / --location-trusted), so the Bearer token is never
# re-sent to another host.
#
# Usage: c2f_api_tls_opts <environment.json> <project-id>   -> fills the array C2F_API_TLS_OPTS
#        returns 1 (with a message on stderr) when api_ca_file is declared but missing.

c2f_api_tls_opts() {
    local env_file="$1"
    local project="$2"
    C2F_API_TLS_OPTS=()

    local ca_file is_local
    ca_file=$(jq -r --arg p "$project" '.devProjects[$p].api_ca_file // empty' "$env_file" 2>/dev/null | tr -d '\r')
    is_local=$(jq -r --arg p "$project" '.devProjects[$p].local // false' "$env_file" 2>/dev/null | tr -d '\r')

    if [ -n "$ca_file" ]; then
        case "$ca_file" in
            "~") ca_file="$HOME" ;;
            "~/"*) ca_file="$HOME/${ca_file#\~/}" ;;
        esac
        if [ ! -r "$ca_file" ]; then
            echo "[ERROR] api_ca_file for project '$project' not found or unreadable: $ca_file (TLS verification stays mandatory)" >&2
            return 1
        fi
        C2F_API_TLS_OPTS=(--cacert "$ca_file" --ssl-no-revoke)
        return 0
    fi

    if [ "$is_local" = "true" ] && [ -r "$HOME/.conn2flow-lab-ca.crt" ]; then
        C2F_API_TLS_OPTS=(--cacert "$HOME/.conn2flow-lab-ca.crt" --ssl-no-revoke)
        return 0
    fi

    # Local project trusting a private root installed in the system store (e.g. Caddy/Lab root on Windows):
    # Schannel cannot check revocation for it. Chain and name stay verified.
    if [ "$is_local" = "true" ]; then
        C2F_API_TLS_OPTS=(--ssl-no-revoke)
    fi

    return 0
}
