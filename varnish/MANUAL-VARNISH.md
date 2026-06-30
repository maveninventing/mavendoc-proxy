# Manual — Varnish

Este manual mostra como fazer **todo PDF do seu site passar pelo MavenDoc**
quando você usa o **Varnish** (um acelerador/cache que fica na frente do seu
servidor web).

> **Como o Varnish funciona aqui:** ele não lê arquivos do disco sozinho. Por
> isso, o trabalho de anonimizar fica no servidor de origem (Apache ou Nginx),
> e o Varnish apenas **encaminha** todo pedido de `.pdf` para lá — sem entregar
> versões guardadas em cache.

---

## Antes de começar

Você vai precisar de:

1. **Sua API KEY** (chave secreta do MavenDoc).
2. **O ambiente:** `prod` (produção) ou `hlg` (homologação).
3. **Acesso SSH** ao servidor (Varnish é configurado por arquivo, não por painel).
4. Saber qual é o **servidor de origem** atrás do Varnish (normalmente Apache
   ou Nginx) e em qual **porta** ele escuta (muito comum: `8080`).

---

## Passo 1 — Instalar o handler no servidor de origem

O Varnish vai mandar os PDFs para um arquivo PHP que roda no Apache/Nginx.
Então, primeiro, instale esse arquivo:

1. Na pasta `shared-handler/` deste projeto, copie para a **raiz pública do
   site** (no servidor de origem):
   - `mavendoc-proxy.php`
   - `config.example.php`
2. Renomeie `config.example.php` para `config.php` e edite:

```php
return array(
    'api_key'     => 'COLE_AQUI_SUA_API_KEY',
    'environment' => 'prod',   // 'prod' ou 'hlg'
    'exceptions'  => array(),  // caminhos que NÃO devem ser anonimizados
);
```

> **Atenção:** aqui você **não** precisa adicionar a regra de `.pdf` do Apache
> ou do Nginx. Quem vai redirecionar os `.pdf` é o Varnish (Passo 2). O
> servidor de origem só precisa conseguir executar o `mavendoc-proxy.php`
> normalmente (o que já acontece se o site roda PHP).

---

## Passo 2 — Configurar o Varnish

1. Abra o arquivo VCL do Varnish (geralmente `/etc/varnish/default.vcl`).
2. Se o arquivo **já existe e tem conteúdo**, localize o trecho
   `sub vcl_recv { ... }` e cole, logo no início dele, este bloco:

```vcl
if (req.url ~ "(?i)\.pdf(\?.*)?$") {
    set req.url = "/mavendoc-proxy.php?mavendoc_src=" + regsub(req.url, "\?.*$", "");
    return (pass);
}
```

3. Logo abaixo (fora do `vcl_recv`), acrescente também este trecho, para
   garantir que o redirecionamento não seja guardado em cache:

```vcl
sub vcl_backend_response {
    if (bereq.url ~ "^/mavendoc-proxy\.php") {
        set beresp.uncacheable = true;
        set beresp.ttl = 0s;
    }
}
```

> Se você **não tem** um VCL próprio, use o arquivo `varnish/mavendoc-proxy.vcl`
> deste projeto como base — só ajuste o `backend` (host e porta do seu
> servidor de origem).

---

## Passo 3 — Conferir e recarregar

Teste a configuração antes de aplicar:

```bash
sudo varnishd -C -f /etc/varnish/default.vcl >/dev/null && echo "VCL OK"
```

Se aparecer `VCL OK`, recarregue o Varnish:

```bash
sudo systemctl reload varnish
```

> Se o seu Varnish foi instalado de outra forma, o comando de recarga pode
> mudar. Na dúvida, reinicie: `sudo systemctl restart varnish`.

---

## Passo 4 — Limpar o cache antigo (importante)

Se o Varnish já tinha PDFs guardados em cache, limpe tudo uma vez para não
servir versões antigas (sem anonimizar):

```bash
sudo varnishadm "ban req.url ~ ."
```

---

## Passo 5 — Testar

Abra no navegador a URL direta de um PDF do site:

```
https://seusite.com.br/algum-arquivo.pdf
```

Você deve ser levado à tela de processamento do MavenDoc e, em seguida, ao
**PDF anonimizado**. 🎉

---

## Deu algo errado?

- **`varnishd -C` apontou erro:** revise as chaves `{ }` do bloco colado.
- **O PDF antigo ainda aparece sem anonimizar:** rode o comando de limpeza do
  Passo 4 (`ban`).
- **Erro 503 do Varnish (backend):** o servidor de origem ou a porta do
  `backend` estão errados. Confira host/porta no VCL.
- **Aparece "config.php não encontrado":** falta renomear
  `config.example.php` para `config.php` no servidor de origem.
- **Página "serviço indisponível":** o MavenDoc não respondeu. Por segurança,
  o sistema não entrega o PDF sem anonimizar. Tente novamente em instantes.

Precisa de ajuda? Fale com o suporte do MavenDoc.
