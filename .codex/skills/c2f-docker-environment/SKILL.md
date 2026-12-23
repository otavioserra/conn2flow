---
name: c2f-docker-environment
description: "Use este guia Docker legado e opcional somente em host com Docker explicitamente configurado e conn2flow-app ativo."
user-invocable: false
---

# Ambiente Docker do Conn2Flow (Legado / Opcional)

# ⚡ Gatilho Obrigatório
- **TRIGGER**: Operar um ambiente Docker legado explicitamente configurado após confirmar que `conn2flow-app` está ativo.
- **DISPENSA**: Ambientes SSH, somente API, nativos e Docker inativo.
- **CONSEQUÊNCIA DE IGNORAR**: Falhas de conexão com o banco de dados, execução em versão incorreta de runtime (PHP 8.2 vs 8.5) ou perda de persistência nos volumes locais.

---

O padrão do Core pela REQ-314 é SSH (HestiaCP / VM / WSL). Em hosts sem SSH ou Docker configurado e ativo, use a API remota (`/_api/system/update`) quando configurada ou compile localmente. O pipeline do Core funciona sem Docker. As receitas abaixo se aplicam ao runtime Docker legado.

## 1. Estrutura dos Containers

* **Container Principal**: `conn2flow-app` (Roda Apache + PHP 8.x).
* **Portas**: HTTP `80` (redirecionada localmente para `8080` ou porta configurada no docker-compose).

---

## 2. Inspeção de Logs de Erro do PHP

* **Visualizar Últimas 50 Linhas do Erro PHP**:
  ```bash
  docker exec conn2flow-app bash -c "tail -50 /var/log/php_errors.log"
  ```
* **Acompanhar Logs PHP em Tempo Real**:
  ```bash
  docker exec conn2flow-app bash -c "tail -f /var/log/php_errors.log"
  ```
* **Limpar/Truncar Arquivo de Erro PHP**:
  ```bash
  docker exec conn2flow-app bash -c "truncate -s 0 /var/log/php_errors.log"
  ```

---

## 3. Execução de Comandos PHP no Container

* **Verificar Versão do PHP**:
  ```bash
  docker exec conn2flow-app bash -c "php -v"
  ```
* **Executar Linter PHP**:
  ```bash
  docker exec conn2flow-app bash -c "php -l /caminho/do/arquivo.php"
  ```
