---
title: "Installation"
description: "Always download the latest web installer, prepare the server, finish installing Conn2Flow and configure the first settings."
section: guides
order: 10
sources:
  - gestor-instalador/index.php
  - gestor-instalador/src/Installer.php
  - gestor-instalador/src/InstallerGuard.php
  - gestor/autenticacoes.exemplo/dominio/.env
  - .github/workflows/release-instalador.yml
verified_at: 33ce53d9
---

# Installation

In this guide you will put a Conn2Flow instance online from scratch with the **web installer**.

The installer is a compact package that you upload to the site's public folder and open in the browser. In a single flow it downloads the latest version of the system (the *Gestor*), creates the database tables, generates the security keys and the `.env` file, registers the first administrator and, at the end, replaces itself with the site's public entry point, deleting its temporary files automatically.

## Before you start

The installer **does not check the PHP version or the installed extensions up front**: if a requirement is missing, the installation will only fail halfway through. Make sure your server meets every item below:

| Item | Why |
|---|---|
| **PHP 8.3 or later** (the 2.x line is tested up to 8.5) | The Gestor uses syntax and functions from these versions |
| `mysqli`, `pdo_mysql`, `curl`, `zip`, `openssl`, `mbstring`, `gd` extensions | Database connection (Gestor and installer), download from GitHub, package extraction, RSA keys, text and images |
| **MySQL 8** or **MariaDB**, with the database and user already created | The installer creates the tables, but not the database itself |
| **Apache** with `mod_rewrite` and `.htaccess` enabled, or **Nginx** | Every site route goes through a front controller |
| Outbound HTTPS allowed to `api.github.com` and `github.com` | The installer downloads the Gestor from the latest `gestor-v*` release |
| Write permission on the public folder and on the target's **parent folder** | The installer creates the Gestor folder and then rewrites the public folder |

> [!TIP]
> Install the Gestor **outside the public folder**, for example in `/home/user/conn2flow-gestor`, while the site stays in `/home/user/public_html`. That way only `index.php` and `.htaccess` are exposed on the web, keeping the source code, `.env` and keys protected.

## Step 1: Download the latest installer

The installer is published on GitHub as `instalador.zip` (along with the `instalador.zip.sha256` checksum file), always in releases tagged `instalador-vX.Y.Z`.

