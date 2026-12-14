// Builder Popups runtime: triggers, frequency caps and accessible open/close for popups rendered
// as <template data-popups> + <script type="application/json" data-popups-config>.
// No dependencies. Pure helpers are exported for unit tests; the DOM part runs only in a browser.

const DAY = 864e5;

/** True when the visitor allowed functional storage, or when no consent manager is configured. */
export const storageAllowed = (consent) => {
  if (!consent || typeof consent.hasConsent !== 'function') return true;
  try {
    return consent.hasConsent('functional') === true;
  } catch {
    return false;
  }
};

/** Effective frequency: "days" needs persistent storage, so without consent it becomes "session". */
export const effectiveFrequency = (cfg, allowed) =>
  cfg.frequency === 'days' && !allowed ? 'session' : cfg.frequency;

/** Should the automatic trigger be skipped because of a cap or a past conversion? */
export const capped = (cfg, { local, session, allowed, now = Date.now() }) => {
  if (cfg.trigger === 'click') return false;
  try {
    if (local?.getItem(`${cfg.key}:converted`) || session?.getItem(`${cfg.key}:converted`)) return true;
    const frequency = effectiveFrequency(cfg, allowed);
    if (frequency === 'session') return session?.getItem(cfg.key) != null;
    if (frequency === 'days') {
      const at = Number(local?.getItem(cfg.key));
      return at > 0 && now - at < cfg.days * DAY;
    }
  } catch {
    // Storage blocked (private mode, sandboxed iframe): never cap.
  }
  return false;
};

/** Records that the popup was shown (on close) or converted. */
export const remember = (cfg, { local, session, allowed, now = Date.now() }, converted = false) => {
  try {
    if (converted) {
      (allowed ? local : session)?.setItem(`${cfg.key}:converted`, String(now));
      return;
    }
    if (cfg.trigger === 'click') return;
    const frequency = effectiveFrequency(cfg, allowed);
    if (frequency === 'session') session?.setItem(cfg.key, '1');
    else if (frequency === 'days') local?.setItem(cfg.key, String(now));
  } catch {
    // Storage unavailable: the popup may show again, which is the safe failure.
  }
};

/** Clears a popup's frequency cap and past conversion, so its automatic trigger may fire again. */
export const forget = (key, { local, session }) => {
  try {
    for (const store of [local, session]) {
      store?.removeItem(key);
      store?.removeItem(`${key}:converted`);
    }
  } catch {
    // Storage unavailable: nothing was stored either.
  }
};

/**
 * Why a popup closed, for the "popups:close" event: set just before dialog.close(), read once by
 * the close listener. Anything not recorded (a form with method="dialog", other code calling
 * dialog.close() directly) reports "other".
 */
const closeReasons = new WeakMap();
const shut = (dialog, reason) => {
  if (!dialog.open) return;
  closeReasons.set(dialog, reason);
  dialog.close();
};

/** Device class from the viewport width, with UIkit's breakpoints (@s 640px, @m 960px). */
export const deviceFor = (width) => (width < 640 ? 'mobile' : width < 960 ? 'tablet' : 'desktop');

/**
 * Day of the week (ISO, 1 = Monday) and minutes after midnight at `now` in the site's zone: an
 * IANA name ("Europe/Berlin") or a fixed offset ("+02:00", which older browsers' Intl rejects).
 * An unknown zone falls back to UTC.
 */
export const siteClock = (now, tz) => {
  const offset = /^([+-])(\d{2}):(\d{2})$/.exec(String(tz ?? ''));
  if (offset || !tz) {
    const shift = offset ? (offset[1] === '-' ? -1 : 1) * (Number(offset[2]) * 60 + Number(offset[3])) : 0;
    const d = new Date(now + shift * 60000);
    return { day: d.getUTCDay() || 7, minutes: d.getUTCHours() * 60 + d.getUTCMinutes() };
  }
  try {
    const parts = Object.fromEntries(
      new Intl.DateTimeFormat('en-US', { timeZone: tz, weekday: 'short', hour: 'numeric', minute: 'numeric', hourCycle: 'h23' })
        .formatToParts(new Date(now))
        .map((p) => [p.type, p.value]),
    );
    const day = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].indexOf(parts.weekday) + 1;
    return { day, minutes: (Number(parts.hour) % 24) * 60 + Number(parts.minute) };
  } catch {
    return siteClock(now, null);
  }
};

/**
 * Weekly schedule: days of the week and an hour window in the site's zone. A window whose start
 * is later than its end spans midnight (22:00–06:00); after midnight it still belongs to the day
 * it started on, so "Friday 22:00–02:00" includes Saturday 01:00. No schedule always passes.
 */
export const inWeek = (week, now = Date.now()) => {
  if (!week) return true;
  const { day, minutes } = siteClock(now, week.tz);
  const { from, to } = week;
  let startDay = day;
  let inHours = true;
  if (from != null && to != null && from !== to) {
    if (from < to) {
      inHours = minutes >= from && minutes < to;
    } else {
      inHours = minutes >= from || minutes < to;
      if (minutes < to) startDay = day === 1 ? 7 : day - 1;
    }
  } else if (from != null && to == null) {
    inHours = minutes >= from;
  } else if (to != null && from == null) {
    inHours = minutes < to;
  }
  const days = Array.isArray(week.days) ? week.days : [];
  return inHours && (days.length === 0 || days.includes(startDay));
};

/** Start/End dates and the weekly schedule. Old configs without them always pass. */
export const inSchedule = (cfg, now = Date.now()) =>
  !(cfg.start != null && now < cfg.start) && !(cfg.end != null && now >= cfg.end) && inWeek(cfg.week, now);

