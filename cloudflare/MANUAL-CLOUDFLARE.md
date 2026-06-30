# Manual — Cloudflare

Este manual mostra como fazer **todo PDF do seu site passar pelo MavenDoc**
(anonimização) usando um **Worker** da Cloudflare — um pequeno programa que
roda na borda da rede, antes do pedido chegar ao seu site.

> **Pré-requisito:** seu domínio já precisa estar usando a Cloudflare (os
> servidores de DNS do domínio apontando para a Cloudflare). Se você já acessa
> o painel da Cloudflare e vê o seu site lá, está pronto.

Há dois caminhos. Escolha o que for mais confortável:

- **Caminho A — pelo painel (sem instalar nada).** Recomendado para quem não é
  técnico.
- **Caminho B — pelo terminal (wrangler).** Para quem prefere linha de comando.

---

## Antes de começar

Tenha em mãos:

1. **Sua API KEY** do MavenDoc.
2. **O ambiente:** `prod` (produção) ou `hlg` (homologação).
3. Acesso ao **painel da Cloudflare** (https://dash.cloudflare.com).

---

# Caminho A — Pelo painel da Cloudflare

### Passo 1 — Criar o Worker

1. Entre em https://dash.cloudflare.com e faça login.
2. No menu lateral, clique em **Workers & Pages**.
3. Clique em **Create application** → **Create Worker**.
4. Dê um nome (ex.: `mavendoc-proxy`) e clique em **Deploy** (cria um Worker
   de exemplo; vamos substituir o código no próximo passo).
5. Clique em **Edit code**.

### Passo 2 — Colar o código

1. Apague todo o conteúdo do editor.
2. Abra o arquivo `cloudflare/worker.js` deste projeto, copie **todo** o
   conteúdo e cole no editor da Cloudflare.
3. Clique em **Deploy** (canto superior direito).

### Passo 3 — Configurar as variáveis

1. Volte para a tela do seu Worker e abra a aba **Settings** →
   **Variables and Secrets**.
2. Em **Variables**, adicione:
   - `ENVIRONMENT` = `prod` (ou `hlg`)
   - `FAILURE_MODE` = `closed`
   - `EXCEPTIONS` = (deixe vazio, ou caminhos separados por vírgula, ex.:
     `/publicos/,/modelos/`)
3. Em **Secrets** (importante: a API KEY vai aqui, fica escondida), adicione:
   - `API_KEY` = sua chave secreta do MavenDoc
4. Salve (**Deploy** novamente se ele pedir).

> Se o seu serviço **não** devolve o `salt`, adicione também a variável
> `SALT_SECRET` com o segredo combinado. Na maioria dos casos, **não precisa**.

### Passo 4 — Apontar o Worker para o seu site (Rotas)

Falta dizer à Cloudflare **em quais endereços** o Worker deve agir.

1. No seu Worker, abra **Settings** → **Domains & Routes** (ou **Triggers** →
   **Routes**, dependendo da versão do painel).
2. Clique em **Add route** e preencha:
   - **Route:** `seusite.com.br/*`  (troque pelo seu domínio)
   - **Zone:** selecione o seu domínio na lista.
3. Salve.

> O Worker recebe todos os pedidos, mas só age nos `.pdf`. As demais páginas
> passam direto, sem alteração.

### Passo 5 — Testar

Abra no navegador a URL direta de um PDF do seu site:

```
https://seusite.com.br/algum-arquivo.pdf
```

Você deve ser levado à tela de processamento do MavenDoc e, em seguida, ao
**PDF anonimizado**. 🎉

---

# Caminho B — Pelo terminal (wrangler)

> Requer **Node.js** instalado no seu computador.

### Passo 1 — Entrar na pasta e logar

```bash
cd cloudflare
npx wrangler login
```

(Vai abrir o navegador para você autorizar.)

### Passo 2 — Ajustar o wrangler.toml

Abra o arquivo `cloudflare/wrangler.toml` e:

- **Descomente** o bloco `routes` e troque `seusite.com.br` pelo seu domínio.
- Ajuste `ENVIRONMENT` e `EXCEPTIONS` se quiser.

### Passo 3 — Configurar a API KEY como segredo

```bash
npx wrangler secret put API_KEY
```

Cole a sua API KEY quando for solicitado. (Ela **não** fica salva no arquivo.)

### Passo 4 — Publicar

```bash
npx wrangler deploy
```

### Passo 5 — Testar

Abra a URL direta de um PDF do seu site no navegador. Você deve cair no fluxo
de anonimização e receber o **PDF anonimizado**.

---

## Deu algo errado?

- **O PDF baixa sem anonimizar:** confira se a **Rota** (Passo 4 / wrangler.toml)
  está apontando para o seu domínio e se o Worker foi publicado (Deploy).
- **Erro de autenticação no MavenDoc:** a `API_KEY` não foi salva como secret
  ou está incorreta. Refaça o Passo 3 (segredo).
- **Página "serviço indisponível":** o MavenDoc não respondeu. Por segurança,
  o sistema não entrega o PDF sem anonimizar (modo `closed`). Tente de novo
  em instantes.
- **PDFs muito grandes:** o cálculo do arquivo na borda usa o tempo de CPU do
  Worker. Para arquivos grandes e bastante tráfego, o plano pago de Workers da
  Cloudflare dá mais folga.

Precisa de ajuda? Fale com o suporte do MavenDoc.
