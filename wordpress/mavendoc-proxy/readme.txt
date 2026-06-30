=== MavenDoc Proxy ===
Contributors: maveninventing
Tags: pdf, privacy, lgpd, anonymization, proxy
Requires at least: 5.6
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Anonimiza automaticamente todos os PDFs do seu site antes de entregá-los ao público, usando o serviço MavenDoc. Sem precisar programar.

== Description ==

O **MavenDoc Proxy** intercepta de forma transparente todo arquivo PDF servido
pelo seu site e o faz passar pelo serviço de anonimização da MavenDoc **antes**
de o documento chegar ao visitante.

Você só precisa:

1. Instalar o plugin.
2. Informar sua **API KEY**.
3. Escolher o **ambiente** (Produção ou Homologação).

Pronto. A partir daí, todo link para `.pdf` no seu site é automaticamente
roteado pelo proxy de anonimização.

= Recursos =

* Reescrita automática de links `.pdf` nas páginas.
* Cache para não consultar a API repetidamente para o mesmo arquivo.
* Lista de **caminhos de exceção** (PDFs que não devem ser anonimizados).
* Modo de falha **seguro** (não entrega o original se o serviço cair).
* Botão de **teste de conexão** no painel.
* A API KEY fica somente no servidor — nunca é exposta ao visitante.

== External services ==

Este plugin depende do serviço externo de anonimização de PDFs da **MavenDoc** para
funcionar: é esse serviço, hospedado pela Maven, que recebe o documento, gera a versão
anonimizada e a devolve. Sem ele o plugin não tem o que entregar.

**Quando o plugin se comunica com o serviço:**

* Quando você clica em "Testar agora" na tela de configurações (verificação de conexão).
* Quando um visitante solicita um PDF que passa pelo proxy (o arquivo é enviado para
  anonimização e o visitante é redirecionado para a versão tratada).

**Quais dados são enviados, e para onde:**

* O **conteúdo do arquivo PDF**, o **nome do arquivo** e o **hash MD5** do conteúdo são
  enviados para os servidores da MavenDoc — `https://mavendoc.maven.com.br` (produção) ou
  `https://hlg.maven.com.br` (homologação), conforme o ambiente escolhido — para gerar a
  versão anonimizada.
* A sua **API KEY** é enviada no cabeçalho da requisição apenas para autenticação.
* Nada é enviado enquanto o plugin não estiver ativo e configurado com uma API KEY.

Ao usar este plugin você concorda com os termos e a política de privacidade do serviço:

* Termos de Uso: https://maven.com.br/termos-de-uso/
* Aviso de Privacidade: https://maven.com.br/aviso-de-privacidade/

== Installation ==

1. Envie a pasta `mavendoc-proxy` para `/wp-content/plugins/`, **ou** instale
   o `.zip` em *Plugins → Adicionar novo → Enviar plugin*.
2. Ative o plugin em *Plugins*.
3. Vá em *Configurações → MavenDoc Proxy*.
4. Cole a API KEY, escolha o ambiente e salve.
5. (Opcional, recomendado em Apache/Nginx) Adicione a regra de bloqueio de
   acesso direto descrita no manual, para impedir que alguém baixe o PDF
   original pela URL direta.

== Frequently Asked Questions ==

= Preciso saber programar? =
Não. Basta instalar, colar a API KEY e escolher o ambiente.

= O visitante consegue ver minha API KEY? =
Não. As chamadas que usam a API KEY rodam no servidor. A tela pública usa só
um identificador e uma chave de segurança temporária (salt).

= E se alguém acessar a URL direta do PDF? =
A reescrita de links cobre a navegação normal. Para bloquear também o acesso
direto, adicione a regra de servidor (`.htaccess`/Nginx) descrita no manual.

== Changelog ==

= 1.0.0 =
* Versão inicial.