/** A popup key as typed by a person: "thanks", "#thanks" or "popups-thanks" all mean "popups-thanks". */
export const normalizeKey = (value) => {
  if (typeof value !== 'string') return null;
  const key = value.trim().replace(/^#/, '');
  if (!key) return null;
  return key.startsWith('popups-') ? key : `popups-${key}`;
};

/** "?popup=thanks" or "?popup=popups-thanks" from a newsletter or an ad: the popup key, or null. */
export const keyFromSearch = (search) => {
  try {
    return normalizeKey(new URLSearchParams(search).get('popup') ?? '');
  } catch {
    return null;
  }
};

/**
 * Stops sound and video when a popup closes: <video>/<audio>, and YouTube or Vimeo iframes through
 * their player API. A YouTube embed without the API (no enablejsapi=1) is reloaded instead; other
 * iframes (forms, maps) are left alone so nothing typed is lost.
 */
export function pauseMedia(root) {
  for (const media of root.querySelectorAll('video, audio')) safe(() => media.pause());
  for (const frame of root.querySelectorAll('iframe[src]')) {
    const src = frame.getAttribute('src') ?? '';
    // Only the player's own origin may read the message (never "*").
    const send = (message) => {
      const origin = safe(() => new URL(src, 'https://invalid.invalid').origin);
      if (origin) safe(() => frame.contentWindow?.postMessage(message, origin));
    };
    if (/^(https?:)?\/\/(www\.)?youtube(-nocookie)?\.com\/embed\//.test(src)) {
      if (/[?&]enablejsapi=1/.test(src)) {
        send('{"event":"command","func":"pauseVideo","args":""}');
      } else {
        frame.setAttribute('src', src);
      }
    } else if (/^(https?:)?\/\/player\.vimeo\.com\/video\//.test(src)) {
      send('{"method":"pause"}');
    }
  }
}

/** Browser-side rules for automatic openings: device and schedule. */
export const allowedHere = (cfg, { width, now = Date.now() }) => {
  if (Array.isArray(cfg.devices) && !cfg.devices.includes(deviceFor(width))) return false;
  return inSchedule(cfg, now);
};

/** Scroll depth reached? Pages too short to scroll count as reached. */
export const scrollReached = (percent, { scrollY, scrollHeight, viewport }) => {
  const max = scrollHeight - viewport;
  return max <= 0 || (scrollY / max) * 100 >= percent;
};

/** Modal layouts (modal, fullscreen) use showModal(); bars and slide-ins are non-modal. */
export const isModal = (cfg) => cfg.modal ?? cfg.layout === 'modal';

const priorityOf = (item) => Number(item.popup.cfg.priority) || 0;

/**
 * Adds a request to the modal queue, kept in priority order: higher first, equal priorities in
 * arrival order. A popup already waiting is not queued twice (an event may fire many times).
 */
export const enqueue = (queue, item) => {
  if (queue.some((queued) => queued.popup === item.popup)) return queue;
  const index = queue.findIndex((queued) => priorityOf(queued) < priorityOf(item));
  queue.splice(index === -1 ? queue.length : index, 0, item);
  return queue;
};

/** Desktop exit intent: the pointer leaves the window through the top edge. */
export const isExitIntent = (event) => event.relatedTarget == null && event.clientY <= 0;

/**
 * Touch fallback for exit intent (no pointer to leave the window): after reading at least
 * `minDepth` of the page, a fast scroll back up — at least a quarter of the viewport within
 * `windowMs` — usually means the visitor is heading for the address bar or the back gesture.
 */
export const scrollUpDetector = ({ viewport, minDepth = 0.3, windowMs = 400 }) => {
  let deepest = 0;
  const samples = [];
  return ({ y, t, scrollHeight }) => {
    const max = Math.max(1, scrollHeight - viewport);
    deepest = Math.max(deepest, y / max);
    samples.push({ y, t });
    while (samples.length && t - samples[0].t > windowMs) samples.shift();
    const peak = Math.max(...samples.map((s) => s.y));
    return deepest >= minDepth && peak - y >= viewport / 4;
  };
};

/** Event names typed in the builder: letters, digits and . : _ - only. */
export const validEventName = (name) => typeof name === 'string' && /^[A-Za-z][\w:.-]{0,60}$/.test(name);

// --- M5: country and analytics -----------------------------------------------------------------

/** Does this popup have a country rule (so the visitor's country must be looked up)? */
export const needsCountry = (cfg) => (cfg.countries?.show?.length ?? 0) + (cfg.countries?.hide?.length ?? 0) > 0;

/**
 * Country rule. "Hide" wins; an unknown country (null) fails a "show" list and passes a "hide"
 * list, so a popup limited to some countries never opens when the country cannot be told.
 */
export const countryAllowed = (cfg, country) => {
  const show = cfg.countries?.show ?? [];
  const hide = cfg.countries?.hide ?? [];
  if (country && hide.includes(country)) return false;
  if (show.length) return Boolean(country) && show.includes(country);
  return true;
};

/** Country from Cloudflare's /cdn-cgi/trace body ("loc=BR"); null when absent or unknown (XX). */
export const countryFromTrace = (text) => {
  const loc = /^loc=([A-Z]{2})$/m.exec(String(text ?? ''))?.[1] ?? null;
  return loc && loc !== 'XX' && loc !== 'T1' ? loc : null;
};

/** Analytics may be sent when there is no consent manager, or when "statistics" was accepted. */
export const analyticsAllowed = (consent) => {
  if (!consent || typeof consent.hasConsent !== 'function') return true;
  try {
    return consent.hasConsent('statistics') === true;
  } catch {
    return false;
  }
};

/**
 * Forwards a popup event to the analytics tools the site already loads. Never loads a tool.
 * gtag wins over a bare dataLayer (gtag pushes to dataLayer itself: avoid counting twice).
 * Returns the names of the tools that received it.
 */
export const sendAnalytics = (win, name, { key, trigger = '', test = '' }) => {
  const sent = [];
  const tryTool = (tool, call) => {
    try {
      call();
      sent.push(tool);
    } catch {
      // A broken analytics snippet must never break the popup.
    }
  };
  if (typeof win.gtag === 'function') {
    tryTool('gtag', () => win.gtag('event', `popups_${name}`, { popup_key: key, popup_trigger: trigger, ...(test && { popup_test: test }) }));
  } else if (Array.isArray(win.dataLayer)) {
    tryTool('dataLayer', () => win.dataLayer.push({ event: `popups_${name}`, popup_key: key, popup_trigger: trigger, ...(test && { popup_test: test }) }));
  }
  if (win._paq && typeof win._paq.push === 'function') {
    tryTool('matomo', () => win._paq.push(['trackEvent', test ? `Popups: ${test}` : 'Popups', name, key]));
  }
  if (typeof win.plausible === 'function') {
    tryTool('plausible', () => win.plausible(`Popup ${name}`, { props: { key, trigger, ...(test && { test }) } }));
  }
  if (win.umami && typeof win.umami.track === 'function') {
    tryTool('umami', () => win.umami.track(`popups_${name}`, { key, trigger, ...(test && { test }) }));
  }
  return sent;
};

// --- 0.3: links, Google-safe mode, A/B tests, traffic source ------------------------------------

/**
 * Triggers opened by the visitor (a click, a link, a popup chained after one) or by the site's own
 * code (BuilderPopups.open): never capped, never delayed.
 */
export const isManual = (trigger) => trigger === 'click' || trigger === 'link' || trigger === 'chain' || trigger === 'api';

/**
 * The popup key a link points to, when it points to this page: "#key", "/this-page#key" or the
 * full URL of this page with "#key". Links to another page return null (the browser follows them
 * and that page opens the popup from its own hash).
 */
export const keyFromHref = (href, here) => {
  if (typeof href !== 'string' || !href.includes('#')) return null;
  try {
    const url = new URL(href, here);
    const current = new URL(here);
    if (url.origin !== current.origin || url.pathname !== current.pathname || url.hash.length < 2) return null;
    return decodeURIComponent(url.hash.slice(1));
  } catch {
    return null;
  }
};

/**
 * External link warning: the host a link leaves the site for, or null when it stays. Only http(s)
 * links count; "www." is ignored, the site's own subdomains (and its parent domain) are the site,
 * and `allow` lists hosts that never ask (their subdomains too).
 */
export const externalHost = (href, here, allow = []) => {
  try {
    const url = new URL(href, here);
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return null;
    const bare = (host) => host.toLowerCase().replace(/^www\./, '').replace(/\.$/, '');
    const host = bare(url.hostname);
    const own = bare(new URL(here).hostname);
    const within = (a, b) => a === b || a.endsWith(`.${b}`);
    if (within(host, own) || within(own, host)) return null;
    if (allow.some((site) => typeof site === 'string' && site && within(host, site))) return null;
    return url.hostname;
  } catch {
    return null;
  }
};

/** A click that opens a link elsewhere (new tab, download…) is the visitor's own choice. */
export const plainClick = (event) =>
  event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;

/**
 * Google-safe mode: on phones, a modal opened automatically would cover the content (an
 * "intrusive interstitial" for Google). It opens as a non-blocking bottom bar instead; a popup the
 * visitor asked for (click, link) keeps its layout.
 */
export const mobileSafe = (cfg, { width, trigger }) =>
  Boolean(cfg.mobileSafe) && isModal(cfg) && !isManual(trigger) && deviceFor(width) === 'mobile';

/**
 * A/B test: picks one variation for a visitor from a sticky random number r in [0, 1). Variations
 * are sorted by key so the pick does not depend on their order on the page; weights default to 1.
 */
export const pickVariant = (variants, r) => {
  const sorted = [...variants].sort((a, b) => (a.key < b.key ? -1 : a.key > b.key ? 1 : 0));
  const weights = sorted.map((v) => Math.max(1, Number(v.weight) || 1));
  const total = weights.reduce((sum, w) => sum + w, 0);
  let point = Math.min(Math.max(Number(r) || 0, 0), 0.999999) * total;
  for (let i = 0; i < sorted.length; i++) {
    point -= weights[i];
    if (point < 0) return sorted[i].key;
  }
  return sorted.at(-1)?.key ?? null;
};

/** Query parameters that mark a new visit from a campaign (they replace the remembered source). */
const CAMPAIGN_PARAM = /^(utm_[a-z]+|gclid|fbclid|msclkid|ttclid|ref)$/;

/**
 * Where the visitor came from: campaign parameters of the landing URL and the external referrer
 * host. A page with neither keeps the remembered source (moving around the site is not a new
 * visit); a page with either starts a new one.
 */
export const trafficSource = ({ search = '', referrer = '', host = '' }, stored = null) => {
  const params = {};
  for (const [name, value] of new URLSearchParams(search)) {
    const key = name.toLowerCase();
    if (CAMPAIGN_PARAM.test(key) && Object.keys(params).length < 20) params[key] = value.toLowerCase().slice(0, 100);
  }
  let ref = null;
  try {
    const hostname = new URL(referrer).hostname.toLowerCase();
    if (hostname && hostname !== String(host).toLowerCase()) ref = hostname;
  } catch {
    // No referrer, or not a URL.
  }
  if (Object.keys(params).length || ref) return { params, referrer: ref };
  return stored && typeof stored === 'object' ? { params: stored.params ?? {}, referrer: stored.referrer ?? null } : { params: {}, referrer: null };
};

const glob = (pattern, value) =>
  new RegExp(`^${pattern.split('*').map((part) => part.replace(/[.+?^${}()|[\]\\]/g, '\\$&')).join('.*')}$`).test(value);

/** One rule [name, pattern]: "*" = any value; the referrer also matches its subdomains. */
export const sourceMatches = ([name, pattern], source) => {
  const value = name === 'referrer' ? source?.referrer : source?.params?.[name];
  if (!value) return false;
  if (pattern === '*' || glob(pattern, value)) return true;
  return name === 'referrer' && value.endsWith(`.${pattern}`);
};

/** Traffic-source rule. "Hide" wins; a visitor without the value fails "show" and passes "hide". */
export const sourceAllowed = (cfg, source) => {
  const show = cfg.sources?.show ?? [];
  const hide = cfg.sources?.hide ?? [];
  if (hide.some((rule) => sourceMatches(rule, source))) return false;
  return !show.length || show.some((rule) => sourceMatches(rule, source));
};

const EXIT_MIN_MS = 2000; // ignore exit intent in the first seconds (pointer passing over the tab bar)

const isBackdropClick = (dialog, event) => {
  if (event.target !== dialog) return false;
  const r = dialog.getBoundingClientRect();
  return event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom;
};

function start() {
  const env = () => ({
    local: safe(() => window.localStorage),
    session: safe(() => window.sessionStorage),
    allowed: storageAllowed(consentManager(window, document)),
  });

  let current = null; // the open modal popup, if any
  let handover = null; // a popup opened from a link inside the current one: opens as soon as it closes
  const queue = []; // modal requests waiting for the current one to close, by priority
  const batch = []; // automatic modal requests made at the same moment, opened by priority
  let modalsShown = 0; // modal popups opened on this page view (for "skip if another opened")

  const lastTrigger = new Map(); // key → trigger of the current opening, for close/convert reports
  const emit = (name, popup, extra = {}) => {
    const detail = { key: popup.cfg.key, ...(popup.cfg.test && { test: popup.cfg.test }), ...extra };
    if (name === 'open') lastTrigger.set(popup.cfg.key, extra.trigger ?? '');
    document.dispatchEvent(new CustomEvent(`popups:${name}`, { detail }));
    if (popup.cfg.analytics && !popup.cfg.preview && analyticsAllowed(consentManager(window, document))) {
      sendAnalytics(window, name, { key: detail.key, trigger: lastTrigger.get(detail.key) ?? '', test: popup.cfg.test ?? '' });
    }
  };

  const mount = (popup) => {
    if (popup.dialog) return popup.dialog;
    const dialog = document.importNode(popup.template.content, true).querySelector('dialog');
    if (!dialog) return null;
    // Customizer preview: the builder selects elements by data-id; the copy must not compete.
    if (popup.cfg.preview) for (const el of dialog.querySelectorAll('[data-id]')) el.removeAttribute('data-id');
    // External link warning: "Continue" and "Stay" under the content, unless the author made their own.
    if (popup.cfg.external && !dialog.querySelector('[data-popups-continue]')) {
      const actions = document.createElement('div');
      actions.className = 'popups-dialog__actions uk-margin-top';
      const button = (className, attribute, text) => {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = `uk-button ${className}`;
        el.setAttribute(attribute, '');
        el.dataset.popupsText = text;
        el.textContent = text;
        return el;
      };
      actions.append(
        button('uk-button-primary', 'data-popups-continue', String(popup.cfg.external.continue ?? '')),
        ' ',
        button('uk-button-default', 'data-popups-close', String(popup.cfg.external.stay ?? '')),
      );
      (dialog.querySelector('.popups-dialog__body') ?? dialog).append(actions);
    }
    document.body.append(dialog);

    dialog.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      if (target?.closest('[data-popups-convert]')) {
        remember(popup.cfg, env(), true);
        popup.converted = true;
        emit('convert', popup);
      }
      if (target?.closest('[data-popups-continue]')) {
        event.preventDefault();
        const leaving = popup.leaving;
        popup.leaving = null;
        shut(dialog, 'continue');
        if (leaving) follow(leaving);
      } else if (target?.closest('[data-popups-close]')) {
        event.preventDefault();
        shut(dialog, 'button');
      } else if (popup.cfg.backdropClose && popup.cfg.layout === 'modal' && isBackdropClick(dialog, event)) {
        shut(dialog, 'backdrop');
      }
    });
    // Escape on a modal: the browser closes it after "cancel".
    dialog.addEventListener('cancel', () => closeReasons.set(dialog, 'escape'));

    dialog.addEventListener('close', () => {
      popup.leaving = null; // closed without "Continue": the visitor stays
      popup.stopTimer?.();
      pauseMedia(dialog);
      remember(popup.cfg, env());
      // Non-modal popups: give focus back only when it was inside the popup. The visitor may have
      // moved on (typing in another field) since it appeared.
      const hadFocus = popup.shownModal || dialog.contains(document.activeElement);
      const reason = closeReasons.get(dialog) ?? 'other';
      closeReasons.delete(dialog);
      emit('close', popup, { reason, trigger: lastTrigger.get(popup.cfg.key) ?? '', converted: Boolean(popup.converted) });
      if (hadFocus && popup.opener?.isConnected) popup.opener.focus();
      popup.opener = null;
      // "Then open": the next popup opens at once, ahead of the queue (it continues this one).
      const { chain, chainOn } = popup.cfg;
      const chained = chain && (chainOn !== 'convert' || popup.converted) ? byKey.get(chain) : null;
      const next = chained && chained !== popup && chained.template.isConnected ? { popup: chained, trigger: 'chain' } : null;
      popup.converted = false;
      if (current === popup) {
        current = null;
        const waiting = handover ?? next ?? queue.shift();
        handover = null;
        if (waiting) open(waiting.popup, waiting.trigger, waiting.opener ?? null, true);
      } else if (next) {
        open(next.popup, next.trigger);
      }
    });

    popup.dialog = dialog;
    return dialog;
  };

  const flushBatch = () => {
    // Array#sort is stable: equal priorities keep the order they asked in.
    const requests = batch.splice(0).sort((a, b) => priorityOf(b) - priorityOf(a));
    for (const { popup, trigger } of requests) open(popup, trigger, null, true);
  };

  const open = (popup, trigger, opener = null, now = false) => {
    const safeMode = mobileSafe(popup.cfg, { width: window.innerWidth, trigger });
    const modal = isModal(popup.cfg) && !safeMode;
    const automatic = !isManual(trigger);
    // Links and buttons ignore devices, sources and countries (a click is the visitor's choice),
    // but not the schedule: an old newsletter link must not open an ended campaign, also from a
    // cached page. The customizer's "Preview" always opens.
    if (!automatic && !popup.cfg.preview && !inSchedule(popup.cfg)) return;
    // Never cover YOOtheme's consent banner with an automatic modal: wait for the visitor's choice.
    if (modal && automatic && consentBannerVisible()) {
      whenConsentBannerGone(() => open(popup, trigger, opener));
      return;
    }
    // "Skip if another modal popup already opened on this page": checked again when its turn comes.
    if (modal && automatic && popup.cfg.skipIfShown && modalsShown > 0 && current !== popup) return;
    // One modal at a time: later ones wait for the current one to close, by priority.
    if (modal && current && current !== popup) {
      // A link or button inside the open popup ("See the offer") swaps popups at once instead of
      // waiting for this one to close. Focus later returns to what opened the first popup: the
      // link that opened the second one is gone with it.
      if (!automatic && opener && current.dialog?.contains(opener)) {
        const previous = current;
        handover = { popup, trigger, opener: previous.opener };
        previous.opener = null;
        shut(previous.dialog, 'swap');
        return;
      }
      enqueue(queue, { popup, trigger });
      return;
    }
    // Automatic modals asking at the same moment (e.g. several "on page load"): highest priority first.
    if (modal && automatic && !now) {
      if (!batch.some((request) => request.popup === popup)) batch.push({ popup, trigger });
      if (batch.length === 1) setTimeout(flushBatch, 0);
      return;
    }
    // Site code may veto this opening (popups:beforeopen + preventDefault). The next queued modal
    // then gets its turn, as if this one had opened and closed.
    const detail = { key: popup.cfg.key, ...(popup.cfg.test && { test: popup.cfg.test }), trigger };
    if (!popup.dialog?.open && !document.dispatchEvent(new CustomEvent('popups:beforeopen', { detail, cancelable: true }))) {
      if (modal && !current) {
        const waiting = queue.shift();
        if (waiting) open(waiting.popup, waiting.trigger, waiting.opener ?? null, true);
      }
      return;
    }
    const dialog = mount(popup);
    if (!dialog || dialog.open) return;
    dialog.classList.toggle('popups-dialog--safe', safeMode);
    if (popup.cfg.external) {
      // The preview has no link: show a sample address.
      const host = popup.leaving?.host ?? 'example.com';
      for (const el of dialog.querySelectorAll('[data-popups-destination]')) el.textContent = host;
      for (const el of dialog.querySelectorAll('[data-popups-text]')) el.textContent = el.dataset.popupsText.replaceAll('%host%', host);
    }

    popup.opener = opener ?? (document.activeElement instanceof HTMLElement ? document.activeElement : null);
    popup.shownModal = modal; // safe mode shows a modal popup as a bar
    if (modal) {
      current = popup;
      modalsShown++;
      dialog.showModal();
      // On touch devices do not focus a text field: the keyboard would cover the popup.
      const focused = document.activeElement;
      if (matchMedia('(pointer: coarse)').matches && focused?.matches?.('input, textarea, select')) {
        dialog.focus();
      }
    } else {
      // Bars and slide-ins are non-modal: show() would move focus into them, pulling keyboard and screen-reader
      // users away from the page. Keep focus where it was.
      const previous = document.activeElement;
      dialog.show();
      if (previous instanceof HTMLElement && previous !== document.body) previous.focus({ preventScroll: true });
      else if (document.activeElement instanceof HTMLElement) document.activeElement.blur();
    }
    if (popup.cfg.autoClose > 0 && !popup.cfg.preview) popup.stopTimer = autoClose(dialog, popup.cfg.autoClose);
    emit('open', popup, { trigger });
  };

  const popups = [];
  const byKey = new Map();
  // Reads the popups on the page. Called again when a manual opener names a popup that is not
  // known, or whose template was replaced: the customizer re-renders the preview in place, so a
  // popup added (or edited) after the page loaded must still open from its "Preview" button.
  const scan = () => {
    for (const script of document.querySelectorAll('script[data-popups-config]')) {
      let cfg;
      try {
        cfg = JSON.parse(script.textContent);
      } catch {
        continue;
      }
      const template = document.querySelector(`template[data-popups="${CSS.escape(cfg.key)}"]`);
      if (!template) continue;
      const known = byKey.get(cfg.key);
      if (!known) {
        const popup = { cfg, template, dialog: null, opener: null };
        popups.push(popup);
        byKey.set(cfg.key, popup);
      } else if (known.template !== template && !known.template.isConnected && !known.dialog?.open) {
        known.cfg = cfg;
        known.template = template;
        known.dialog?.remove();
        known.dialog = null;
      }
    }
  };
  scan();

  // A/B tests: one variation per visitor and test, sticky (see variantFor).
  const chosen = new Map();
  for (const popup of popups) {
    const { test } = popup.cfg;
    if (!test || chosen.has(test)) continue;
    const variants = popups.filter((p) => p.cfg.test === test).map((p) => ({ key: p.cfg.key, weight: p.cfg.weight }));
    chosen.set(test, pickVariant(variants, variantNumber(test, env())));
  }
  const inTest = (popup) => !popup.cfg.test || chosen.get(popup.cfg.test) === popup.cfg.key;

  // Manual openers work for every popup: links to #key (also "/this-page#key") and
  // [data-popups-open="key"]. Capture phase: YOOtheme puts uk-scroll on menu links with a "#", and
  // UIkit's handler (on document too) would scroll to the top unless the event is already handled.
  document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;
    const link = target.closest('a[href*="#"]');
    const linked = link ? keyFromHref(link.getAttribute('href'), location.href) : null;
    const wanted = linked ?? target.closest('[data-popups-open]')?.getAttribute('data-popups-open');
    if (wanted?.startsWith('popups-') && !byKey.get(wanted)?.template.isConnected) scan();
    for (const popup of popups) {
      const { key, trigger, selector } = popup.cfg;
      let opener = linked === key ? link : target.closest(`[data-popups-open="${CSS.escape(key)}"]`);
      if (!opener && trigger === 'click' && selector && inTest(popup)) {
        try {
          opener = target.closest(selector);
        } catch {
          opener = null; // invalid selector typed in the builder
        }
      }
      if (opener) {
        if (opener.matches('a[href*="#"]')) event.preventDefault();
        open(popup, 'click', opener);
        return;
      }
    }
  }, true);

  // Escape closes a bar or slide-in when focus is inside it (modals get Escape from <dialog>).
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || event.defaultPrevented) return;
    const dialog = document.activeElement?.closest?.('dialog[data-popups-dialog][open]');
    if (dialog && !dialog.matches(':modal')) {
      event.preventDefault();
      shut(dialog, 'escape');
    }
  });

  // "page#key" from another page or a newsletter: open that popup on arrival.
  // Also "?popup=key", for links where a "#" gets lost (some mail and ad tools strip it).
  const fromHash = keyFromHref(location.hash, location.href) ?? keyFromSearch(location.search);
  const linkedPopup = fromHash ? popups.find((p) => p.cfg.key === fromHash) : null;
  if (linkedPopup) open(linkedPopup, 'link');

  // Public API for the site's own code: window.BuilderPopups. Keys may be typed with or without
  // "popups-" and "#". Code that runs before this script can queue functions:
  // (window.BuilderPopups ||= []).push((api) => api.open('thanks')).
  const find = (key) => {
    const wanted = normalizeKey(key);
    if (!wanted) return null;
    if (!byKey.get(wanted)?.template.isConnected) scan();
    const popup = byKey.get(wanted);
    return popup?.template.isConnected ? popup : null;
  };
  const api = Object.freeze({
    /** Opens a popup (or queues it behind the open one). False when unknown or outside its schedule. */
    open(key) {
      const popup = find(key);
      if (!popup || (!popup.cfg.preview && !inSchedule(popup.cfg))) return false;
      open(popup, 'api');
      return true;
    },
    /** Closes one popup, or every open one without a key. True when something closed. */
    close(key) {
      const targets = key == null ? popups : [find(key)];
      let closed = false;
      for (const popup of targets) {
        if (popup?.dialog?.open) {
          shut(popup.dialog, 'api');
          closed = true;
        }
      }
      return closed;
    },
    isOpen: (key) => Boolean(find(key)?.dialog?.open),
    /** True when a frequency cap or a past conversion stops the popup's automatic trigger. */
    isCapped: (key) => {
      const popup = find(key);
      return popup ? capped(popup.cfg, env()) : false;
    },
    /**
     * Clears the cap and conversion stored for a popup (also one that is not on this page). Takes
     * effect on the next page view, or for triggers that can fire again (hover, event).
     */
    resetCap(key) {
      const wanted = normalizeKey(key);
      if (!wanted) return false;
      forget(wanted, env());
      return true;
    },
    /** Keys of the popups on this page. */
    keys: () => (scan(), popups.filter((p) => p.template.isConnected).map((p) => p.cfg.key)),
  });
  const queued = window.BuilderPopups;
  window.BuilderPopups = api;
  if (Array.isArray(queued)) for (const callback of queued) if (typeof callback === 'function') safe(() => callback(api));
  document.dispatchEvent(new CustomEvent('popups:ready', { detail: { keys: api.keys() } }));

  const source = visitorSource(env().allowed);

  // Arm automatic triggers only once the consent manager knows whether its banner will show.
  afterConsentInit(() => {
    for (const popup of popups) {
      const { cfg } = popup;
      if (cfg.trigger === 'click' || popup === linkedPopup || !inTest(popup)) continue;
      if (capped(cfg, env()) || !allowedHere(cfg, { width: window.innerWidth }) || !sourceAllowed(cfg, source)) continue;
      if (needsCountry(cfg)) {
        visitorCountry(env().allowed).then((country) => countryAllowed(cfg, country) && arm(popup));
      } else {
        arm(popup);
      }
    }
  });

  function arm(popup) {
    const { cfg } = popup;
    if (cfg.trigger === 'load') {
      open(popup, 'load');
    } else if (cfg.trigger === 'delay') {
      const fire = () => {
        // Do not open in a background tab: wait until the visitor comes back.
        if (document.hidden) {
          document.addEventListener('visibilitychange', fire, { once: true });
        } else {
          open(popup, 'delay');
        }
      };
      setTimeout(fire, cfg.delay * 1000);
    } else if (cfg.trigger === 'scroll') {
      const onScroll = () => {
        const doc = document.documentElement;
        if (scrollReached(cfg.scroll, { scrollY: window.scrollY, scrollHeight: doc.scrollHeight, viewport: window.innerHeight })) {
          removeEventListener('scroll', onScroll);
          open(popup, 'scroll');
        }
      };
      addEventListener('scroll', onScroll, { passive: true });
      onScroll();
    } else if (cfg.trigger === 'exit') {
      armExitIntent(() => open(popup, 'exit'));
    } else if (cfg.trigger === 'visible') {
      armVisible(cfg.selector, () => open(popup, 'visible'));
    } else if (cfg.trigger === 'idle') {
      armIdle(cfg.idle, () => open(popup, 'idle'));
    } else if (cfg.trigger === 'hover') {
      // May fire on every hover: re-check the cap each time ("once per session" stops after one).
      armHover(cfg.selector, () => !capped(cfg, env()) && open(popup, 'hover'));
    } else if (cfg.trigger === 'external') {
      // Bubble phase: a site script that handles the link itself (preventDefault) wins.
      document.addEventListener('click', (event) => {
        if (event.defaultPrevented || !plainClick(event)) return;
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link || link.hasAttribute('download') || link.closest('dialog[data-popups-dialog]')) return;
        if (cfg.selector && !matchesSelector(link, cfg.selector)) return;
        const host = externalHost(link.href, location.href, cfg.external?.allow ?? []);
        // Never block a link the popup could not show for: a cap, a consent banner, another modal.
        if (!host || capped(cfg, env()) || consentBannerVisible() || current) return;
        event.preventDefault();
        popup.leaving = { href: link.href, target: link.getAttribute('target') ?? '', host };
        open(popup, 'external', link, true);
        if (!popup.dialog?.open) {
          const leaving = popup.leaving;
          popup.leaving = null;
          if (leaving) follow(leaving);
        }
      });
    } else if (cfg.trigger === 'event' && validEventName(cfg.event)) {
      // May fire many times (each form sent): re-check the cap every time.
      document.addEventListener(cfg.event, (event) => {
        // Its own popups:close / popups:open would reopen it at once (frequency "every page view").
        if (event.detail?.key === cfg.key) return;
        if (cfg.selector && !matchesSelector(event.target, cfg.selector)) return;
        if (!capped(cfg, env())) open(popup, 'event');
      });
    }
  }
}

