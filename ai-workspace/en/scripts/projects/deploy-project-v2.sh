#!/bin/bash

# Script: Project Deploy via API
# ------------------------------------------------------------------------------
# This script automates the complete deploy of a project via OAuth API.
# Operation:
# 1. Reads the environment.json file to identify the target project
# 2. Updates project data and resources (layouts, pages, components)
# 3. Compresses the complete project folder into ZIP (excluding dynamic data)
# 4. Uploads via API to the /_api/project/update endpoint
# 5. Receives processing and update confirmation from the server

set -e  # Stop the script in case of error

# Output colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Log function
log() {
    echo -e "${BLUE}[$(date +'%Y-%m-%d %H:%M:%S')]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1" >&2
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

# Function to get OAuth token for specific project
get_oauth_token() {
    local token_file="$PROJECT_ROOT/dev-environment/data/environment.json"
    local project_target="$1"

    if [ ! -f "$token_file" ]; then
        log_error "Token file not found: $token_file"
        return 1
    fi

    ACCESS_TOKEN=$(jq -r ".devProjects.\"$project_target\".api.access_token" "$token_file" 2>/dev/null)
    if [ -z "$ACCESS_TOKEN" ] || [ "$ACCESS_TOKEN" = "null" ]; then
        log_error "Access token not found for project $project_target"
        return 1
    fi

    echo "$ACCESS_TOKEN"
    return 0
}

# Function to normalize URL (remove double slashes)
normalize_url() {
    local url="$1"
    local endpoint="$2"

    # Remove all trailing slashes from base URL
    while [[ "$url" == */ ]]; do
        url="${url%/}"
    done

    # Concatenate with endpoint (always starts with /)
    echo "${url}${endpoint}"
}

# Function to upload ZIP
upload_zip() {
    local zip_file="$1"
    local api_url="$2"
    local token="$3"
    local project_target="$4"

    if [ ! -f "$zip_file" ]; then
        log_error "ZIP file not found: $zip_file"
        return 1
    fi

    log "Sending file: $(basename "$zip_file")"
    log "API URL: $api_url"
    log "File size: $(du -h "$zip_file" | cut -f1)"

    # REQ-355 / BL-081: TLS chain and name are always verified (lib/api-tls.sh): api_ca_file of the
    # project, the legacy Lab CA for local projects, or the system CA. No insecure mode.
    if ! c2f_api_tls_opts "$ENV_FILE" "$project_target"; then
        UPLOAD_HTTP_CODE=0
        return 1
    fi

    # The server processes the whole deploy inside this request and prints nothing until it answers:
    # bounded wait (REQ-351 suspicion 3). DEPLOY_UPLOAD_MAX_TIME overrides the 30 min default.
    local max_time="${DEPLOY_UPLOAD_MAX_TIME:-1800}"
    log "Uploading and waiting for the server to process the deploy (up to ${max_time}s)..."

    # REQ-375: the Authorization header goes through stdin (-H @-), so the token is not a process argument.
    # Use curl to upload multipart/form-data. No -L/--location-trusted: a redirect is reported, never
    # followed, so the Bearer token is not re-sent to another host.
    local curl_exit=0
    response=$(printf 'Authorization: Bearer %s\n' "$token" | curl "${C2F_API_TLS_OPTS[@]}" -sS --connect-timeout 30 --max-time "$max_time" -w "\n%{http_code}" \
        -H @- \
        -H "X-Project-ID: $project_target" \
        -F "project_zip=@$zip_file" \
        "$api_url") || curl_exit=$?

    if [ "$curl_exit" -ne 0 ]; then
        UPLOAD_HTTP_CODE=0
        case "$curl_exit" in
            35|51|53|54|58|59|60|64|66|77|80|82|83|90|91)
                log_error "TLS trust failure (curl exit $curl_exit): certificate not verified for $api_url. Set devProjects.$project_target.api_ca_file to the CA of this environment. Verification is never disabled."
                ;;
            28)
                log_error "Upload timed out after ${max_time}s (curl exit 28). Raise DEPLOY_UPLOAD_MAX_TIME if the server legitimately needs longer."
                ;;
            *)
                log_error "Upload failed (curl exit $curl_exit): server unreachable or connection dropped."
                ;;
        esac
        return 1
    fi

    # Separate response body and HTTP code
    http_code=$(echo "$response" | tail -n1)
    response_body=$(echo "$response" | head -n -1)

    # Define global variable for HTTP code
    UPLOAD_HTTP_CODE=$http_code

    log "HTTP Code: $http_code"

    if [ "$http_code" -eq 200 ]; then
        log_success "Deploy performed successfully!"
        echo "$response_body" | jq . 2>/dev/null || echo "$response_body"
        return 0
    else
        log_error "Deploy failed (HTTP $http_code)"
        echo "$response_body"
        if [ "$http_code" = "403" ]; then
            log_error "$(c2f_token_403_message)"
        fi
        return 1
    fi
}

