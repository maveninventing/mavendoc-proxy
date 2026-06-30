package com.maven.mavendoc;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.io.PrintWriter;
import java.net.HttpURLConnection;
import java.net.URI;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.security.MessageDigest;
import java.util.Base64;
import java.util.HashMap;
import java.util.Map;
import java.util.concurrent.ConcurrentHashMap;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

import javax.crypto.Mac;
import javax.crypto.spec.SecretKeySpec;
import javax.servlet.Filter;
import javax.servlet.FilterChain;
import javax.servlet.FilterConfig;
import javax.servlet.ServletException;
import javax.servlet.ServletRequest;
import javax.servlet.ServletResponse;
import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpServletResponse;

/**
 * MavenDoc Proxy — Servlet Filter (Tomcat 9 / javax.servlet).
 *
 * Intercepta todo pedido a um arquivo .pdf e executa o fluxo:
 *   md5 -> checkFile -> uploadBase64 -> redirect (wait/downloadFile).
 *
 * Assim, todo PDF servido pela aplicação passa pelo MavenDoc (anonimização)
 * antes de chegar ao usuário.
 *
 * Configuração: via parâmetros no web.xml (veja web.xml.snippet).
 *
 * Sem dependências externas: usa apenas a API padrão do Java + Servlet API.
 *
 * @author Maven
 */
public class MavenDocProxyFilter implements Filter {

    /* ------------------------------------------------------------------ */
    /*  CONSTANTES DA API  (ajuste se o seu serviço usar nomes diferentes) */
    /* ------------------------------------------------------------------ */

    private static final String PATH_PREFIX = "/mavendoc-proxy";
    private static final String AUTH_HEADER = "X-MavenDoc-ApiKey";
    private static final String HOST_PROD   = "https://mavendoc.maven.com.br";
    private static final String HOST_HLG    = "https://hlg.maven.com.br";

    /* ------------------------------------------------------------------ */

    private String apiKey      = "";
    private String baseUrl     = HOST_PROD;
    private String[] exceptions = new String[0];
    private String failureMode = "closed";   // "closed" (seguro) ou "open"
    private String saltSecret  = "";
    private long   cacheTtlMs  = 43200L * 1000L;

    /** Cache em memória: md5 -> (uuid, salt) + carimbo de tempo. */
    private final Map<String, CacheEntry> cache = new ConcurrentHashMap<>();

    @Override
    public void init(FilterConfig cfg) {
        String v;

        v = cfg.getInitParameter("apiKey");
        if (v != null) { this.apiKey = v.trim(); }

        v = cfg.getInitParameter("environment");
        if (v != null && v.trim().equalsIgnoreCase("hlg")) {
            this.baseUrl = HOST_HLG;
        } else {
            this.baseUrl = HOST_PROD;
        }

        v = cfg.getInitParameter("exceptions");
        if (v != null && !v.trim().isEmpty()) {
            String[] parts = v.split(",");
            for (int i = 0; i < parts.length; i++) {
                parts[i] = parts[i].trim();
            }
            this.exceptions = parts;
        }

        v = cfg.getInitParameter("failureMode");
        if (v != null && v.trim().equalsIgnoreCase("open")) {
            this.failureMode = "open";
        }

        v = cfg.getInitParameter("saltSecret");
        if (v != null) { this.saltSecret = v.trim(); }

        v = cfg.getInitParameter("cacheTtlSeconds");
        if (v != null) {
            try { this.cacheTtlMs = Long.parseLong(v.trim()) * 1000L; }
            catch (NumberFormatException ignored) { /* mantém padrão */ }
        }
    }