const SOURCE_KEY = 'popups:source';

/**
 * The visitor's random number for an A/B test, in [0, 1): kept for good with consent for
 * functional storage, for the session without it (no storage: a new pick per page view).
 */
function variantNumber(test, { local, session, allowed }) {
  const store = allowed ? local : session;
  const name = `popups:ab:${test}`;
  const kept = Number(safe(() => store?.getItem(name)));
  if (kept > 0 && kept < 1) return kept;
  const r = Math.random() || 0.5;
  safe(() => store?.setItem(name, String(r)));
  return r;
}

/** The traffic source of this visit, remembered for the session when storage is allowed. */
function visitorSource(storageOk) {
  const session = storageOk ? safe(() => window.sessionStorage) : null;
  const stored = safe(() => JSON.parse(session?.getItem(SOURCE_KEY) ?? 'null'));
  const source = trafficSource({ search: location.search, referrer: document.referrer, host: location.hostname }, stored);
  safe(() => session?.setItem(SOURCE_KEY, JSON.stringify(source)));
  return source;
}

const COUNTRY_KEY = 'popups:country';
const TRACE_TIMEOUT_MS = 1500;
let countryLookup = null;

/**
 * The visitor's country, looked up once per page: a <meta name="popups-country"> added by an
 * edge worker, else Cloudflare's /cdn-cgi/trace (same origin, never cached). Kept for the session
 * only when storage is allowed. Resolves to null when it cannot be told.
 */