# Paths
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "$SCRIPT_DIR/../../../.." && pwd)"
# REQ-355 / BL-081: TLS options for the authenticated upload (always verified).
# shellcheck source=../lib/api-tls.sh
. "$SCRIPT_DIR/../lib/api-tls.sh"
# REQ-375: credential kind (PAT x old OAuth), notices and 401/403 guidance
# shellcheck source=../lib/api-token-kind.sh
. "$SCRIPT_DIR/../lib/api-token-kind.sh"
ENV_FILE="$PROJECT_ROOT/dev-environment/data/environment.json"
TEMP_DIR="$PROJECT_ROOT/temp"

# Argument parsing
PROJECT_TARGET_OVERRIDE=""
CONTENTS_CHOICE="Sim"

should_exclude_contents() {
    case "$CONTENTS_CHOICE" in
        [Nn]*|false|FALSE|False|0)
            return 0
            ;;
        *)
            return 1
            ;;
    esac
}

while [[ $# -gt 0 ]]; do
    case $1 in
        --project|-p)
            PROJECT_TARGET_OVERRIDE="$2"
            shift 2
            ;;
        --contents)
            CONTENTS_CHOICE="${2:-}"
            shift 2
            ;;
        --help|-h)
            echo "Usage: $0 [--project|-p PROJECT_ID] [--contents Sim|Nao]"
            echo ""
            echo "Options:"
            echo "  --project, -p PROJECT_ID    Project identifier for deploy (optional)"
            echo "                              If not provided, uses the value of devEnvironment.projectTarget from environment.json"
            echo "  --contents Sim|Nao          Include contents/ folder in deploy package (default: Sim)"
            echo "  --help, -h                  Shows this help"
            exit 0
            ;;
        *)
            log_error "Unknown option: $1"
            echo "Use --help to see available options."
            exit 1
            ;;
    esac
done

# Check if files exist
if [ ! -f "$ENV_FILE" ]; then
    log_error "environment.json file not found: $ENV_FILE"
    exit 1
fi

log "Starting project deploy..."
log "Environment file: $ENV_FILE"
if should_exclude_contents; then
    log "contents/ folder: excluded from deploy package"
else
    log "contents/ folder: included in deploy package"
fi

# Determine target project
if [ -n "$PROJECT_TARGET_OVERRIDE" ]; then
    PROJECT_TARGET="$PROJECT_TARGET_OVERRIDE"
    log "Target project specified via argument: $PROJECT_TARGET"
else
    # Read projectTarget from environment.json
    PROJECT_TARGET=$(jq -r '.devEnvironment.projectTarget' "$ENV_FILE" 2>/dev/null)

    if [ -z "$PROJECT_TARGET" ] || [ "$PROJECT_TARGET" = "null" ]; then
        log_error "Could not find devEnvironment.projectTarget in environment file"
        log_error "Use --project to specify the project identifier"
        exit 1
    fi

    log "Target project identified in environment.json: $PROJECT_TARGET"
fi

# Check if project exists in environment.json
PROJECT_EXISTS=$(jq -r ".devProjects.\"$PROJECT_TARGET\" | length" "$ENV_FILE" 2>/dev/null)

