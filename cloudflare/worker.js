/**
 * MavenDoc Proxy — Cloudflare Worker.
 *
 * Roda na borda (edge) da Cloudflare. Intercepta os pedidos de arquivos .pdf,
 * envia o arquivo para o MavenDoc e redireciona o usuário para a versão
 * anonimizada. Fluxo:  md5 -> checkFile -> uploadBase64 -> redirect.
 *
 * Configuração por variáveis de ambiente (veja wrangler.toml e o manual):
 *   API_KEY       (SECRET)  — chave secreta do MavenDoc.
 *   ENVIRONMENT   (var)     — "prod" (padrão) ou "hlg".
 *   FAILURE_MODE  (var)     — "closed" (padrão, seguro) ou "open".
 *   EXCEPTIONS    (var)     — caminhos sem anonimizar, separados por vírgula.
 *   SALT_SECRET   (var)     — opcional; só se o serviço NÃO devolve o salt.
 */

/* ---------------------------------------------------------------------- */
/*  CONSTANTES DA API  (ajuste se o seu serviço usar nomes diferentes)    */
/* ---------------------------------------------------------------------- */

const PATH_PREFIX = "/mavendoc-proxy";
const AUTH_HEADER = "X-MavenDoc-ApiKey";
const HOST_PROD = "https://mavendoc.maven.com.br";
const HOST_HLG = "https://hlg.maven.com.br";

/* ---------------------------------------------------------------------- */

export default {
  async fetch(request, env) {
    const url = new URL(request.url);
    const path = url.pathname;

    // Só agimos sobre .pdf. O resto segue normal (vai para a origem).
    if (!/\.pdf$/i.test(path)) {
      return fetch(request);
    }

    // Exceções: entrega normal (sem anonimizar).
    const exceptions = (env.EXCEPTIONS || "")
      .split(",")
      .map((s) => s.trim())
      .filter(Boolean);
    for (const ex of exceptions) {
      if (path.includes(ex)) {
        return fetch(request);
      }
    }

    const base = env.ENVIRONMENT === "hlg" ? HOST_HLG : HOST_PROD;
    const failureMode = env.FAILURE_MODE === "open" ? "open" : "closed";

    // Busca o PDF original na origem.
    let originResp;
    try {
      originResp = await fetch(request);
    } catch (e) {
      return failPage();
    }
    if (!originResp.ok) {
      return originResp; // 404 etc. seguem como vieram
    }

    const bytes = new Uint8Array(await originResp.arrayBuffer());
    const hash = md5(bytes);
    const filename = path.split("/").pop() || "documento.pdf";

    // checkFile (usa API KEY).
    let check;
    try {
      check = await apiJson(
        "GET",
        base + PATH_PREFIX + "/checkFile?hash=" + encodeURIComponent(hash),
        null,
        env
      );
    } catch (e) {
      return handleFailure(failureMode, bytes, filename);
    }

    if (check && check.exists && check.uuid) {
      const salt = await resolveSalt(check.uuid, check, env);
      return redirect(downloadUrl(base, check.uuid, salt));
    }

    // Não existe -> uploadBase64 (usa API KEY).
    let upload;
    try {
      const body = JSON.stringify({ filename, hash, data: toBase64(bytes) });
      upload = await apiJson(
        "POST",
        base + PATH_PREFIX + "/uploadBase64",
        body,
        env
      );
    } catch (e) {
      return handleFailure(failureMode, bytes, filename);
    }

    if (!upload || !upload.uuid) {
      return handleFailure(failureMode, bytes, filename);
    }

    const salt = await resolveSalt(upload.uuid, upload, env);
    // Em processamento: a tela "wait" leva ao download quando ficar pronto.
    return redirect(waitUrl(base, upload.uuid, salt));
  },
};

/* ====================================================================== */
/*  HTTP                                                                  */
/* ====================================================================== */

async function apiJson(method, urlStr, body, env) {
  const headers = { Accept: "application/json", [AUTH_HEADER]: env.API_KEY || "" };
  const init = { method, headers };
  if (body !== null) {
    headers["Content-Type"] = "application/json";
    init.body = body;
  }
  const resp = await fetch(urlStr, init);
  if (!resp.ok) {
    throw new Error("HTTP " + resp.status);
  }
  return await resp.json();
}

/* ====================================================================== */
/*  URLs                                                                  */
/* ====================================================================== */

function downloadUrl(base, uuid, salt) {
  return (
    base + PATH_PREFIX + "/downloadFile?id=" +
    encodeURIComponent(uuid) + "&salt=" + encodeURIComponent(salt)
  );
}