function visitorCountry(storageOk) {
  countryLookup ??= (async () => {
    const meta = document.querySelector('meta[name="popups-country"]')?.content?.trim().toUpperCase();
    if (meta && /^[A-Z]{2}$/.test(meta)) return meta;
    const session = storageOk ? safe(() => window.sessionStorage) : null;
    const cached = safe(() => session?.getItem(COUNTRY_KEY));
    if (cached) return cached === '-' ? null : cached;
    let country = null;
    try {
      const abort = new AbortController();
      const timer = setTimeout(() => abort.abort(), TRACE_TIMEOUT_MS);
      const res = await fetch('/cdn-cgi/trace', { cache: 'no-store', credentials: 'omit', signal: abort.signal });
      clearTimeout(timer);
      if (res.ok) country = countryFromTrace(await res.text());
    } catch {
      // Not behind Cloudflare, offline or blocked: unknown country.
    }
    safe(() => session?.setItem(COUNTRY_KEY, country ?? '-'));
    return country;
  })();
  return countryLookup;
}

/** Goes where the link pointed, in the window it asked for ("_blank": a new tab, without opener). */
function follow({ href, target }) {
  if (!/^https?:/i.test(href)) return;
  if (target && target !== '_self') window.open(href, target, 'noopener');
  else location.assign(href);
}