if [ "$PROJECT_EXISTS" = "0" ] || [ -z "$PROJECT_EXISTS" ]; then
    log_error "Project '$PROJECT_TARGET' not found in environment.json"
    log_error "Check if the identifier is correct and if the project is configured"
    exit 1
fi

# Read project path
PROJECT_PATH=$(jq -r ".devProjects.\"$PROJECT_TARGET\".path" "$ENV_FILE" 2>/dev/null)

if [ -z "$PROJECT_PATH" ] || [ "$PROJECT_PATH" = "null" ]; then
    log_error "Could not find path for project $PROJECT_TARGET"
    exit 1
fi

log "Project path: $PROJECT_PATH"

# Read git deploy config
GIT_DEPLOY=$(jq -r ".devProjects.\"$PROJECT_TARGET\".gitDeploy // false" "$ENV_FILE" 2>/dev/null)
GIT_DEPLOY_BASE_REF=$(jq -r ".devProjects.\"$PROJECT_TARGET\".gitDeployBaseRef // \"HEAD\"" "$ENV_FILE" 2>/dev/null)

# Check if project directory exists
if [ ! -d "$PROJECT_PATH" ]; then
    log_error "Project directory does not exist: $PROJECT_PATH"
    exit 1
fi

# Execute data and resource update before deploy
log "Updating project data and resources..."
UPDATE_SCRIPT="$SCRIPT_DIR/update-resource-data.sh"

if [ -f "$UPDATE_SCRIPT" ]; then
    log "Executing resource update: $UPDATE_SCRIPT --project $PROJECT_TARGET"
    
    if "$UPDATE_SCRIPT" --project "$PROJECT_TARGET"; then
        log_success "Data and resources updated successfully!"
    else
        log_error "Data and resource update failed"
        exit 1
    fi
else
    log_warning "Resource update script not found: $UPDATE_SCRIPT"
    log_warning "Continuing with deploy (data may be outdated)"
fi

# Create temporary directory if it doesn't exist
if [ ! -d "$TEMP_DIR" ]; then
    mkdir -p "$TEMP_DIR"
    log "Temporary directory created: $TEMP_DIR"
fi

# ZIP file name
ZIP_FILE="$TEMP_DIR/${PROJECT_TARGET}_$(date +'%Y%m%d_%H%M%S').zip"

log "Preparing deploy package..."
log "Source directory: $PROJECT_PATH"
log "Target file: $ZIP_FILE"

