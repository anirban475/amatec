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

## Ad pixels (added 1 Jan 2027): Meta and LinkedIn wait for the Marketing choice, then send the four goals
The same import also adds four tags. All four use the built-in consent check on `ad_storage`, which the theme sets to
granted only when the visitor accepts Marketing in the banner. Before that choice they do not load at all, and when the
visitor accepts later they start from that moment.
- Meta pixel - base (pixel 1331203481850969, PageView) and Meta pixel - goals: generate_lead = Lead, booking_complete =
  Schedule, phone_click and email_click = Contact. Automatic advanced matching is switched off (`autoConfig` false) so the
  pixel never hashes form emails or phones, and the events carry no parameters at all.
- LinkedIn Insight - base (partner 10420321) and LinkedIn Insight - goals. The goals tag sends nothing until you
  create one conversion rule per goal in LinkedIn Campaign Manager and paste each id into the tag (they are 0 now).
- Each goal tag fires once per event (tag firing option: once per event).

Extra steps when you apply it (existing tags are not touched by the import):
5. Pause the two old tags "Facebook pixel" (custom HTML) and the old LinkedIn tag (partner 10420321). They load before
   consent, so leaving them on next to the new ones would also double count.
6. Open the Clarity tag, Advanced settings, Consent settings, require additional consent `analytics_storage`.
   Clarity then also waits for the Analytics choice (it will see fewer visitors, see the Umami note).
7. Check in Meta Events Manager that pixel 1331203481850969 sits in Amatec's ad account, and that LinkedIn partner
   10420321 is Amatec's Campaign Manager account. The Jobdrive container uses a different Meta pixel (865449682776050).
Google Ads: no tag added. Amatec's GA4 property is already linked to Google Ads customer 3195126045, so in Google Ads
import the four GA4 key events as conversions; the existing Conversion Linker tag already carries the click id.
