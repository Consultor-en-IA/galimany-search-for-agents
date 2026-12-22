=== Galimany Search for Agents ===
Contributors: consultorenia
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Buscador público local para agentes IA con índice propio, fragmentos en Markdown y JSON, sinónimos ES/CA/EN y analítica privacy-first.

== Instalación ==
1. Instala el ZIP desde Plugins > Añadir plugin > Subir plugin. Actívalo.
2. En Ajustes > Search for Agents, pulsa Procesar siguiente lote. WP-Cron continúa el índice automáticamente, o puedes procesar los lotes manualmente. El índice se actualiza al guardar y se revisa diariamente.
3. Revisa las exclusiones y referencias, y prueba la búsqueda desde el panel. Si /.well-known/search devuelve 404 o 403, desmarca la ruta corta, guarda, y usa REST. En Plesk puede ser necesario permitir la ruta en la configuración del servidor; no modifiques las rutas de ACME.
4. Vacía las cachés de página de WordPress si los metadatos de descubrimiento no aparecen en el HTML.

== API ==
GET /.well-known/search?q=tu%20consulta
Markdown por defecto. Añade &format=json para JSON.
GET /.well-known/agent-search para documentación JSON.
GET /wp-json/agent-search/v1/search?q=tu%20consulta
REST devuelve JSON por defecto, o Markdown con &format=markdown.
GET /wp-json/agent-search/v1/discovery
QUERY también admitido por el código, si el servidor permite ese método: body text/plain o JSON {"q":"consulta"}.
Parámetros: q (300 caracteres), limit (1-10), format (json/markdown).
No requiere autenticación. Solo lectura. Metadatos agent:* en el head.

== Alcance ==
Motor extractivo local, ranking léxico, fragmentos solapados y diccionario de sinónimos castellano/catalán/inglés extensible mediante el filtro msas_synonym_groups. No es un modelo de embeddings ni IA generativa. No envía datos a terceros. No genera respuestas ni inventa precios.
Indexa entradas y páginas publicadas; extrae texto almacenado y widgets textuales de Elementor. No ejecuta shortcodes, JS, formularios ni widgets dinámicos. No indexa datos de otros WordPress automáticamente, pero puedes añadir referencias manuales HTTPS de subdominios del mismo dominio desde el panel. No se modifican llms.txt, robots.txt ni Schema.
La exclusión automática contempla estado, contraseña, ancestros privados, visibilidad global y marcas noindex individuales de Rank Math, Yoast y SEOPress. No detecta todos los sistemas de membresía, visibilidad condicional o reglas de noindex globales: añade IDs excluidos o utiliza el filtro msas_indexable_post. Revisa resultados antes de publicar si existen contenidos restringidos. Registra estadísticas agregadas por defecto; texto de consultas opcional. Limitación de frecuencia aproximada por IP (hash temporal); no sustituye un WAF.
El índice y las estadísticas se conservan al desactivar el plugin. La desinstalación los borra junto a sus opciones y tareas programadas.
No se garantiza que agentes externos descubran, consulten o premien este endpoint en sus rankings.

== Referencias técnicas ==
https://developers.cloudflare.com/ai-search/how-to/search-for-agents/
https://developer.wordpress.org/rest-api/extending-the-rest-api/adding-custom-endpoints/
Implementación independiente, no afiliada a Cloudflare.

== Changelog ==

= 1.2.0 =
* Versión universal multidominio: eliminadas las referencias precargadas y las categorías de negocio específicas de un único sitio.
* Rutas estandarizadas: /.well-known/agent-search y /wp-json/agent-search/v1/.
* Nuevos filtros para desarrolladores: msas_synonym_groups y msas_analytics_topics.
* Ejemplo y pruebas del panel generados automáticamente a partir de una entrada o página pública del sitio.

= 1.1.0 =
* Panel de estadísticas en Ajustes > Estadísticas agentes IA: totales de 7/30/90 días, evolución mensual (12 meses), clientes declarados, categorías y rutas más consultadas, consultas sin resultados y pruebas marcadas.
* Identificación por User-Agent declarado (no verificado), clasificación heurística de categorías y sin guardado de IP ni User-Agent completo.
* Historial textual opcional (desactivado por defecto) con enmascarado heurístico, retención de 30 días (máx. ~5.000 registros) y agregados durante 400 días.
