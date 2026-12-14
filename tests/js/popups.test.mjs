// Unit tests for the pure helpers of popups.js (Node's built-in test runner, no dependencies).
import { test } from 'node:test';
import assert from 'node:assert/strict';

import { capped, copyLink, effectiveFrequency, forget, remember, scrollReached, storageAllowed } from '../../modules/popups/assets/popups.js';

const store = () => {
  const m = new Map();
  return { getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k), map: m };
};
const env = (allowed = true, now = 1_000_000) => ({ local: store(), session: store(), allowed, now });
const cfg = (over = {}) => ({ key: 'popups-test', trigger: 'delay', frequency: 'session', days: 7, ...over });

test('storageAllowed: no consent manager means allowed', () => {
  assert.equal(storageAllowed(undefined), true);
  assert.equal(storageAllowed({}), true);
});

test('storageAllowed: follows the functional category and fails closed', () => {
  assert.equal(storageAllowed({ hasConsent: (c) => c === 'functional' }), true);
  assert.equal(storageAllowed({ hasConsent: () => false }), false);
  assert.equal(storageAllowed({ hasConsent: () => { throw new Error('x'); } }), false);
});

test('"days" falls back to "session" without consent', () => {
  assert.equal(effectiveFrequency(cfg({ frequency: 'days' }), false), 'session');
  assert.equal(effectiveFrequency(cfg({ frequency: 'days' }), true), 'days');
});

test('session cap: shown once per session', () => {
  const e = env();
  const c = cfg();
  assert.equal(capped(c, e), false);
  remember(c, e);
  assert.equal(capped(c, e), true);
  assert.equal(e.local.map.size, 0, 'session cap never writes localStorage');
});

test('days cap: expires after N days', () => {
  const e = env(true, 0);
  const c = cfg({ frequency: 'days', days: 2 });
  remember(c, { ...e, now: 1 });
  assert.equal(capped(c, { ...e, now: 1 + 864e5 }), true);
  assert.equal(capped(c, { ...e, now: 1 + 2 * 864e5 }), false);
});

test('days cap without consent uses sessionStorage only', () => {
  const e = env(false);
  const c = cfg({ frequency: 'days' });
  remember(c, e);
  assert.equal(e.local.map.size, 0);
  assert.equal(capped(c, e), true);
});

test('always: never capped', () => {
  const e = env();
  const c = cfg({ frequency: 'always' });
  remember(c, e);
  assert.equal(capped(c, e), false);
});

test('conversion stops the popup for good', () => {
  const e = env();
  const c = cfg({ frequency: 'always' });
  remember(c, e, true);
  assert.equal(capped(c, e), true);
  assert.ok(e.local.getItem('popups-test:converted'));
});

test('click popups are never capped', () => {
  const e = env();
  const c = cfg({ trigger: 'click' });
  remember(c, e, true);
  assert.equal(capped(c, e), false);
});

test('blocked storage never caps and never throws', () => {
  const broken = { getItem: () => { throw new Error('denied'); }, setItem: () => { throw new Error('denied'); } };
  const e = { local: broken, session: broken, allowed: true };
  assert.doesNotThrow(() => remember(cfg(), e));
  assert.equal(capped(cfg(), e), false);
});

test('forget clears caps and conversions in both stores, and only for that popup', () => {
  const e = env();
  const c = cfg({ frequency: 'days' });
  remember(c, e);
  remember(c, e, true);
  remember(cfg({ frequency: 'session' }), e);
  e.session.setItem('popups-other', '1');
  assert.equal(capped(c, e), true);
  forget('popups-test', e);
  assert.equal(capped(c, e), false);
  assert.equal(capped(cfg({ frequency: 'session' }), e), false);
  assert.equal(e.session.getItem('popups-other'), '1');
});

test('forget never throws on blocked storage', () => {
  const broken = { removeItem: () => { throw new Error('SecurityError'); } };
  assert.doesNotThrow(() => forget('popups-test', { local: broken, session: null }));
});

test('scrollReached', () => {
  assert.equal(scrollReached(50, { scrollY: 0, scrollHeight: 800, viewport: 800 }), true, 'page too short');
  assert.equal(scrollReached(50, { scrollY: 100, scrollHeight: 1800, viewport: 800 }), false);
  assert.equal(scrollReached(50, { scrollY: 500, scrollHeight: 1800, viewport: 800 }), true);
});

