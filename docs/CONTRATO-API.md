# Contrato da API — MavenDoc Proxy

Este documento descreve **exatamente** quais chamadas todos os componentes
(plugin WordPress, handler PHP, filtro Tomcat, Worker Cloudflare etc.) fazem ao
seu serviço MavenDoc. Se o seu serviço usar nomes de parâmetro ou cabeçalhos
diferentes, **basta ajustar as constantes** marcadas em cada componente — elas
ficam todas no topo dos arquivos.

> O objetivo é deixar 100% explícito o que assumimos, para você não precisar
> ficar caçando no meio do código.

---

## 1. Ambientes (host)

| Ambiente     | Host                              |
|--------------|-----------------------------------|
| Produção     | `https://mavendoc.maven.com.br`   |
| Homologação  | `https://hlg.maven.com.br`        |

Prefixo de caminho de todos os endpoints: `/mavendoc-proxy`

---

## 2. Autenticação

As chamadas **de servidor** (que usam a API KEY) enviam o cabeçalho:

```
X-MavenDoc-ApiKey: <SUA_API_KEY>
```

As chamadas **públicas** (que rodam na tela do usuário final) **não** usam a
API KEY. Elas usam apenas `id` (uuid) + `salt`.

---

## 3. Endpoints

### 3.1 checkFile — verifica se o PDF já foi processado  *(usa API KEY)*

```
GET {host}/mavendoc-proxy/checkFile?hash={md5}
Header: X-MavenDoc-ApiKey: <API_KEY>
```

Resposta esperada (JSON):

```jsonc
// Já existe:
{ "exists": true, "uuid": "0f1e...-uuid", "salt": "abc123..." }

// Ainda não existe:
{ "exists": false }
```

### 3.2 uploadBase64 — envia o PDF para processamento  *(usa API KEY)*

```
POST {host}/mavendoc-proxy/uploadBase64
Header: X-MavenDoc-ApiKey: <API_KEY>
Header: Content-Type: application/json
Body:
{
  "filename": "documento.pdf",
  "hash":     "{md5}",
  "data":     "{conteúdo do PDF em base64}"
}
```

Resposta esperada (JSON):

```jsonc
{ "uuid": "0f1e...-uuid", "salt": "abc123..." }
```

### 3.3 wait — tela de espera de processamento  *(pública)*

```
GET {host}/mavendoc-proxy/wait?id={uuid}&salt={salt}
```

Devolve uma **página HTML** (hospedada pelo MavenDoc) que mostra "processando",
faz polling e, quando o PDF fica pronto, redireciona para `downloadFile`.
Os componentes deste projeto apenas **redirecionam o navegador** para esta URL.

### 3.4 downloadFile — entrega o PDF anonimizado  *(pública)*

```
GET {host}/mavendoc-proxy/downloadFile?id={uuid}&salt={salt}
```

Devolve o PDF já anonimizado (`Content-Type: application/pdf`).

---

## 4. Sobre o `salt`

O `salt` é a chave de segurança usada nas URLs públicas (`wait`/`downloadFile`),
já que elas não carregam a API KEY. Cada componente resolve o salt em duas
estratégias, nesta ordem:

1. **Vem na resposta** de `checkFile`/`uploadBase64` (campo `salt`). *(padrão)*
2. Se não vier, e você tiver configurado um **"salt secret"** compartilhado, o
   componente calcula `salt = HMAC_SHA256(uuid, salt_secret)`.

Use a opção (1) se o seu serviço já devolve o salt (recomendado). Use a (2) se
preferir que o cliente derive o salt localmente.

---

## 5. Fluxo completo (resumo)

```
Usuário pede um PDF  ─▶  [COMPONENTE NO SEU SERVIDOR / EDGE]
                            │  (1) lê o arquivo e calcula md5
                            │  (2) GET checkFile?hash=md5   (API KEY)
                            │
                ┌───────────┴───────────┐
                ▼                        ▼
          exists = true            exists = false
                │                        │ (3) POST uploadBase64 (API KEY)
                │                        │     → recebe uuid + salt
                ▼                        ▼
   302 → downloadFile          302 → wait?id=uuid
        ?id=uuid&salt              (página espera; quando pronto,
                                    redireciona p/ downloadFile)
```

A API KEY **nunca** chega ao navegador do usuário. Só o servidor/edge a conhece.

---

## 6. Comportamento em caso de falha (`failure_mode`)

- **`closed` (padrão, seguro):** se o MavenDoc estiver indisponível, o componente
  **NÃO** entrega o PDF original — mostra uma página de "indisponível". Isso
  garante que nenhum PDF saia sem anonimização.
- **`open` (disponibilidade):** entrega o PDF original em caso de falha. **Não
  recomendado**, pois pode vazar documento não anonimizado.

---

## 7. Bloqueio de acesso direto (importante)

Reescrever os links no HTML faz o **usuário normal** sempre passar pelo proxy.
Mas se alguém souber a URL direta do arquivo (ex.: `/wp-content/uploads/x.pdf`),
ela ainda serve o original — porque o servidor web entrega esse arquivo sem
passar pelo WordPress/aplicação.

Para fechar essa porta, use as regras de servidor inclusas neste projeto
(Apache `.htaccess`, `location` do Nginx etc.), que **redirecionam o acesso
direto a `.pdf`** para o fluxo do proxy. Está explicado em cada manual.
