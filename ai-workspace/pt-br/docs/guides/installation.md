---
title: "Instalação"
description: "Baixe sempre a última versão do instalador web, prepare o servidor, conclua a instalação do Conn2Flow e configure os ajustes iniciais."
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

# Instalação

Neste guia, você vai colocar uma instância do Conn2Flow no ar do zero usando o **instalador web**.

O instalador é um pacote compacto que você envia para a pasta pública do site e abre no navegador. Em um único fluxo, ele baixa a versão mais recente do sistema (o *Gestor*), cria as tabelas no banco de dados, gera as chaves de segurança e o arquivo `.env`, cadastra o primeiro administrador e, ao final, substitui a si mesmo pelo ponto de entrada público do site — apagando os arquivos temporários automaticamente.

## Antes de começar

O instalador **não valida previamente a versão do PHP nem as extensões instaladas**: se algum requisito faltar, a instalação só vai falhar no meio do caminho. Confira se o seu servidor atende a todos os itens abaixo:

| Item | Por quê |
|---|---|
| **PHP 8.3 ou superior** (a linha 2.x é testada até o 8.5) | O Gestor utiliza sintaxe e funções dessas versões |
| Extensões `mysqli`, `pdo_mysql`, `curl`, `zip`, `openssl`, `mbstring`, `gd` | Conexão com o banco (Gestor e instalador), download pelo GitHub, extração do pacote, chaves RSA, texto e imagens |
| **MySQL 8** ou **MariaDB**, com banco e usuário já criados | O instalador cria as tabelas, mas não cria o banco em si |
| **Apache** com `mod_rewrite` e `.htaccess` ativos, ou **Nginx** | Todas as rotas do site passam por um front-controller |
| Saída HTTPS liberada para `api.github.com` e `github.com` | O instalador baixa o Gestor a partir da release `gestor-v*` mais recente |
| Permissão de escrita na pasta pública e na **pasta-mãe** do destino | O instalador cria a pasta do Gestor e depois reescreve a pasta pública |

> [!TIP]
> Instale o Gestor **fora da pasta pública** — por exemplo, em `/home/usuario/conn2flow-gestor`, enquanto o site fica em `/home/usuario/public_html`. Assim, apenas `index.php` e `.htaccess` ficam expostos na web, mantendo código-fonte, `.env` e chaves protegidos.

## Passo 1: Baixe a última versão do instalador

O instalador é publicado no GitHub como `instalador.zip` (acompanhado do arquivo de verificação `instalador.zip.sha256`), sempre em releases com a tag `instalador-vX.Y.Z`.