test('deviceFor uses UIkit breakpoints', async () => {
  const { deviceFor } = await import('../../modules/popups/assets/popups.js');
  assert.equal(deviceFor(639), 'mobile');
  assert.equal(deviceFor(640), 'tablet');
  assert.equal(deviceFor(959), 'tablet');
  assert.equal(deviceFor(960), 'desktop');
});

test('allowedHere: devices and schedule', async () => {
  const { allowedHere } = await import('../../modules/popups/assets/popups.js');
  const c = cfg({ devices: ['desktop'], start: 1000, end: 2000 });
  assert.equal(allowedHere(c, { width: 1200, now: 1500 }), true);
  assert.equal(allowedHere(c, { width: 400, now: 1500 }), false, 'wrong device');
  assert.equal(allowedHere(c, { width: 1200, now: 999 }), false, 'before start');
  assert.equal(allowedHere(c, { width: 1200, now: 2000 }), false, 'at end');
  assert.equal(allowedHere(cfg(), { width: 300, now: 0 }), true, 'no rules');
});

test('isModal: modal and fullscreen block the page, others do not', async () => {
  const { isModal } = await import('../../modules/popups/assets/popups.js');
  assert.equal(isModal({ modal: true, layout: 'fullscreen' }), true);
  assert.equal(isModal({ modal: false, layout: 'slide-in-right' }), false);
  assert.equal(isModal({ layout: 'modal' }), true, 'configs without the modal flag');
  assert.equal(isModal({ layout: 'bar-top' }), false);
});

test('isExitIntent: only leaving through the top edge counts', async () => {
  const { isExitIntent } = await import('../../modules/popups/assets/popups.js');
  assert.equal(isExitIntent({ relatedTarget: null, clientY: -1 }), true);
  assert.equal(isExitIntent({ relatedTarget: null, clientY: 0 }), true);
  assert.equal(isExitIntent({ relatedTarget: null, clientY: 300 }), false, 'left through a side');
  assert.equal(isExitIntent({ relatedTarget: {}, clientY: -1 }), false, 'moved to another element');
});

test('scrollUpDetector: fast scroll up after reading, not before', async () => {
  const { scrollUpDetector } = await import('../../modules/popups/assets/popups.js');
  const viewport = 800;
  const scrollHeight = 4000; // max scroll 3200
  const shallow = scrollUpDetector({ viewport });
  assert.equal(shallow({ y: 400, t: 0, scrollHeight }), false);
  assert.equal(shallow({ y: 100, t: 100, scrollHeight }), false, 'only 12% read');

  const deep = scrollUpDetector({ viewport });
  assert.equal(deep({ y: 1200, t: 0, scrollHeight }), false);
  assert.equal(deep({ y: 1150, t: 1000, scrollHeight }), false, 'slow drift');
  assert.equal(deep({ y: 900, t: 1200, scrollHeight }), true, 'jumped up 250px (> viewport/4) in 200ms');

  const slow = scrollUpDetector({ viewport });
  slow({ y: 1200, t: 0, scrollHeight });
  assert.equal(slow({ y: 900, t: 2000, scrollHeight }), false, 'same distance but over 2s');
});

test('validEventName', async () => {
  const { validEventName } = await import('../../modules/popups/assets/popups.js');
  assert.equal(validEventName('wpcf7mailsent'), true);
  assert.equal(validEventName('popups:form.sent'), true);
  assert.equal(validEventName(''), false);
  assert.equal(validEventName('a b'), false);
  assert.equal(validEventName(undefined), false);
});

// --- M5 ----------------------------------------------------------------------------------------
import { analyticsAllowed, countryAllowed, countryFromTrace, needsCountry, sendAnalytics } from '../../modules/popups/assets/popups.js';
import { enqueue } from '../../modules/popups/assets/popups.js';

test('countryAllowed: show list, hide list, unknown country', () => {
  const show = { countries: { show: ['BR', 'PT'], hide: [] } };
  const hide = { countries: { show: [], hide: ['US'] } };
  const both = { countries: { show: ['BR'], hide: ['BR'] } };
  assert.equal(countryAllowed(show, 'BR'), true);
  assert.equal(countryAllowed(show, 'US'), false);
  assert.equal(countryAllowed(show, null), false, 'unknown country fails a show list');
  assert.equal(countryAllowed(hide, 'US'), false);
  assert.equal(countryAllowed(hide, 'BR'), true);
  assert.equal(countryAllowed(hide, null), true, 'unknown country passes a hide list');
  assert.equal(countryAllowed(both, 'BR'), false, 'hide wins');
  assert.equal(countryAllowed({}, null), true, 'old configs pass');
  assert.equal(needsCountry({}), false);
  assert.equal(needsCountry(show), true);
});

