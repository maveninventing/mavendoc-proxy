# Manual — Tomcat 9

Este manual mostra como fazer **todo PDF da sua aplicação Java passar pelo
MavenDoc** (anonimização) usando um **filtro** no **Tomcat 9**.

> ⚠️ **Aviso honesto:** o Tomcat é mais técnico que o WordPress. Aqui é
> preciso **compilar** um arquivo Java e colocá-lo na sua aplicação. Se você
> não é da área de TI, peça para a pessoa que cuida do servidor seguir este
> manual — ela vai achar tudo bem direto.

---

## Antes de começar

Tenha em mãos:

1. **Sua API KEY** do MavenDoc.
2. **O ambiente:** `prod` (produção) ou `hlg` (homologação).
3. Acesso à pasta da sua aplicação web (o diretório que contém `WEB-INF/`).
4. O **JDK** instalado (para compilar) — o mesmo Java que roda o Tomcat serve.

---

## Passo 1 — Compilar o filtro

Na pasta `tomcat9/src/` deste projeto está o arquivo:

```
com/maven/mavendoc/MavenDocProxyFilter.java
```

Compile-o apontando para a biblioteca de Servlet do seu Tomcat
(`servlet-api.jar`, que fica em `CATALINA_HOME/lib/`).

No terminal, dentro da pasta `tomcat9/`:

```bash
# Ajuste o caminho do servlet-api.jar conforme a sua instalação do Tomcat.
javac -cp /opt/tomcat/lib/servlet-api.jar \
      -d build \
      src/com/maven/mavendoc/MavenDocProxyFilter.java
```

Isso cria a pasta `build/com/maven/mavendoc/MavenDocProxyFilter.class`.

> Onde está o `servlet-api.jar`? Normalmente em `CATALINA_HOME/lib/`.
> `CATALINA_HOME` é a pasta de instalação do Tomcat (ex.: `/opt/tomcat`,
> `/usr/share/tomcat9` ou `/var/lib/tomcat9`).

---

## Passo 2 — Instalar o filtro na sua aplicação

Copie a classe compilada para dentro de `WEB-INF/classes/` da sua aplicação,
**mantendo as pastas dos pacotes**:

```bash
mkdir -p /caminho/da/sua/app/WEB-INF/classes/com/maven/mavendoc
cp build/com/maven/mavendoc/MavenDocProxyFilter.class \
   /caminho/da/sua/app/WEB-INF/classes/com/maven/mavendoc/
```

> O destino final deve ficar assim:
> `WEB-INF/classes/com/maven/mavendoc/MavenDocProxyFilter.class`

---

## Passo 3 — Registrar o filtro no web.xml

Abra o arquivo `WEB-INF/web.xml` da sua aplicação e cole, dentro da tag
`<web-app> ... </web-app>`, o conteúdo do arquivo `tomcat9/web.xml.snippet`
deste projeto. Depois, ajuste os valores:

```xml
<filter>
    <filter-name>MavenDocProxyFilter</filter-name>
    <filter-class>com.maven.mavendoc.MavenDocProxyFilter</filter-class>
    <init-param>
        <param-name>apiKey</param-name>
        <param-value>COLE_AQUI_SUA_API_KEY</param-value>
    </init-param>
    <init-param>
        <param-name>environment</param-name>
        <param-value>prod</param-value>   <!-- prod ou hlg -->
    </init-param>
    <init-param>
        <param-name>exceptions</param-name>
        <param-value></param-value>       <!-- ex.: /publicos/,/modelos/ -->
    </init-param>
    <init-param>
        <param-name>failureMode</param-name>
        <param-value>closed</param-value> <!-- closed (seguro) ou open -->
    </init-param>
</filter>

<filter-mapping>
    <filter-name>MavenDocProxyFilter</filter-name>
    <url-pattern>/*</url-pattern>
</filter-mapping>
```

> **Exceções:** para deixar alguns PDFs sem anonimizar, liste trechos do
> caminho separados por vírgula no parâmetro `exceptions`. Ex.:
> `/publicos/,/modelos/`.

---

## Passo 4 — Reiniciar o Tomcat

```bash
sudo systemctl restart tomcat9      # ou o nome do serviço no seu servidor
```

> Se sua aplicação é um arquivo `.war`, lembre de empacotar a classe e o
> `web.xml` atualizados dentro do `.war` antes de reimplantar.

---

## Passo 5 — Testar

Abra no navegador a URL de um PDF servido pela sua aplicação, por exemplo:

```
https://seusite.com.br/app/algum-arquivo.pdf
```

Você deve ser levado à tela de processamento do MavenDoc e, em seguida, ao
**PDF anonimizado**. O filtro intercepta qualquer `.pdf` — inclusive o acesso
direto pela URL. 🎉

---

## Deu algo errado?

- **Erro ao compilar (`package javax.servlet does not exist`):** o caminho do
  `servlet-api.jar` no `-cp` está errado. Procure o arquivo dentro de
  `CATALINA_HOME/lib/`.
- **O filtro não age (PDF baixa sem anonimizar):** confira se a classe ficou
  em `WEB-INF/classes/com/maven/mavendoc/` e se o bloco no `web.xml` foi
  salvo. Reinicie o Tomcat.
- **O PDF é gerado dinamicamente (não existe como arquivo):** este filtro lê
  o arquivo do disco. Para PDFs gerados na hora, fale com o suporte do
  MavenDoc sobre a melhor integração.
- **Página "serviço indisponível":** o MavenDoc não respondeu. Por segurança,
  o sistema não entrega o PDF sem anonimizar. Tente novamente em instantes.

Precisa de ajuda? Fale com o suporte do MavenDoc.
