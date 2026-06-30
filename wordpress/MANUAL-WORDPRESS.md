# Manual — MavenDoc Proxy para WordPress

Este manual é para quem **não mexe com programação**. É só seguir os passos e
copiar/colar quando indicado.

> O que esse plugin faz: pega todos os PDFs do seu site e passa eles pelo
> MavenDoc, que **anonimiza** o documento antes de mostrar para o público.

---

## Antes de começar, você vai precisar de:

1. Sua **API KEY** do MavenDoc (uma sequência de letras e números).
2. Saber qual **ambiente** vai usar:
   - **Produção** → `mavendoc.maven.com.br`
   - **Homologação** (para testes) → `hlg.maven.com.br`
3. Acesso de **administrador** ao painel do seu WordPress.

---

## Passo 1 — Gerar o arquivo do plugin (.zip)

Se você recebeu o arquivo **`mavendoc-proxy.zip`** pronto, **pule para o Passo 2**.

Se recebeu a pasta `mavendoc-proxy` solta, basta compactá-la em `.zip`:

- **Windows:** clique com o botão direito na pasta `mavendoc-proxy` →
  *Enviar para* → *Pasta compactada (zip)*.
- **Mac:** clique com o botão direito na pasta `mavendoc-proxy` →
  *Comprimir "mavendoc-proxy"*.

O resultado é um arquivo `mavendoc-proxy.zip`.

---

## Passo 2 — Instalar o plugin no WordPress

1. Entre no painel do WordPress (geralmente `seusite.com.br/wp-admin`).
2. No menu lateral, clique em **Plugins → Adicionar novo**.
3. No topo, clique no botão **Enviar plugin**.
4. Clique em **Escolher arquivo**, selecione o `mavendoc-proxy.zip` e clique em
   **Instalar agora**.
5. Quando terminar, clique em **Ativar plugin**.

---

## Passo 3 — Configurar (a parte importante)

1. No menu lateral, vá em **Configurações → MavenDoc Proxy**.
2. Preencha:
   - **API KEY:** cole a sua chave.
   - **Ambiente:** marque **Produção** (ou **Homologação**, se estiver testando).
   - **Abrangência:** deixe em **"Apenas PDFs deste site (recomendado)"**.
   - **Caminhos de exceção:** deixe em branco por enquanto (explico no Passo 6).
   - **Se o MavenDoc falhar:** deixe em **"Bloquear a entrega (seguro)"**.
3. Clique em **Salvar configurações**.

---

## Passo 4 — Testar a conexão

1. Ainda na página de configurações, role até **Testar conexão**.
2. Clique em **Testar agora**.
3. Você deve ver: **"✓ Conexão OK! O servidor fala com o MavenDoc."**

Se aparecer um erro:

| Mensagem                                   | O que fazer                                   |
|--------------------------------------------|-----------------------------------------------|
| "Informe e salve a API KEY antes de testar"| Você esqueceu de salvar a chave. Volte ao Passo 3. |
| "...MavenDoc respondeu com erro..."        | A API KEY ou o ambiente estão errados. Confira. |
| "Não foi possível conectar..."             | O servidor não tem acesso à internet de saída. Fale com sua hospedagem. |

---

## Passo 5 — Conferir na prática

1. Abra uma página do seu site que tenha um link para um PDF (em uma aba
   anônima, para não usar cache).
2. Clique no link do PDF.
3. Você deve ser levado para uma **tela de processamento** (na primeira vez) e,
   logo depois, para o **PDF já anonimizado**.
4. Na segunda vez que abrir o mesmo PDF, ele vai direto para a versão
   anonimizada (mais rápido).

Pronto! Está funcionando. 🎉

---

## Passo 6 — (Opcional) Liberar alguns PDFs

Se você tiver PDFs que **não** devem ser anonimizados (por exemplo, modelos em
branco, editais públicos etc.), use os **Caminhos de exceção**.

Em **Configurações → MavenDoc Proxy → Caminhos de exceção**, coloque **um
caminho por linha**. Qualquer PDF cuja URL contenha aquele trecho será ignorado.

Exemplo:

```
/wp-content/uploads/modelos-publicos/
/editais-abertos/
```

Salve. Pronto.

---

## Passo 7 — (Recomendado) Fechar a "porta dos fundos"

A reescrita de links garante que **quem navega normalmente** sempre vê o PDF
anonimizado. Mas se alguém digitar a URL **direta** do arquivo
(ex.: `seusite.com.br/wp-content/uploads/2026/01/contrato.pdf`), o servidor
ainda entrega o original, porque esse arquivo é servido sem passar pelo WordPress.

Para fechar isso:

- **Seu site roda em Apache?** Veja o arquivo `apache/uploads.htaccess` deste
  projeto e siga o `apache/MANUAL-APACHE.md` (seção "Bloquear acesso direto").
- **Seu site roda em Nginx?** Siga o `nginx/MANUAL-NGINX.md`.
- **Não sabe qual usa?** Pergunte à sua hospedagem "meu site roda em Apache ou
  Nginx?". A maioria das hospedagens compartilhadas usa Apache.

> Se você não fizer este passo, o plugin continua funcionando para o público
> normal — só não bloqueia quem souber adivinhar a URL exata do arquivo.

---

## Dúvidas comuns

**O plugin deixou meu site lento?**
Ele só age em páginas que têm links `.pdf`. O cache evita repetir o trabalho.
Se notar lentidão, aumente o valor de *Cache (segundos)* nas configurações
avançadas.

**Quero desligar temporariamente.**
Apague a **API KEY** e salve — o plugin para de agir, sem precisar desinstalar.

**Como removo de vez?**
*Plugins → Desativar → Excluir.* Isso apaga também as configurações.