test('countryFromTrace reads loc= and ignores unknown codes', () => {
  assert.equal(countryFromTrace('fl=1\nip=203.0.113.9\nloc=BR\ntls=TLSv1.3\n'), 'BR');
  assert.equal(countryFromTrace('loc=XX\n'), null);
  assert.equal(countryFromTrace('loc=T1\n'), null, 'Tor');
  assert.equal(countryFromTrace('<html>not a trace</html>'), null);
  assert.equal(countryFromTrace(undefined), null);
});

test('analyticsAllowed follows the statistics category', () => {
  assert.equal(analyticsAllowed(undefined), true);
  assert.equal(analyticsAllowed({ hasConsent: (c) => c === 'statistics' }), true);
  assert.equal(analyticsAllowed({ hasConsent: (c) => c === 'functional' }), false);
  assert.equal(analyticsAllowed({ hasConsent: () => { throw new Error('x'); } }), false);
});

test('sendAnalytics forwards to the tools present, gtag before dataLayer', () => {
  const calls = [];
  const win = {
    dataLayer: [],
    gtag: (...a) => calls.push(['gtag', ...a]),
    _paq: { push: (a) => calls.push(['matomo', ...a]) },
    plausible: (...a) => calls.push(['plausible', ...a]),
    umami: { track: (...a) => calls.push(['umami', ...a]) },
  };
  assert.deepEqual(sendAnalytics(win, 'open', { key: 'popups-a', trigger: 'delay' }), ['gtag', 'matomo', 'plausible', 'umami']);
  assert.equal(win.dataLayer.length, 0, 'no double count through dataLayer when gtag exists');
  assert.deepEqual(calls[0], ['gtag', 'event', 'popups_open', { popup_key: 'popups-a', popup_trigger: 'delay' }]);
  assert.deepEqual(calls[1], ['matomo', 'trackEvent', 'Popups', 'open', 'popups-a']);

  const gtm = { dataLayer: [] };
  assert.deepEqual(sendAnalytics(gtm, 'convert', { key: 'popups-b' }), ['dataLayer']);
  assert.deepEqual(gtm.dataLayer[0], { event: 'popups_convert', popup_key: 'popups-b', popup_trigger: '' });

  assert.deepEqual(sendAnalytics({}, 'open', { key: 'k' }), [], 'nothing present: nothing sent');
  assert.deepEqual(sendAnalytics({ plausible: () => { throw new Error('broken'); } }, 'open', { key: 'k' }), [], 'a broken tool is skipped');
});

test('enqueue keeps the modal queue in priority order, ties in arrival order, no duplicates', () => {
  const item = (key, priority) => ({ popup: { cfg: { key, priority } }, trigger: 'load' });
  const a = item('a', 0);
  const b = item('b', 5);
  const c = item('c', 0);
  const d = item('d', 5);
  const e = item('e', -3);
  const queue = [];
  for (const request of [a, b, c, d, e, a]) enqueue(queue, request);
  assert.deepEqual(queue.map((q) => q.popup.cfg.key), ['b', 'd', 'a', 'c', 'e']);
  // A missing or non-numeric priority counts as 0.
  const f = { popup: { cfg: { key: 'f' } }, trigger: 'load' };
  enqueue(queue, f);
  assert.deepEqual(queue.map((q) => q.popup.cfg.key), ['b', 'd', 'a', 'c', 'f', 'e']);
});

import { isManual, keyFromHref, mobileSafe, pickVariant, sourceAllowed, sourceMatches, trafficSource } from '../../modules/popups/assets/popups.js';

test('keyFromHref: only links to this page open a popup', () => {
  const here = 'https://example.com/shop/?p=2#top';
  assert.equal(keyFromHref('#popups-offer', here), 'popups-offer');
  assert.equal(keyFromHref('/shop/#popups-offer', here), 'popups-offer');
  assert.equal(keyFromHref('https://example.com/shop/#popups-offer', here), 'popups-offer');
  assert.equal(keyFromHref('/other/#popups-offer', here), null, 'another page: the browser follows the link');
  assert.equal(keyFromHref('https://evil.test/shop/#popups-offer', here), null);
  assert.equal(keyFromHref('#', here), null);
  assert.equal(keyFromHref('/shop/', here), null);
  assert.equal(keyFromHref(null, here), null);
});