    @Override
    public void doFilter(ServletRequest req, ServletResponse resp, FilterChain chain)
            throws IOException, ServletException {

        HttpServletRequest request   = (HttpServletRequest) req;
        HttpServletResponse response = (HttpServletResponse) resp;

        String uri = request.getRequestURI();

        // Só agimos sobre .pdf (case-insensitive). O resto segue normal.
        if (uri == null || !uri.toLowerCase().endsWith(".pdf")) {
            chain.doFilter(req, resp);
            return;
        }

        // Caminho relativo ao contexto (remove /contexto do início).
        String ctx = request.getContextPath();
        String rel = (ctx != null && !ctx.isEmpty() && uri.startsWith(ctx))
                ? uri.substring(ctx.length()) : uri;

        // Exceções: entrega normal (sem anonimizar).
        for (String ex : exceptions) {
            if (!ex.isEmpty() && rel.contains(ex)) {
                chain.doFilter(req, resp);
                return;
            }
        }

        // Localiza o arquivo no disco.
        String realPath = request.getServletContext().getRealPath(rel);
        if (realPath == null) {
            chain.doFilter(req, resp); // não dá para ler do disco; segue normal
            return;
        }
        Path file = Paths.get(realPath);
        if (!Files.isReadable(file)) {
            chain.doFilter(req, resp); // arquivo não existe; deixa o Tomcat tratar
            return;
        }

        byte[] content;
        try {
            content = Files.readAllBytes(file);
        } catch (IOException e) {
            handleFailure(response, null, null);
            return;
        }

        String filename = file.getFileName().toString();
        String hash     = md5Hex(content);

        // Cache.
        CacheEntry cached = cacheGet(hash);
        if (cached != null) {
            redirect(response, downloadUrl(cached.uuid, cached.salt));
            return;
        }

        // checkFile.
        String checkJson = httpJson("GET", baseUrl + PATH_PREFIX
                + "/checkFile?hash=" + enc(hash), null, true);
        if (checkJson == null) {
            handleFailure(response, content, filename);
            return;
        }

        if (jsonBool(checkJson, "exists")) {
            String uuid = jsonString(checkJson, "uuid");
            if (uuid != null && !uuid.isEmpty()) {
                String salt = resolveSalt(uuid, checkJson);
                cachePut(hash, uuid, salt);
                redirect(response, downloadUrl(uuid, salt));
                return;
            }
        }

        // Não existe -> uploadBase64.
        String body = "{\"filename\":\"" + jsonEscape(filename) + "\","
                + "\"hash\":\"" + jsonEscape(hash) + "\","
                + "\"data\":\"" + Base64.getEncoder().encodeToString(content) + "\"}";

        String uploadJson = httpJson("POST", baseUrl + PATH_PREFIX
                + "/uploadBase64", body, true);
        if (uploadJson == null) {
            handleFailure(response, content, filename);
            return;
        }

        String uuid = jsonString(uploadJson, "uuid");
        if (uuid == null || uuid.isEmpty()) {
            handleFailure(response, content, filename);
            return;
        }
        String salt = resolveSalt(uuid, uploadJson);

        // Em processamento: a tela "wait" leva ao download quando ficar pronto.
        redirect(response, waitUrl(uuid, salt));
    }

    @Override
    public void destroy() {
        cache.clear();
    }

    /* ====================================================================== */
    /*  HTTP                                                                  */
    /* ====================================================================== */

    /**
     * Executa uma requisição HTTP e devolve o corpo (ou null em erro).
     *
     * @param method  GET ou POST.
     * @param urlStr  URL completa.
     * @param body    Corpo JSON (ou null).
     * @param withKey Se true, envia a API KEY no cabeçalho.
     * @return corpo da resposta ou null.
     */
    private String httpJson(String method, String urlStr, String body, boolean withKey) {
        HttpURLConnection conn = null;
        try {
            URL url = URI.create(urlStr).toURL();
            conn = (HttpURLConnection) url.openConnection();
            conn.setRequestMethod(method);
            conn.setRequestProperty("Accept", "application/json");
            if (withKey) {
                conn.setRequestProperty(AUTH_HEADER, apiKey);
            }
            conn.setConnectTimeout(10000);
            conn.setReadTimeout("POST".equals(method) ? 60000 : 20000);

            if (body != null) {
                conn.setDoOutput(true);
                conn.setRequestProperty("Content-Type", "application/json");
                byte[] out = body.getBytes(StandardCharsets.UTF_8);
                try (OutputStream os = conn.getOutputStream()) {
                    os.write(out);
                }
            }

            int code = conn.getResponseCode();
            if (code < 200 || code >= 300) {
                return null;
            }
            try (InputStream is = conn.getInputStream()) {
                return readAll(is);
            }
        } catch (IOException e) {
            return null;
        } finally {
            if (conn != null) {
                conn.disconnect();
            }
        }
    }

    private static String readAll(InputStream is) throws IOException {
        ByteArrayOutputStream buf = new ByteArrayOutputStream();
        byte[] tmp = new byte[8192];
        int n;
        while ((n = is.read(tmp)) != -1) {
            buf.write(tmp, 0, n);
        }
        return new String(buf.toByteArray(), StandardCharsets.UTF_8);
    }

    /* ====================================================================== */
    /*  URLs                                                                  */
    /* ====================================================================== */

    private String downloadUrl(String uuid, String salt) {
        return baseUrl + PATH_PREFIX + "/downloadFile?id=" + enc(uuid) + "&salt=" + enc(salt);
    }

    private String waitUrl(String uuid, String salt) {
        return baseUrl + PATH_PREFIX + "/wait?id=" + enc(uuid) + "&salt=" + enc(salt);
    }