**[Baixar a última versão do instalador](https://github.com/otavioserra/conn2flow/releases?q=instalador-v&expanded=true)**

> [!NOTE]
> No site da documentação, o link acima é substituído automaticamente pelo download direto do `instalador.zip` mais recente. Não use `releases/latest`: o repositório publica duas séries distintas (`gestor-v*` e `instalador-v*`), e o "latest" do GitHub costuma apontar para uma release do Gestor, que não contém o `instalador.zip`.

Se preferir fazer o download diretamente no servidor pelo terminal, execute o bloco abaixo. Ele consulta a API do GitHub para localizar a tag `instalador-v*` mais recente, baixa o pacote junto com o hash SHA-256 e valida a integridade do arquivo antes de você extrair:

```bash
TAG=$(curl -fsSL "https://api.github.com/repos/otavioserra/conn2flow/releases?per_page=50" \
  | grep -o '"tag_name": *"instalador-v[^"]*"' | head -1 | sed 's/.*"\(instalador-v[^"]*\)"/\1/')
echo "Versão: $TAG"
curl -fsSLO "https://github.com/otavioserra/conn2flow/releases/download/$TAG/instalador.zip"
curl -fsSLO "https://github.com/otavioserra/conn2flow/releases/download/$TAG/instalador.zip.sha256"
echo "$(cat instalador.zip.sha256)  instalador.zip" | sha256sum -c -
```

Se a conferência terminar com `instalador.zip: OK`, o pacote está íntegro e pronto para envio.

## Passo 2: Envie e abra o instalador

1. Extraia o conteúdo de `instalador.zip` **dentro da pasta pública** do site (ou em uma subpasta, caso o site vá rodar em `/subpasta/`).
2. Acesse o endereço pelo navegador (por exemplo, `https://seu-dominio/`).
3. **Informe a chave de segurança:** no primeiro acesso, o instalador gera uma chave aleatória e grava esse valor em `install-key.txt`, dentro da própria pasta pública. Abra o arquivo por SSH, FTP ou pelo gerenciador de arquivos da hospedagem e cole a chave na tela. Essa trava garante que ninguém além de você consiga assumir a instalação.

> [!NOTE]
> Apenas uma sessão por vez pode conduzir o processo. Qualquer outra aba ou pessoa recebe **HTTP 423** ("instalação em andamento") até a instalação concluir ou atingir 30 minutos de inatividade.

## Passo 3: Preencha o formulário de instalação

Na tela principal do instalador, preencha os dados do ambiente e da conta administrativa:

| Campo | O que informar |
|---|---|
| Idioma | `pt-br` ou `en` — define o `LANGUAGE_DEFAULT` do site |
| Banco (host, nome, usuário, senha) | A conexão é testada antes de qualquer arquivo ser baixado |
| Domínio | Domínio do site; nomeia a pasta de configuração e os cookies |
| Pasta de instalação do Gestor | Caminho **absoluto** onde o Gestor ficará; a pasta-mãe precisa existir e permitir escrita |
| Servidor web | Apache ou Nginx (já vem pré-selecionado conforme a detecção do instalador) |
| SSL/HTTPS configurado? | Marcando "Não", o redirecionamento forçado para HTTPS é removido do `.htaccess` |
| Instalação limpa | **Apaga todas as tabelas** do banco informado antes de instalar |
| Administrador (nome, e-mail, senha) | Cria o usuário de ID 1; o e-mail informado será o login |

> [!CAUTION]
> A opção "Instalação limpa" executa `DROP TABLE` em **todas** as tabelas do banco informado, inclusive tabelas que não pertencem ao Conn2Flow. Marque essa opção apenas em um banco dedicado.

## Passo 4: Entenda o que acontece durante a instalação

Ao confirmar o formulário, o instalador executa seis etapas em sequência:

1. **Validação inicial:** confere os campos, verifica permissões da pasta e testa a conexão com o banco. Se a pasta de destino já contiver um Gestor (`gestor.php` e `config.php`), o instalador interrompe o processo com **HTTP 409** para evitar sobrescrita.
2. **Download verificado:** busca o `gestor.zip` da release `gestor-v*` mais recente pela API do GitHub e confere o `gestor.zip.sha256` antes de extrair. Se a API falhar (por limite de requisições, por exemplo), o instalador recorre a uma versão fixa conhecida (`gestor-v2.10.1`) e registra o aviso no log.
3. **Extração e credenciais:** descompacta o Gestor na pasta escolhida e monta `autenticacoes/<domínio>/` com base em `autenticacoes.exemplo/dominio/`:
   - cria o `.env` com os dados do banco, domínio, `URL_RAIZ` detectado, idioma e senhas aleatórias para `OPENSSL_PASSWORD` e `USUARIO_HASH_PASSWORD`;
   - gera o par de chaves RSA em `chaves/gestor/` (`publica.key` e `privada.key`), protegido por essa senha.
4. **Estrutura de banco e acesso:**
   - executa `controladores/atualizacoes/atualizacoes-banco-de-dados.php` (migrações e carga inicial) e remove a pasta `db/` do Gestor;
   - cria ou atualiza o administrador com hash Argon2id (ou bcrypt, se Argon2id não estiver disponível);
   - mantém o administrador **já autenticado** via cookie persistente.
5. **Publicação do front-controller:** substitui o `index.php` do instalador pelo front-controller do Gestor apontando para a pasta de instalação.
   - No **Apache**, grava o `.htaccess` (incluindo `RewriteBase` quando instalado em subpasta).
   - No **Nginx**, grava `nginx-conn2flow.conf.example` na pasta de instalação e testa se o *rewrite* chega ao PHP.
6. **Limpeza automática:** remove `src/`, `views/`, `assets/`, `lang/`, `temp/`, o log, a trava e a chave, e redireciona para a página de confirmação (`/instalacao-sucesso/`).

### Ajuste manual no Nginx

Como o Nginx não lê arquivos `.htaccess`, o instalador grava o arquivo `nginx-conn2flow.conf.example` na pasta de instalação com o bloco `location` necessário para encaminhar todas as requisições ao `index.php` com o parâmetro `_gestor-caminho`. Copie esse bloco para o seu *virtual host*, recarregue o Nginx e verifique se o teste de *rewrite* passa sem avisos.

## Passo 5: Configurações recomendadas após instalar

As configurações do site ficam centralizadas em `<pasta de instalação>/autenticacoes/<domínio>/.env` (e a maior parte delas também pode ser ajustada pelo painel, em *Ambiente*). Assim que terminar a instalação, revise quatro pontos importantes:

- **E-mail:** vem desativado (`EMAIL_ACTIVE=false`), com remetente `noreply@<domínio>` e sem senha. Preencha `EMAIL_HOST`, `EMAIL_USER`, `EMAIL_PASS`, `EMAIL_PORT` e `EMAIL_SECURE` e ative `EMAIL_ACTIVE` — sem isso, cadastros, recuperação de senha e formulários não disparam mensagens. Use a porta **465** com `EMAIL_SECURE=true` (ou `ssl`), como já vem no arquivo, ou a porta **587** com `EMAIL_SECURE=tls` (STARTTLS). `EMAIL_SECURE=none` envia sem criptografia, serve só para desenvolvimento e é recusado em produção (detalhes em [comunicacao.php](../reference/libraries/comunicacao.md)).
- **Captcha:** vem desativado (`CAPTCHA_PROVIDER` vazio e `USUARIO_RECAPTCHA_ACTIVE=false`). Para usar Cloudflare Turnstile, configure `CAPTCHA_PROVIDER=cloudflare-turnstile`, `TURNSTILE_SITE_KEY` e `TURNSTILE_SECRET_KEY`. Para Google reCAPTCHA, defina `CAPTCHA_PROVIDER=google-recaptcha` com chaves válidas. Atenção: os valores `USUARIO_RECAPTCHA_*` gravados pelo instalador são **aleatórios** (apenas preenchimento), não chaves reais do Google.
- **HTTPS:** se você marcou "Não" na etapa do formulário e instalou o certificado SSL depois, reative o redirecionamento para HTTPS no `.htaccess` ou na configuração do servidor web.
- **Rotinas agendadas (cron):** o instalador **não** cria agendamentos no servidor. Cadastre no crontab um tick por frequência (`php gestor/cron.php frequencia=diario`, etc.), seguindo a [biblioteca cron.php](../reference/libraries/cron.md).

## Solução de problemas

| Sintoma | Causa provável |
|---|---|
| Página pedindo "chave de segurança" | Proteção do passo 2: leia o conteúdo de `install-key.txt` na pasta pública |
| Erro HTTP 423 | Outra sessão está conduzindo a instalação; aguarde concluir ou espere 30 minutos sem atividade |
| Erro ao baixar o Gestor | Servidor sem saída HTTPS para o GitHub ou extensão `curl` ausente |
| "Diretório pai não existe" / "não é possível escrever" | Crie a pasta-mãe do caminho de instalação e conceda permissão de escrita ao usuário do PHP |
| Site abre, mas rotas internas dão 404 | *Rewrite* inativo: verifique `mod_rewrite`/`AllowOverride` no Apache ou aplique o bloco de configuração no Nginx |

Enquanto a instalação está em andamento, os detalhes técnicos de cada etapa são registrados em `installer.log`, dentro da pasta do instalador. Esse arquivo é apagado automaticamente ao final do processo.

## Veja também

- [Como escrever e publicar a documentação](documentation.md)
