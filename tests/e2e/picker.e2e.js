// Customizer checks for the rule pick lists (field type `popups-picker`, route popups/options), run
// by tests/e2e/run.sh picker through `playwright-cli run-code`. Needs POPUPS_E2E_LOGIN (an admin)
// and, on WordPress, the fixture pages from tests/e2e/fixtures.php. Returns [{name, pass, detail}].
//
// The field is mounted with YOOtheme's own Vue and field registry inside the real customizer, so
// these checks cover the component and the route without clicking through the builder tree.
async (page) => {
  const base = 'http://localhost:8080'; // run.sh replaces this with $POPUPS_E2E_BASE
  const urls = null; // run.sh fills it from POPUPS_E2E_URLS (Joomla); null = WordPress
  const login = null; // run.sh fills "user:password" from POPUPS_E2E_LOGIN
  const customizer = null; // run.sh fills it from POPUPS_E2E_CUSTOMIZER (Joomla: path with the template style id)
  const results = [];
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: String(detail) });
  const isJoomla = !!urls;

  if (!login) {
    check('picker: needs POPUPS_E2E_LOGIN (an administrator)', false);
    return results;
  }

  const at = login.indexOf(':');
  const [user, password] = [login.slice(0, at), login.slice(at + 1)];
  if (isJoomla) {
    await page.goto(`${base}/administrator/index.php`);
    await page.fill('input[name="username"]', user);
    await page.fill('input[name="passwd"]', password);
    await Promise.all([page.waitForLoadState('load'), page.click('#btn-login-submit')]);
  } else {
    await page.goto(`${base}/wp-login.php`);
    await page.fill('#user_login', user);
    await page.fill('#user_pass', password);
    await Promise.all([page.waitForLoadState('load'), page.click('#wp-submit')]);
  }

  page.on('dialog', (d) => d.accept());
  // Up to 3 tries, polled: on Joomla a fresh browser gets the welcome Guided Tour, whose state
  // (sessionStorage) sends the next admin page back to the dashboard once.
  let ready = false;
  for (let attempt = 0; attempt < 3 && !ready; attempt++) {
    await page.evaluate(() => sessionStorage.clear()).catch(() => {});
    await page.goto(base + (customizer ?? '/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer')).catch(() => {});
    for (let i = 0; i < 30 && !ready; i++) {
      await page.waitForTimeout(500);
      ready = await page.evaluate(() => !!(window.$fields?.FieldPopupsPicker && window.yootheme?.http && window.Vue)).catch(() => false);
    }
  }
  check('picker: field registered in the customizer', ready, ready ? '' : page.url());
  // Compatibility: the YOOtheme internals the field relies on (undocumented, may change).
  const compat = await page.evaluate(() => ({
    fields: typeof window.$fields === 'object' && window.$fields !== null,
    base: typeof window.$fields?.FieldText?.extends === 'object',
    http: typeof window.yootheme?.http === 'function',
    vue: String(window.Vue?.version ?? ''),
    help: typeof window.$fields?.FieldPopupsHelp === 'object',
  })).catch(() => ({}));
  check('compat: YOOtheme field registry (window.$fields)', compat.fields);
  check('compat: YOOtheme base field ($fields.FieldText.extends)', compat.base);
  check('compat: YOOtheme HTTP client (window.yootheme.http)', compat.http);
  check('compat: Vue 2 (render functions written for 2.7)', compat.vue.startsWith('2.'), compat.vue);
  check('field: help field type for the chosen trigger (popups-help) is registered', compat.help);
  if (!ready) {
    return results;
  }

  // --- route -----------------------------------------------------------------------------------
  const ask = (query) => page.evaluate((q) => window.yootheme.http('popups/options').query(q).get().json(), query);
  const askNames = (body) => page.evaluate((b) => window.yootheme.http('popups/options').post(b).res().then((r) => r.json().then((j) => ({ status: r.status, json: j }))), body);
  const roles = (await ask({ source: 'roles', search: 'admin' })).options;
  check('route: roles search finds the administrator role', roles.some((o) => /administrator/i.test(o.text)), JSON.stringify(roles));
  check('route: groups carry their parents and id', !isJoomla || roles.some((o) => o.text.includes(' › ') && /^#\d+$/.test(o.hint ?? '')), JSON.stringify(roles[0]));
  check('route: unknown source answers nothing', (await ask({ source: 'users', search: '' })).options.length === 0);
  check('route: malformed picked is ignored', Array.isArray((await ask({ source: 'roles', search: '', picked: '{bad' })).options));
  // Menu items (Joomla only; WordPress has no menu rules and answers nothing).
  const menu = (await ask({ source: 'menu', search: '' })).options;
  if (isJoomla) {
    check('route: menu items, grouped by menu, valued by id', menu.length > 0 && menu.every((o) => /^\d+$/.test(o.value) && o.hint === `#${o.value}` && (o.group ?? '') !== ''), JSON.stringify(menu.slice(0, 2)));
    const one = menu[0]?.value;
    const back = await askNames({ source: 'menu', search: '', picked: [one] });
    check('route: a picked menu item comes back by its id', back.json.options.length === 1 && back.json.options[0].value === one, JSON.stringify(back.json));
  } else {
    check('route: WordPress has no menu item source', menu.length === 0, JSON.stringify(menu.slice(0, 1)));
  }
  const terms = (await ask({ source: 'terms', search: '' })).options;
  check('route: terms are stored as unique values (taxonomy:slug / category:<id>)', terms.length > 0 && terms.every((o) => /^[a-z0-9_-]+:[^:]+$/.test(o.value)), JSON.stringify(terms.slice(0, 2)));

  // The absolute URL the client used, fetched again without the editor's cookies: YOOtheme's route
  // guard must refuse it.
  const anonymous = await page.evaluate(async () => {
    const url = performance.getEntriesByType('resource').map((e) => e.name).filter((n) => /popups(%2F|\/)options/.test(n)).pop();
    const response = await fetch(url, { credentials: 'omit', headers: { accept: 'application/json' } });
    return response.status;
  });
  check('route: refuses visitors without a session', anonymous === 401 || anonymous === 403, anonymous);

  // Hundreds of picks: names are asked by POST (a GET URL failed with HTTP 414 from ~600).
  const many = Array.from({ length: 600 }, (_, i) => String(900000 + i));
  const named = await askNames({ source: isJoomla ? 'roles' : 'pages', search: '', picked: many });
  check('route: names of 600 picks by POST (no URL length limit)', named.status === 200 && Array.isArray(named.json.options), named.status);

  let pageId = null;
  if (!isJoomla) {
    const found = (await ask({ source: 'pages', search: 'e2e Delay' })).options;
    const delay = found.find((o) => o.text === 'Popups e2e Delay');
    pageId = delay?.value ?? null;
    check('route: pages are searched by title in the database', pageId !== null, JSON.stringify(found.slice(0, 3)));
    check('route: a page carries its id as a hint', delay?.hint === `#${pageId}`, JSON.stringify(delay));
    const byId = (await ask({ source: 'pages', search: String(pageId) })).options;
    check('route: a page id typed as the search finds that page', byId.some((o) => o.value === pageId));
    const picked = await askNames({ source: 'pages', search: '', picked: [pageId] });
    check('route: names asked by POST answer exactly the picks', picked.json.options.length === 1 && picked.json.options[0].value === pageId, JSON.stringify(picked.json));
  }

  // --- field -----------------------------------------------------------------------------------
  const source = isJoomla ? 'roles' : 'pages';
  const term = isJoomla ? 'admin' : 'e2e Delay';
  await page.evaluate((src) => {
    const host = document.createElement('div');
    host.id = 'popups-picker-e2e';
    host.style.cssText = 'position:fixed;top:10px;left:10px;width:380px;z-index:99999;background:#fff;padding:10px';
    document.body.appendChild(host);
    // Vue 2 replaces the element it mounts on: mount on a child so the host keeps its id.
    const mount = host.appendChild(document.createElement('div'));
    window.popupsPickerE2E = { value: [] };
    const Vue = window.Vue;
    new Vue({
      el: mount,
      provide: { Fields: { evaluate: () => true } },
      data: () => ({ values: window.popupsPickerE2E }),
      render(h) {
        return h(window.$fields.FieldPopupsPicker, {
          props: { field: { name: 'value', label: 'E2E', source: src }, values: this.values },
          on: { change: (value) => (this.values.value = value) },
        });
      },
    });
  }, source);

  const input = page.locator('#popups-picker-e2e input[role="combobox"]');
  const value = () => page.evaluate(() => window.popupsPickerE2E.value.slice());
  check('field: combobox with list autocomplete', (await input.getAttribute('aria-autocomplete')) === 'list');

  await input.click();
  await input.fill(term);
  await input.press('Enter');
  check('field: Enter before the search answers picks nothing', (await value()).length === 0);
  const listed = await page
    .waitForFunction(
      (t) => {
        const options = [...document.querySelectorAll('#popups-picker-e2e [role="option"]')];
        return options.length > 0 && options.every((o) => o.textContent.toLowerCase().includes(t.toLowerCase()));
      },
      term,
      { timeout: 5000 },
    )
    .then(() => true, () => false);
  check('field: typing lists matching options', listed);
  const optionId = await page.locator('#popups-picker-e2e [role="option"] .popups-picker-id').first().textContent().catch(() => '');
  check('field: options show the id, faded, in front of the name', isJoomla ? /^#\d+$/.test(optionId) : optionId === `#${pageId}`, optionId);
  await page.waitForTimeout(300);
  const status = await page.locator('#popups-picker-e2e [data-popups-picker="status"]').textContent();
  check('field: the result count is announced (aria-live)', /: \d+/.test(status ?? ''), status);
  check('field: expanded while open', (await input.getAttribute('aria-expanded')) === 'true');
  const options = await page.locator('#popups-picker-e2e [role="option"]').count();
  if (options > 1) {
    await input.press('ArrowDown');
    check('field: ArrowDown moves the active option', (await input.getAttribute('aria-activedescendant'))?.endsWith('-1'));
    await input.press('ArrowUp');
  }
  check('field: an active option is announced', !!(await input.getAttribute('aria-activedescendant')));
  const first = await page.locator('#popups-picker-e2e [role="option"]').first().textContent();
  await input.press('Enter');
  await page.waitForTimeout(300);
  const after = await value();
  check('field: Enter picks the active option', after.length === 1 && (isJoomla || after[0] === pageId), `${first} -> ${JSON.stringify(after)}`);
  check('field: the pick shows as a removable label', (await page.locator('#popups-picker-e2e [data-popups-picker="remove"]').count()) === 1);

  await input.press('Escape');
  check('field: Escape closes the list', (await input.getAttribute('aria-expanded')) === 'false');
  await input.press('Backspace');
  await page.waitForTimeout(100);
  check('field: Backspace on an empty search removes the last pick', (await value()).length === 0);

  // --- cache: same search or names already seen = no new request --------------------------------
  let routeRequests = 0;
  page.on('request', (r) => {
    if (/popups(%2F|\/)options/.test(r.url())) {
      routeRequests++;
    }
  });
  await input.fill(term);
  await page.waitForTimeout(800);
  const before = routeRequests;
  await input.fill('');
  await page.waitForTimeout(600);
  await input.fill(term);
  await page.waitForTimeout(800);
  check('cache: repeating a search asks the server nothing', routeRequests === before, `${routeRequests - before} new request(s)`);
  const seen = await page.evaluate(() => [...document.querySelectorAll('#popups-picker-e2e [role="option"]')].map((o) => o.textContent));
  const firstValue = await page.evaluate(async (src) => (await window.yootheme.http('popups/options').query({ source: src, search: '', picked: '[]' }).get().json()).options[0]?.value, source);
  // A field opened later with a pick whose name the cache already has.
  const beforeSecond = routeRequests;
  await page.evaluate(({ src, value }) => {
    const host = document.body.appendChild(document.createElement('div'));
    host.id = 'popups-picker-e2e-2';
    const mount = host.appendChild(document.createElement('div'));
    new window.Vue({
      el: mount,
      provide: { Fields: { evaluate: () => true } },
      data: () => ({ values: { value: [value] } }),
      render(h) {
        return h(window.$fields.FieldPopupsPicker, { props: { field: { name: 'value', label: 'E2E 2', source: src }, values: this.values } });
      },
    });
  }, { src: source, value: firstValue });
  await page.waitForTimeout(600);
  const secondLabel = await page.evaluate(() => {
    const button = document.querySelector('#popups-picker-e2e-2 [data-popups-picker="pick"]');
    return button ? [...button.childNodes].filter((n) => n.nodeType === Node.TEXT_NODE).map((n) => n.textContent).join('') : '';
  });
  check('cache: a field opened later shows names already seen without asking', routeRequests === beforeSecond && secondLabel !== '' && secondLabel !== firstValue, `${routeRequests - beforeSecond} request(s), label "${secondLabel}" (${seen.length} seen)`);
  await page.evaluate(() => document.getElementById('popups-picker-e2e-2')?.remove());
  await input.fill('');
  await input.press('Escape');

  // --- removing many: select then remove, clear all ---------------------------------------------
  const pickFromDefaultList = async (count) => {
    await input.fill('');
    for (let i = 0; i < count; i++) {
      await input.blur();
      await input.focus(); // opens the list and asks for the default choices
      await page.waitForTimeout(800);
      await input.press('Enter');
    }
    await page.waitForTimeout(300);
  };
  const toggles = page.locator('#popups-picker-e2e .uk-label button[aria-pressed]');
  await pickFromDefaultList(3);
  check('remove many: three picks', (await value()).length === 3, JSON.stringify(await value()));
  const kept = (await value())[2];
  await toggles.nth(0).click();
  await toggles.nth(1).click();
  check('remove many: clicked picks are marked (aria-pressed)', (await toggles.nth(0).getAttribute('aria-pressed')) === 'true' && (await toggles.nth(1).getAttribute('aria-pressed')) === 'true');
  const removeSelected = page.locator('#popups-picker-e2e [data-popups-picker="remove-selected"]');
  check('remove many: "Remove selected" shows the count', ((await removeSelected.textContent()) ?? '').includes('(2)'), await removeSelected.textContent());
  await removeSelected.click();
  check('remove many: "Remove selected" removes only the marked picks', JSON.stringify(await value()) === JSON.stringify([kept]), JSON.stringify(await value()));
  await pickFromDefaultList(2);
  check('remove many: picks again before clearing', (await value()).length === 3);
  // playwright-cli takes over native dialogs (and ends run-code), so confirm() is replaced here:
  // it records the question and answers what the check needs.
  const clearAll = async (answer) => {
    await page.evaluate((a) => {
      window.popupsConfirmAsked = null;
      window.confirm = (message) => ((window.popupsConfirmAsked = message), a);
    }, answer);
    await page.locator('#popups-picker-e2e [data-popups-picker="clear-all"]').click();
    await page.waitForTimeout(200);
    return page.evaluate(() => window.popupsConfirmAsked);
  };
  const asked = await clearAll(false);
  check('remove many: "Clear all" asks first, and cancelling keeps the picks', !!asked && (await value()).length === 3, asked);
  await clearAll(true);
  check('remove many: "Clear all" (after confirming) removes every pick', (await value()).length === 0);

  // --- many picks: collapsed after 20, "Show all", filter -------------------------------------
  await page.evaluate((src) => {
    const host = document.body.appendChild(document.createElement('div'));
    host.id = 'popups-picker-e2e-3';
    host.style.cssText = 'position:fixed;top:10px;right:10px;width:380px;z-index:99999;background:#fff;padding:10px';
    const mount = host.appendChild(document.createElement('div'));
    const values = { value: Array.from({ length: 30 }, (_, i) => String(900000 + i)) };
    new window.Vue({
      el: mount,
      provide: { Fields: { evaluate: () => true } },
      data: () => ({ values }),
      render(h) {
        return h(window.$fields.FieldPopupsPicker, { props: { field: { name: 'value', label: 'E2E 3', source: src }, values: this.values } });
      },
    });
  }, source);
  await page.waitForTimeout(600);
  const chips3 = () => page.locator('#popups-picker-e2e-3 [data-popups-picker="pick"]').count();
  check('many picks: only the first 20 labels show', (await chips3()) === 20, await chips3());
  await page.locator('#popups-picker-e2e-3 [data-popups-picker="show-all"]').click();
  check('many picks: "Show all" shows all 30', (await chips3()) === 30, await chips3());
  await page.locator('#popups-picker-e2e-3 [data-popups-picker="filter"]').fill('900025');
  check('many picks: the filter narrows the labels', (await chips3()) === 1, await chips3());
  await page.evaluate(() => document.getElementById('popups-picker-e2e-3')?.remove());

  await page.evaluate(() => document.getElementById('popups-picker-e2e')?.remove());
  // "Copy link" on a popup card of the preview (popups.js copyLink). WordPress: the customizer is
  // opened on the fixture page "Popups e2e Delay", which holds a popup. Joomla: no fixture here, so
  // the check is reported as skipped, not passed.
  if (pageId !== null) {
    await page.goto(`${base}/wp-admin/admin-ajax.php?action=yootheme&yootheme=customizer&site=${encodeURIComponent(`${base}/?page_id=${pageId}`)}`).catch(() => {});
  }
  const copyButton = page.frameLocator('iframe').first().locator('[data-popups-copy]').first();
  if (pageId !== null && (await copyButton.waitFor({ timeout: 20000 }).then(() => true, () => false))) {
    await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: base.replace(/\/+$/, '') });
    const link = await page.frameLocator('iframe').first().locator('code.popups-preview__link').first().textContent();
    await copyButton.click();
    const copied = await copyButton.evaluate(() => navigator.clipboard.readText()).catch((e) => `error: ${e.message}`);
    check('card: "Copy link" puts the card link on the clipboard', copied === link && /^#popups-/.test(link ?? ''), `${copied} vs ${link}`);
    check('card: the button says it copied', (await copyButton.textContent())?.trim() !== '' && (await copyButton.getAttribute('data-popups-copied')) === (await copyButton.textContent())?.trim());
  } else {
    results.push({ name: 'card: "Copy link"', pass: false, skip: true, detail: pageId === null ? 'Joomla: no fixture page with a popup in this suite' : 'no popup card in the fixture page preview' });
  }

  // The Popup element's panel, opened through the builder tree (WordPress fixture page "Popups e2e
  // Delay": trigger "delay", no advanced rules). Read-only except the advanced targeting checkbox,
  // which is never saved.
  if (pageId !== null) {
    const shown = async (text) => page.locator('h3:visible', { hasText: new RegExp(`^${text}$`, 'i') }).count();
    try {
      await page.getByRole('link', { name: 'Pages' }).first().click();
      await page.getByRole('link', { name: 'Popups e2e Delay', exact: true }).click();
      const edit = page.locator("xpath=//div[normalize-space(text())='Popup']/ancestor::*[.//a[@aria-label='Edit']][1]//a[@aria-label='Edit']").first();
      await edit.waitFor({ state: 'attached', timeout: 20000 });
      await edit.click({ force: true });
      await page.locator('h3:visible', { hasText: /^Popup name$/i }).first().waitFor({ timeout: 10000 }).catch(() => {});
      check('panel: Content asks for the "Popup name"', (await shown('Popup name')) === 1);
      await page.getByRole('link', { name: 'Settings', exact: true }).click();
      await page.waitForTimeout(500);
      check('panel: the trigger reads "Opens"', (await shown('Opens')) === 1);
      check('panel: only the chosen trigger\'s fields show (delay yes, selector no)', (await shown('Delay \\(seconds\\)')) === 1 && (await shown('Selector')) === 0);
      check('panel: Devices sit next to the trigger in Settings', (await shown('Devices')) === 1);
      // 0.6: auto-close and "Then open"; "When" shows only once a popup to open is typed (never saved).
      check('panel: "Close by itself after" and "Then open" in Settings', (await shown('Close by itself after \\(seconds\\)')) === 1 && (await shown('Then open')) === 1);
      const whenBefore = await shown('When');
      const chainInput = page.locator('input[placeholder="popups-thank-you"]:visible').first();
      await chainInput.fill('popups-thanks');
      await page.waitForTimeout(500);
      check('panel: "When" shows only once "Then open" holds a popup', whenBefore === 0 && (await shown('When')) === 1, `before ${whenBefore}`);
      await chainInput.fill('');
      // External link warning: its fields show only for that choice (switched back, never saved).
      const opens = page.locator('select:visible').filter({ has: page.locator('option', { hasText: 'When a link to another site is clicked' }) }).first();
      const allowBefore = await shown('Sites that never ask');
      await opens.selectOption({ label: 'When a link to another site is clicked' });
      await page.waitForTimeout(500);
      check('panel: "When a link to another site is clicked" shows its fields and the selector', allowBefore === 0
        && (await shown('Sites that never ask')) === 1 && (await shown('Continue button')) === 1 && (await shown('Stay button')) === 1
        && (await shown('Selector')) === 1 && (await shown('Delay \\(seconds\\)')) === 0, `before ${allowBefore}`);
      check('panel: … with its own help text', (await page.getByText('Asks before the visitor leaves for another site', { exact: false }).locator('visible=true').count()) === 1);
      await opens.selectOption({ label: 'By itself: after a delay' });
      await page.waitForTimeout(300);
      await page.getByRole('link', { name: 'Rules', exact: true }).click();
      await page.waitForTimeout(500);
      const before = await shown('Show for traffic sources');
      await page.getByText('Show advanced targeting').click();
      await page.waitForTimeout(500);
      check('panel: empty advanced rules hide until "Show advanced targeting"', before === 0 && (await shown('Show for traffic sources')) === 1, `before ${before}`);
      // 0.6: weekly schedule; the day checkboxes show only with "Choose days" (never saved).
      check('panel: "Days of the week" and "Hours" in Rules', (await shown('Days of the week')) === 1 && (await shown('Hours')) === 1);
      const mondayBefore = await page.getByText('Monday', { exact: true }).locator('visible=true').count();
      const daysSelect = page.locator('select:visible').filter({ has: page.locator('option', { hasText: 'Choose days' }) }).first();
      await daysSelect.selectOption({ label: 'Choose days' });
      await page.waitForTimeout(500);
      const mondayAfter = await page.getByText('Monday', { exact: true }).locator('visible=true').count();
      check('panel: the day checkboxes show only with "Choose days"', mondayBefore === 0 && mondayAfter === 1, `before ${mondayBefore}, after ${mondayAfter}`);
      await daysSelect.selectOption({ label: 'Every day' });
    } catch (error) {
      check('panel: opened through the builder tree', false, error.message.split('\n')[0]);
    }
  } else {
    results.push({ name: 'panel: Popup element settings through the builder tree', pass: false, skip: true, detail: 'Joomla: no fixture page with a popup in this suite' });
  }

  return results;
}