test('mobileSafe: automatic modal openings on phones only', () => {
  const cfg = { mobileSafe: true, layout: 'modal', modal: true };
  assert.equal(mobileSafe(cfg, { width: 390, trigger: 'delay' }), true);
  assert.equal(mobileSafe(cfg, { width: 390, trigger: 'click' }), false, 'the visitor asked for it');
  assert.equal(mobileSafe(cfg, { width: 390, trigger: 'link' }), false);
  assert.equal(mobileSafe(cfg, { width: 800, trigger: 'delay' }), false, 'tablet keeps the modal');
  assert.equal(mobileSafe({ ...cfg, mobileSafe: false }, { width: 390, trigger: 'delay' }), false);
  assert.equal(mobileSafe({ mobileSafe: true, layout: 'bar-bottom', modal: false }, { width: 390, trigger: 'delay' }), false);
  assert.equal(isManual('link') && isManual('click') && !isManual('load'), true);
});

test('pickVariant: sticky, order-independent and weighted', () => {
  const a = { key: 'popups-a', weight: 1 };
  const b = { key: 'popups-b', weight: 1 };
  assert.equal(pickVariant([a, b], 0.2), 'popups-a');
  assert.equal(pickVariant([b, a], 0.2), 'popups-a', 'page order does not matter');
  assert.equal(pickVariant([a, b], 0.7), 'popups-b');
  // 3:1 → a gets [0, 0.75).
  assert.equal(pickVariant([{ ...a, weight: 3 }, b], 0.74), 'popups-a');
  assert.equal(pickVariant([{ ...a, weight: 3 }, b], 0.76), 'popups-b');
  assert.equal(pickVariant([a, b], 1), 'popups-b', 'clamped below 1');
  assert.equal(pickVariant([{ key: 'x', weight: 0 }], 0.5), 'x');
  assert.equal(pickVariant([], 0.5), null);
  const counts = { 'popups-a': 0, 'popups-b': 0 };
  for (let i = 0; i < 1000; i++) counts[pickVariant([a, b], i / 1000)]++;
  assert.deepEqual(counts, { 'popups-a': 500, 'popups-b': 500 });
});

test('trafficSource: campaign parameters and external referrer start a visit, other pages keep it', () => {
  const landing = trafficSource({ search: '?UTM_Source=Newsletter&utm_campaign=BF&page=2', referrer: 'https://mail.example.org/x', host: 'shop.test' });
  assert.deepEqual(landing, { params: { utm_source: 'newsletter', utm_campaign: 'bf' }, referrer: 'mail.example.org' });
  const inner = trafficSource({ search: '?page=3', referrer: 'https://shop.test/a', host: 'shop.test' }, landing);
  assert.deepEqual(inner, landing, 'browsing the site keeps the source');
  const google = trafficSource({ search: '', referrer: 'https://www.google.com/', host: 'shop.test' }, landing);
  assert.deepEqual(google, { params: {}, referrer: 'www.google.com' }, 'a new external arrival replaces it');
  assert.deepEqual(trafficSource({}, null), { params: {}, referrer: null });
});

test('sourceAllowed: rules with wildcards, referrer subdomains, hide wins, missing values', () => {
  const source = { params: { utm_source: 'newsletter', utm_campaign: 'bf-2026' }, referrer: 'www.google.com' };
  assert.equal(sourceMatches(['utm_campaign', 'bf-*'], source), true);
  assert.equal(sourceMatches(['utm_source', '*'], source), true);
  assert.equal(sourceMatches(['utm_medium', '*'], source), false);
  assert.equal(sourceMatches(['referrer', 'google.com'], source), true, 'subdomain');
  assert.equal(sourceMatches(['referrer', 'oogle.com'], source), false);
  assert.equal(sourceMatches(['referrer', 'google.*'], { referrer: 'google.de' }), true);
  assert.equal(sourceMatches(['utm_source', 'news.letter'], source), false, 'dots are literal');
  assert.equal(sourceAllowed({}, source), true);
  assert.equal(sourceAllowed({ sources: { show: [['utm_source', 'ads'], ['referrer', 'google.com']], hide: [] } }, source), true);
  assert.equal(sourceAllowed({ sources: { show: [['utm_source', 'ads']], hide: [] } }, source), false);
  assert.equal(sourceAllowed({ sources: { show: [['utm_source', 'newsletter']], hide: [['referrer', 'google.com']] } }, source), false);
  assert.equal(sourceAllowed({ sources: { show: [], hide: [['gclid', '*']] } }, source), true, 'missing value passes hide');
});

