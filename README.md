# MavenDoc Proxy

Transparent **PDF anonymization proxy**. It intercepts every `.pdf` served by a
website and routes it through the MavenDoc service — which anonymizes the
document — **before** delivering it to the public. No coding required: install a
component, set your **API key** and **environment**, and you're done.

> Drop‑in components for the most common stacks, each with a copy‑and‑paste
> manual written for non‑technical users.

## Components

| Platform            | Folder            | Manual                                  |
|---------------------|-------------------|-----------------------------------------|
| WordPress (plugin)  | `wordpress/`      | [MANUAL-WORDPRESS.md](wordpress/MANUAL-WORDPRESS.md) |
| Apache HTTP Server  | `apache/`         | [MANUAL-APACHE.md](apache/MANUAL-APACHE.md)         |
| Nginx               | `nginx/`          | [MANUAL-NGINX.md](nginx/MANUAL-NGINX.md)            |
| Varnish Cache       | `varnish/`        | [MANUAL-VARNISH.md](varnish/MANUAL-VARNISH.md)      |
| Tomcat 9 (Java)     | `tomcat9/`        | [MANUAL-TOMCAT9.md](tomcat9/MANUAL-TOMCAT9.md)      |
| Cloudflare (Worker) | `cloudflare/`     | [MANUAL-CLOUDFLARE.md](cloudflare/MANUAL-CLOUDFLARE.md) |

Apache, Nginx and Varnish share a universal PHP handler (`shared-handler/`).
WordPress, Tomcat and Cloudflare have native orchestration (PHP, Java, and edge
JavaScript, respectively).

## Quick start

1. Pick the component for your platform and follow its manual.
2. Configure your **MavenDoc API key** and the **environment** (production or
   staging). The API key stays on the server — it is never exposed to visitors.
3. That's it: every `.pdf` is now anonymized automatically before it reaches
   the public.

## How it works

1. The component reads the requested PDF and computes its **MD5**.
2. It calls `checkFile?hash=md5` (server‑side, with the API key).
3. If the document is already processed → the browser is redirected to the
   anonymized PDF (`downloadFile`).
4. Otherwise it uploads the file (`uploadBase64`), receives a job id, and sends
   the visitor to a `wait` page that delivers the anonymized PDF once it's ready.

Public pages (`wait` / `downloadFile`) never carry the API key; they are
protected by a per‑document `uuid` + `salt`. The exact request contract is in
[docs/CONTRATO-API.md](docs/CONTRATO-API.md).

## External service & privacy

These components send the PDF content, its filename and its MD5 hash to the
MavenDoc anonymization service to produce the redacted version; the API key is
sent only for authentication. Nothing is sent until a component is installed and
configured with an API key. By using them you agree to MavenDoc's Terms of Use
and Privacy Notice (see the WordPress `readme.txt` for the links).

## Fail‑closed by default

If the service is unavailable, components do **not** serve the original file
(`failure_mode = closed`), preventing accidental leaks of non‑anonymized PDFs.

## Repository layout

```
wordpress/        WordPress plugin (PHP) + manual
shared-handler/   Universal PHP handler (Apache/Nginx/Varnish)
tomcat9/          Servlet Filter (Java, no external deps)
cloudflare/       Worker (JavaScript, pure‑JS MD5)
apache/ nginx/ varnish/   Server configs + manuals
docs/             API contract
```

## Contributing

Issues and pull requests are welcome. The API constants (path prefix, auth
header, hosts) live at the top of each component file — adjust them there if your
deployment differs. Keep code comments in English and the end‑user manuals in
Portuguese (copy‑and‑paste friendly).

## License

[GPL-2.0-or-later](LICENSE).
