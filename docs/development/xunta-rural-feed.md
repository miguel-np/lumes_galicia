# Xunta Medio Rural: source validation (local only)

The official Xunta news dataset catalog: https://datos.gob.es/es/catalogo/a12002994-actualidad-de-la-xunta-de-galicia

The portal provides a department-specific RSS subscription:
https://www.xunta.gal/gl/novas_rss.htm?category=Taxonomias/Web/Novas/Departamentos/Medio_Rural/

Run explicitly in isolated dev/test:
```bash
php bin/console app:official:xunta:read-rural-feed
```

This command validates one bounded HTTPS RSS response from a fixed source, with no redirects, no writes, and no article downloads. The result includes retrieval time, source URL, original-document SHA-256, number and publication-date range of inspected news items, and candidate notice IDs/URLs/dates. It does not retain unrelated news titles, descriptions or bodies. The title classifier is only a conservative review filter, not an incident classification. Errors return `{"status":"unavailable"}` and a failing exit code; no network call is possible outside dev/test.

**Coverage is limited recent news.** An empty candidate list never means no active fires. Neither official fire status, incident identifiers, exact location, burned area, nor event time can be inferred from RSS. Articles require separate provenance and interpretation checks; historical extinguished notices must not appear as active fires.

Local source verification on 2027-01-01: 15 items dated 2026-12-19 through 2026-12-30; original feed SHA-256 `95806e2ef955de252dff23f23403c90f07c7cea49f68ecc1ac95c56ef075aa33`. Zero operational-title candidates; this only describes this one response. Dataset catalog license is CC BY-SA 4.0; source content licensing is distinct from repository licensing. Review specific article reuse terms before redistribution. No scheduling, persistence or publication is implemented.
