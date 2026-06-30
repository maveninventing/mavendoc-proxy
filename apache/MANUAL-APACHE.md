# Manual — Apache

Este manual mostra como fazer **todo arquivo PDF do seu site passar pelo
MavenDoc** (anonimização) usando o servidor **Apache**. É copiar e colar.

Há duas situações. Vá direto para a sua:

- **A) Site comum (não é WordPress)** → siga a Parte 1.
- **B) Site WordPress** → o plugin já faz o principal; aqui você só fecha a
  "porta dos fundos" (Parte 2).

---

## Antes de começar (vale para todos)

Você vai precisar de duas informações que o MavenDoc te entrega:

1. **Sua API KEY** (uma chave secreta).
2. **O ambiente:** produção (`mavendoc.maven.com.br`) ou homologação
   (`hlg.maven.com.br`). Use produção, a não ser que tenham te pedido o contrário.

> Não sabe se seu site é Apache ou Nginx? Pergunte à sua hospedagem:
> *"meu site roda em Apache ou Nginx?"*. Boa parte das hospedagens
> compartilhadas usa Apache.

---

# Parte 1 — Site comum em Apache

### Passo 1 — Copiar os 2 arquivos para o seu site

Na pasta `shared-handler/` deste projeto existem dois arquivos:

- `mavendoc-proxy.php`
- `config.example.php`

Copie os dois para a **raiz pública do seu site** (a pasta onde fica o
`index.php` ou `index.html` — em muitas hospedagens chama-se `public_html`
ou `www`).

### Passo 2 — Criar o config.php

Na mesma pasta, **renomeie** `config.example.php` para `config.php` e abra
para editar. Preencha:

```php
return array(
    'api_key'     => 'COLE_AQUI_SUA_API_KEY',
    'environment' => 'prod',   // 'prod' (produção) ou 'hlg' (homologação)
    'exceptions'  => array(),  // caminhos que NÃO devem ser anonimizados
);
```

Só isso já funciona. Os demais campos têm valores padrão seguros.

> **Exceções:** se quiser que alguns PDFs continuem sendo entregues sem
> anonimizar (ex.: modelos públicos), coloque trechos do caminho na lista:
> ```php
> 'exceptions' => array( '/downloads-publicos/', '/modelos/' ),
> ```

### Passo 3 — Ligar a regra do Apache

Você tem duas opções. Escolha **uma**.

**Opção mais fácil — arquivo `.htaccess`:**
Crie (ou edite) um arquivo chamado `.htaccess` na **mesma raiz pública** e
cole estas linhas:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/mavendoc-proxy\.php [NC]
    RewriteRule ^(.+\.pdf)$ /mavendoc-proxy.php?mavendoc_src=/$1 [L,QSA,NC]
</IfModule>
```

**Opção do administrador — no VirtualHost:**
Se você tem acesso à configuração do Apache, copie o conteúdo do arquivo
`apache/mavendoc-proxy.conf` para dentro do seu bloco `<VirtualHost>` e
reinicie o Apache:

```bash
sudo systemctl restart apache2     # Debian/Ubuntu
sudo systemctl restart httpd       # CentOS/RHEL
```

### Passo 4 — Testar

Abra no navegador a URL direta de um PDF do seu site, por exemplo:

```
https://seusite.com.br/algum-arquivo.pdf
```

Se tudo estiver certo, você será levado à tela de processamento do MavenDoc
e, em seguida, ao **PDF já anonimizado**. Pronto. 🎉

> Não precisa mexer nos links das suas páginas: o Apache intercepta
> **qualquer** pedido de `.pdf` automaticamente.

---

# Parte 2 — Site WordPress em Apache (bloquear acesso direto)

> Faça isto **só depois** de instalar e ativar o plugin (veja
> `wordpress/MANUAL-WORDPRESS.md`).

### Por que isto é preciso

O plugin troca os links das páginas para o público sempre ver o PDF
anonimizado. Mas se alguém digitar a **URL exata** do arquivo
(ex.: `seusite.com.br/wp-content/uploads/2026/01/contrato.pdf`), o Apache
ainda entrega o original. Este passo fecha essa porta.

### Bloquear acesso direto

1. Acesse os arquivos do seu site (pelo **Gerenciador de Arquivos** da
   hospedagem ou por FTP).
2. Entre na pasta de uploads do WordPress:
   `wp-content/uploads/`.
3. Crie ali um arquivo chamado **`.htaccess`** (se já existir, edite e
   acrescente as linhas abaixo no topo).
4. Cole exatamente isto — é o conteúdo do arquivo `apache/uploads.htaccess`
   deste projeto:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{QUERY_STRING} !mavendoc_proxy= [NC]
    RewriteRule ^(.+\.pdf)$ /index.php?mavendoc_proxy=upload&file=$1 [L,QSA,NC]
</IfModule>
```

5. Salve.

### Testar

Copie a URL direta de um PDF que esteja em `/wp-content/uploads/...` e cole
no navegador. Você deve ser levado ao fluxo de anonimização — e **não** mais
ao arquivo original.

> Se a sua pasta de uploads fica em outro lugar (instalação personalizada),
> coloque o `.htaccess` na pasta correta de uploads. Na dúvida, deixe como
> está: o plugin continua protegendo quem navega normalmente.

---

## Deu algo errado?

- **"Erro 500" depois de colar o `.htaccess`:** seu Apache pode estar sem o
  `mod_rewrite`. Peça à hospedagem para habilitar o **mod_rewrite**.
- **O PDF baixa normal, sem anonimizar:** confira se o `config.php` está na
  mesma pasta do `mavendoc-proxy.php` e se a API KEY está correta.
- **Aparece "config.php não encontrado":** você esqueceu de renomear
  `config.example.php` para `config.php`.
- **Página "serviço indisponível":** o MavenDoc não respondeu. Por segurança,
  o sistema **não** entrega o PDF sem anonimizar (modo seguro). Tente de novo
  em instantes.

Precisa de ajuda? Fale com o suporte do MavenDoc.
