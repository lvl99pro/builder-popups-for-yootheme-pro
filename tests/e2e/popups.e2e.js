// Browser checks for Builder Popups, run by tests/e2e/run.sh through `playwright-cli run-code`.
// Needs the fixture pages from tests/e2e/fixtures.php. Returns [{name, pass, detail}].
async (page) => {
  const base = 'http://localhost:8080'; // run.sh replaces this with $POPUPS_E2E_BASE
  const isStatic = false; // run.sh sets true with POPUPS_E2E_STATIC=1 (Bifrost export: ?ver= stripped, rule R6)
  const urls = null; // run.sh fills {scenario: path} from POPUPS_E2E_URLS (Joomla); null = WordPress slugs
  const login = null; // run.sh fills "user:password" from POPUPS_E2E_LOGIN; null = skip the logged-in check
  const url = (slug) => base + (urls ? urls[slug] : `/popups-e2e-${slug}/`);
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: String(detail) });

  const openDialogs = () =>
    page.evaluate(() => [...document.querySelectorAll('dialog[data-popups-dialog]')].filter((d) => d.open).map((d) => d.getAttribute('aria-label')));
  const waitOpen = (label, timeout = 4000) =>
    page.waitForFunction((l) => [...document.querySelectorAll('dialog[open]')].some((d) => d.getAttribute('aria-label') === l), label, { timeout }).then(() => true, () => false);
  const fresh = async (slug) => {
    await page.goto(url(slug));
    await page.evaluate(() => { localStorage.clear(); sessionStorage.clear(); });
    await page.goto(url(slug));
  };

  // --- delay: inert template, modal, focus, ESC, session cap -------------------------------
  let probe = false;
  page.on('request', (r) => { if (r.url().includes('e2e-lazy-probe')) probe = true; });
  await fresh('delay');
  probe = false;
  check('delay: closed at start', (await openDialogs()).length === 0);
  check('delay: content inert before open (no dialog in DOM)', await page.evaluate(() => !document.querySelector('dialog')));
  check('delay: opens after delay', await waitOpen('Newsletter offer'));
  check('delay: is modal', await page.evaluate(() => document.querySelector('dialog[open]').matches(':modal')));
  check('delay: nested builder content rendered', await page.evaluate(() => document.querySelector('dialog[open]').textContent.includes('E2E-DELAY-CONTENT')));
  await page.waitForTimeout(300);
  check('delay: image inside loads only after open', probe);
  check('delay: focus moved inside the dialog', await page.evaluate(() => document.querySelector('dialog[open]').contains(document.activeElement)));
  await page.keyboard.press('Escape');
  check('delay: Esc closes', (await openDialogs()).length === 0);
  await page.reload();
  await page.waitForTimeout(2000);
  check('delay: not shown again in the same session', (await openDialogs()).length === 0);

  // --- click: selector, #key link, data-popups-open, focus return, backdrop ------------------
  await fresh('click');
  await page.waitForTimeout(500);
  check('click: closed at start', (await openDialogs()).length === 0);
  await page.click('.open-offer');
  check('click: selector opens', await waitOpen('Click offer', 2000));
  await page.keyboard.press('Escape');
  check('click: focus returns to the opener', await page.evaluate(() => document.activeElement?.classList.contains('open-offer')));
  await page.click('.key-link');
  check('click: #key link opens', await waitOpen('Click offer', 2000));
  check('click: #key link does not change the URL', !page.url().includes('#'));
  await page.click('dialog[open] [data-popups-close]');
  check('click: close button closes', (await openDialogs()).length === 0);
  check('click: focus returns to the #key link', await page.evaluate(() => document.activeElement?.classList.contains('key-link')));
  await page.click('.data-open');
  check('click: data-popups-open opens', await waitOpen('Click offer', 2000));
  await page.mouse.click(5, 5);
  check('click: backdrop click closes', (await openDialogs()).length === 0);
  const openText = () => page.evaluate(() => document.querySelector('dialog[open]')?.textContent ?? '');
  await page.click('.same-1');
  await waitOpen('Same name', 2000);
  check('click: same name, first popup keeps the plain link', (await openText()).includes('E2E-SAME-ONE'));
  await page.click('dialog[open] [data-popups-close]');
  await page.click('.same-2');
  await waitOpen('Same name', 2000);
  check('click: same name, second popup opens with -2', (await openText()).includes('E2E-SAME-TWO'));
  await page.click('dialog[open] [data-popups-close]');

  // --- 0.6: weekly schedule, hover, auto-close, chains, ?popup= -------------------------------
  const closeOpen = () => page.click('dialog[open] [data-popups-close]');
  await fresh('v06');
  await page.click('.w-yes');
  check('week: a popup for today opens from its link', await waitOpen('Week yes', 2000));
  await closeOpen();
  await page.click('.w-no');
  await page.waitForTimeout(500);
  check('week: a popup for other days stays closed', (await openDialogs()).length === 0);
  await page.click('.h-no');
  await page.waitForTimeout(500);
  check('week: a popup outside its hours stays closed', (await openDialogs()).length === 0);
  await page.hover('.hover-me');
  check('hover: opens when the pointer rests on the element', await waitOpen('Hover popup', 2000));
  await closeOpen();
  await page.mouse.move(5, 5);
  await page.hover('.hover-me');
  await page.waitForTimeout(800);
  check('hover: once per session, not again', (await openDialogs()).length === 0);
  await page.mouse.move(5, 5);
  await page.click('.auto');
  check('auto-close: opens', await waitOpen('Auto close', 2000));
  await page.mouse.move(5, 5);
  await page.waitForTimeout(2600);
  check('auto-close: closes by itself after 2 s', (await openDialogs()).length === 0);
  await page.click('.auto');
  await waitOpen('Auto close', 2000);
  const box = await page.evaluate(() => { const r = document.querySelector('dialog[open]').getBoundingClientRect(); return { x: r.x + r.width / 2, y: r.y + r.height / 2 }; });
  await page.mouse.move(box.x, box.y);
  await page.waitForTimeout(2600);
  check('auto-close: paused while the pointer is over it', (await openDialogs()).includes('Auto close'));
  await page.mouse.move(5, 5);
  await page.waitForTimeout(2600);
  check('auto-close: resumes when the pointer leaves', (await openDialogs()).length === 0);
  await page.click('.chain');
  await waitOpen('Chain A', 2000);
  await closeOpen();
  check('chain: closing A opens B', await waitOpen('Chain B', 2000));
  await closeOpen();
  await page.click('.conv');
  await waitOpen('Conv A', 2000);
  await closeOpen();
  await page.waitForTimeout(500);
  check('chain on conversion: closing without converting opens nothing', (await openDialogs()).length === 0);
  await page.click('.conv');
  await waitOpen('Conv A', 2000);
  await page.click('dialog[open] .conv-yes');
  await closeOpen();
  check('chain on conversion: after converting, B opens', await waitOpen('Conv B', 2000));
  await closeOpen();
  const v06 = url('v06');
  await page.goto(v06 + (v06.includes('?') ? '&' : '?') + 'popup=week-yes');
  check('?popup=key opens the popup on arrival', await waitOpen('Week yes', 3000));
  await closeOpen();

  // --- 0.7: JS API, server-side hook, site consent manager -------------------------------------
  await fresh('v07');
  await page.waitForFunction(() => window.BuilderPopups && !Array.isArray(window.BuilderPopups), null, { timeout: 4000 }).catch(() => {});
  const api = (code) => page.evaluate(code);
  const keys07 = await api(() => window.BuilderPopups.keys());
  check('api: keys() lists the popups on the page', ['popups-api-a', 'popups-api-b', 'popups-api-bar'].every((k) => keys07.includes(k)), keys07.join(' '));
  check('api: a function queued before the script ran gets the API', JSON.stringify(await api(() => window.popupsE2eQueued)) === JSON.stringify(keys07));
  check('api: popups:ready carries the keys', JSON.stringify(await api(() => window.popupsE2eReady)) === JSON.stringify(keys07));
  check('hook: a popup hidden by the site hook is not rendered', !keys07.includes('popups-gated')
    && (await api(() => !document.documentElement.innerHTML.includes('E2E-GATED'))));
  check('api: open() of a hidden popup returns false', (await api(() => window.BuilderPopups.open('gated'))) === false);
  check('api: open("api-a") opens it and returns true', (await api(() => window.BuilderPopups.open('api-a'))) === true && (await waitOpen('API A', 2000)));
  check('api: isOpen accepts #key and popups-key', await api(() => window.BuilderPopups.isOpen('#api-a') && window.BuilderPopups.isOpen('popups-api-a') && !window.BuilderPopups.isOpen('api-b')));
  const openedVia = await api(() => new Promise((resolve) => {
    document.addEventListener('popups:open', (e) => resolve(e.detail.trigger ?? ''), { once: true });
    window.BuilderPopups.open('api-bar');
  }));
  check('api: open events report trigger "api"', openedVia === 'api', openedVia);
  check('api: close(key) closes only that one', (await api(() => window.BuilderPopups.close('api-a'))) === true
    && (await api(() => !window.BuilderPopups.isOpen('api-a') && window.BuilderPopups.isOpen('api-bar'))));
  await api(() => window.BuilderPopups.open('api-a'));
  await waitOpen('API A', 2000);
  check('api: close() closes every open popup', (await api(() => window.BuilderPopups.close())) === true && (await openDialogs()).length === 0);
  check('api: close() with nothing open returns false', (await api(() => window.BuilderPopups.close())) === false);
  check('api: open() outside the weekly schedule returns false', (await api(() => window.BuilderPopups.open('api-off'))) === false && (await openDialogs()).length === 0);
  check('api: unknown key returns false', (await api(() => window.BuilderPopups.open('nope') || window.BuilderPopups.isOpen(42))) === false);
  check('api: the API object cannot be replaced piecemeal', await api(() => Object.isFrozen(window.BuilderPopups)));

  // 0.9: why it closed, veto before opening.
  const closeDetail = (action) => page.evaluate((a) => new Promise((resolve) => {
    document.addEventListener('popups:close', (e) => resolve(e.detail), { once: true });
    setTimeout(() => resolve({ timeout: true }), 2000);
    if (a === 'api') window.BuilderPopups.close('api-a');
    if (a === 'button') document.querySelector('dialog[open] [data-popups-close]')?.click();
  }), action);
  await api(() => window.BuilderPopups.open('api-a'));
  await waitOpen('API A', 2000);
  const byApi = await closeDetail('api');
  check('close reason: api, with the trigger that opened it', byApi.reason === 'api' && byApi.trigger === 'api' && byApi.converted === false, JSON.stringify(byApi));
  await api(() => window.BuilderPopups.open('api-a'));
  await waitOpen('API A', 2000);
  const byButton = await closeDetail('button');
  check('close reason: button', byButton.reason === 'button', JSON.stringify(byButton));
  const reasonOf = async (act) => {
    await api(() => { window.popupsE2eReason = null; document.addEventListener('popups:close', (e) => { window.popupsE2eReason = e.detail.reason; }, { once: true }); });
    await api(() => window.BuilderPopups.open('api-a'));
    await waitOpen('API A', 2000);
    await act();
    await page.waitForFunction(() => window.popupsE2eReason !== null, null, { timeout: 2000 }).catch(() => {});
    return api(() => window.popupsE2eReason);
  };
  check('close reason: escape', (await reasonOf(() => page.keyboard.press('Escape'))) === 'escape');
  check('close reason: backdrop', (await reasonOf(() => page.mouse.click(5, 5))) === 'backdrop');
  const vetoed = await api(() => {
    let seen = null;
    document.addEventListener('popups:beforeopen', (e) => { seen = e.detail; e.preventDefault(); }, { once: true });
    const returned = window.BuilderPopups.open('api-a');
    return { returned, seen, open: window.BuilderPopups.isOpen('api-a') };
  });
  check('beforeopen: preventDefault stops the opening', vetoed.returned === true && vetoed.open === false
    && vetoed.seen?.key === 'popups-api-a' && vetoed.seen?.trigger === 'api', JSON.stringify(vetoed));
  check('beforeopen: the next opening is not vetoed', (await api(() => window.BuilderPopups.open('api-a'))) === true && (await waitOpen('API A', 2000)));
  await api(() => window.BuilderPopups.close());
  check('api: isCapped is false for click popups and unknown keys', await api(() =>
    window.BuilderPopups.isCapped('api-a') === false && window.BuilderPopups.isCapped('nope') === false));
  check('api: resetCap rejects an empty key', await api(() => window.BuilderPopups.resetCap('') === false && window.BuilderPopups.resetCap(null) === false));

  // A strict Content-Security-Policy (no inline scripts, no eval): the runtime still works and
  // causes no violation of its own. YOOtheme's inline scripts may be blocked; that is not ours.
  const v07 = url('v07');
  const cspRoute = (u) => u.href === v07;
  await page.route(cspRoute, async (route) => {
    const response = await route.fetch();
    await route.fulfill({ response, headers: { ...response.headers(), 'content-security-policy': "script-src 'self'; object-src 'none'; base-uri 'none'" } });
  });
  await page.addInitScript(() => {
    window.popupsE2eCsp = [];
    document.addEventListener('securitypolicyviolation', (e) => window.popupsE2eCsp.push(`${e.violatedDirective} ${e.blockedURI} ${e.sourceFile}`));
  });
  await page.goto(v07);
  await page.waitForFunction(() => window.BuilderPopups && !Array.isArray(window.BuilderPopups), null, { timeout: 4000 }).catch(() => {});
  check('csp: under script-src \'self\' the API opens a popup', (await api(() => window.BuilderPopups?.open?.('api-a') === true)) && (await waitOpen('API A', 2000)));
  // Inline scripts of the page (the fixtures' own, YOOtheme's) are reported with the page URL; the
  // plugin's runtime is popups.js and its configs are JSON blocks, which CSP never reports.
  const ownViolations = await api(() => window.popupsE2eCsp.filter((v) => /popups\.(js|css)/.test(v)));
  const allViolations = await api(() => window.popupsE2eCsp.length);
  check('csp: no violation caused by the plugin', ownViolations.length === 0, `${ownViolations.join(' | ')} (page total ${allViolations})`);
  await page.unroute(cspRoute);
  await closeOpen();

  await fresh('consent');
  await page.waitForTimeout(1500);
  check('consent (site manager): an automatic modal waits while its banner shows', (await openDialogs()).length === 0);
  await api(() => { window.popupsE2eBanner = false; document.dispatchEvent(new Event('popups:consent-change')); });
  check('consent (site manager): opens once the banner is gone', await waitOpen('Consent wait', 3000));
  await closeOpen();
  await page.waitForTimeout(200); // the dialog's close event (which remembers it) is a later task
  check('consent (site manager): no functional consent → remembered for the session only', await api(() =>
    sessionStorage.getItem('popups-consent-wait') === '1' && localStorage.getItem('popups-consent-wait') === null));
  check('api: isCapped is true once an automatic popup was shown', await api(() => window.BuilderPopups.isCapped('consent-wait') === true));
  check('api: resetCap clears it', await api(() => window.BuilderPopups.resetCap('#consent-wait') === true
    && window.BuilderPopups.isCapped('consent-wait') === false && sessionStorage.getItem('popups-consent-wait') === null));

  // --- external link warning ---------------------------------------------------------------------
  // Leaving the sandbox is answered by Playwright itself: nothing goes to the internet.
  await page.context().route(/^https?:\/\/([^/]*\.)?(example\.org|example\.net|partner\.test)\//, (route) =>
    route.fulfill({ status: 200, contentType: 'text/html', body: '<title>away</title><p>away</p>' }));
  const external = url('external');
  await fresh('external');
  await page.waitForTimeout(500);
  await page.click('.x-out');
  check('external: a link to another site asks first', await waitOpen('Leaving', 2000));
  check('external: … and the page stays', page.url() === external, page.url());
  check('external: the destination is shown', await page.evaluate(() =>
    document.querySelector('dialog[open] [data-popups-destination]')?.textContent === 'example.org'));
  check('external: default buttons with the host', await page.evaluate(() => {
    const d = document.querySelector('dialog[open]');
    return d.querySelector('[data-popups-continue]')?.textContent === 'Continue to example.org'
      && d.querySelector('.popups-dialog__actions [data-popups-close]')?.textContent === 'Stay on this site';
  }));
  await page.click('dialog[open] .popups-dialog__actions [data-popups-close]');
  await page.waitForTimeout(200);
  check('external: "Stay" closes and keeps the visitor here', (await openDialogs()).length === 0 && page.url() === external);
  await page.click('.x-out');
  await waitOpen('Leaving', 2000);
  await Promise.all([page.waitForURL('https://example.org/leave', { timeout: 5000 }).catch(() => {}), page.click('dialog[open] [data-popups-continue]')]);
  check('external: "Continue" follows the link', page.url() === 'https://example.org/leave', page.url());
  await page.goto(external);
  await page.waitForTimeout(500);
  await page.click('.x-blank');
  await waitOpen('Leaving', 2000);
  const [tab] = await Promise.all([
    page.context().waitForEvent('page', { timeout: 5000 }).catch(() => null),
    page.click('dialog[open] [data-popups-continue]'),
  ]);
  check('external: a target=_blank link continues in a new tab', tab !== null && tab.url().startsWith('https://example.net/new'), tab?.url() ?? 'no tab');
  check('external: … the site stays open in this one', page.url() === external);
  check('external: … opened without access to this page (noopener)', tab ? await tab.evaluate(() => window.opener === null) : false);
  await tab?.close();
  const partnerNav = page.waitForURL(/partner\.test/, { timeout: 5000 }).then(() => true, () => false);
  await page.click('.x-partner');
  check('external: a site in "never ask" is followed at once', await partnerNav);
  await page.goto(external);
  await page.waitForTimeout(500);
  await page.evaluate(() => document.querySelector('.x-mail').addEventListener('click', (e) => e.preventDefault()));
  await page.click('.x-mail');
  check('external: mailto links never ask', (await openDialogs()).length === 0);
  const [ctrlTab] = await Promise.all([
    page.context().waitForEvent('page', { timeout: 3000 }).catch(() => null),
    page.click('.x-out', { modifiers: ['ControlOrMeta'] }),
  ]);
  check('external: Ctrl/Cmd+click is left to the browser', (await openDialogs()).length === 0 && page.url() === external);
  await ctrlTab?.close();
  await page.context().unroute(/^https?:\/\/([^/]*\.)?(example\.org|example\.net|partner\.test)\//);

  // --- bar: non-modal, page stays usable -----------------------------------------------------
  await fresh('bar');
  check('bar: opens on load', await waitOpen('Cookie-free notice', 2000));
  check('bar: not modal', await page.evaluate(() => !document.querySelector('dialog[open]').matches(':modal')));
  check('bar: does not steal focus', await page.evaluate(() => !document.querySelector('dialog[open]').contains(document.activeElement)));
  await page.click('.page-button');
  check('bar: page behind stays clickable', await page.evaluate(() => document.activeElement?.classList.contains('page-button')));
  check('bar: still open after page click', (await openDialogs()).length === 1);

  // --- convert: stops an "always" popup for good ---------------------------------------------
  await fresh('convert');
  check('convert: opens on load', await waitOpen('Convert offer', 2000));
  await page.click('dialog[open] .convert');
  check('convert: convert button closes', (await openDialogs()).length === 0);
  await page.reload();
  await page.waitForTimeout(1500);
  check('convert: not shown again after conversion', (await openDialogs()).length === 0);

  // --- queue + nesting ---------------------------------------------------------------------------
  await fresh('queue');
  check('queue: first opens', await waitOpen('First', 2000));
  check('queue: only one modal at a time', (await openDialogs()).length === 1);
  check('queue: nested popup never rendered', await page.evaluate(() => !document.documentElement.innerHTML.includes('E2E-NESTED')));
  await page.keyboard.press('Escape');
  check('queue: second opens after first closes', await waitOpen('Second', 2000));

  // --- priority + skip if another opened ---------------------------------------------------------
  await fresh('priority');
  check('priority: highest priority opens first', await waitOpen('High', 2000));
  await page.keyboard.press('Escape');
  check('priority: lower priority opens next', await waitOpen('Low', 2000));
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  check('priority: "skip if another opened" never opens', (await openDialogs()).length === 0
    && (await page.evaluate(() => ![...document.querySelectorAll('dialog')].some((d) => d.getAttribute('aria-label') === 'Skipped'))));

  // --- content rules (server): content type, categories/tags, language --------------------------
  await page.goto(url('content'));
  const rendered = await page.evaluate(() => [...document.querySelectorAll('template[data-popups]')].map((t) => t.dataset.popups));
  const has = (key) => rendered.includes(`popups-${key}`);
  check('content: own content type in the show list renders', has('ct-type-yes'), rendered.join(' '));
  check('content: other content type only → not rendered', !has('ct-type-no'));
  check('content: own content type hidden → not rendered', !has('ct-type-hide'));
  check('content: own category in the show list renders', has('ct-term-yes'));
  check('content: own category hidden → not rendered', !has('ct-term-hide'));
  check('content: picked category (taxonomy:slug / category:<id>) renders', has('ct-pick-cat'));
  check('content: a tag with the same slug / id is a different term → not rendered', !has('ct-pick-tag'));
  check('content: site language (en) renders', has('ct-lang-yes'));
  check('content: other languages only → not rendered', !has('ct-lang-no'));

  // --- none: zero cost ---------------------------------------------------------------------------
  await page.goto(url('none'));
  const assets = await page.evaluate(() => performance.getEntriesByType('resource').map((e) => e.name).filter((n) => /\/popups\.(js|css)/.test(n)));
  check('none: no popup assets on pages without popups', assets.length === 0, assets.join(', '));

  // --- assets are versioned by content hash, not by the YOOtheme version -----------------------
  await page.goto(url('delay'));
  const src = await page.evaluate(() => document.querySelector('script[src*="/popups.js"]')?.src ?? '');
  if (isStatic) {
    check('assets: static export serves the runtime without a query string (exporter R6)', /\/popups\.js$/.test(src), src);
  } else {
    // WordPress: ?ver=<hash>; Joomla's WebAssetManager: ?<hash>.
    check('assets: cache-busting version is a content hash', /\?(ver=)?[0-9a-f]{8}\b/.test(src), src);
  }

  // --- M3: exit intent, visible, idle, page event, slide-in, fullscreen -------------------------
  await fresh('exit');
  await page.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { clientY: -1, relatedTarget: null })));
  await page.waitForTimeout(300);
  check('exit: ignored in the first seconds on the page', (await openDialogs()).length === 0);
  await page.waitForTimeout(2000);
  await page.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { clientX: 300, clientY: 400, relatedTarget: null })));
  await page.waitForTimeout(300);
  check('exit: leaving through a side does not count', (await openDialogs()).length === 0);
  await page.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { clientY: -1, relatedTarget: null })));
  check('exit: pointer leaving through the top opens', await waitOpen('Exit offer', 2000));

  await fresh('visible');
  await page.waitForTimeout(800);
  check('visible: closed while the element is off screen', (await openDialogs()).length === 0);
  await page.evaluate(() => document.getElementById('offer-anchor').scrollIntoView());
  check('visible: opens when the element is visible', await waitOpen('Visible offer', 2000));

  await fresh('idle');
  await page.waitForTimeout(1000);
  await page.mouse.move(200, 200);
  await page.waitForTimeout(1300);
  check('idle: activity resets the timer', (await openDialogs()).length === 0);
  check('idle: opens after inactivity', await waitOpen('Idle offer', 3000));

  await fresh('event');
  await page.evaluate(() => document.querySelector('.other-form').dispatchEvent(new CustomEvent('wpcf7mailsent', { bubbles: true })));
  await page.waitForTimeout(300);
  check('event: events from non-matching elements are ignored', (await openDialogs()).length === 0);
  await page.evaluate(() => document.querySelector('.wpcf7-form').dispatchEvent(new CustomEvent('wpcf7mailsent', { bubbles: true })));
  check('event: Contact Form 7 "mail sent" event opens', await waitOpen('Thanks', 2000));

  await fresh('bfforms');
  await page.evaluate(() => document.dispatchEvent(new CustomEvent('bfforms:sent', { bubbles: true, detail: { key: 'x' } })));
  await page.waitForTimeout(300);
  check('event: Form Bridge event outside a bridged form is ignored', (await openDialogs()).length === 0);
  // Same dispatch as bfforms.js emit(): bubbles from the <form>, detail.key only.
  await page.evaluate(() => {
    const form = document.querySelector('form[data-bfforms-key]');
    form.dispatchEvent(new CustomEvent('bfforms:sent', { bubbles: true, detail: { key: form.dataset.bfformsKey } }));
  });
  check('event: Form Bridge "bfforms:sent" opens', await waitOpen('Form thanks', 2000));

  await fresh('scroll');
  await page.evaluate(() => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * 0.3));
  await page.waitForTimeout(500);
  check('scroll: closed before the scroll depth', (await openDialogs()).length === 0);
  await page.evaluate(() => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * 0.6));
  check('scroll: opens past 50 % of the page', await waitOpen('Scroll offer', 2000));

  await fresh('layouts');
  check('slide-in: opens on load', await waitOpen('Slide offer', 2000));
  const slide = await page.evaluate(async () => {
    const d = document.querySelector('dialog[open]');
    await Promise.all(d.getAnimations().map((a) => a.finished)); // measure the resting position
    const r = d.getBoundingClientRect();
    return { modal: d.matches(':modal'), rightGap: innerWidth - r.right, bottomGap: innerHeight - r.bottom, focusInside: d.contains(document.activeElement) };
  });
  check('slide-in: non-modal card in the bottom-right corner', !slide.modal && slide.rightGap > 0 && slide.rightGap < 60 && slide.bottomGap > 0 && slide.bottomGap < 60, JSON.stringify(slide));
  check('slide-in: does not steal focus', !slide.focusInside);
  await page.click('.open-full');
  check('fullscreen: opens on click', await waitOpen('Full offer', 2000));
  const full = await page.evaluate(() => {
    const d = [...document.querySelectorAll('dialog[open]')].find((x) => x.getAttribute('aria-label') === 'Full offer');
    const r = d.getBoundingClientRect();
    return { modal: d.matches(':modal'), w: Math.round(r.width), h: Math.round(r.height), vw: document.documentElement.clientWidth, vh: innerHeight };
  });
  check('fullscreen: modal covering the viewport', full.modal && full.w >= full.vw - 1 && full.h >= full.vh - 1, JSON.stringify(full));
  await page.keyboard.press('Escape');

  // --- site-wide popups (M2): URL rules on the server, device and schedule in the browser ---------
  const templates = () => page.evaluate(() => [...document.querySelectorAll('template[data-popups]')].map((t) => t.dataset.popups).sort());
  await fresh('site-a');
  check('site: popups from the Site-wide page render on matching URLs', JSON.stringify(await templates()) === JSON.stringify(['popups-site-a', 'popups-site-hidden', 'popups-site-type']), (await templates()).join(','));
  check('site: content rules use the page being viewed (own type renders, other type does not)', (await templates()).includes('popups-site-type') && !(await templates()).includes('popups-site-type-no'));
  check('site: other elements of the Site-wide page are ignored', await page.evaluate(() => !document.body.textContent.includes('Ignored: not a popup')));
  check('site: popup opens on load', await waitOpen('Site promo', 3000));
  await fresh('site-b');
  check('site: URL hide rule, end date in the past → not rendered', JSON.stringify(await templates()) === JSON.stringify(['popups-site-future', 'popups-site-mobile']), (await templates()).join(','));
  await page.waitForTimeout(1500);
  check('site: mobile-only and future popups stay closed on desktop', (await openDialogs()).length === 0, (await openDialogs()).join(','));
  await page.setViewportSize({ width: 400, height: 800 });
  await page.reload();
  check('site: mobile-only popup opens on a mobile viewport', await waitOpen('Site mobile only', 3000));
  check('site: future popup still closed', !(await openDialogs()).includes('Site future'));
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto(url('delay'));
  check('site: no site-wide popup on non-matching pages', (await templates()).every((k) => !k.startsWith('popups-site')), (await templates()).join(','));

  // --- M5: country (Cloudflare trace mocked), analytics, audience ---------------------------------
  let trace = { status: 200, body: 'fl=1\nip=203.0.113.9\nloc=BR\n' };
  let traceCalls = 0;
  const onTrace = (route) => {
    traceCalls++;
    return route.fulfill({ status: trace.status, contentType: 'text/plain', body: trace.body });
  };
  await page.route('**/cdn-cgi/trace', onTrace);
  await fresh('geo');
  check('geo: show list opens for a listed country', await waitOpen('Geo BR', 3000));
  check('geo: hide list lets other countries through', await waitOpen('Geo not US', 2000));
  await page.waitForTimeout(300);
  check('geo: country outside the show list stays closed', !(await openDialogs()).includes('Geo PT'), (await openDialogs()).join(','));
  traceCalls = 0;
  await page.reload();
  await waitOpen('Geo BR', 3000);
  check('geo: country remembered for the session (no second lookup)', traceCalls === 0, traceCalls);

  trace = { status: 404, body: 'Not Found' }; // site not behind Cloudflare
  await fresh('geo');
  await waitOpen('Geo not US', 3000);
  await page.waitForTimeout(500);
  check('geo: unknown country → show-list popups stay closed', !(await openDialogs()).includes('Geo BR'), (await openDialogs()).join(','));
  check('geo: unknown country → hide-list popups still open', (await openDialogs()).includes('Geo not US'));

  // An edge worker can inject the country into the HTML: it wins, no lookup.
  const geoPage = (u) => u.pathname.includes('popups-e2e-geo');
  const withMeta = async (route) => {
    const response = await route.fetch();
    const body = (await response.text()).replace(/<head[^>]*>/, (m) => `${m}<meta name="popups-country" content="PT">`);
    return route.fulfill({ response, body });
  };
  await page.route(geoPage, withMeta);
  await fresh('geo');
  traceCalls = 0;
  await page.reload();
  check('geo: <meta name="popups-country"> from the edge is used', await waitOpen('Geo PT', 3000));
  check('geo: no trace lookup when the meta tag is present', traceCalls === 0, traceCalls);
  await page.unroute(geoPage, withMeta);
  await page.unroute('**/cdn-cgi/trace', onTrace);

  await page.addInitScript(() => { window.dataLayer = window.dataLayer || []; });
  const reported = () => page.evaluate(() => (window.dataLayer || [])
    .filter((e) => e && String(e.event).startsWith('popups_'))
    .map((e) => `${e.event}:${e.popup_key}:${e.popup_trigger}`));
  await fresh('analytics');
  await waitOpen('Tracked', 3000);
  check('analytics: open reported to the dataLayer', (await reported()).includes('popups_open:popups-tracked:load'), (await reported()).join(','));
  check('analytics: popups without the option report nothing', (await reported()).every((e) => !e.includes('untracked')), (await reported()).join(','));
  await page.click('dialog[open] .convert');
  await page.waitForTimeout(200);
  const after = await reported();
  check('analytics: convert and close reported with the opening trigger', after.includes('popups_convert:popups-tracked:load') && after.includes('popups_close:popups-tracked:load'), after.join(','));

  await fresh('audience');
  check('audience: visitor gets the guests-only popup, not the members-only one', JSON.stringify(await templates()) === JSON.stringify(['popups-guests']), (await templates()).join(','));

  // Joomla only: menu item rules (the fixtures add a menu item for the "menu" article).
  if (urls?.['menu-item']) {
    await page.goto(base + urls['menu-item']);
    check('menu: on the menu item, the menu-only popup renders and the menu-hidden one does not', JSON.stringify(await templates()) === JSON.stringify(['popups-menu-only']), (await templates()).join(','));
    await page.goto(url('menu-other'));
    check('menu: the same popups on a page outside that menu item → the opposite', JSON.stringify(await templates()) === JSON.stringify(['popups-menu-hidden']), (await templates()).join(','));
  }

  // Joomla only (a static export has no admin): a guest on the admin page gets Joomla's "not
  // authorised", not a PHP error.
  if (urls && !isStatic) {
    const res = await page.goto(`${base}/administrator/index.php?option=com_ajax&group=system&plugin=popups&format=html`);
    const text = await page.evaluate(() => document.body.innerText);
    check('admin page: a guest is refused with Joomla\'s "not authorised"', res.status() >= 400 && text.includes("You don't have permission") && !text.includes('Closure'), `${res.status()} ${text.slice(0, 120)}`);
  }

  // --- 0.3: links to #key, Google-safe mode, A/B tests, traffic source ---------------------------
  await fresh('links');
  await page.waitForTimeout(300);
  await page.getByText('Open via button').click();
  check('links: a YOOtheme Button element linking to #key opens the popup', await waitOpen('Linked popup', 2000));
  await page.keyboard.press('Escape');
  await page.locator('a.el-link[href="#popups-link-a"]').first().click();
  check('links: an Image element link opens it', await waitOpen('Linked popup', 2000));
  await page.keyboard.press('Escape');
  const panelLink = page.locator('a[href="#popups-link-a"]', { hasText: 'Open via panel' }).first();
  check('links: the Panel link carries uk-scroll (as YOOtheme renders it)', await panelLink.evaluate((a) => a.hasAttribute('uk-scroll')));
  await panelLink.click();
  check('links: a Panel element link (whole card) opens it', await waitOpen('Linked popup', 2000));
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.keyboard.press('Escape');
  await page.locator('.scroll-link').scrollIntoViewIfNeeded();
  const scrolledTo = await page.evaluate(() => window.scrollY);
  await page.click('.scroll-link');
  check('links: a uk-scroll link (YOOtheme menu style) opens it', await waitOpen('Linked popup', 2000));
  check('links: … without UIkit scrolling the page to the top', scrolledTo > 0 && Math.abs((await page.evaluate(() => window.scrollY)) - scrolledTo) < 5, `${scrolledTo} → ${await page.evaluate(() => window.scrollY)}`);
  await page.keyboard.press('Escape');
  await page.evaluate(() => { document.querySelector('.self-link').href = `${location.origin}${location.pathname}${location.search}#popups-link-a`; });
  await page.click('.self-link');
  check('links: the full URL of this page with #key opens it', await waitOpen('Linked popup', 2000));
  check('links: … and the URL keeps no hash', !page.url().includes('#'), page.url());
  await page.keyboard.press('Escape');
  await page.click('.plain-anchor');
  await page.waitForTimeout(300);
  check('links: other #anchors are left alone', (await openDialogs()).length === 0 && page.url().endsWith('#popups-e2e-nothing'), page.url());
  await page.goto(url('none'));
  await page.goto(`${url('links')}#popups-link-a`);
  check('links: page#key opens the popup on arrival', await waitOpen('Linked popup', 3000));

  await fresh('safe');
  check('safe: desktop keeps the modal', await waitOpen('Safe offer', 2000) && await page.evaluate(() => document.querySelector('dialog[open]').matches(':modal')));
  await page.keyboard.press('Escape');
  await page.setViewportSize({ width: 390, height: 800 });
  await page.reload();
  check('safe: opens on a phone', await waitOpen('Safe offer', 2000));
  await page.waitForTimeout(400); // opening animation
  const safeBox = await page.evaluate(() => {
    const d = document.querySelector('dialog[open]');
    const r = d.getBoundingClientRect();
    return { modal: d.matches(':modal'), safe: d.classList.contains('popups-dialog--safe'), bottom: Math.round(innerHeight - r.bottom), share: r.height / innerHeight };
  });
  check('safe: … as a non-modal bar at the bottom, at most 35% of the screen', !safeBox.modal && safeBox.safe && safeBox.bottom === 0 && safeBox.share <= 0.36, JSON.stringify(safeBox));
  await page.click('dialog[open] [data-popups-close]');
  await page.click('.data-open');
  check('safe: opened by the visitor it stays a modal', await waitOpen('Safe offer', 2000)
    && await page.evaluate(() => document.querySelector('dialog[open]').matches(':modal') && !document.querySelector('dialog[open]').classList.contains('popups-dialog--safe')));
  await page.keyboard.press('Escape');
  await page.setViewportSize({ width: 1280, height: 800 });

  const variant = async (r) => {
    await page.goto(url('ab'));
    await page.evaluate((v) => { localStorage.clear(); sessionStorage.clear(); if (v != null) localStorage.setItem('popups:ab:e2e-ab', String(v)); }, r);
    await page.reload();
    await page.waitForTimeout(1200);
    return openDialogs();
  };
  const firstPick = await variant(null);
  check('ab: exactly one variation opens', firstPick.length === 1, firstPick.join(','));
  await page.reload();
  await page.waitForTimeout(1200);
  check('ab: the visitor keeps the same variation', JSON.stringify(await openDialogs()) === JSON.stringify(firstPick), (await openDialogs()).join(','));
  check('ab: the open event carries the test name', await page.evaluate(() => (window.dataLayer || []).some((e) => e?.event === 'popups_open' && e.popup_test === 'e2e-ab')));
  check('ab: weight 3:1, number 0.7 → variation A', JSON.stringify(await variant(0.7)) === JSON.stringify(['Variant A']));
  check('ab: number 0.8 → variation B', JSON.stringify(await variant(0.8)) === JSON.stringify(['Variant B']));

  const sourceAt = async (query, referer) => {
    await page.goto(url('source') + query, referer ? { referer } : {});
    await page.waitForTimeout(1200);
    return (await openDialogs()).sort();
  };
  await page.goto(url('source'));
  await page.evaluate(() => sessionStorage.clear());
  check('source: direct visit → only the not-for-ads popup', JSON.stringify(await sourceAt('')) === JSON.stringify(['Not for ads']), (await openDialogs()).join(','));
  const sep = url('source').includes('?') ? '&' : '?';
  check('source: utm_source matching the rule → both', JSON.stringify(await sourceAt(`${sep}utm_source=E2E-News-Dec`)) === JSON.stringify(['Newsletter readers', 'Not for ads']), (await openDialogs()).join(','));
  check('source: remembered on the next page of the session', JSON.stringify(await sourceAt('')) === JSON.stringify(['Newsletter readers', 'Not for ads']), (await openDialogs()).join(','));
  check('source: a new campaign (cpc) replaces it and the hide rule wins', JSON.stringify(await sourceAt(`${sep}utm_source=google&utm_medium=cpc`)) === JSON.stringify([]), (await openDialogs()).join(','));
  check('source: referrer rule matches a subdomain', JSON.stringify(await sourceAt('', 'https://news.example.org/issue-1')) === JSON.stringify(['Newsletter readers', 'Not for ads']), (await openDialogs()).join(','));

  // --- consent banner: an automatic modal waits for the visitor's choice -----------------------
  // Fake banner with the same contract as YOOtheme's consent.js (consent.element +
  // "yootheme:consent.change"). Last scenario: the init script stays for the rest of the session.
  await page.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const banner = document.createElement('div');
      banner.id = 'fake-consent-banner';
      banner.textContent = 'We use cookies';
      document.body.append(banner);
      window.yootheme = Object.assign(window.yootheme || {}, { consent: { hasConsent: () => true, element: banner } });
    });
  });
  await fresh('delay');
  await page.waitForTimeout(2500);
  check('consent: modal waits while the banner is visible', (await openDialogs()).length === 0);
  await page.evaluate(() => {
    document.getElementById('fake-consent-banner').remove();
    document.dispatchEvent(new CustomEvent('yootheme:consent.change', { detail: {} }));
  });
  check('consent: modal opens after the banner is gone', await waitOpen('Newsletter offer', 2000));

  // --- audience, logged in (last: the session stays logged in) ----------------------------------
  if (login) {
    const at = login.indexOf(':');
    const [user, password] = [login.slice(0, at), login.slice(at + 1)];
    if (!urls) {
      await page.goto(`${base}/wp-login.php`);
      await page.fill('#user_login', user);
      await page.fill('#user_pass', password);
      await Promise.all([page.waitForLoadState('load'), page.click('#wp-submit')]);
    } else {
      await page.goto(`${base}/index.php?option=com_users&view=login`);
      await page.fill('input[name="username"]', user);
      await page.fill('input[name="password"]', password);
      await Promise.all([page.waitForLoadState('load'), page.click('form.com-users-login__form button[type="submit"], form#com-users-login__form button[type="submit"]')]);
    }
    await page.goto(url('audience'));
    check('audience: logged-in admin gets members-only and admins-only popups, not guests-only or customers-only', JSON.stringify(await templates()) === JSON.stringify(['popups-admins', 'popups-members']), (await templates()).join(','));
  }

  return results;
}
