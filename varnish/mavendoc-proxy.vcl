vcl 4.1;

# =====================================================================
#  MavenDoc Proxy — configuração para Varnish (VCL 4.1)
# ---------------------------------------------------------------------
#  O que isto faz:
#  O Varnish fica na frente do seu servidor web. Quando chega um pedido
#  de arquivo .pdf, em vez de entregar (ou servir do cache) o arquivo
#  original, o Varnish manda o pedido para o handler "mavendoc-proxy.php"
#  no servidor de origem, que anonimiza e redireciona o usuário.
#
#  PRÉ-REQUISITOS:
#   - O handler "mavendoc-proxy.php" + "config.php" instalados no
#     servidor de ORIGEM (Apache ou Nginx com PHP). Veja o
#     varnish/MANUAL-VARNISH.md (Passo 1).
#   - O backend abaixo apontando para esse servidor de origem.
#
#  COMO USAR:
#   - Se você já tem um arquivo VCL, copie APENAS o bloco "if" de dentro
#     do sub vcl_recv para o seu vcl_recv. Não duplique o backend.
#   - Se não tem, use este arquivo como base e ajuste o backend.
# =====================================================================

# Servidor de origem (ajuste host e porta para o seu servidor web).
backend default {
    .host = "127.0.0.1";
    .port = "8080";
}

sub vcl_recv {

    # ----- INÍCIO do bloco MavenDoc (copiar para o seu vcl_recv) -----
    if (req.url ~ "(?i)\.pdf(\?.*)?$") {
        # Repassa o caminho original (sem querystring) para o handler.
        set req.url = "/mavendoc-proxy.php?mavendoc_src=" + regsub(req.url, "\?.*$", "");
        # Nunca servir do cache: cada pedido precisa passar pelo fluxo.
        return (pass);
    }
    # ------------------------ FIM do bloco ---------------------------

}

# Garante que a resposta do handler (redirecionamento 302) não seja
# guardada em cache, mesmo que algum cabeçalho diga o contrário.
sub vcl_backend_response {
    if (bereq.url ~ "^/mavendoc-proxy\.php") {
        set beresp.uncacheable = true;
        set beresp.ttl = 0s;
    }
}
