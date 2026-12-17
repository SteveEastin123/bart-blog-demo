// Read-only checks: no search submissions, editor actions or paid API calls.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { base, launchBrowser, outputFor } = require('./browser-config.cjs');
const output = outputFor('demo-navigation-ui');
const choices = [['Browse Topics', 'browse-topics'], ['Keyword Search', 'keyword-search'], ['Ask AI', 'ask-ai']];
const viewports = [1920, 1440, 1280, 1024, 768, 390, 320];

async function checkNavigation(page, width, current = null) {
  await page.mouse.move(0, 0);
  const nav = page.getByRole('navigation', { name: 'Primary navigation', exact: true });
  await nav.waitFor();
  assert.deepEqual(await nav.locator(':scope > *').allTextContents(),
    ['Join!', 'Recent Posts', 'Browse Topics', 'Keyword Search', 'Ask AI', 'Forum', 'About Blog', 'About Bart', 'Help']);
  assert.deepEqual(await nav.locator('a').allTextContents(), choices.map(([label]) => label));
  assert.deepEqual(await nav.locator('[aria-current="page"]').allTextContents(), current ? [current] : []);
  assert.equal(await page.locator('.ehrman-home-search, header details, header summary, [data-ehrman-search-menu]').count(), 0);
  assert.equal(await page.locator('header input[type="search"], .ehrman-site-search').count(), 0);
  assert.equal(await page.locator('script[src*="/ehrman-discovery-demo/assets/js/navigation.js"]').count(), 0);
  assert.equal(await nav.locator('a[href*="structure-review"]').count(), 0);
  for (const item of await nav.locator('.is-disabled').all()) {
    assert.equal(await item.getAttribute('aria-disabled'), 'true');
    assert.equal(await item.getAttribute('href'), null);
    assert.equal(await item.getAttribute('tabindex'), null);
    const style = await item.evaluate(el => {
      const css = getComputedStyle(el);
      return { color: css.color, cursor: css.cursor, decoration: css.textDecorationLine };
    });
    const channels = style.color.match(/\d+/g).map(Number);
    assert.equal(channels[0], channels[1], 'Disabled items should be neutral gray.');
    assert.equal(channels[1], channels[2], 'Disabled items should be neutral gray.');
    assert.equal(style.cursor, 'default');
    assert.equal(style.decoration, 'none');
  }
  const disabledColor = await nav.locator('.is-disabled').first().evaluate(el => getComputedStyle(el).color);
  for (const [label, slug] of choices) {
    const link = nav.getByRole('link', { name: label, exact: true });
    assert.equal(new URL(await link.getAttribute('href')).pathname, `/${slug}/`);
    assert(await link.evaluate(el => el.scrollWidth <= el.clientWidth && el.scrollHeight <= el.clientHeight), 'Search label overflows.');
    const style = await link.evaluate(el => {
      const css = getComputedStyle(el);
      return { color: css.color, cursor: css.cursor, decoration: css.textDecorationLine, background: css.backgroundColor };
    });
    assert.notEqual(style.color, disabledColor, 'Clickable and disabled items look alike.');
    assert.equal(style.cursor, 'pointer');
    assert(style.decoration.includes('underline'), 'Clickable links must be underlined without hovering.');
    if (label === current) assert.notEqual(style.background, 'rgba(0, 0, 0, 0)', 'Current page highlight is missing.');
    else assert.equal(style.background, 'rgba(0, 0, 0, 0)', 'Only the current page should be highlighted.');
  }
  const boxes = [];
  for (const item of await nav.locator(':scope > *').all()) {
    const box = await item.boundingBox();
    assert(box && box.x >= 0 && box.x + box.width <= width && box.height >= 44 && box.y + box.height < 950);
    for (const other of boxes) {
      assert(box.x >= other.x + other.width - 1 || other.x >= box.x + box.width - 1
        || box.y >= other.y + other.height - 1 || other.y >= box.y + box.height - 1, 'Navigation items overlap.');
    }
    boxes.push(box);
  }
  if (current) {
    assert(await nav.locator('[aria-current="page"]').evaluate(el => getComputedStyle(el).textDecorationLine.includes('underline')));
  }
  assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Page overflows horizontally.');
  return nav;
}