create_zip_package() {
    if [ "$GIT_DEPLOY" = "true" ]; then
        GIT_ROOT=$(git -C "$PROJECT_PATH" rev-parse --show-toplevel 2>/dev/null || true)

        if [ -n "$GIT_ROOT" ]; then
            log "gitDeploy enabled, repo root found: $GIT_ROOT"
            GIT_FILES_LIST="$TEMP_DIR/${PROJECT_TARGET}_git_files.txt"

            cd "$PROJECT_PATH"
            PROJECT_PATH_WIN=$(pwd -W 2>/dev/null || pwd)
            RELATIVE_PATH="${PROJECT_PATH_WIN#$GIT_ROOT/}"
            if [ "$RELATIVE_PATH" = "$PROJECT_PATH_WIN" ]; then
                RELATIVE_PATH=""
            fi

            cd "$GIT_ROOT"

            if [ -n "$RELATIVE_PATH" ]; then
                mapfile -t CHANGED_FILES < <(git diff --name-only --diff-filter=ACMR "$GIT_DEPLOY_BASE_REF" -- "$RELATIVE_PATH" 2>/dev/null || true)
            else
                mapfile -t CHANGED_FILES < <(git diff --name-only --diff-filter=ACMR "$GIT_DEPLOY_BASE_REF" 2>/dev/null || true)
            fi

            if [ ${#CHANGED_FILES[@]} -eq 0 ]; then
                log_warning "No changed files found compared to $GIT_DEPLOY_BASE_REF."
                log_warning "Falling back to packaging tracked files under project path."
                if [ -n "$RELATIVE_PATH" ]; then
                    git ls-files -- "$RELATIVE_PATH" | while IFS= read -r file; do
                        case "$file" in
                            "$RELATIVE_PATH"/*)
                                relative_file="${file#$RELATIVE_PATH/}"
                                if should_exclude_contents && [[ "$relative_file" == contents/* ]]; then
                                    continue
                                fi
                                echo "$relative_file"
                                ;;
                        esac
                    done > "$GIT_FILES_LIST"
                else
                    git ls-files | while IFS= read -r file; do
                        if should_exclude_contents && [[ "$file" == contents/* ]]; then
                            continue
                        fi
                        echo "$file"
                    done > "$GIT_FILES_LIST"
                fi
            else
                : > "$GIT_FILES_LIST"
                for file in "${CHANGED_FILES[@]}"; do
                    if [ -n "$RELATIVE_PATH" ]; then
                        case "$file" in
                            "$RELATIVE_PATH"/*)
                                relative_file="${file#$RELATIVE_PATH/}"
                                if should_exclude_contents && [[ "$relative_file" == contents/* ]]; then
                                    continue
                                fi
                                echo "$relative_file" >> "$GIT_FILES_LIST"
                                ;;
                        esac
                    else
                        if should_exclude_contents && [[ "$file" == contents/* ]]; then
                            continue
                        fi
                        echo "$file" >> "$GIT_FILES_LIST"
                    fi
                done
            fi

            if [ -f "$PROJECT_PATH/project-schema-metadata.json" ]; then
                if ! grep -Fxq "project-schema-metadata.json" "$GIT_FILES_LIST"; then
                    echo "project-schema-metadata.json" >> "$GIT_FILES_LIST"
                    log "Including project-schema-metadata.json in gitDeploy package."
                fi
            fi

            if [ ! -s "$GIT_FILES_LIST" ] && [ -f "$PROJECT_PATH/contents/tailwindcss/consolidado.json" ]; then
                log "No changed files; only the consolidated Tailwind files go in the package."
                return
            fi
            if [ ! -s "$GIT_FILES_LIST" ]; then
                log_warning "No files to package after applying contents/ exclusion."
                log_warning "Deploy skipped because gitDeploy has no eligible files."
                exit 0
            fi

            cd "$PROJECT_PATH"
            "7z" a -tzip "$ZIP_FILE" @"$GIT_FILES_LIST" > /dev/null 2>&1
            return
        fi

        log_warning "gitDeploy enabled but no git repo root found for project path."
        log_warning "Packaging full project folder instead."
    fi

    cd "$PROJECT_PATH"
    if [ -f "$PROJECT_PATH/project-schema-metadata.json" ]; then
        log "Including project-schema-metadata.json in deploy package."
    fi
    ZIP_EXCLUDES=(-xr0!*.git* -xr0!*.tmp -xr0!*.log -xr0!temp/ -xr0!logs/ -xr0!resources/)
    if should_exclude_contents; then
        ZIP_EXCLUDES+=(-xr0!contents/)
    fi
    "7z" a -tzip "$ZIP_FILE" . "${ZIP_EXCLUDES[@]}" > /dev/null 2>&1
}

create_zip_package

# REQ-440: with the consolidated Tailwind mode the server needs the activation, the bundle, its manifest and
# the cache token together. `resources/` never goes in the package, `contents/` may be excluded and gitDeploy
# leaves untracked files out, so these paths are always added by name. No activation file: nothing changes.
if [ -f "$PROJECT_PATH/contents/tailwindcss/consolidado.json" ]; then
    CONSOLIDATED_FILES=()
    for file in contents/tailwindcss/consolidado.json assets/tailwind-projeto/consolidado.css \
        resources/.tailwind-consolidado.json \
        resources/.tailwind-consolidado-recursos.json assets/asset-versions.json; do
        [ -f "$PROJECT_PATH/$file" ] && CONSOLIDATED_FILES+=("$file")
    done
    if (cd "$PROJECT_PATH" && "7z" a -tzip "$ZIP_FILE" "${CONSOLIDATED_FILES[@]}" > /dev/null 2>&1); then
        log "Consolidated Tailwind files added to the package (${#CONSOLIDATED_FILES[@]})."
    else
        log_error "Could not add the consolidated Tailwind files to the package"
        exit 1
    fi
fi

# req-194: the package carries the COMPLETE list of project migrations (even in gitDeploy, which only
# ships changed files). The server removes, before copying, the migrations it received from this
# project before and that are gone now, so a renamed migration no longer leaves a duplicate behind.
if [ -d "$PROJECT_PATH/db/migrations" ]; then
    MANIFEST_DIR="$TEMP_DIR/${PROJECT_TARGET}_manifest"
    rm -rf "$MANIFEST_DIR"
    mkdir -p "$MANIFEST_DIR/db"
    php -r '$f = array_values(array_filter(scandir($argv[1]) ?: [], function ($n) { return preg_match("/^[0-9]{14}_[a-z0-9_]+[.]php$/", $n); })); echo json_encode(["owner" => "projeto", "updated_at" => date("c"), "files" => $f], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);' "$PROJECT_PATH/db/migrations" > "$MANIFEST_DIR/db/.c2f-migrations-projeto.json"
    (cd "$MANIFEST_DIR" && "7z" a -tzip "$ZIP_FILE" "db/.c2f-migrations-projeto.json" > /dev/null 2>&1) \
        && log "Migration manifest added to the package (db/.c2f-migrations-projeto.json)." \
        || log_warning "Could not add the migration manifest; the server will only drop renamed duplicates."
    rm -rf "$MANIFEST_DIR"
fi

# req-198: the package also carries the COMPLETE file list of the project with hashes (even in
# gitDeploy). The server records it as the project layer manifest: files the project stopped delivering
# leave the server (or the core original comes back), and core updates never overwrite what the project
# overrides — they keep the new core copy aside and record the clash.
FILE_MANIFEST_SCRIPT="$SCRIPT_DIR/project-file-manifest.php"
if [ -f "$FILE_MANIFEST_SCRIPT" ]; then
    FILE_MANIFEST_DIR="$TEMP_DIR/${PROJECT_TARGET}_file_manifest"
    rm -rf "$FILE_MANIFEST_DIR"
    mkdir -p "$FILE_MANIFEST_DIR"
    FILE_MANIFEST_VERSION=$(git -C "$PROJECT_PATH" rev-parse --short HEAD 2>/dev/null || date +'%Y%m%d-%H%M%S')
    if php "$FILE_MANIFEST_SCRIPT" "$PROJECT_PATH" "$FILE_MANIFEST_VERSION" > "$FILE_MANIFEST_DIR/.c2f-manifest-projeto.json" \
        && (cd "$FILE_MANIFEST_DIR" && "7z" a -tzip "$ZIP_FILE" ".c2f-manifest-projeto.json" > /dev/null 2>&1); then
        log "File manifest added to the package (.c2f-manifest-projeto.json, version $FILE_MANIFEST_VERSION)."
    else
        log_warning "Could not add the file manifest; the server will only add and update files (no removals)."
    fi
    rm -rf "$FILE_MANIFEST_DIR"
fi

if [ ! -f "$ZIP_FILE" ]; then
    log_error "Failed to create ZIP package"
    exit 1
fi

log_success "ZIP package created successfully: $(basename "$ZIP_FILE")"

# Get OAuth token
log "Getting authentication token..."
ACCESS_TOKEN=$(get_oauth_token "$PROJECT_TARGET")

if [ $? -ne 0 ]; then
    log_error "Failed to get authentication token"
    rm -f "$ZIP_FILE"
    exit 1
fi

log "Token obtained successfully"
if ! c2f_token_is_pat "$ACCESS_TOKEN"; then
    c2f_token_oauth_notice_once
fi

# Read project URL
PROJECT_URL=$(jq -r ".devProjects.\"$PROJECT_TARGET\".url" "$ENV_FILE" 2>/dev/null)

if [ -z "$PROJECT_URL" ] || [ "$PROJECT_URL" = "null" ]; then
    log_error "Could not find URL for project $PROJECT_TARGET"
    exit 1
fi

log "Project URL: $PROJECT_URL"

# API URL based on project URL (normalized to avoid double slashes)
API_URL=$(normalize_url "$PROJECT_URL" "/_api/project/update")

log "Starting deploy via API..."
log "The destination server publishes its configured public_html/dist/ during /_api/project/update."

# Upload with token renewal attempt
if upload_zip "$ZIP_FILE" "$API_URL" "$ACCESS_TOKEN" "$PROJECT_TARGET"; then
    log_success "Deploy completed successfully!"
    # Clean temporary file
    rm -f "$ZIP_FILE"
    log "Temporary package removed: $(basename "$ZIP_FILE")"
else
    # Check if it was an authentication error (401)
    if [ "$UPLOAD_HTTP_CODE" -eq 401 ] && c2f_token_is_pat "$ACCESS_TOKEN"; then
        # A PAT is never renewed: explain how to replace it.
        log_error "$(c2f_token_pat_401_message)"
        log_warning "Temporary package kept for analysis: $ZIP_FILE"
        exit 1
    elif [ "$UPLOAD_HTTP_CODE" -eq 401 ]; then
        log_warning "Token expired. Trying to renew..."

        # Path to renewal script
        RENEW_SCRIPT="$PROJECT_ROOT/ai-workspace/en/scripts/api/renew-token.sh"

        if [ -f "$RENEW_SCRIPT" ]; then
            log "Executing renewal script: $RENEW_SCRIPT"

            # Try to renew token
            NEW_TOKEN=$("$RENEW_SCRIPT" --project="$PROJECT_TARGET" --env-file="$ENV_FILE")
            RENEW_EXIT_CODE=$?

            if [ $RENEW_EXIT_CODE -eq 0 ] && [ -n "$NEW_TOKEN" ] && [ "$NEW_TOKEN" != "null" ]; then
                log_success "Token renewed successfully!"

                # Reload ACCESS_TOKEN from environment.json
                ACCESS_TOKEN=$(jq -r ".devProjects.\"$PROJECT_TARGET\".api.access_token" "$ENV_FILE")

                if [ "$ACCESS_TOKEN" = "null" ] || [ -z "$ACCESS_TOKEN" ]; then
                    log_error "Failed to get new token from environment.json"
                    exit 1
                fi

                log "Trying deploy again with renewed token..."

                # Try upload again
                if upload_zip "$ZIP_FILE" "$API_URL" "$ACCESS_TOKEN" "$PROJECT_TARGET"; then
                    log_success "Deploy performed successfully after renewal!"
                    # Clean temporary file
                    rm -f "$ZIP_FILE"
                    log "Temporary package removed: $(basename "$ZIP_FILE")"
                else
                    log_error "Deploy failed even after token renewal"
                    if [ "$UPLOAD_HTTP_CODE" = "401" ] || [ "$UPLOAD_HTTP_CODE" = "410" ]; then
                        log_error "$(c2f_token_oauth_refused_message)"
                    fi
                    # Keep temporary file for debug
                    log_warning "Temporary package kept for analysis: $ZIP_FILE"
                    exit 1
                fi
            else
                log_error "Token renewal failed: $NEW_TOKEN"
                log_error "Tokens may be expired. Perform manual renewal or re-authenticate."
                exit 1
            fi
        else
            log_error "Renewal script not found: $RENEW_SCRIPT"
            exit 1
        fi
    else
        if [ "$UPLOAD_HTTP_CODE" = "410" ]; then
            log_error "$(c2f_token_oauth_refused_message)"
        fi
        log_error "Deploy process failed (HTTP $UPLOAD_HTTP_CODE)"
        # Keep temporary file for debug
        log_warning "Temporary package kept for analysis: $ZIP_FILE"
        exit 1
    fi

fi
