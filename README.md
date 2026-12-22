# Galimany Search for Agents

![WordPress](https://img.shields.io/badge/WordPress-6.2%20--%206.8-21759b?logo=wordpress&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-7.4%20--%208.4-777bb4?logo=php&logoColor=white)
![Version](https://img.shields.io/badge/Version-1.2.0-success)
![License](https://img.shields.io/badge/License-GPL--2.0--or--later-blue)
![Website](https://img.shields.io/badge/Website-meridianset.com-0f172a)

[English](#english) · [Español](#español)

![Galimany Search for Agents — Admin Dashboard](docs/search-for-agents-panel.png)
*Settings dashboard ("Search for Agents") — local lexical index, `/.well-known/search` & REST endpoints, AI query analytics, and live Markdown output for any WordPress domain.*

---

## English

**Galimany Search for Agents** is a lightweight, zero-API WordPress plugin that turns **any public WordPress site** into a fast local search engine for AI agents and automated tools. It indexes your published posts and pages (including Elementor text widgets) into a local table and serves ranked source excerpts in **Markdown** or **JSON** via `/.well-known/search` and the WordPress REST API — with no Cloudflare dependency, no API keys, no embeddings costs, and no third-party data sharing.

It does not modify your `llms.txt`, `robots.txt`, Schema, caching, CSS, or frontend design.

> **Note:** Exposing a local search endpoint improves machine accessibility and content retrieval, without guaranteeing that external AI assistants will discover, query, or cite it. Always review exclusions if your site contains restricted content.

### Key Features

- **Universal Local Lexical Index**
  - Builds and maintains a local MySQL index (`msas_index`) via WP-Cron batches of 40 posts, incremental updates on save/meta change, and a daily review cycle.
  - Extracts clean text from post excerpts, content, and Elementor text widgets (`heading`, `text-editor`, `accordion`, `tabs`, `icon-list`, `call-to-action`, etc.) while stripping shortcodes, scripts, styles, forms, hidden DOM nodes (`display:none`, `visibility:hidden`, `aria-hidden="true"`), and non-content markup.
  - Overlapping chunk retrieval with relevance scoring and built-in **multilingual synonym expansion (`ES` / `CA` / `EN`)**.
  - Optional manual references for public HTTPS pages hosted on subdomains of the same domain (up to 100 entries).
- **Standard Discovery & Search Endpoints**
  - Serves `/.well-known/search` (Markdown by default, JSON on request), `/.well-known/agent-search` (JSON discovery metadata), and REST fallbacks under `/wp-json/agent-search/v1/`.
  - Supports HTTP `GET`, `HEAD`, and `QUERY` methods (plain-text body or JSON `{"q": "..."}`) with `Accept` header content negotiation.
  - Adds `<meta name="agent:*">` discovery tags (`agent:instructions`, `agent:endpoint`, `agent:method`, `agent:documentation`) in `<head>` for eligible public pages.
- **Privacy & Safety by Design**
  - Automatically excludes drafts, private posts, password-protected content, children of private/password ancestors, non-public sites (`blog_public = 0`), and individual `noindex` directives from **Yoast SEO**, **Rank Math**, and **SEOPress**.
  - Approximate per-IP rate limiting using temporary HMAC-hashed transients (`10–600` requests/minute) without storing raw IPs.
  - Strict Markdown escaping on output, `DOMDocument` parsing with `LIBXML_NONET`, prepared SQL queries, nonce/capability checks in admin, and `uninstall.php` cleanup (drops tables, options, and cron hooks).
- **Built-in Privacy-First AI Query Analytics**
  - Dedicated dashboard (**Settings > Estadísticas agentes IA**) with 7 / 30 / 90-day totals, 12-month trend chart, declared AI clients (`ChatGPT-User`, `OAI-SearchBot`, `GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, etc.), top intent categories, endpoints used, zero-result queries, and separated admin self-tests.
  - Raw query text logging is **disabled by default**; when enabled, heuristic redaction masks emails, URLs, phone numbers, and ID patterns (retention: 30 days / ~5,000 rows; aggregates: 400 days).

### Endpoints

| Endpoint | Default Format | Purpose |
| :--- | :---: | :--- |
| `GET /.well-known/search?q={query}` | Markdown | Short search endpoint (`&format=json` for JSON, `&limit=1..10`) |
| `GET /.well-known/agent-search` | JSON | Machine-readable discovery and API specification |
| `GET /wp-json/agent-search/v1/search?q={query}` | JSON | REST API search endpoint (`&format=markdown` for Markdown) |
| `GET /wp-json/agent-search/v1/discovery` | JSON | REST API discovery metadata |

*Also accepts HTTP `QUERY` with a `text/plain` body or JSON `{"q": "your query"}` when allowed by the web server.*

### Developer Hooks

| Filter | Purpose |
| :--- | :--- |
| `msas_indexable_post` | Control whether a specific `WP_Post` should be indexed (`bool $indexable, WP_Post $post`). |
| `msas_synonym_groups` | Customize or extend the multilingual synonym group strings (`array $groups`). |
| `msas_analytics_topics` | Customize the intent category regex map used by AI query analytics (`array $topics`). |

### Installation

1. Upload the `galimany-search-for-agents` folder to `wp-content/plugins/` (or install the release ZIP via **Plugins > Add New > Upload Plugin**).
2. Activate **Galimany Search for Agents**.
3. Open **Settings > Search for Agents** and click **Procesar siguiente lote** to kick off indexing (WP-Cron continues automatically).
4. Review excluded post IDs and optional subdomain references, then test the search endpoint from the admin panel.
   - *Tip:* If your server (Plesk/Apache/Nginx) blocks `/.well-known/search`, uncheck the short route option and use the REST endpoint instead. Do not alter ACME rules.
5. Clear your WordPress page cache so `<meta name="agent:*">` tags appear in the HTML.

### Requirements

- **WordPress:** 6.2 or higher (tested up to 6.8)
- **PHP:** 7.4 or higher (compatible with PHP 8.1 – 8.4)
- **WP-Cron:** Recommended for automatic batch indexing and daily maintenance

### Official Website & Support

For documentation, updates, and WordPress / AI consulting, visit **[meridianset.com](https://meridianset.com)**.

### License

This project is licensed under the **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)** — see the [`LICENSE`](LICENSE) file for details.

---

## Español

**Galimany Search for Agents** es un plugin ligero y sin APIs externas para WordPress que convierte **cualquier web pública** en un buscador local rápido para agentes de IA y herramientas automatizadas. Indexa tus entradas y páginas publicadas (incluyendo widgets textuales de Elementor) en una tabla propia y devuelve fragmentos relevantes en **Markdown** o **JSON** a través de `/.well-known/search` y la API REST de WordPress — sin Cloudflare, sin API keys, sin costes de tokens ni envío de datos a terceros.

No modifica `llms.txt`, `robots.txt`, Schema, caché, CSS ni el diseño del frontal.

> **Aviso:** Publicar un endpoint local de búsqueda mejora el acceso y la recuperación de contenido por parte de máquinas, pero no garantiza que asistentes externos lo descubran, consulten o citen. Revisa siempre las exclusiones si tu sitio tiene contenido restringido.

### Características principales

- **Índice léxico local universal:** mantiene la tabla `msas_index` en segundo plano mediante lotes de 40 registros por WP-Cron, actualización al guardar contenido/metadatos y repaso diario. Extrae texto limpio de entradas, páginas y widgets textuales de Elementor omitiendo shortcodes, scripts, formularios y nodos ocultos.
- **Fragmentos solapados y sinónimos ES/CA/EN:** ordena resultados por relevancia léxica sobre fragmentos solapados e incluye expansión de sinónimos en castellano, catalán e inglés extensible con `msas_synonym_groups`.
- **Descubrimiento y API estándar:** publica `/.well-known/search` (Markdown por defecto), `/.well-known/agent-search`, rutas REST bajo `/wp-json/agent-search/v1/`, soporte para `GET`, `HEAD` y `QUERY`, negociación por `Accept` y etiquetas `<meta name="agent:*">` en el `<head>`.
- **Privacidad y seguridad por diseño:** excluye borradores, páginas privadas, protegidas por contraseña, descendientes de ancestros privados, sitios en `noindex` global y marcas `noindex` individuales de **Yoast SEO**, **Rank Math** y **SEOPress**. Incluye limitación de frecuencia aproximada por IP con hash HMAC temporal y desinstalación limpia (`uninstall.php`).
- **Analítica local de consultas IA (privacy-first):** panel en **Ajustes > Estadísticas agentes IA** con métricas de 7/30/90 días, evolución mensual (12 meses), agentes declarados por `User-Agent`, categorías más consultadas, endpoints usados, consultas sin resultados y pruebas separadas. El historial de texto está **desactivado por defecto** y aplica enmascarado heurístico de correos, URLs, teléfonos e identificadores.

### Endpoints

| Endpoint | Formato por defecto | Función |
| :--- | :---: | :--- |
| `GET /.well-known/search?q={consulta}` | Markdown | Ruta corta de búsqueda (`&format=json` para JSON, `&limit=1..10`) |
| `GET /.well-known/agent-search` | JSON | Documentación y descubrimiento legible por máquina |
| `GET /wp-json/agent-search/v1/search?q={consulta}` | JSON | Búsqueda por API REST (`&format=markdown` para Markdown) |
| `GET /wp-json/agent-search/v1/discovery` | JSON | Metadatos de descubrimiento vía API REST |

### Hooks para desarrolladores

| Filtro | Propósito |
| :--- | :--- |
| `msas_indexable_post` | Decide si un `WP_Post` concreto debe indexarse (`bool $indexable, WP_Post $post`). |
| `msas_synonym_groups` | Personaliza o amplía los grupos de sinónimos multilingües (`array $groups`). |
| `msas_analytics_topics` | Personaliza el mapa regex de categorías en las estadísticas (`array $topics`). |

### Instalación

1. Sube la carpeta `galimany-search-for-agents` a `wp-content/plugins/` (o instala el ZIP desde **Plugins > Añadir nuevo > Subir plugin**).
2. Activa **Galimany Search for Agents**.
3. Abre **Ajustes > Search for Agents** y pulsa **Procesar siguiente lote** (WP-Cron continúa el índice automáticamente).
4. Revisa exclusiones y referencias opcionales de subdominios, y prueba las búsquedas desde el panel.
   - *Nota:* Si Plesk, Apache o Nginx bloquean `/.well-known/search`, desmarca la ruta corta y utiliza REST. No modifiques las reglas de ACME.
5. Vacía la caché de WordPress para que aparezcan las etiquetas `agent:*` en el HTML.

### Web oficial y soporte

Para soporte, actualizaciones y consultoría WordPress / IA, visita **[meridianset.com](https://meridianset.com)**.

### Licencia

Este proyecto se distribuye bajo la licencia **GNU General Public License v2.0 or later (`GPL-2.0-or-later`)**. Consulta el archivo [`LICENSE`](LICENSE) para más detalles.

---

**Francesc Galimany** · [meridianset.com](https://meridianset.com) · 657 833 081