(async () => {
  fs.mkdirSync(output, { recursive: true });
  const browser = await launchBrowser();
  const errors = [];
  try {
    // Some WebKit hosts skip ordinary links with Tab. Compare with plain HTML
    // before testing the menu, so a site-specific focus regression still fails.
    const probe = await browser.newPage();
    await probe.setContent('<a href="#one">First</a><a href="#two">Next</a>');
    await probe.locator('a').first().focus();
    await probe.keyboard.press('Tab');
    const tabsToLinks = await probe.locator('a').last().evaluate(el => el === document.activeElement);
    await probe.close();
    if (!tabsToLinks) assert.equal(browser.browserType().name(), 'webkit', 'Unexpected native link tab order');
    for (const width of viewports) {
      const context = await browser.newContext({ viewport: { width, height: 950 } });
      const page = await context.newPage();
      page.on('pageerror', error => errors.push(error.message));
      await context.route('**/wp-json/**', route => route.abort());
      await page.goto(base);
      const search = await checkNavigation(page, width);
      assert.equal(await page.locator('.ehrman-reviewer-note a').innerText(), 'Reviewer Tools');
      for (const item of await page.locator('nav .is-disabled').all()) {
        assert.equal(await item.getAttribute('aria-disabled'), 'true');
        assert.equal(await item.getAttribute('href'), null);
        // Deliberately click the disabled placeholder to verify it cannot navigate.
        await item.click({ force: true });
        assert.equal(page.url(), `${base}/`);
      }
      const searchBox = await search.boundingBox();
      const heroBox = await page.locator('.ehrman-hero').boundingBox();
      assert(searchBox.y + searchBox.height <= heroBox.y, 'Navigation overlaps the photo.');
      await page.waitForFunction(() => [...document.querySelectorAll('main img')].every(image => image.complete && image.naturalWidth > 0));
      await page.screenshot({ path: path.join(output, `home-${width}.png`) });
      const beforeHover = await search.locator('a').evaluateAll(links => links.map(link => link.getBoundingClientRect().toJSON()));
      for (const link of await search.locator('a').all()) {
        await link.hover();
        assert.deepEqual(await search.locator('a').evaluateAll(links => links.map(item => item.getBoundingClientRect().toJSON())), beforeHover,
          'Hovering shifts the navigation.');
      }
      await search.locator('a').first().focus();
      for (const [label] of choices.slice(1)) {
        if (tabsToLinks) await page.keyboard.press('Tab');
        else {
          const next = search.getByRole('link', { name: label, exact: true });
          assert.equal(await next.evaluate(link => link.tabIndex), 0);
          await next.focus();
        }
        assert(await search.getByRole('link', { name: label, exact: true }).evaluate(el => el === document.activeElement));
      }
      assert(await search.locator('a').last().evaluate(el => parseFloat(getComputedStyle(el).outlineWidth) >= 2));
      await page.keyboard.press('Enter');
      await page.waitForURL('**/ask-ai/');
      await checkNavigation(page, width, 'Ask AI');
      // Move directly between search pages without returning to the home page.
      for (const [label, slug] of choices) {
        await search.getByRole('link', { name: label, exact: true }).click();
        await page.waitForURL(`**/${slug}/`, { waitUntil: 'load' });
        assert.equal(new URL(page.url()).pathname, `/${slug}/`);
        assert.equal(await page.locator('h1').innerText(), label);
        await checkNavigation(page, width, label);
        await page.screenshot({ path: path.join(output, `${slug}-${width}.png`) });
      }
      await search.getByRole('link', { name: 'Browse Topics', exact: true }).click();
      await page.locator('main a[href*="ebd_subject="]').first().click();
      await checkNavigation(page, width, 'Browse Topics');
      await page.locator('.ehrman-brand').click();
      await page.waitForURL(`${base}/`);
      await checkNavigation(page, width);
      await page.locator('.ehrman-reviewer-note a').click();
      assert.equal(new URL(page.url()).pathname, '/structure-review/');
      await checkNavigation(page, width);
      await context.close();
    }
    const plain = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 950 } });
    const page = await plain.newPage();
    await page.goto(base);
    for (const [label, slug] of choices) {
      await page.getByRole('navigation', { name: 'Primary navigation', exact: true }).getByRole('link', { name: label, exact: true }).click();
      assert.equal(new URL(page.url()).pathname, `/${slug}/`);
      assert.equal(await page.locator('h1').innerText(), label);
      await checkNavigation(page, 390, label);
    }
    await plain.close();
    assert.deepEqual(errors, []);
    console.log(JSON.stringify({ status: 'passed', viewports, sharedHeader: true, activePage: true,
      tabsToLinks, enterActivation: true, noJavaScript: true, disabledPlaceholders: true, linkAffordances: true, stableHover: true, paidCalls: 0 }));
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