**[Download the latest installer](https://github.com/otavioserra/conn2flow/releases?q=instalador-v&expanded=true)**

> [!NOTE]
> On the documentation site, the link above is automatically replaced by the direct download of the latest `instalador.zip`. Do not use `releases/latest`: the repository publishes two separate series (`gestor-v*` and `instalador-v*`), and GitHub's "latest" usually points to a Gestor release, which does not contain `instalador.zip`.

If you would rather download it straight onto the server from the terminal, run the block below. It asks the GitHub API for the latest `instalador-v*` tag, downloads the package along with its SHA-256 hash and checks the file's integrity before you extract it:

```bash
TAG=$(curl -fsSL "https://api.github.com/repos/otavioserra/conn2flow/releases?per_page=50" \
  | grep -o '"tag_name": *"instalador-v[^"]*"' | head -1 | sed 's/.*"\(instalador-v[^"]*\)"/\1/')
echo "Version: $TAG"
curl -fsSLO "https://github.com/otavioserra/conn2flow/releases/download/$TAG/instalador.zip"
curl -fsSLO "https://github.com/otavioserra/conn2flow/releases/download/$TAG/instalador.zip.sha256"
echo "$(cat instalador.zip.sha256)  instalador.zip" | sha256sum -c -
```

If the check ends with `instalador.zip: OK`, the package is intact and ready to upload.

## Step 2: Upload and open the installer

1. Extract the contents of `instalador.zip` **inside the site's public folder** (or in a subfolder, if the site will run under `/subfolder/`).
2. Open the address in the browser (for example, `https://your-domain/`).
3. **Enter the security key:** on first access, the installer generates a random key and writes it to `install-key.txt`, inside the public folder itself. Open the file over SSH, FTP or the hosting file manager and paste the key on the screen. This lock makes sure nobody but you can take over the installation.

> [!NOTE]
> Only one session at a time can drive the process. Any other tab or person gets **HTTP 423** ("installation in progress") until the installation finishes or reaches 30 minutes of inactivity.

## Step 3: Fill in the installation form

On the installer's main screen, fill in the environment and the admin account details:

| Field | What to enter |
|---|---|
| Language | `pt-br` or `en`; sets the site's `LANGUAGE_DEFAULT` |
| Database (host, name, user, password) | The connection is tested before any file is downloaded |
| Domain | The site's domain; it names the configuration folder and the cookies |
| Gestor installation folder | The **absolute** path where the Gestor will live; its parent folder must exist and be writable |
| Web server | Apache or Nginx (preselected according to the installer's detection) |
| SSL/HTTPS configured? | Choosing "No" removes the forced HTTPS redirect from `.htaccess` |
| Clean installation | **Drops every table** of the given database before installing |
| Administrator (name, email, password) | Creates the user with ID 1; the email given becomes the login |

> [!CAUTION]
> The "Clean installation" option runs `DROP TABLE` on **every** table of the given database, including tables that do not belong to Conn2Flow. Only tick this option on a dedicated database.

## Step 4: Understand what happens during installation

When you confirm the form, the installer runs six steps in sequence:

1. **Initial validation:** checks the fields, the folder permissions and the database connection. If the target folder already holds a Gestor (`gestor.php` and `config.php`), the installer stops with **HTTP 409** to avoid overwriting it.
2. **Verified download:** fetches `gestor.zip` from the latest `gestor-v*` release through the GitHub API and checks `gestor.zip.sha256` before extracting. If the API fails (because of rate limits, for example), the installer falls back to a known fixed version (`gestor-v2.10.1`) and logs a warning.
3. **Extraction and credentials:** unpacks the Gestor into the chosen folder and builds `autenticacoes/<domain>/` from `autenticacoes.exemplo/dominio/`:
   - creates the `.env` with the database details, domain, detected `URL_RAIZ`, language and random passwords for `OPENSSL_PASSWORD` and `USUARIO_HASH_PASSWORD`;
   - generates the RSA key pair in `chaves/gestor/` (`publica.key` and `privada.key`), protected by that password.
4. **Database structure and access:**
   - runs `controladores/atualizacoes/atualizacoes-banco-de-dados.php` (migrations and initial load) and removes the Gestor's `db/` folder;
   - creates or updates the administrator with an Argon2id hash (or bcrypt, if Argon2id is not available);
   - keeps the administrator **already signed in** through a persistent cookie.
5. **Publishing the front controller:** replaces the installer's `index.php` with the Gestor's front controller, pointing to the installation folder.
   - On **Apache**, it writes `.htaccess` (including `RewriteBase` when installed in a subfolder).
   - On **Nginx**, it writes `nginx-conn2flow.conf.example` in the installation folder and tests whether the *rewrite* reaches PHP.
6. **Automatic cleanup:** removes `src/`, `views/`, `assets/`, `lang/`, `temp/`, the log, the lock and the key, and redirects to the confirmation page (`/instalacao-sucesso/`).

### Manual adjustment on Nginx

Since Nginx does not read `.htaccess` files, the installer writes `nginx-conn2flow.conf.example` in the installation folder with the `location` block needed to forward every request to `index.php` with the `_gestor-caminho` parameter. Copy that block into your *virtual host*, reload Nginx and check that the *rewrite* test passes without warnings.

## Step 5: Recommended settings after installing

The site settings are centralized in `<installation folder>/autenticacoes/<domain>/.env` (and most of them can also be adjusted in the panel, under *Environment*). As soon as the installation finishes, review four important points:

- **Email:** comes disabled (`EMAIL_ACTIVE=false`), with sender `noreply@<domain>` and no password. Fill in `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_PORT` and `EMAIL_SECURE` and turn on `EMAIL_ACTIVE`; without that, sign-ups, password recovery and forms send no messages. Use port **465** with `EMAIL_SECURE=true` (or `ssl`), as the file already has, or port **587** with `EMAIL_SECURE=tls` (STARTTLS). `EMAIL_SECURE=none` sends without encryption, is meant for development only and is refused in production (details in [comunicacao.php](../reference/libraries/comunicacao.md)).
- **Captcha:** comes disabled (`CAPTCHA_PROVIDER` empty and `USUARIO_RECAPTCHA_ACTIVE=false`). To use Cloudflare Turnstile, set `CAPTCHA_PROVIDER=cloudflare-turnstile`, `TURNSTILE_SITE_KEY` and `TURNSTILE_SECRET_KEY`. For Google reCAPTCHA, set `CAPTCHA_PROVIDER=google-recaptcha` with valid keys. Note: the `USUARIO_RECAPTCHA_*` values written by the installer are **random** (placeholders only), not real Google keys.
- **HTTPS:** if you chose "No" in the form and installed the SSL certificate later, turn the HTTPS redirect back on in `.htaccess` or in the web server configuration.
- **Scheduled routines (cron):** the installer does **not** create schedules on the server. Add one tick per frequency to the crontab (`php gestor/cron.php frequencia=diario`, etc.), following the [cron.php library](../reference/libraries/cron.md).

## Troubleshooting

| Symptom | Likely cause |
|---|---|
| Page asking for a "security key" | Step 2 protection: read the content of `install-key.txt` in the public folder |
| HTTP 423 error | Another session is driving the installation; wait for it to finish or for 30 minutes without activity |
| Error downloading the Gestor | Server without outbound HTTPS to GitHub, or the `curl` extension is missing |
| "Parent directory does not exist" / "cannot write" | Create the parent folder of the installation path and give the PHP user write permission |
| Site opens, but internal routes return 404 | *Rewrite* is not active: check `mod_rewrite`/`AllowOverride` on Apache or apply the configuration block on Nginx |

While the installation runs, the technical details of each step are logged to `installer.log`, inside the installer folder. That file is deleted automatically at the end of the process.

## See also

- [How to write and publish documentation](documentation.md)