const matchesSelector = (target, selector) => {
  try {
    return target instanceof Element && target.closest(selector) !== null;
  } catch {
    return false; // invalid selector typed in the builder
  }
};

/** Exit intent, once per page: pointer leaving through the top, or a fast scroll up on touch. */
function armExitIntent(fire) {
  const since = performance.now();
  let done = false;
  const go = () => {
    if (done || performance.now() - since < EXIT_MIN_MS) return;
    done = true;
    document.removeEventListener('mouseout', onMouseOut);
    removeEventListener('scroll', onScroll);
    fire();
  };
  const onMouseOut = (event) => isExitIntent(event) && go();
  const detect = scrollUpDetector({ viewport: window.innerHeight });
  const onScroll = () =>
    detect({ y: window.scrollY, t: performance.now(), scrollHeight: document.documentElement.scrollHeight }) && go();
  document.addEventListener('mouseout', onMouseOut);
  if (matchMedia('(pointer: coarse)').matches) addEventListener('scroll', onScroll, { passive: true });
}

/** Opens when an element matching the selector is at least half visible. */
function armVisible(selector, fire) {
  let targets = [];
  try {
    targets = selector ? [...document.querySelectorAll(selector)] : [];
  } catch {
    return; // invalid selector typed in the builder
  }
  if (!targets.length) return;
  const observer = new IntersectionObserver((entries) => {
    if (entries.some((e) => e.isIntersecting)) {
      observer.disconnect();
      fire();
    }
  }, { threshold: 0.5 });
  targets.forEach((t) => observer.observe(t));
}

