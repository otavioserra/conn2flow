---
title: "Replace the old OAuth token with a personal token (PAT)"
description: "Step by step for project publishers: generate the key, put it in environment.json, test, revoke and understand the errors."
section: guides
sources:
  - gestor/modulos/perfil-usuario/perfil-usuario.php
  - gestor/bibliotecas/usuario.php
  - gestor/controladores/api/api.php
  - cli/src/Support/ProjectApiClient.php
  - ai-workspace/en/scripts/lib/api-token-kind.sh
verified_at: 8304c48c6
---

# Replace the old OAuth token with a personal token (PAT)

If you publish a project (deploy) with a token generated on the `oauth-authenticate` page, this guide is for you. Replace that token with a **personal access token** (PAT), called an **API key** on screen. It starts with `c2f_pat_`.

> [!IMPORTANT]
> The old flow is **discontinued**. **Create the API key before updating the Core of the installation**, and only then update.

## What changes, depending on the Core version of the installation

| Core of the installation | Old token | `oauth-authenticate` page |
| --- | --- | --- |
| The version that brings the shutdown, or later | refused on issue, renewal and use. There is no switch to reopen it | answers **410** |
| Earlier | keeps working, including automatic renewal | still active |

The CLI and the scripts accept both kinds, because they publish to installations of different versions. With the old token they print a short notice, once per run, on the error stream. If the old token is refused, the message tells you to create a key and there is no further attempt.

> [!WARNING]
> If you update the Core through the API with the old token, the server starts refusing it in the middle of the update, as soon as the new files are in place. Put the key in `environment.json` **before** you start.

**App:** at the shutdown it asks for a new login; just sign in again. **Distributed module:** it carries on by itself, with no action from you. Both have their own contract and do not use API keys. Do not put an API key inside an application.

## The right order

1. Generate the API key on the installation.
2. Put it in `environment.json`.
3. Test without publishing.
4. Only then update the Core or publish.

If the installation is too old to have the **API Keys** tab, update the Core by a route that does not depend on the old token, or generate the key right after the update: the dashboard login does not change.

## Why switch

- The old token does not say what it is for: an administrator token can read, write and deploy.
- An API key has a name, scopes (what it may do), an expiration, a last-used date and its own revoke button.
- The key needs no automatic renewal: there is no `refresh_token` to keep.

## Before you start

- You need an account whose profile may issue keys. By default, only **administrators** (`AUTH_API_ALLOWED_PROFILES` setting).
- Accounts that can already publish through the API may allow other profiles in **Environment > API**, confirming their password. Nobody can allow their own profile. When no account can publish, the change is made on the server, in `AUTH_API_ALLOWED_PROFILES` in the `.env` file.
- A key created before its profile was allowed does not gain publishing (the limit is kept in `AUTH_API_PROFILES_PAT_CUTOFF`). Create a new key after the profile is allowed.
- If the **API Keys** tab is missing, or the screen answers "Your profile is not allowed to issue API keys.", ask an administrator for the key or update the installation.

## Step by step on screen

1. Sign in to the dashboard of the installation that receives the deploy.
2. Open **My Profile** and click the **API Keys** tab. The direct address is `/perfil-usuario/?aba=api-tokens`.
3. Click **Generate new API key**.
4. In **Key name**, write what it is for and where it lives. Example: `deploy - agency laptop`.
5. In **Expires in (days)**, choose **90**. This is a suggestion for deploy keys. The list offers 30, 90, 180, 365 and **Never expires**.
6. Under **Scopes**, select only what you need. **Read** starts selected: for deploy, clear it and select **Deploy**.
7. Click **Generate key**.
8. Click **Copy**. The key is shown **only once**.

## Which scope to use

| What for | Scopes | Note |
| --- | --- | --- |
| Deploy, recover, system update, rollback and conflicts (`/_api/project/*`, `/_api/system/*`) | **Deploy** | Requires an administrator profile |
| Integration that only reads records | **Read** | |
| Integration that creates or changes records | **Write** | Includes read |
| AI assistant (MCP server) | **AI assistant: read**, **write** or **delete** | Pick the smallest that does the job |

A key can never do more than your profile. Use one key per purpose and per machine, so you can revoke one without stopping the others.

## Where to put the key

Open your `dev-environment/data/environment.json` and find the project inside `devProjects`. Put the key in `api.access_token` and leave `api.refresh_token` empty:

```json
{
  "devProjects": {
    "my-project": {
      "url": "https://example.com/",
      "api": {
        "access_token": "c2f_pat_PASTE_YOUR_KEY_HERE",
        "refresh_token": ""
      }
    }
  }
}
```

> [!CAUTION]
> The key is a password. Do not send `environment.json` to Git, e-mail or chats. Do not put the key in a URL: the API refuses it with 400.

## Test without publishing anything

List the delivery conflicts of the project. The command only reads and needs the same access as a deploy:

```bash
php cli/c2f.php update:conflicts my-project
```

If the list shows up (even with zero items), the key works. If the notice about the old token appears, the project is not using the key yet. In the dashboard, the **Last used** column of the key starts showing a date.

## Revoke

On the **API Keys** tab, click **Revoke** on the key row and confirm. Whatever uses that key loses access immediately. Revoke if the key leaked, the machine was replaced or the person left the team. Then generate another one and update `environment.json`.

A key marked **Old key** was created before scopes existed. It stays valid: in standard modules, with its recorded scopes; on other API routes, with what the row warning shows. Even so, it is worth generating a scoped one and revoking the old one.

## Errors

| Code | What it means | What to do |
| --- | --- | --- |
| **401** | The credential is not valid: expired, revoked, from an inactive user, mistyped, or a token from the old OAuth. **An API key is not renewed** | Generate another key and replace `api.access_token`. With the old token, the scripts try to renew once; if refused, create an API key |
| **403** | The credential is valid but not allowed: the scope or the profile is missing, or it is the app or distributed-module token outside its reach (the app token cannot deploy; the distributed-module token cannot use the general API) | Generate a key with the right scope, on an account with enough profile |
| **410** | You used a closed address: the `oauth-authenticate` page or an address under `/_api/oauth/` (except `/_api/oauth/refresh`, used by the app) | Use an API key in the `Authorization: Bearer` header |

The 410 applies to installations with the Core that brings the shutdown. On earlier versions these addresses behave as before.

## If something fails (contingency per channel)

The old authenticator is not reopened in any case.

| Channel | Symptom | What to do |
| --- | --- | --- |
| Deploy | 401 or 403 | Generate another key in the profile. Without dashboard access, the operator uses server access (SSH, where available) |
| App | Asks for login or the session does not renew | Sign in to the app again |
| Distributed module | The panel goes back to login | Reconnect the installation |
| Third-party integration | 401 or 410 | Issue a key with the smallest scope that works and send it in `Authorization: Bearer` |

## See also

- [Update and publish a project](deploy-a-project.md)
- [OAuth2 API](../reference/api/oauth.md)
- [API reference](../reference/api/index.md)
