# Roshna development rules

- This repository is independent. Working brand: روشنا / Roshna. No domain is registered; brand clearance remains pending.
- Read README.md and docs/DEVELOPMENT_ROADMAP.md before changes. Never claim a phase complete without tests and evidence.
- Current Vercel target is a static presentation only at learning-path-alpha.vercel.app. Preserve the complete Django app. After design changes regenerate preview/ with scripts/export_preview.py and validate with node scripts/build-preview.cjs; Vercel deploys dist/, not the Python backend. Never publish local DB, uploads or secrets in this export.
- Python 3.14, Django 5.2 LTS, server-rendered RTL templates, progressively enhanced JavaScript. Modular monolith; no paid services.
- Run `.venv/Scripts/python.exe manage.py test` and `manage.py check`. Use migrations for schema changes. Never commit secrets, local data or uploads.
- Maintain all 12 grades from day one. Tree: grade → optional field → book → topic → content type. Curriculum belongs to a version; sample taxonomy must never be described as officially verified.
- Guests can use all published learning resources. Private dashboards and student activity require authentication. Enforce permissions on the server, never just in templates.
- Submitted content stays private until staff moderation. Keep an approved version intact until a replacement workflow is actually implemented.
- Uploaded HTML/ZIP is untrusted. Never serve it on the main app origin or execute it on the server. Keep sandbox scripts enabled but never add allow-same-origin to educational package frames. Separate content domain, CSP, independent cookies and no application secrets in production.
- Reject traversal, symlinks, encrypted archives, ambiguous entrypoints, duplicate names, executable server files, oversized archives, excessive expansion and too many entries. Preserve relative asset paths. Images: actual type, maximum 1 MiB, re-encode without metadata.
- Videos only via validated external links; no video uploads or proxy downloads. Lesson HTML must be allowlist-sanitized on the server.
- Activity is approximate presence, not mastery, score or completion. Do not inspect/inject teacher code, require SDKs or weaken isolation. Server clock, one active session per user, bounded heartbeat increments, unique user/day.
- Streak: one valid activity each Asia/Tehran calendar day; never increase the required daily activity count. Preserve longest streak. Equal current streaks share rank; public league defaults to opt-out.
- No XP, purchases of streak/rank/badges, premium memberships, paid educational access, downloadable PDF/Word/PowerPoint resources, direct video uploads, fake users or statistics, or private adult/child messaging.
- Financial support is voluntary and adults only. Never report success without a real verified payment. Activating a paid service, registering domains or production release requires user authorization.
- Design: Vazirmatn, RTL, emerald and blue with restrained glass on controls. Keep text surfaces opaque and readable. Respect reduced motion, keyboard navigation, labels and focus visibility; audit accessibility before claiming WCAG conformance.
- SEO: server-rendered public content, canonical URLs, sitemap only real published content, noindex private previews/search/empty categories. Raw sandbox pages always noindex.
- Keep docs aligned with implementation. Explicitly list incomplete features and deployment blockers; avoid hollow placeholders.