test('sendAnalytics adds the A/B test name only when there is one', () => {
  const calls = [];
  sendAnalytics({ gtag: (...args) => calls.push(args) }, 'open', { key: 'popups-a', trigger: 'load', test: 'offer' });
  assert.deepEqual(calls[0], ['event', 'popups_open', { popup_key: 'popups-a', popup_trigger: 'load', popup_test: 'offer' }]);
  const paq = [];
  sendAnalytics({ _paq: paq }, 'open', { key: 'popups-a', test: 'offer' });
  assert.deepEqual(paq[0], ['trackEvent', 'Popups: offer', 'open', 'popups-a']);
});

// "Copy link" on a customizer card: fake button / code / window, no DOM needed.
const card = (link) => {
  const code = { textContent: link };
  const button = {
    textContent: 'Copy link',
    dataset: { popupsCopied: 'Copied' },
    closest: (sel) => (sel === '.popups-preview__row' ? { querySelector: () => (link === null ? null : code) } : null),
  };
  return { button, code };
};
const win = (clipboard) => {
  const timers = [];
  const selected = [];
  return {
    navigator: { clipboard },
    setTimeout: (fn) => timers.push(fn),
    document: { createRange: () => ({ selectNodeContents: (node) => selected.push(node) }) },
    getSelection: () => ({ removeAllRanges() {}, addRange() {} }),
    timers,
    selected,
  };
};

test('copyLink: writes the card link to the clipboard and says so for a moment', async () => {
  const written = [];
  const { button } = card('#popups-we-are-hiring');
  const w = win({ writeText: async (text) => written.push(text) });
  assert.equal(await copyLink(button, w), true);
  assert.deepEqual(written, ['#popups-we-are-hiring']);
  assert.equal(button.textContent, 'Copied');
  w.timers.forEach((fn) => fn());
  assert.equal(button.textContent, 'Copy link');
  // A second click keeps the original label to come back to.
  await copyLink(button, w);
  w.timers.forEach((fn) => fn());
  assert.equal(button.textContent, 'Copy link');
});

test('copyLink: without the Clipboard API (http) the link is selected for Ctrl/Cmd+C', async () => {
  const { button, code } = card('#popups-offer');
  const w = win(undefined);
  assert.equal(await copyLink(button, w), false);
  assert.deepEqual(w.selected, [code]);
  assert.equal(button.textContent, 'Copy link');
});

test('copyLink: a card without a link does nothing', async () => {
  const { button } = card(null);
  assert.equal(await copyLink(button, win({ writeText: async () => assert.fail('no write') })), false);
});

test('inSchedule: start and end dates, old configs pass', async () => {
  const { inSchedule } = await import('../../modules/popups/assets/popups.js');
  assert.equal(inSchedule({}, 5), true);
  assert.equal(inSchedule({ start: 10 }, 5), false);
  assert.equal(inSchedule({ start: 10 }, 10), true);
  assert.equal(inSchedule({ end: 10 }, 9), true);
  assert.equal(inSchedule({ end: 10 }, 10), false);
  assert.equal(inSchedule({ start: 1, end: 10 }, 5), true);
});

// --- 0.6: weekly schedule, ?popup=, pause media, chain ------------------------------------------
import { inSchedule as inSchedule06, inWeek, isManual as isManual06, keyFromSearch, pauseMedia, siteClock } from '../../modules/popups/assets/popups.js';

// 2026-12-14 is a Monday. 08:00 UTC = 09:00 in Berlin (CET, UTC+1).
const MON_0800_UTC = Date.UTC(2026, 11, 14, 8, 0);

test('siteClock: IANA zone, fixed offset, and unknown zone falls back to UTC', () => {
  assert.deepEqual(siteClock(MON_0800_UTC, 'Europe/Berlin'), { day: 1, minutes: 540 });
  assert.deepEqual(siteClock(MON_0800_UTC, '-09:00'), { day: 7, minutes: 1380 });
  assert.deepEqual(siteClock(MON_0800_UTC, 'Not/AZone'), { day: 1, minutes: 480 });
  assert.deepEqual(siteClock(MON_0800_UTC, 'UTC'), { day: 1, minutes: 480 });
});

test('inWeek: days and hour window in the site zone', () => {
  const office = { days: [1, 2, 3, 4, 5], from: 540, to: 1080, tz: 'Europe/Berlin' };
  assert.equal(inWeek(office, MON_0800_UTC), true); // Monday 09:00 Berlin
  assert.equal(inWeek(office, MON_0800_UTC - 60000), false); // 08:59
  assert.equal(inWeek({ ...office, days: [6, 7] }, MON_0800_UTC), false);
  assert.equal(inWeek(null, MON_0800_UTC), true);
  assert.equal(inWeek({ days: [], from: null, to: 600, tz: 'UTC' }, MON_0800_UTC), true);
  assert.equal(inWeek({ days: [], from: 600, to: null, tz: 'UTC' }, MON_0800_UTC), false);
});

