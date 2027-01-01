# Enquiry source and Cal.com sync (n8n)

Two n8n workflows on n8n.amatec.in support theme 1.12.0. Webhook paths and keys are not stored here.

1. **Amatec website: enquiry source to database** (webhook, POST). Receives the source record the theme sends for every contact form and Cal.com booking, drops any value containing an "@", and writes one row to `amatec_enquiry_source` (marketing_analytics) through the "Leads Database" credential. Paste the production webhook URL into WP Settings > General > "Enquiry source webhook".
2. **Cal.com Bookings to Database Sync v2 (all pages)**. The old sync read only the first 250 bookings (no paging), so anything after that never arrived (last Amatec row 17 Sep 2026). v2 pages with `skip`, maps slugs `meeting`, `linkedin`, `vendor-skus-setup` to Amatec, and takes the API key from an n8n Header Auth credential instead of a hardcoded header.

`amatec-enquiry-source.sql` holds the table. Amatec rows only, never Jobdrive.