function waitUrl(base, uuid, salt) {
  return (
    base + PATH_PREFIX + "/wait?id=" +
    encodeURIComponent(uuid) + "&salt=" + encodeURIComponent(salt)
  );
}

async function resolveSalt(uuid, response, env) {
  if (response && response.salt) {
    return String(response.salt);
  }
  if (env.SALT_SECRET) {
    return await hmacSha256Hex(uuid, env.SALT_SECRET);
  }
  return "";
}

/* ====================================================================== */
/*  Saídas                                                                */
/* ====================================================================== */

function redirect(url) {
  return new Response(null, {
    status: 302,
    headers: { Location: url, "Cache-Control": "no-store, no-cache, must-revalidate" },
  });
}

function handleFailure(failureMode, bytes, filename) {
  if (failureMode === "open") {
    return new Response(bytes, {
      status: 200,
      headers: {
        "Content-Type": "application/pdf",
        "Content-Disposition": 'inline; filename="' + filename + '"',
      },
    });
  }
  return failPage();
}

function failPage() {
  const html =
    '<!doctype html><meta charset="utf-8"><title>MavenDoc</title>' +
    '<div style="font-family:system-ui,Arial,sans-serif;max-width:520px;margin:80px auto;text-align:center">' +
    '<h2 style="color:#0b3d91">MavenDoc</h2>' +
    "<p>O serviço de anonimização está indisponível. Tente novamente em instantes.</p></div>";
  return new Response(html, {
    status: 503,
    headers: { "Content-Type": "text/html; charset=utf-8", "Cache-Control": "no-store" },
  });
}

/* ====================================================================== */
/*  Utilitários                                                           */
/* ====================================================================== */

function toBase64(bytes) {
  let bin = "";
  const chunk = 0x8000;
  for (let i = 0; i < bytes.length; i += chunk) {
    bin += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
  }
  return btoa(bin);
}

async function hmacSha256Hex(message, secret) {
  const enc = new TextEncoder();
  const key = await crypto.subtle.importKey(
    "raw",
    enc.encode(secret),
    { name: "HMAC", hash: "SHA-256" },
    false,
    ["sign"]
  );
  const sig = await crypto.subtle.sign("HMAC", key, enc.encode(message));
  return [...new Uint8Array(sig)].map((b) => b.toString(16).padStart(2, "0")).join("");
}

/**
 * MD5 em JavaScript puro (o WebCrypto não oferece MD5).
 * Recebe um Uint8Array e devolve o hash em hexadecimal.
 * Implementação validada contra vetores de teste conhecidos.
 */