    /** Resolve o salt: campo na resposta -> HMAC-SHA256(uuid, saltSecret). */
    private String resolveSalt(String uuid, String json) {
        String s = jsonString(json, "salt");
        if (s != null && !s.isEmpty()) {
            return s;
        }
        if (!saltSecret.isEmpty()) {
            return hmacSha256Hex(uuid, saltSecret);
        }
        return "";
    }

    /* ====================================================================== */
    /*  Cache                                                                 */
    /* ====================================================================== */

    private CacheEntry cacheGet(String hash) {
        CacheEntry e = cache.get(hash);
        if (e == null) {
            return null;
        }
        if (System.currentTimeMillis() - e.createdAt > cacheTtlMs) {
            cache.remove(hash);
            return null;
        }
        return e;
    }

    private void cachePut(String hash, String uuid, String salt) {
        cache.put(hash, new CacheEntry(uuid, salt, System.currentTimeMillis()));
    }

    private static final class CacheEntry {
        final String uuid;
        final String salt;
        final long createdAt;

        CacheEntry(String uuid, String salt, long createdAt) {
            this.uuid = uuid;
            this.salt = salt;
            this.createdAt = createdAt;
        }
    }

    /* ====================================================================== */
    /*  Saídas                                                                */
    /* ====================================================================== */

    private void redirect(HttpServletResponse response, String url) throws IOException {
        response.setHeader("Cache-Control", "no-store, no-cache, must-revalidate");
        response.setStatus(HttpServletResponse.SC_FOUND); // 302
        response.setHeader("Location", url);
    }

    /**
     * Decide o que fazer quando o MavenDoc falha.
     * closed (padrão): mostra "indisponível". open: entrega o original.
     */
    private void handleFailure(HttpServletResponse response, byte[] content, String filename)
            throws IOException {
        if ("open".equals(failureMode) && content != null) {
            response.setContentType("application/pdf");
            response.setContentLength(content.length);
            response.setHeader("Content-Disposition",
                    "inline; filename=\"" + (filename == null ? "documento.pdf" : filename) + "\"");
            try (OutputStream os = response.getOutputStream()) {
                os.write(content);
            }
            return;
        }
        fail(response);
    }

    private void fail(HttpServletResponse response) throws IOException {
        response.setStatus(503);
        response.setHeader("Cache-Control", "no-store");
        response.setContentType("text/html; charset=utf-8");
        try (PrintWriter w = response.getWriter()) {
            w.print("<!doctype html><meta charset=\"utf-8\"><title>MavenDoc</title>"
                    + "<div style=\"font-family:system-ui,Arial,sans-serif;max-width:520px;"
                    + "margin:80px auto;text-align:center\">"
                    + "<h2 style=\"color:#0b3d91\">MavenDoc</h2>"
                    + "<p>O servi&ccedil;o de anonimiza&ccedil;&atilde;o est&aacute; indispon&iacute;vel. "
                    + "Tente novamente em instantes.</p></div>");
        }
    }

    /* ====================================================================== */
    /*  Utilitários                                                           */
    /* ====================================================================== */

    private static String enc(String s) {
        try {
            return URLEncoder.encode(s, "UTF-8");
        } catch (Exception e) {
            return s;
        }
    }

    private static String md5Hex(byte[] data) {
        try {
            MessageDigest md = MessageDigest.getInstance("MD5");
            return toHex(md.digest(data));
        } catch (Exception e) {
            throw new RuntimeException("MD5 indisponível", e);
        }
    }

    private static String hmacSha256Hex(String message, String secret) {
        try {
            Mac mac = Mac.getInstance("HmacSHA256");
            mac.init(new SecretKeySpec(secret.getBytes(StandardCharsets.UTF_8), "HmacSHA256"));
            return toHex(mac.doFinal(message.getBytes(StandardCharsets.UTF_8)));
        } catch (Exception e) {
            return "";
        }
    }

    private static String toHex(byte[] bytes) {
        StringBuilder sb = new StringBuilder(bytes.length * 2);
        for (byte b : bytes) {
            sb.append(Character.forDigit((b >> 4) & 0xF, 16));
            sb.append(Character.forDigit(b & 0xF, 16));
        }
        return sb.toString();
    }

    /* --- mini extrator de JSON plano (campos simples: exists/uuid/salt) --- */

    private static String jsonString(String json, String key) {
        Matcher m = Pattern.compile("\"" + Pattern.quote(key) + "\"\\s*:\\s*\"([^\"]*)\"")
                .matcher(json);
        return m.find() ? m.group(1) : null;
    }

    private static boolean jsonBool(String json, String key) {
        Matcher m = Pattern.compile("\"" + Pattern.quote(key) + "\"\\s*:\\s*(true|false)")
                .matcher(json);
        return m.find() && "true".equals(m.group(1));
    }

    private static String jsonEscape(String s) {
        return s.replace("\\", "\\\\").replace("\"", "\\\"");
    }
}
