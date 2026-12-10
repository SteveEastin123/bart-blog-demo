const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function checkPublicPreview({ cli, output, browser, context, base }) {
  const old = JSON.parse(cli(['eval', 'echo wp_json_encode(get_option("ehrman_public_preview",false));']));
  const isolated = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 1100 } });
  const page = await isolated.newPage();
  page.on('dialog', dialog => dialog.accept());
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  let id;
  const save = async (target = page, selector = '#save-post') => {
    await Promise.all([target.waitForNavigation({ waitUntil: 'load' }), target.locator(selector).click()]);
  };
  const content = () => cli(['post', 'get', String(id), '--field=post_content']);
  const visibleWords = () => cli(['eval', `$c=get_post(${id})->post_content;$p=explode(EhrmanBlogDiscovery\\Post_Public_Preview_Content::START,$c)[0];echo str_word_count(wp_strip_all_tags($p));`]);
  try {
    cli(['option', 'update', 'ehrman_public_preview', '{"words":100,"paragraph":true}', '--format=json']);
    await page.goto(base + '/wp-admin/admin.php?page=ehrman-blog-discovery');
    const settings = page.locator('[data-ebd-preview-settings]');
    const words = settings.locator('input[type="number"]');
    const checkbox = settings.locator('input[type="checkbox"]');
    assert.equal(await words.inputValue(), '100'); assert(await checkbox.isChecked());
    await words.fill('75'); await words.press('Tab');
    await page.waitForFunction(() => document.querySelector('[data-ebd-preview-settings] [role="status"]').textContent === 'Saved');
    assert.equal(JSON.parse(cli(['option', 'get', 'ehrman_public_preview', '--format=json'])).words, 75);
    await page.reload(); assert.equal(await words.inputValue(), '75');
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
      await page.screenshot({ path: path.join(output, `preview-settings-${width}.png`), fullPage: true });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.goto(base + '/wp-admin/post-new.php'); id = Number(await page.locator('#post_ID').inputValue());
    await page.locator('[name="ehrman_metadata_mode"][value="manual"]').check();
    const panel = page.locator('#ehrman-post-public-preview');
    assert(await panel.getByRole('radio', { name: 'Use site defaults (75 words; finish the paragraph)', exact: true }).isChecked());
    assert(!await panel.locator('[data-preview-custom]').isVisible());
    await page.locator('#title').fill('Public preview regression fixture');
    await page.locator('#content-html').click();
    const article = `<p>${'Introduction '.repeat(60)}</p><p><strong>${'Discussion '.repeat(50)}</strong></p><p>${'Conclusion '.repeat(40)}</p>`;
    await page.locator('#content').fill(article); await save();
    assert.equal(visibleWords(), '110');
    assert.equal((content().match(/\[standardcta\]/g) || []).length, 1);
    cli(['option', 'update', 'ehrman_public_preview', '{"words":20,"paragraph":false}', '--format=json']);
    await page.reload();
    assert(await panel.getByRole('radio', { name: 'Use site defaults (75 words; finish the paragraph)', exact: true }).isChecked());
    await panel.getByRole('radio', { name: 'Customize this post', exact: true }).check();
    await panel.locator('[data-preview-custom]').waitFor({ state: 'visible' });
    await page.locator('#ehrman-preview-words').fill('40');
    await page.locator('[name="ehrman_preview_paragraph"]').uncheck(); await save();
    assert.equal(visibleWords(), '40');
    await page.locator('#content-tmce').click();
    await page.frameLocator('#content_ifr').locator('body').waitFor();
    await save();
    assert.equal(visibleWords(), '40', 'Visual editor round trip moved the cutoff.');
    assert.equal(await panel.locator('[role="alert"]').count(), 0, 'Visual editor damaged the wrapper.');
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
      await panel.scrollIntoViewIfNeeded();
      await panel.screenshot({ path: path.join(output, `preview-controls-${width}.png`) });
      await page.screenshot({ path: path.join(output, `preview-post-${width}.png`), fullPage: true });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.locator('#content-html').click();
    await page.locator('#content').fill('<p>Added opening words.</p>' + await page.locator('#content').inputValue()); await save();
    assert.equal(visibleWords(), '43', 'Routine editing recalculated the cutoff.');
    await save(page, '#ehrman-preview-reapply');
    assert.equal(visibleWords(), '40', 'Explicit reapply did not recalculate the cutoff.');
    await save(page, '#publish');
    assert.equal(cli(['post', 'get', String(id), '--field=post_status']), 'draft', 'Missing MemberPress allowed protected publication.');
    assert.match(await panel.innerText(), /not configured/);
    await panel.getByRole('radio', { name: 'Full article public', exact: true }).check(); await save();
    assert(!content().includes('[mepr-show'), 'Full article still has an owned access wrapper.');
    assert(content().includes('Conclusion'), 'Full article lost protected content.');
    const plain = await browser.newContext({ javaScriptEnabled: false, storageState: await isolated.storageState() });
    try {
      const plainPage = await plain.newPage(); await plainPage.goto(page.url());
      await plainPage.locator('[name="ehrman_preview_mode"][value="custom"]').check();
      await plainPage.locator('#ehrman-preview-words').fill('15');
      await plainPage.locator('[name="ehrman_preview_paragraph"]').uncheck(); await save(plainPage);
      assert.equal(visibleWords(), '15', 'No-JavaScript preview save failed.');
    } finally { await plain.close(); }
    assert.deepEqual(errors, []);
    console.log('Public preview UI: settings autosave, frozen defaults, exact/paragraph cutoff, Visual/Code, reapply, full article, missing integration, mobile and no-JS: OK');
  } catch (error) {
    await page.screenshot({ path: path.join(output, 'preview-failure.png'), fullPage: true });
    throw error;
  } finally {
    await isolated.close();
    if (id) cli(['post', 'delete', String(id), '--force']);
    cli(['eval', old === false ? 'delete_option("ehrman_public_preview");' : `update_option("ehrman_public_preview",json_decode(base64_decode('${Buffer.from(JSON.stringify(old)).toString('base64')}'),true));`]);
  }
};
