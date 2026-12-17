// Read-only browsing checks. Sorting must never make an API request.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { base, launchBrowser, outputFor } = require('./browser-config.cjs');
const output = outputFor('browse-sort-ui');
const key = 'ebd.browseTopicSort';

(async () => {
  fs.mkdirSync(output, { recursive: true });
  const browser = await launchBrowser();
  const errors = [];
  let apiCalls = 0;
  try {
    const context = await browser.newContext();
    await context.route('**/wp-json/**', route => { apiCalls++; return route.abort(); });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    // A navigation can commit before Firefox finishes loading the next page.
    // Wait for the destination before inspecting the list or resizing the tab.
    const follow = async link => {
      const destination = await link.evaluate(a => a.href);
      await Promise.all([link.page().waitForURL(destination, { waitUntil: 'load' }), link.click()]);
    };
    const targets = [];
    for (const number of [1, 2]) {
      await page.goto(`${base}/browse-topics-${number}/`);
      targets.push({ name: `browse-${number}-subjects`, url: page.url(), level: 'subjects' });
      await follow(page.locator('main a[href*="ebd_subject="]').first());
      targets.push({ name: `browse-${number}-categories`, url: page.url(), level: 'categories' });
      await follow(page.locator('main a[href*="ebd_category="]').first());
      targets.push({ name: `browse-${number}-topics`, url: page.url(), level: 'topics' });
    }
    const readItems = target => target.locator('[data-ebd-browse-list] > li').evaluateAll(items => items.map(item => ({
      name: item.querySelector('.ebd-navigation-name > span').textContent,
      href: item.querySelector('a').href,
      count: Number(item.dataset.ebdPostCount),
      description: item.querySelector('.ebd-item-description').textContent,
    })));
    const mostPosts = items => [...items].sort((a, b) => b.count - a.count);
    const alphabeticalByUrl = new Map();
    for (const width of [1440, 390]) {
      await page.setViewportSize({ width, height: 950 });
      await page.evaluate(() => sessionStorage.clear());
      for (const [index, { name, url, level }] of targets.entries()) {
        await page.evaluate(() => sessionStorage.clear());
        await page.goto(url);
        const sort = page.getByLabel('Sort by:', { exact: true });
        assert.equal(await sort.inputValue(), 'posts');
        const defaultItems = await readItems(page);
        await sort.selectOption('alphabetical');
        assert.equal(await sort.inputValue(), 'alphabetical');
        const original = await readItems(page);
        assert(original.length > 0);
        assert.deepEqual(original.map(item => item.name), original.map(item => item.name).sort((a, b) => a.localeCompare(b, 'en', { sensitivity: 'base', numeric: true })));
        assert.deepEqual(defaultItems, mostPosts(original));
        alphabeticalByUrl.set(url, original);
        await sort.focus();
        await sort.press('ArrowUp');
        await sort.press('Tab');
        assert.equal(await sort.inputValue(), 'posts');
        assert.deepEqual(await readItems(page), mostPosts(original));
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), key), 'posts');
        await page.locator('[data-ebd-description-mode] input[value="always"]').check();
        assert(await page.locator('.ebd-item-description').first().isVisible());
        await page.screenshot({ path: path.join(output, `${name}-posts-${width}.png`), fullPage: true });
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
        await follow(page.locator('[data-ebd-browse-list] a').first());
        if (level === 'topics') {
          assert.equal(await page.locator('[data-ebd-browse-sort]').count(), 0);
          assert.equal(await page.locator('[data-ebd-results]').count(), 1);
        } else {
          await sort.waitFor({ state: 'visible' });
          assert.equal(await sort.inputValue(), 'posts', 'Preference must carry down the browse hierarchy.');
          const childItems = await readItems(page);
          assert.deepEqual(childItems, mostPosts(childItems));
        }
        await page.goBack();
        await sort.waitFor({ state: 'visible' });
        assert.equal(await sort.inputValue(), 'posts');
        assert.deepEqual(await readItems(page), mostPosts(original));
        await page.reload();
        assert.equal(await sort.inputValue(), 'posts');
        assert.deepEqual(await readItems(page), mostPosts(original));
        await page.goto(targets[(index + 1) % targets.length].url);
        assert.equal(await sort.inputValue(), 'posts', 'Preference must carry across browse paths and levels.');
        await sort.selectOption('alphabetical');
        await page.goto(url);
        assert.equal(await sort.inputValue(), 'alphabetical');
        assert.deepEqual(await readItems(page), original);
        await page.reload();
        assert.equal(await sort.inputValue(), 'alphabetical', 'Explicit alphabetical preference must survive reload.');
        assert.deepEqual(await readItems(page), original);
        await page.screenshot({ path: path.join(output, `${name}-alphabetical-${width}.png`), fullPage: true });
      }
    }
    await page.getByLabel('Sort by:', { exact: true }).selectOption('posts');
    const fresh = await browser.newContext();
    const freshPage = await fresh.newPage();
    for (const { url } of targets) {
      await freshPage.goto(url);
      assert.equal(await freshPage.getByLabel('Sort by:', { exact: true }).inputValue(), 'posts');
      assert.deepEqual(await readItems(freshPage), mostPosts(alphabeticalByUrl.get(url)));
    }
    await freshPage.evaluate(k => sessionStorage.setItem(k, 'invalid'), key);
    await freshPage.reload();
    assert.equal(await freshPage.getByLabel('Sort by:', { exact: true }).inputValue(), 'posts', 'Invalid stored preference must use the default.');
    await fresh.close();

    const plain = await browser.newContext({ javaScriptEnabled: false });
    const plainPage = await plain.newPage();
    for (const { url, level } of targets) {
      await plainPage.goto(url);
      assert.deepEqual(await readItems(plainPage), mostPosts(alphabeticalByUrl.get(url)));
      assert(!(await plainPage.locator('[data-ebd-browse-sort-control]').isVisible()));
      await follow(plainPage.locator('[data-ebd-browse-list] a').first());
      assert.equal(await plainPage.locator(level === 'topics' ? '[data-ebd-results]' : '[data-ebd-browse-list]').count(), 1);
    }
    await plain.close();

    const blocked = await browser.newContext();
    await blocked.addInitScript(() => Object.defineProperty(window, 'sessionStorage', { get() { throw Error('Storage disabled'); } }));
    const blockedPage = await blocked.newPage();
    blockedPage.on('pageerror', error => errors.push(error.message));
    for (const { url } of targets) {
      await blockedPage.goto(url);
      assert.equal(await blockedPage.getByLabel('Sort by:', { exact: true }).inputValue(), 'posts');
      assert.deepEqual(await readItems(blockedPage), mostPosts(alphabeticalByUrl.get(url)));
      await blockedPage.getByLabel('Sort by:', { exact: true }).selectOption('alphabetical');
      assert.deepEqual(await readItems(blockedPage), alphabeticalByUrl.get(url));
      await blockedPage.getByLabel('Sort by:', { exact: true }).selectOption('posts');
      assert.deepEqual(await readItems(blockedPage), mostPosts(alphabeticalByUrl.get(url)));
    }
    await blocked.close();
    assert.equal(apiCalls, 0);
    assert.deepEqual(errors, []);
    console.log('Browse sorting: subject areas, categories and topics via legacy redirects; most-posts defaults, counts, alphabetical ties and preference, keyboard, mobile, no-JS and blocked storage passed. No API calls.');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
