# Manual — Nginx

Este manual mostra como fazer **todo PDF do seu site passar pelo MavenDoc**
(anonimização) usando o servidor **Nginx**. É copiar e colar.

Há duas situações:

- **A) Site comum (não é WordPress)** → Parte 1.
- **B) Site WordPress** → o plugin já faz o principal; aqui você só fecha a
  "porta dos fundos" (Parte 2).

> O Nginx quase sempre trabalha junto com o **PHP-FPM**. Se o seu site já roda
> em PHP (WordPress, Laravel etc.), o PHP-FPM já está instalado.

---

## Antes de começar

Tenha em mãos:

1. **Sua API KEY** (chave secreta do MavenDoc).
2. **O ambiente:** `prod` (produção) ou `hlg` (homologação).
3. **O caminho do socket do PHP-FPM.** Para descobrir, rode no servidor:
   ```bash
   ls /run/php/ 2>/dev/null; ls /run/php-fpm/ 2>/dev/null
   ```
   Você verá algo como `php8.2-fpm.sock` ou `www.sock`.

> Editar a configuração do Nginx exige acesso ao servidor (SSH). Se você usa
> uma hospedagem gerenciada, peça ajuda ao suporte dela com este manual em mãos.

---

# Parte 1 — Site comum em Nginx

### Passo 1 — Copiar os 2 arquivos

Na pasta `shared-handler/` deste projeto, copie para a **raiz pública do
site** (o `root` definido no seu server block, ex.: `/var/www/html`):

- `mavendoc-proxy.php`
- `config.example.php`

### Passo 2 — Criar o config.php

Renomeie `config.example.php` para `config.php` e edite:

```php
return array(
    'api_key'     => 'COLE_AQUI_SUA_API_KEY',
    'environment' => 'prod',   // 'prod' ou 'hlg'
    'exceptions'  => array(),  // caminhos que NÃO devem ser anonimizados
);
```

### Passo 3 — Adicionar as regras no Nginx

Abra o arquivo de configuração do seu site (geralmente em
`/etc/nginx/sites-available/SEU-SITE` ou `/etc/nginx/conf.d/SEU-SITE.conf`).

Dentro do bloco `server { ... }`, cole:

```nginx
location ~* \.pdf$ {
    rewrite ^ /mavendoc-proxy.php?mavendoc_src=$uri last;
}
```

Agora garanta que existe um bloco que executa PHP. **Se o seu site já roda
PHP, esse bloco já existe** (algo como `location ~ \.php$ { ... fastcgi_pass ... }`)
e você não precisa fazer mais nada aqui. Se **não** existir, acrescente:

```nginx
location = /mavendoc-proxy.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/mavendoc-proxy.php;
    fastcgi_pass unix:/run/php/php-fpm.sock;   # ajuste o socket (Passo "Antes de começar")
}
```

### Passo 4 — Testar a configuração e recarregar

```bash
sudo nginx -t        # verifica se não há erro de digitação
sudo systemctl reload nginx
```

Se o `nginx -t` apontar erro, revise o que você colou (provavelmente uma
chave `{` ou `}` faltando).

### Passo 5 — Testar no navegador

Abra a URL direta de um PDF do site:

```
https://seusite.com.br/algum-arquivo.pdf
```

Você deve ser levado à tela de processamento e depois ao **PDF anonimizado**.
Não é preciso mexer nos links das páginas — o Nginx intercepta todo `.pdf`. 🎉

---

# Parte 2 — Site WordPress em Nginx (bloquear acesso direto)

> Faça isto **só depois** de instalar e ativar o plugin
> (`wordpress/MANUAL-WORDPRESS.md`).

O plugin troca os links das páginas, mas a **URL direta** de um arquivo em
`/wp-content/uploads/...pdf` ainda entrega o original. Para fechar:

1. Abra a configuração do site no Nginx.
2. Dentro do `server { ... }`, **antes** da linha `location / { ... }`, cole:

```nginx
location ~* ^/wp-content/uploads/(.+\.pdf)$ {
    rewrite ^ /index.php?mavendoc_proxy=upload&file=$1 last;
}
```

3. Teste e recarregue:

```bash
sudo nginx -t
sudo systemctl reload nginx
```

### Testar

Cole no navegador a URL direta de um PDF em `/wp-content/uploads/...`. Você
deve cair no fluxo de anonimização — e não mais no arquivo original.

---

## Deu algo errado?

- **`nginx -t` deu erro:** revise as chaves `{ }` do bloco colado. Cada
  `location` precisa abrir e fechar corretamente.
- **O PDF baixa sem anonimizar:** confira se `mavendoc-proxy.php` e
  `config.php` estão na raiz (`root`) do site e se a API KEY está certa.
- **Erro "502 Bad Gateway":** o caminho do socket do PHP-FPM no
  `fastcgi_pass` está errado. Confira com `ls /run/php/`.
- **Aparece "config.php não encontrado":** falta renomear
  `config.example.php` para `config.php`.
- **Página "serviço indisponível":** o MavenDoc não respondeu. Por segurança,
  o sistema não entrega o PDF sem anonimizar. Tente novamente em instantes.

Precisa de ajuda? Fale com o suporte do MavenDoc.