function md5(bytes) {
  function add32(a, b) { return (a + b) & 0xffffffff; }
  function rol(num, cnt) { return (num << cnt) | (num >>> (32 - cnt)); }
  function cmn(q, a, b, x, s, t) {
    a = add32(add32(a, q), add32(x, t));
    return add32(rol(a, s), b);
  }
  function ff(a, b, c, d, x, s, t) { return cmn((b & c) | (~b & d), a, b, x, s, t); }
  function gg(a, b, c, d, x, s, t) { return cmn((b & d) | (c & ~d), a, b, x, s, t); }
  function hh(a, b, c, d, x, s, t) { return cmn(b ^ c ^ d, a, b, x, s, t); }
  function ii(a, b, c, d, x, s, t) { return cmn(c ^ (b | ~d), a, b, x, s, t); }

  const origLen = bytes.length;
  const bitLen = origLen * 8;
  const withPadLen = (((origLen + 8) >> 6) + 1) << 6;
  const padded = new Uint8Array(withPadLen);
  padded.set(bytes);
  padded[origLen] = 0x80;
  const dv = new DataView(padded.buffer);
  dv.setUint32(withPadLen - 8, bitLen >>> 0, true);
  dv.setUint32(withPadLen - 4, Math.floor(bitLen / 0x100000000) >>> 0, true);

  let a = 1732584193, b = -271733879, c = -1732584194, d = 271733878;

  for (let i = 0; i < withPadLen; i += 64) {
    const x = new Int32Array(16);
    for (let j = 0; j < 16; j++) x[j] = dv.getUint32(i + j * 4, true) | 0;
    const olda = a, oldb = b, oldc = c, oldd = d;

    a = ff(a, b, c, d, x[0], 7, -680876936); d = ff(d, a, b, c, x[1], 12, -389564586); c = ff(c, d, a, b, x[2], 17, 606105819); b = ff(b, c, d, a, x[3], 22, -1044525330);
    a = ff(a, b, c, d, x[4], 7, -176418897); d = ff(d, a, b, c, x[5], 12, 1200080426); c = ff(c, d, a, b, x[6], 17, -1473231341); b = ff(b, c, d, a, x[7], 22, -45705983);
    a = ff(a, b, c, d, x[8], 7, 1770035416); d = ff(d, a, b, c, x[9], 12, -1958414417); c = ff(c, d, a, b, x[10], 17, -42063); b = ff(b, c, d, a, x[11], 22, -1990404162);
    a = ff(a, b, c, d, x[12], 7, 1804603682); d = ff(d, a, b, c, x[13], 12, -40341101); c = ff(c, d, a, b, x[14], 17, -1502002290); b = ff(b, c, d, a, x[15], 22, 1236535329);

    a = gg(a, b, c, d, x[1], 5, -165796510); d = gg(d, a, b, c, x[6], 9, -1069501632); c = gg(c, d, a, b, x[11], 14, 643717713); b = gg(b, c, d, a, x[0], 20, -373897302);
    a = gg(a, b, c, d, x[5], 5, -701558691); d = gg(d, a, b, c, x[10], 9, 38016083); c = gg(c, d, a, b, x[15], 14, -660478335); b = gg(b, c, d, a, x[4], 20, -405537848);
    a = gg(a, b, c, d, x[9], 5, 568446438); d = gg(d, a, b, c, x[14], 9, -1019803690); c = gg(c, d, a, b, x[3], 14, -187363961); b = gg(b, c, d, a, x[8], 20, 1163531501);
    a = gg(a, b, c, d, x[13], 5, -1444681467); d = gg(d, a, b, c, x[2], 9, -51403784); c = gg(c, d, a, b, x[7], 14, 1735328473); b = gg(b, c, d, a, x[12], 20, -1926607734);

    a = hh(a, b, c, d, x[5], 4, -378558); d = hh(d, a, b, c, x[8], 11, -2022574463); c = hh(c, d, a, b, x[11], 16, 1839030562); b = hh(b, c, d, a, x[14], 23, -35309556);
    a = hh(a, b, c, d, x[1], 4, -1530992060); d = hh(d, a, b, c, x[4], 11, 1272893353); c = hh(c, d, a, b, x[7], 16, -155497632); b = hh(b, c, d, a, x[10], 23, -1094730640);
    a = hh(a, b, c, d, x[13], 4, 681279174); d = hh(d, a, b, c, x[0], 11, -358537222); c = hh(c, d, a, b, x[3], 16, -722521979); b = hh(b, c, d, a, x[6], 23, 76029189);
    a = hh(a, b, c, d, x[9], 4, -640364487); d = hh(d, a, b, c, x[12], 11, -421815835); c = hh(c, d, a, b, x[15], 16, 530742520); b = hh(b, c, d, a, x[2], 23, -995338651);

    a = ii(a, b, c, d, x[0], 6, -198630844); d = ii(d, a, b, c, x[7], 10, 1126891415); c = ii(c, d, a, b, x[14], 15, -1416354905); b = ii(b, c, d, a, x[5], 21, -57434055);
    a = ii(a, b, c, d, x[12], 6, 1700485571); d = ii(d, a, b, c, x[3], 10, -1894986606); c = ii(c, d, a, b, x[10], 15, -1051523); b = ii(b, c, d, a, x[1], 21, -2054922799);
    a = ii(a, b, c, d, x[8], 6, 1873313359); d = ii(d, a, b, c, x[15], 10, -30611744); c = ii(c, d, a, b, x[6], 15, -1560198380); b = ii(b, c, d, a, x[13], 21, 1309151649);
    a = ii(a, b, c, d, x[4], 6, -145523070); d = ii(d, a, b, c, x[11], 10, -1120210379); c = ii(c, d, a, b, x[2], 15, 718787259); b = ii(b, c, d, a, x[9], 21, -343485551);

    a = add32(a, olda); b = add32(b, oldb); c = add32(c, oldc); d = add32(d, oldd);
  }

  return hexLE(a) + hexLE(b) + hexLE(c) + hexLE(d);
}

function hexLE(n) {
  n = n >>> 0;
  let s = "";
  for (let i = 0; i < 4; i++) {
    s += (((n >>> (i * 8)) & 0xff).toString(16).padStart(2, "0"));
  }
  return s;
}
