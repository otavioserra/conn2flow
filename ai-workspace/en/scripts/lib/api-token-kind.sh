#!/bin/bash
# REQ-375 / BATCH-385 (owner B) - kind of credential used by the API scripts (deploy, recover, update, renewal).
#
# Two kinds of Bearer token reach the API:
#   - PAT (personal token, prefix "c2f_pat_"): issued in My Profile > API Keys. It has no refresh token,
#     so a 401 means "replace it by hand"; renewing is never attempted.
#   - Old OAuth (JWT + refresh token): still works on installations with an older Core, including renewal on 401.
#     The new Core refuses it, so the user gets ONE short notice on stderr pointing to the replacement guide.
#
# Rules kept here: no token value is ever printed (not even a prefix), and everything goes to stderr, so the
# stdout of the callers (JSON, or the renewed token in renew-token.sh) is never contaminated.
#
# Usage (after sourcing):
#   c2f_token_is_pat "$TOKEN"           -> exit 0 when it is a PAT
#   c2f_token_oauth_notice_once         -> prints the notice once per execution tree (also for child scripts)
#   c2f_token_pat_401_message           -> text for a rejected PAT
#   c2f_token_403_message               -> text for a valid token without privilege

C2F_PAT_PREFIX="c2f_pat_"
C2F_PAT_GUIDE="ai-workspace/en/docs/guides/replace-oauth-with-pat.md"

c2f_token_is_pat() {
    case "$1" in
        "${C2F_PAT_PREFIX}"*) return 0 ;;
    esac
    return 1
}

c2f_token_oauth_notice_once() {
    # The guard is exported: renew-token.sh and the other child scripts do not repeat the notice.
    if [ -n "${C2F_OAUTH_NOTICE_SHOWN:-}" ]; then
        return 0
    fi
    export C2F_OAUTH_NOTICE_SHOWN=1
    echo "Notice: this project uses the old OAuth token (api.access_token), which is discontinued. Installations with the new Core refuse it: create a personal token (PAT) in My Profile > API Keys BEFORE updating the Core of this installation. On an older Core it keeps working. Guide: ${C2F_PAT_GUIDE}" >&2
}

c2f_token_pat_401_message() {
    echo "Personal token (PAT) rejected (401). A PAT is not renewed: it may be expired, revoked, or its owner may be inactive. Generate another one in My Profile > API Keys and replace api.access_token in environment.json. Guide: ${C2F_PAT_GUIDE}"
}

c2f_token_403_message() {
    echo "Access denied (403). The token is valid, but its scope or the user's profile does not allow this operation: publishing and updating the system need the Deploy scope and an administrator profile (the token never exceeds the profile). Generate a key with the right scope in My Profile > API Keys. Guide: ${C2F_PAT_GUIDE}"
}

c2f_token_oauth_refused_message() {
    echo "The old OAuth token was refused and will not be retried. If this installation already has the new Core, that flow is closed for good: create a personal token (PAT) in My Profile > API Keys and put it in api.access_token. Guide: ${C2F_PAT_GUIDE}"
}