const HOVER_MS = 300; // a pointer only passing over the element does not count

/** Opens when a mouse pointer rests on an element matching the selector (never on touch). */
function armHover(selector, fire) {
  if (!selector) return;
  let timer = null;
  let over = null;
  document.addEventListener('pointerover', (event) => {
    if (event.pointerType !== 'mouse') return;
    const target = event.target instanceof Element ? event.target : null;
    let el = null;
    try {
      el = target?.closest(selector) ?? null;
    } catch {
      return; // invalid selector typed in the builder
    }
    if (!el || el === over) return;
    over = el;
    clearTimeout(timer);
    timer = setTimeout(fire, HOVER_MS);
  });
  document.addEventListener('pointerout', (event) => {
    if (over && !(event.relatedTarget instanceof Node && over.contains(event.relatedTarget))) {
      over = null;
      clearTimeout(timer);
    }
  });
}

/**
 * "Close by itself after N seconds". The countdown pauses while the pointer is over the popup's box
 * (not the backdrop) and stops for good once the visitor clicks or types inside it: they are using
 * it. Returns a function that cancels it.
 */
function autoClose(dialog, seconds) {
  const controller = new AbortController();
  const { signal } = controller;
  let left = seconds * 1000;
  let started = 0;
  let timer = null;
  const run = () => {
    if (timer || signal.aborted) return;
    started = performance.now();
    timer = setTimeout(() => {
      controller.abort();
      shut(dialog, 'auto');
    }, left);
  };
  const pause = () => {
    if (!timer) return;
    clearTimeout(timer);
    timer = null;
    left -= performance.now() - started;
  };
  const stop = () => {
    pause();
    controller.abort();
  };
  document.addEventListener('pointermove', (event) => {
    const r = dialog.getBoundingClientRect();
    const inside = event.clientX >= r.left && event.clientX <= r.right && event.clientY >= r.top && event.clientY <= r.bottom;
    if (inside) pause();
    else run();
  }, { signal, passive: true });
  dialog.addEventListener('pointerdown', (event) => {
    if (!isBackdropClick(dialog, event)) stop();
  }, { signal });
  dialog.addEventListener('keydown', (event) => event.key !== 'Escape' && stop(), { signal });
  run();
  return stop;
}

