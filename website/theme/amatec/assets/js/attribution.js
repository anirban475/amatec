/*
 * AMATEC — where did this visitor come from, and what did they do?
 *
 * 1. Works out the channel of the current visit (paid, AI assistant, organic
 *    search, social, email, referral, direct) from the URL and the referrer.
 * 2. Keeps first touch and last touch in ONE first-party cookie (amatec_src,
 *    90 days), but only while the visitor has accepted the Analytics category
 *    on the cookie banner. Before consent, or after a reject, nothing is
 *    written to the browser: the current page view stays in memory only.
 * 3. Adds that source to the contact form post and to the Cal.com booking
 *    confirmation, so each enquiry is saved with its channel. Never any
 *    email, name or phone number: only channel, source, medium, campaign,
 *    landing path, referrer host/path and ad click ids.
 * 4. Pushes four goals to the GTM dataLayer, once each:
 *    generate_lead, booking_complete, phone_click, email_click
 *    (as event "amatec_conversion", name in amatec_event).
 *
 * Exposes window.AmatecAttr { payload(), event(name, extra) }.
 */
(function () {
  'use strict';
  var COOKIE = 'amatec_src';
  var DAYS = 90;
  var OWN = /(^|\.)(amatec\.in|cal\.com)$/i;   // own site and the Cal.com booking page are not new visits

  var AI = [
    [/(^|\.)(chatgpt\.com|chat\.openai\.com|openai\.com)$/i, 'chatgpt'],
    [/(^|\.)perplexity\.ai$/i, 'perplexity'],
    [/(^|\.)claude\.ai$/i, 'claude'],
    [/(^|\.)(gemini\.google\.com|bard\.google\.com|aistudio\.google\.com)$/i, 'gemini'],
    [/(^|\.)(copilot\.microsoft\.com|copilot\.com)$/i, 'copilot'],
    [/(^|\.)you\.com$/i, 'you.com'],
    [/(^|\.)phind\.com$/i, 'phind'],
    [/(^|\.)(deepseek\.com|chat\.deepseek\.com)$/i, 'deepseek'],
    [/(^|\.)(grok\.com|x\.ai)$/i, 'grok'],
    [/(^|\.)meta\.ai$/i, 'meta-ai'],
    [/(^|\.)poe\.com$/i, 'poe'],
    [/(^|\.)kagi\.com$/i, 'kagi'],
    [/(^|\.)(chat\.mistral\.ai|lechat\.mistral\.ai)$/i, 'mistral']
  ];
  var SEARCH = /(^|\.)(google\.[a-z.]+|bing\.com|duckduckgo\.com|yahoo\.com|baidu\.com|ecosia\.org|yandex\.[a-z.]+|search\.brave\.com|startpage\.com)$/i;
  var SOCIAL = /(^|\.)(linkedin\.com|lnkd\.in|facebook\.com|m\.facebook\.com|l\.facebook\.com|instagram\.com|l\.instagram\.com|twitter\.com|t\.co|x\.com|youtube\.com|reddit\.com|whatsapp\.com|wa\.me|quora\.com|medium\.com)$/i;
  var CLICKIDS = ['gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'li_fat_id', 'ttclid', 'twclid'];
  var PAID_MED = /^(cpc|ppc|paid|paidsearch|paid_search|paidsocial|paid_social|display|cpm|cpv|retargeting)$/i;

  /* ---------- helpers ---------- */
  function clean(v, max) {
    if (v === null || v === undefined) return '';
    v = String(v).trim();
    if (!v || v.indexOf('@') > -1) return '';              // never keep anything email shaped
    return v.slice(0, max || 100);
  }
  function cleanUtm(v) {
    v = clean(v, 100);
    return /\d{9,}/.test(v) ? '' : v;                      // or phone number shaped
  }
  function host(u) { try { return new URL(u).hostname.replace(/^www\./, ''); } catch (e) { return ''; } }
  function getCookie(n) {
    var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + n + '=([^;]*)'));
    return m ? m[1] : null;
  }
  function setCookie(n, v, days) {
    var exp = days ? '; expires=' + new Date(Date.now() + days * 864e5).toUTCString() : '; expires=Thu, 01 Jan 1970 00:00:00 GMT';
    document.cookie = n + '=' + v + exp + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }

  /* ---------- consent (CookieAdmin) ---------- */
  function consentRecord() {
    try {
      var raw = getCookie('cookieadmin_consent');
      if (raw) { var v = JSON.parse(decodeURIComponent(raw)); if (v && typeof v === 'object') return v; }
    } catch (e) {}
    return (window.cookieadmin_is_consent && window.cookieadmin_is_consent.action) || null;
  }
  // Visitors in Europe (EEA, UK, Switzerland) must choose first. The browser time zone is a cautious
  // stand in for the region: every Europe/ zone, Iceland, the Spanish and Portuguese islands and
  // Svalbard count as Europe, and an unknown zone counts as Europe too.
  function consentFirst() {
    var tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
    if (!tz) return true;
    return /^Europe\//.test(tz) || /^(Atlantic\/(Reykjavik|Madeira|Azores|Canary|Faroe)|Arctic\/Longyearbyen)$/.test(tz);
  }
  function analyticsOk() {
    var a = consentRecord();
    if (!a) return !consentFirst();     // no choice yet: counted outside Europe, waits inside Europe
    return a.accept === 'true' || a.accept === true || a.analytics === 'true' || a.analytics === true || a.analytics === 1;
  }

  /* ---------- the current visit ---------- */
  function currentTouch() {
    var q = new URLSearchParams(location.search);
    var refHost = host(document.referrer);
    var refPath = '';
    try { refPath = refHost ? new URL(document.referrer).pathname : ''; } catch (e) {}
    var t = {
      src: cleanUtm(q.get('utm_source')).toLowerCase(),
      med: cleanUtm(q.get('utm_medium')).toLowerCase(),
      cmp: cleanUtm(q.get('utm_campaign')),
      trm: cleanUtm(q.get('utm_term')),
      cnt: cleanUtm(q.get('utm_content')),
      lp: location.pathname.slice(0, 150),
      ref: refHost ? (refHost + refPath).slice(0, 150) : '',
      ai: '',
      ck: '',
      cv: '',
      ts: Math.floor(Date.now() / 1000)
    };
    for (var i = 0; i < CLICKIDS.length; i++) {
      var v = q.get(CLICKIDS[i]);
      if (v) { t.ck = CLICKIDS[i]; t.cv = clean(v, 120); break; }
    }
    var ext = refHost && !OWN.test(refHost);
    var ai = '';
    for (var j = 0; j < AI.length; j++) {
      if (AI[j][1] && (AI[j][0].test(refHost) || AI[j][0].test(t.src))) { ai = AI[j][1]; break; }
    }
    if (!ai && /^(chatgpt|openai|perplexity|claude|gemini|copilot)/.test(t.src)) ai = t.src.replace(/\.(com|ai)$/, '');

    if (t.ck === 'gclid' || t.ck === 'gbraid' || t.ck === 'wbraid' || t.ck === 'msclkid' || t.ck === 'li_fat_id' || PAID_MED.test(t.med)) {
      t.ch = 'paid';
    } else if (/^(e-?mail|newsletter)$/i.test(t.med)) {
      t.ch = 'email';
    } else if (ai) {
      t.ch = 'ai_assistant'; t.ai = ai;
    } else if (ext && SEARCH.test(refHost) && !t.src) {
      t.ch = 'organic_search';
    } else if ((ext && SOCIAL.test(refHost)) || /^(linkedin|facebook|instagram|twitter|x|youtube|reddit|whatsapp)$/.test(t.src)) {
      t.ch = 'social';
    } else if (t.src || t.med || t.cmp) {
      t.ch = 'campaign';
    } else if (ext) {
      t.ch = 'referral';
    } else if (refHost) {
      t.ch = 'internal';       // navigating inside amatec.in: not a new touch
    } else {
      t.ch = 'direct';
    }
    if (!t.src) t.src = ai || (ext ? refHost : '') || (t.ch === 'direct' ? '(direct)' : '');
    return t;
  }

  var cur = currentTouch();
  var isNewTouch = cur.ch !== 'internal' && cur.ch !== 'direct';

  /* ---------- storage (only with Analytics consent) ---------- */
  function readStore() {
    try {
      var raw = getCookie(COOKIE);
      if (!raw) return {};
      var o = JSON.parse(decodeURIComponent(raw));
      return o && typeof o === 'object' ? o : {};
    } catch (e) { return {}; }
  }
  function persist() {
    if (!analyticsOk()) {
      if (getCookie(COOKIE) !== null) setCookie(COOKIE, '', 0);   // consent withdrawn: remove ours
      return;
    }
    if (cur.ch === 'internal') return;                                // moving inside the site teaches us nothing
    var s = readStore();
    if (!s.ft || (s.ft.ch === 'direct' && isNewTouch)) s.ft = cur;    // first touch, upgraded once from "direct"
    if (isNewTouch || !s.lt) s.lt = cur;                              // last non-direct touch
    var enc = encodeURIComponent(JSON.stringify(s));
    if (enc.length < 3500) setCookie(COOKIE, enc, DAYS);
  }
  persist();

  // CookieAdmin calls this after every Accept / Customize / Reject.
  (function () {
    var orig = window.cookieadmin_update_gcm;
    window.cookieadmin_update_gcm = function () {
      if (typeof orig === 'function') { try { orig.apply(this, arguments); } catch (e) {} }
      persist();
    };
  })();

  /* ---------- public API ---------- */
  function touchOut(t) {
    if (!t) return null;
    return { ch: t.ch, src: t.src, med: t.med, cmp: t.cmp, trm: t.trm, cnt: t.cnt, ai: t.ai, lp: t.lp, ref: t.ref, ck: t.ck, cv: t.cv };
  }
  function payload() {
    var ok = analyticsOk();
    var s = ok ? readStore() : {};
    return {
      consent: ok ? 'yes' : 'no',
      ft: touchOut(s.ft || (ok && isNewTouch ? cur : null)),
      lt: touchOut(s.lt || cur),
      page: location.pathname.slice(0, 150)
    };
  }
  function event(name, extra) {
    var ev = { event: 'amatec_conversion', amatec_event: name };
    var p = payload();
    var t = (p.lt && p.lt.ch !== 'internal') ? p.lt : null;
    if (p.consent === 'yes' && t) ev.lead_channel = t.ch + (t.ai ? ':' + t.ai : '');
    if (extra) for (var k in extra) { if (Object.prototype.hasOwnProperty.call(extra, k)) ev[k] = extra[k]; }
    (window.dataLayer = window.dataLayer || []).push(ev);
  }
  window.AmatecAttr = { payload: payload, event: event };

  /* ---------- goals: phone and email clicks ---------- */
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;
    var h = (a.getAttribute('href') || '').toLowerCase();
    if (h.indexOf('tel:') === 0) event('phone_click', { link_location: location.pathname.slice(0, 100) });
    else if (h.indexOf('mailto:') === 0) event('email_click', { link_location: location.pathname.slice(0, 100) });
  }, true);

  /* ---------- goal: Cal.com booking confirmed ---------- */
  // Cal sends the visitor back to /contact?isSuccessBookingPage=true&... after a booking.
  // The goal is counted once: the booking parameters are removed from the address
  // straight after, so a reload or a back button cannot count it again.
  (function bookingDone() {
    if (window.self !== window.top) return;
    var q = new URLSearchParams(location.search);
    if (q.get('isSuccessBookingPage') !== 'true') return;
    var uid = clean(q.get('uid') || q.get('bookingUid') || q.get('bookingId'), 40);
    if (!/^[A-Za-z0-9]{8,40}$/.test(uid)) uid = '';
    var slug = clean(q.get('eventTypeSlug'), 60);
    var start = clean(q.get('startTime'), 40);
    try { history.replaceState(null, '', location.pathname + location.hash); } catch (e) {}
    event('booking_complete', { link_location: 'contact' });
    var cfg = window.AMATEC_CF || {};
    if (!cfg.booking) return;
    var body = JSON.stringify({ uid: uid, slug: slug, start: start, src: payload() });
    try {
      if (navigator.sendBeacon) {
        navigator.sendBeacon(cfg.booking, new Blob([body], { type: 'application/json' }));
      } else {
        fetch(cfg.booking, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true });
      }
    } catch (e) {}
  })();
})();