test('inWeek: a window across midnight belongs to the day it started', () => {
  const fridayNight = { days: [5], from: 22 * 60, to: 2 * 60, tz: 'UTC' };
  const sat0100 = Date.UTC(2026, 11, 19, 1, 0);
  const fri2300 = Date.UTC(2026, 11, 18, 23, 0);
  const sun0100 = Date.UTC(2026, 11, 20, 1, 0);
  assert.equal(inWeek(fridayNight, fri2300), true);
  assert.equal(inWeek(fridayNight, sat0100), true);
  assert.equal(inWeek(fridayNight, sun0100), false);
  assert.equal(inWeek({ days: [1], from: 22 * 60, to: 2 * 60, tz: 'UTC' }, Date.UTC(2026, 11, 14, 1, 0)), false); // Monday 01:00 = Sunday night
});

test('inSchedule: the weekly schedule joins the start/end dates', () => {
  assert.equal(inSchedule06({ week: { days: [6], from: null, to: null, tz: 'UTC' } }, MON_0800_UTC), false);
  assert.equal(inSchedule06({ start: MON_0800_UTC + 1, week: null }, MON_0800_UTC), false);
  assert.equal(inSchedule06({}, MON_0800_UTC), true);
});

test('keyFromSearch: with or without the prefix, hash or nothing', () => {
  assert.equal(keyFromSearch('?popup=thanks'), 'popups-thanks');
  assert.equal(keyFromSearch('?utm_source=x&popup=popups-thanks-2'), 'popups-thanks-2');
  assert.equal(keyFromSearch('?popup=%23popups-offer'), 'popups-offer');
  assert.equal(keyFromSearch('?popup='), null);
  assert.equal(keyFromSearch(''), null);
});

test('isManual: a chained popup counts as opened by the visitor', () => {
  assert.equal(isManual06('chain'), true);
  assert.equal(isManual06('hover'), false);
});

test('pauseMedia: pauses media, messages YouTube/Vimeo players, reloads YouTube without the API', () => {
  const calls = [];
  const media = { pause: () => calls.push('media') };
  const frame = (src) => {
    const f = { src, sent: [], set: null };
    f.getAttribute = () => f.src;
    f.setAttribute = (_n, v) => (f.set = v);
    f.contentWindow = { postMessage: (m, origin) => f.sent.push([m, origin]) };
    return f;
  };
  const yt = frame('https://www.youtube.com/embed/abc?enablejsapi=1');
  const ytPlain = frame('https://www.youtube-nocookie.com/embed/abc');
  const vimeo = frame('https://player.vimeo.com/video/1');
  const form = frame('https://example.com/form');
  const root = { querySelectorAll: (sel) => (sel === 'video, audio' ? [media] : [yt, ytPlain, vimeo, form]) };
  pauseMedia(root);
  assert.deepEqual(calls, ['media']);
  assert.match(yt.sent[0][0], /pauseVideo/);
  assert.equal(yt.sent[0][1], 'https://www.youtube.com', 'only the player origin, never *');
  assert.equal(ytPlain.set, 'https://www.youtube-nocookie.com/embed/abc');
  assert.match(vimeo.sent[0][0], /"pause"/);
  assert.equal(vimeo.sent[0][1], 'https://player.vimeo.com');
  assert.equal(form.set, null);
  assert.equal(form.sent.length, 0);
  const fake = frame('https://evil.example/?u=youtube.com/embed/x&enablejsapi=1');
  pauseMedia({ querySelectorAll: (sel) => (sel === 'video, audio' ? [] : [fake]) });
  assert.equal(fake.sent.length + (fake.set ? 1 : 0), 0, 'a URL merely containing youtube.com/embed is not a player');
});

// --- 0.7: public API helpers and consent managers ------------------------------------------------
import { complianzAllows, consentManager, isManual as isManual07, normalizeKey } from '../../modules/popups/assets/popups.js';

// A document whose querySelector matches the selectors listed (exactly as the runtime writes them).
const fakeDoc = (selectors = [], ids = []) => ({
  querySelector: (s) => (selectors.includes(s) ? {} : null),
  getElementById: (id) => (ids.includes(id) ? {} : null),
});