/** Opens after `seconds` without pointer, key, scroll or touch activity. */
function armIdle(seconds, fire) {
  const events = ['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart'];
  let timer;
  const stop = () => events.forEach((e) => removeEventListener(e, reset, true));
  const reset = () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      if (document.hidden) return reset();
      stop();
      fire();
    }, seconds * 1000);
  };
  events.forEach((e) => addEventListener(e, reset, { capture: true, passive: true }));
  reset();
}

// --- Consent managers ---------------------------------------------------------------------------
// Each one answers the same questions: may we store (functional) or measure (statistics), is its
// banner on screen, and has it decided yet whether to show it. Detected on every call (scripts may
// load late), first match wins. All of them are third-party code: feature-detected, never assumed.

const hasClass = (doc, selector) => safe(() => doc.querySelector(selector)) != null;

/**
 * Complianz's own rule (cmplz_has_consent), without its side effects (it writes cookies and fires
 * events on every call): "allow" passes; no choice yet passes only in opt-out regions; with Do Not
 * Track or Global Privacy Control (when the site enables it) only an explicit "allow" counts. Functional storage maps to "preferences": Complianz's
 * "functional" means strictly necessary, and remembering a closed popup is not.
 */
export const complianzAllows = (value, consentType, doNotTrack = false) => {
  if (value === 'allow') return true;
  if (doNotTrack) return false;
  return value === '' && (consentType === 'optout' || consentType === 'other');
};

