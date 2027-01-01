# Tag Manager change for the four goals (GTM-M6GL4DDD)

Prepared, NOT applied. The theme (1.12.0) pushes one dataLayer event, `amatec_conversion`, with the name in
`amatec_event`: `generate_lead` (contact form sent), `booking_complete` (Cal.com booking confirmed),
`phone_click`, `email_click`. This import adds the tag that sends them to Analytics.

`amatec-goals-import.json` adds: 1 trigger (CE - amatec_conversion), 4 variables (DLV - amatec_event,
lead_channel, link_location, form_name), 1 tag (GA4 event, G-RNZ5YTGNHJ, event name from the variable).
Nothing existing is changed or removed.

## Steps
1. Tag Manager, Admin, Import Container, pick the JSON, choose a NEW workspace, choose Merge, Rename conflicting.
2. Pause the old tag "Google tag" that fires on amatec.in/contact from app.cal.com (the one with item_name
   "Appointment"). It is a second Google tag on the same property; leaving it on next to booking_complete
   counts every booking twice.
3. Preview, then test on the site (theme 1.12.0 must be live): send a test form yourself, click the phone and
   email links, check each event appears once in Preview and then in GA4 DebugView.
4. Submit and publish. In GA4, Admin, Events, mark the four as key events (and unmark Appointment).