test('normalizeKey: name, #name and popups-name are the same popup', () => {
  assert.equal(normalizeKey('thanks'), 'popups-thanks');
  assert.equal(normalizeKey('#thanks'), 'popups-thanks');
  assert.equal(normalizeKey(' popups-thanks '), 'popups-thanks');
  assert.equal(normalizeKey(''), null);
  assert.equal(normalizeKey('#'), null);
  assert.equal(normalizeKey(42), null);
  assert.equal(normalizeKey(undefined), null);
});

test('isManual: BuilderPopups.open counts as manual (no caps, no delay)', () => {
  assert.equal(isManual07('api'), true);
});

test('consentManager: none on a page without a consent tool', () => {
  assert.equal(consentManager({}, fakeDoc()), null);
});

test('complianzAllows: allow passes, deny fails, no choice depends on the region type', () => {
  assert.equal(complianzAllows('allow', 'optin'), true);
  assert.equal(complianzAllows('deny', 'optout'), false);
  assert.equal(complianzAllows('', 'optin'), false);
  assert.equal(complianzAllows('', 'optout'), true);
  assert.equal(complianzAllows('', 'other'), true);
  assert.equal(complianzAllows('', 'optout', true), false, 'Do Not Track: only an explicit allow');
  assert.equal(complianzAllows('allow', 'optout', true), true);
});

test('consentManager: Complianz maps functional to preferences and reads the banner classes', () => {
  const cookies = { preferences: 'allow', statistics: 'deny' };
  const win = { complianz: { consenttype: 'optin' }, cmplz_get_cookie: (name) => cookies[name] ?? '' };
  const shown = consentManager(win, fakeDoc(['#cmplz-cookiebanner-container, .cmplz-cookiebanner', '.cmplz-cookiebanner.cmplz-show:not(.cmplz-hidden)', '.cmplz-cookiebanner.cmplz-show, .cmplz-cookiebanner.cmplz-dismissed']));
  assert.equal(shown.name, 'complianz');
  assert.equal(shown.hasConsent('functional'), true);
  assert.equal(shown.hasConsent('statistics'), false);
  assert.equal(shown.bannerVisible(), true);
  assert.equal(shown.pending(), false);
  const loading = consentManager(win, fakeDoc(['#cmplz-cookiebanner-container, .cmplz-cookiebanner', '.cmplz-cookiebanner']));
  assert.equal(loading.pending(), true, 'banner not processed yet');
  const noBanner = consentManager(win, fakeDoc(['#cmplz-cookiebanner-container, .cmplz-cookiebanner']));
  assert.equal(noBanner.pending(), false, 'script ran and printed no banner: no wait');
  const settingsOnly = consentManager({ complianz: { consenttype: 'optin' } }, fakeDoc());
  assert.equal(settingsOnly?.name, 'complianz', 'deferred script not run yet: its inline settings are enough');
  assert.equal(settingsOnly.pending(), true);
  assert.equal(consentManager({}, fakeDoc(['#cmplz-cookiebanner-container, .cmplz-cookiebanner']))?.name, 'complianz');
  const noScript = consentManager({}, fakeDoc(['#cmplz-cookiebanner-container, .cmplz-cookiebanner']));
  assert.equal(noScript.hasConsent('functional'), false, 'script not loaded: nothing stored for good');
  assert.equal(noScript.pending(), true);
});

test('consentManager: Complianz with Global Privacy Control, when the site honours it', () => {
  const win = { complianz: { consenttype: 'optout', do_not_track_enabled: true }, cmplz_get_cookie: () => '', navigator: { globalPrivacyControl: true } };
  assert.equal(consentManager(win, fakeDoc()).hasConsent('statistics'), false);
  win.complianz.do_not_track_enabled = false;
  assert.equal(consentManager(win, fakeDoc()).hasConsent('statistics'), true);
});

test('consentManager: CookieYes maps statistics to analytics; pending until the banner is built or chosen', () => {
  let state = { isUserActionCompleted: false, categories: { functional: true, analytics: false } };
  const win = { getCkyConsent: () => state };
  const before = consentManager(win, fakeDoc([], ['ckyBannerTemplate']));
  assert.equal(before.name, 'cookieyes');
  assert.equal(before.pending(), true);
  assert.equal(before.hasConsent('functional'), true);
  assert.equal(before.hasConsent('statistics'), false);
  const built = consentManager(win, fakeDoc(['.cky-consent-container', '.cky-consent-container:not(.cky-hide)'], ['ckyBannerTemplate']));
  assert.equal(built.pending(), false);
  assert.equal(built.bannerVisible(), true);
  state = { isUserActionCompleted: true, categories: { functional: false, analytics: true } };
  const chosen = consentManager(win, fakeDoc([], ['ckyBannerTemplate']));
  assert.equal(chosen.pending(), false, 'returning visitor: the banner is never built');
  assert.equal(chosen.hasConsent('functional'), false);
  assert.equal(chosen.hasConsent('statistics'), true);
  win.getCkyConsent = () => {
    throw new Error('broken');
  };
  assert.equal(consentManager(win, fakeDoc()).hasConsent('functional'), false, 'a broken tool fails closed');
});