const PROVIDERS = [
  // A site's own consent tool (any CMS): window.BuilderPopupsConsent = { hasConsent(category),
  // bannerVisible?(), pending?() }, then dispatch "popups:consent-init" / "popups:consent-change".
  (win) => {
    const custom = win.BuilderPopupsConsent;
    if (!custom || typeof custom.hasConsent !== 'function') return null;
    return {
      name: 'custom',
      hasConsent: (category) => custom.hasConsent(category) === true,
      bannerVisible: () => safe(() => custom.bannerVisible?.()) === true,
      pending: () => safe(() => custom.pending?.()) === true,
      events: ['popups:consent-init', 'popups:consent-change'],
    };
  },
  // Complianz (WordPress): its settings (window.complianz) are printed inline, its deferred script
  // may run after this one and builds the banner .cmplz-cookiebanner (cmplz-show / cmplz-dismissed)
  // inside #cmplz-cookiebanner-container.
  (win, doc) => {
    const ready = typeof win.cmplz_get_cookie === 'function' && win.complianz;
    if (!ready && !win.complianz && !hasClass(doc, '#cmplz-cookiebanner-container, .cmplz-cookiebanner')) return null;
    const category = { functional: 'preferences', statistics: 'statistics' };
    return {
      name: 'complianz',
      hasConsent: (name) =>
        Boolean(ready) &&
        complianzAllows(
          String(safe(() => win.cmplz_get_cookie(category[name] ?? name)) ?? ''),
          win.complianz.consenttype,
          Boolean(win.complianz.do_not_track_enabled) && (win.navigator?.doNotTrack === '1' || Boolean(win.navigator?.globalPrivacyControl)),
        ),
      bannerVisible: () => hasClass(doc, '.cmplz-cookiebanner.cmplz-show:not(.cmplz-hidden)'),
      // No banner at all once its script ran (a region without consent rules): nothing to wait for.
      pending: () =>
        !ready || (hasClass(doc, '.cmplz-cookiebanner') && !hasClass(doc, '.cmplz-cookiebanner.cmplz-show, .cmplz-cookiebanner.cmplz-dismissed')),
      events: ['cmplz_cookie_warning_loaded', 'cmplz_banner_status', 'cmplz_status_change'],
    };
  },
  // CookieYes (WordPress): getCkyConsent(); the banner .cky-consent-container is built from
  // <template id="ckyBannerTemplate"> on DOM ready and hidden with cky-hide (or removed).
  (win, doc) => {
    const get = typeof win.getCkyConsent === 'function' ? win.getCkyConsent : null;
    if (!get && !doc.getElementById?.('ckyBannerTemplate')) return null;
    const category = { functional: 'functional', statistics: 'analytics' };
    const state = () => safe(() => get?.()) ?? null;
    return {
      name: 'cookieyes',
      hasConsent: (name) => state()?.categories?.[category[name] ?? name] === true,
      bannerVisible: () => hasClass(doc, '.cky-consent-container:not(.cky-hide)'),
      pending: () => !get || (!state()?.isUserActionCompleted && !hasClass(doc, '.cky-consent-container')),
      events: ['cookieyes_consent_update'],
    };
  },
  // YOOtheme's consent manager (internal, undocumented API): consent.js clones
  // <template id="consent-banner"> into the page and keeps it as consent.element until the visitor
  // chooses; the choice fires "yootheme:consent.change" on document.
  (win, doc) => {
    const consent = () => win.yootheme?.consent;
    const template = hasClass(doc, 'template#consent-banner');
    if (!consent() && !template) return null;
    return {
      name: 'yootheme',
      // Not loaded yet, or no API: allowed, as before 0.7 (the banner wait still applies).
      hasConsent: (name) => {
        const c = consent();
        return !c || typeof c.hasConsent !== 'function' || c.hasConsent(name) === true;
      },
      bannerVisible: () => {
        const el = consent()?.element;
        return typeof Element !== 'undefined' && el instanceof Element && el.isConnected;
      },
      pending: () => template && !consent()?.state,
      events: ['yootheme:consent.init', 'yootheme:consent.change'],
    };
  },
];

/** The consent manager the page uses, or null when there is none (everything allowed). */
export const consentManager = (win, doc) => {
  for (const detect of PROVIDERS) {
    const found = safe(() => detect(win, doc));
    if (found) return found;
  }
  return null;
};

const consentBannerVisible = () => consentManager(window, document)?.bannerVisible() === true;

/** Calls `check` on every consent event and DOM change until it returns true (or `timeout` passes). */
const whenConsent = (check, timeout = 0) => {
  let done = false;
  const finish = () => {
    if (done || !check()) return;
    done = true;
    observer.disconnect();
    clearTimeout(timer);
  };
  const observer = new MutationObserver(finish);
  observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
  for (const name of consentManager(window, document)?.events ?? []) document.addEventListener(name, () => setTimeout(finish));
  for (const name of ['DOMContentLoaded', 'load']) addEventListener(name, () => setTimeout(finish), { once: true });
  const timer = timeout ? setTimeout(() => {
    if (!done) {
      done = true;
      observer.disconnect();
      check(true);
    }
  }, timeout) : null;
  setTimeout(finish);
};

const whenConsentBannerGone = (callback) =>
  whenConsent(() => {
    if (consentBannerVisible()) return false;
    callback();
    return true;
  });

/** Runs callback once the consent manager knows whether its banner shows (or right away if there is none). */
const afterConsentInit = (callback, timeout = 3000) => {
  if (!consentManager(window, document)?.pending()) return callback();
  whenConsent((force = false) => {
    if (!force && consentManager(window, document)?.pending()) return false;
    callback();
    return true;
  }, timeout);
};

function safe(get) {
  try {
    return get();
  } catch {
    return null;
  }
}

// Customizer: warn on a popup card whose link another card already uses. The builder re-renders
// cards one at a time, so this runs on every change of the preview page.
export function markDuplicateLinks(root) {
  const seen = new Set();
  for (const code of root.querySelectorAll('code.popups-preview__link')) {
    const duplicate = seen.has(code.textContent);
    seen.add(code.textContent);
    const row = code.parentElement;
    const note = row?.nextElementSibling?.classList.contains('popups-preview__duplicate') ? row.nextElementSibling : null;
    if (duplicate && !note && row) {
      const warning = document.createElement('div');
      warning.className = 'uk-alert uk-alert-warning popups-preview__duplicate';
      warning.textContent = code.dataset.popupsDuplicate ?? '';
      row.after(warning);
    } else if (!duplicate && note) {
      note.remove();
    }
  }
}

// Customizer: "Copy link" on a popup card copies the card's real link (#key, made on the server).
// The Clipboard API needs a secure context (https or localhost); without it the link is selected
// so Ctrl/Cmd+C copies it. Resolves true when the clipboard took it.
export async function copyLink(button, win = window) {
  const code = button.closest('.popups-preview__row')?.querySelector('code.popups-preview__link');
  const link = code?.textContent ?? '';
  if (!link) return false;
  button.dataset.popupsLabel ??= button.textContent;
  try {
    await win.navigator.clipboard.writeText(link);
    button.textContent = button.dataset.popupsCopied || button.dataset.popupsLabel;
    win.setTimeout(() => (button.textContent = button.dataset.popupsLabel), 2000);
    return true;
  } catch {
    const range = win.document.createRange();
    range.selectNodeContents(code);
    const selection = win.getSelection();
    selection?.removeAllRanges();
    selection?.addRange(range);
    return false;
  }
}

if (typeof document !== 'undefined') {
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
  // Only the customizer preview (a frame) has popup cards.
  if (window.self !== window.top) {
    const check = () => markDuplicateLinks(document);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', check, { once: true });
    else check();
    new MutationObserver(check).observe(document.documentElement, { childList: true, subtree: true });
    document.addEventListener('click', (event) => {
      const button = event.target instanceof Element ? event.target.closest('[data-popups-copy]') : null;
      if (!button) return;
      event.preventDefault();
      copyLink(button);
    });
  }
}