test('consentManager: YOOtheme keeps the pre-0.7 behaviour', () => {
  const element = undefined;
  const loading = consentManager({}, fakeDoc(['template#consent-banner']));
  assert.equal(loading.name, 'yootheme');
  assert.equal(loading.pending(), true);
  assert.equal(loading.hasConsent('functional'), true, 'not loaded yet: allowed, as before');
  const ready = consentManager({ yootheme: { consent: { state: {}, element, hasConsent: (c) => c === 'statistics' } } }, fakeDoc(['template#consent-banner']));
  assert.equal(ready.pending(), false);
  assert.equal(ready.hasConsent('functional'), false);
  assert.equal(ready.hasConsent('statistics'), true);
  assert.equal(ready.bannerVisible(), false);
});

test('consentManager: a site-registered tool wins over the built-in ones', () => {
  const win = {
    BuilderPopupsConsent: { hasConsent: (c) => c === 'functional', bannerVisible: () => true, pending: () => false },
    getCkyConsent: () => ({}),
  };
  const custom = consentManager(win, fakeDoc());
  assert.equal(custom.name, 'custom');
  assert.equal(custom.hasConsent('functional'), true);
  assert.equal(custom.hasConsent('statistics'), false);
  assert.equal(custom.bannerVisible(), true);
  assert.equal(custom.pending(), false);
  assert.deepEqual(custom.events, ['popups:consent-init', 'popups:consent-change']);
  win.BuilderPopupsConsent = { hasConsent: () => 'yes' };
  assert.equal(consentManager(win, fakeDoc()).hasConsent('functional'), false, 'only true counts');
  win.BuilderPopupsConsent = { bannerVisible: () => true };
  assert.equal(consentManager(win, fakeDoc()).name, 'cookieyes', 'without hasConsent it is ignored');
});

// --- external link warning ---------------------------------------------------------------------
import { externalHost, plainClick } from '../../modules/popups/assets/popups.js';

test('externalHost: another site is external; this site, its subdomains and www are not', () => {
  const here = 'https://www.mysite.com/blog/post';
  assert.equal(externalHost('https://other.org/page', here), 'other.org');
  assert.equal(externalHost('http://www.other.org', here), 'www.other.org');
  assert.equal(externalHost('/contact', here), null);
  assert.equal(externalHost('https://mysite.com/shop', here), null, 'www is ignored');
  assert.equal(externalHost('https://shop.mysite.com', here), null, 'own subdomain');
  assert.equal(externalHost('https://mysite.com.evil.org', here), 'mysite.com.evil.org', 'a lookalike is external');
  assert.equal(externalHost('https://notmysite.com', here), 'notmysite.com');
  assert.equal(externalHost('#popups-offer', here), null);
});

test('externalHost: only http(s) links; mailto, tel and javascript never ask', () => {
  const here = 'https://mysite.com/';
  for (const href of ['mailto:a@b.c', 'tel:+123', 'javascript:void(0)', 'ftp://other.org/f', 'data:text/html,x']) {
    assert.equal(externalHost(href, here), null, href);
  }
  assert.equal(externalHost('http://[::1', here), null, 'invalid URL');
});

test('externalHost: sites that never ask, with their subdomains', () => {
  const here = 'https://mysite.com/';
  const allow = ['partner.com', ''];
  assert.equal(externalHost('https://partner.com/x', here, allow), null);
  assert.equal(externalHost('https://shop.partner.com/x', here, allow), null);
  assert.equal(externalHost('https://www.partner.com', here, allow), null);
  assert.equal(externalHost('https://notpartner.com', here, allow), 'notpartner.com');
});

test('plainClick: modifier keys and other buttons are left to the browser', () => {
  const click = (over = {}) => ({ button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, ...over });
  assert.equal(plainClick(click()), true);
  for (const over of [{ button: 1 }, { metaKey: true }, { ctrlKey: true }, { shiftKey: true }, { altKey: true }]) {
    assert.equal(plainClick(click(over)), false, JSON.stringify(over));
  }
});
