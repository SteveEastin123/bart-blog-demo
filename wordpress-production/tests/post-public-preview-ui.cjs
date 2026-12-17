const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function checkPublicPreview({ cli, output, browser, context, base }) {
  const old = JSON.parse(cli(['eval', 'echo wp_json_encode(get_option("ehrman_public_preview",false));']));
  const oldCodes = JSON.parse(cli(['eval', 'echo wp_json_encode(get_option("ehrman_public_preview_shortcodes",false));']));
  const legacy = '[mepr-show if="rule: 913"]';
  const isolated = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 1100 } });
  const page = await isolated.newPage();
  page.on('dialog', dialog => dialog.accept());
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  let id;
  const save = async (target = page, selector = '#save-post') => {
    const control = target.locator(selector);
    await target.waitForLoadState('load');
    await control.focus();
    await Promise.all([target.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 60000 }), control.click()]);
    await target.locator('#ehrman-post-public-preview').waitFor();
  };
  const content = () => cli(['post', 'get', String(id), '--field=post_content']);
  const visibleWords = () => cli(['eval', `$c=get_post(${id})->post_content;$p=explode(EhrmanBlogDiscovery\\Post_Public_Preview_Content::START,$c)[0];echo str_word_count(wp_strip_all_tags($p));`]);
  const panel = page.locator('#ehrman-post-public-preview');
  const button = name => panel.getByRole('button', { name, exact: true });
  const openCode = async () => {
    // Bring the editor back into view before interacting with WordPress's sticky tabs.
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForFunction(() => scrollY === 0 && window.tinymce?.get('content')?.initialized);
    await page.locator('#content-html').click();
    await page.locator('#content').waitFor({ state: 'visible' });
  };
  const editContent = () => page.evaluate(() => {
    const e = tinymce.get('content'); return e && !e.isHidden() ? e.getContent() : document.getElementById('content').value;
  });
  const action = async name => {
    await button(name).click();
    await page.waitForFunction(() => document.querySelector('[data-preview-status]').textContent === 'Preview codes changed. Save the post to keep these changes.');
  };
  const checkHighlight = async () => {
    await page.locator('#content-tmce').click();
    const labels = page.frameLocator('#content_ifr').locator('.ehrman-access-code');
    await labels.first().waitFor();
    assert.deepEqual(await labels.allTextContents(), ['[standardcta]', legacy, '[/mepr-show]']);
    assert.deepEqual(await labels.evaluateAll(nodes => nodes.map(node => getComputedStyle(node).color)), Array(3).fill('rgb(179, 45, 46)'));
    assert.deepEqual(await labels.evaluateAll(nodes => nodes.map(node => getComputedStyle(node).fontWeight)), Array(3).fill('700'));
    assert(await labels.last().evaluate(node => node.previousElementSibling?.tagName === 'BR'), 'Closing code is not on its own line in Visual mode.');
    assert(await labels.first().evaluate(node => node.nextElementSibling?.classList.contains('ehrman-access-code')));
    assert.equal(await page.frameLocator('#content_ifr').locator('body > p').count(), 3, 'The cutoff added a paragraph.');
    const serialized = await editContent();
    assert(!/ehrman-access-code|contenteditable|data-mce-bogus|color:/.test(serialized), 'Editor highlighting leaked into content.');
    assert.equal((serialized.match(/\[standardcta\]/g) || []).length, 1);
    assert(serialized.includes('[standardcta]' + legacy));
    assert(!/ehrman-access-code|data-mce-bogus|color:/.test(content()));
  };
  try {
    cli(['option', 'update', 'ehrman_public_preview', '{"words":100,"paragraph":true}', '--format=json']);
    cli(['eval', 'delete_option("ehrman_public_preview_shortcodes");']);
    await page.goto(base + '/wp-admin/admin.php?page=ehrman-blog-discovery');
    const settings = page.locator('[data-ebd-preview-settings]');
    const words = settings.getByLabel('Word count', { exact: true });
    const rule = settings.getByLabel('MemberPress Rule ID');
    const codes = settings.locator('code');
    const saved = () => settings.getByText('Saved', { exact: true }).waitFor();
    assert(await settings.getByLabel('Current', { exact: true }).isChecked());
    assert.equal(await rule.inputValue(), '674');
    assert.deepEqual(await codes.allTextContents(), ['[standardcta][mepr-show rules="674"]', '[/mepr-show]']);
    await rule.fill('0');
    assert(!(await rule.evaluate(input => input.validity.valid)));
    await rule.fill('913');
    assert.equal(await codes.first().textContent(), '[standardcta][mepr-show rules="913"]');
    await rule.press('Tab'); await saved();
    await settings.getByLabel('Legacy', { exact: true }).check(); await saved();
    await page.reload();
    assert.equal(await rule.inputValue(), '913');
    assert(await settings.getByLabel('Legacy', { exact: true }).isChecked());
    assert.equal(await codes.first().textContent(), '[standardcta]' + legacy);
    for (const width of [1440, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      assert(await settings.evaluate(node => node.scrollWidth <= node.clientWidth + 1), 'Shortcode settings overflowed.');
      await settings.screenshot({ path: path.join(output, `shortcode-settings-${width}.png`) });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    assert.equal(await words.inputValue(), '100'); assert(await settings.locator('input[type="checkbox"]').isChecked());
    await words.fill('75'); await words.press('Tab');
    await page.waitForFunction(() => document.querySelector('[data-ebd-preview-settings] [role="status"]').textContent === 'Saved');
    assert.equal(JSON.parse(cli(['option', 'get', 'ehrman_public_preview', '--format=json'])).words, 75);
    await page.goto(base + '/wp-admin/post-new.php'); id = Number(await page.locator('#post_ID').inputValue());
    await page.locator('#ehrman-post-metadata-mode summary').click();
    await page.locator('[name="ehrman_metadata_mode"][value="manual"]').check();
    assert.equal(await panel.getByRole('radio').count(), 0);
    assert(await panel.getByRole('group', { name: 'Public Preview Cutoff', exact: true }).isVisible());
    assert(await panel.getByText('Choose how much everyone can read, then click Insert Cutoff to make the rest members-only.', { exact: true }).isVisible());
    assert.equal(await panel.getByLabel('Words visible to everyone', { exact: true }).inputValue(), '75');
    assert(await panel.getByLabel('Finish the paragraph', { exact: true }).isChecked());
    assert(await button('Insert Cutoff').isVisible());
    assert(!await button('Update Cutoff').isVisible());
    const positions = await page.evaluate(() => ['#postdivrich', '#ehrman-post-transcript', '#ehrman-post-public-preview'].map(s => document.querySelector(s).getBoundingClientRect().toJSON()));
    assert(positions[0].bottom <= positions[1].top && positions[1].bottom <= positions[2].top, 'Transcript panel is not between Post and Public Preview Cutoff.');
    await page.locator('#title').fill('Public preview regression fixture');
    await openCode();
    const article = `<p>${'Introduction '.repeat(60)}</p><p><strong>${'Discussion '.repeat(50)}</strong></p><p>${'Conclusion '.repeat(40)}</p>`;
    await page.locator('#content').fill(article); await save();
    assert(!content().includes('[standardcta]'), 'Save inserted codes without a button.');
    await save(page, '#publish');
    assert.equal(cli(['post', 'get', String(id), '--field=post_status']), 'publish');
    assert(!content().includes('[standardcta]'), 'Publish inserted codes without a button.');
    cli(['post', 'update', String(id), '--post_status=draft']); await page.reload();
    const before = content();
    const originalUrl = page.url();
    const warning = panel.locator('[data-preview-availability]');
    assert(!await warning.isVisible(), 'An article without a cutoff showed the MemberPress warning.');
    await action('Insert Cutoff');
    assert(await warning.isVisible(), 'Missing MemberPress warning after insertion.');
    assert.match(await warning.innerText(), /everyone may be able to read the full article/);
    assert.equal(page.url(), originalUrl, 'Insertion navigated away from the editor.');
    assert.equal(content(), before, 'Editor insertion saved the article prematurely.');
    await checkHighlight();
    await page.evaluate(() => tinymce.get('content').undoManager.undo());
    await button('Insert Cutoff').waitFor();
    assert(!(await editContent()).includes('[standardcta]'), 'Undo did not remove the inserted codes.');
    await page.evaluate(() => tinymce.get('content').undoManager.redo());
    await button('Update Cutoff').waitFor();
    await save(); assert.equal(visibleWords(), '110');
    await checkHighlight();
    assert.equal(await page.evaluate(() => tinymce.get('content').isDirty()), false);
    cli(['option', 'update', 'ehrman_public_preview', '{"words":20,"paragraph":false}', '--format=json']);
    cli(['option', 'update', 'ehrman_public_preview_shortcodes', '{"format":"current","rule":674}', '--format=json']);
    await page.reload();
    assert.equal(await page.locator('#ehrman-preview-words').inputValue(), '75', 'Site default changes altered a saved post.');
    await page.locator('#ehrman-preview-words').fill('40');
    await panel.getByLabel('Finish the paragraph', { exact: true }).uncheck(); await save();
    assert.equal(visibleWords(), '110', 'Saving changed controls moved the cutoff without Update.');
    await action('Update Cutoff');
    assert.equal(visibleWords(), '110', 'Update saved before the publisher chose Save.');
    await save(); assert.equal(visibleWords(), '40');
    await checkHighlight();
    await page.locator('#content-html').click();
    assert(!/ehrman-access-code|data-mce-bogus/.test(await page.locator('#content').inputValue()));
    await checkHighlight(); await save(); assert.equal(visibleWords(), '40');
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      // WordPress adjusts the sticky editor toolbar asynchronously after a resize.
      await page.waitForFunction(() => document.documentElement.scrollWidth <= innerWidth + 2, null, { timeout: 5000 });
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
      await panel.scrollIntoViewIfNeeded();
      assert(await panel.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
      await panel.screenshot({ path: path.join(output, `preview-controls-${width}.png`) });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await openCode();
    const wrapped = await editContent();
    await page.locator('#content').fill('<p>Added opening words.</p>' + wrapped); await save();
    assert.equal(visibleWords(), '43', 'Routine editing recalculated the cutoff.');
    await action('Update Cutoff'); await save(); assert.equal(visibleWords(), '40');
    // A slow response may not overwrite edits made while the request was running.
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    const isPreview = request => request.postData()?.includes('action=ehrman_public_preview');
    const routeHandler = async route => {
      if (isPreview(route.request())) await gate;
      await route.continue();
    };
    await page.route('**/admin-ajax.php', routeHandler);
    try {
      await Promise.all([page.waitForRequest(isPreview), button('Update Cutoff').click()]);
      await openCode();
      await page.locator('#content').fill((await page.locator('#content').inputValue()) + '<p>Newer unsaved ending.</p>');
      const pendingUrl = page.url();
      await page.locator('#save-post').click(); assert.equal(page.url(), pendingUrl);
      release();
      await page.waitForFunction(() => document.querySelector('[data-preview-status]').textContent.startsWith('The article or preview settings changed.'));
      assert((await editContent()).includes('Newer unsaved ending.'), 'Stale response overwrote newer edits.');
    } finally { release(); await page.unroute('**/admin-ajax.php', routeHandler); }
    await save(page, '#publish');
    assert.equal(cli(['post', 'get', String(id), '--field=post_status']), 'publish', 'Missing MemberPress blocked publication.');
    assert(await warning.isVisible(), 'Published cutoff lost its availability warning.');
    assert.equal(await panel.locator('[data-preview-saved-error]').count(), 0);
    const protectedSaved = content();
    assert(protectedSaved.includes('[standardcta]' + legacy) && protectedSaved.includes('[/mepr-show]'));
    await action('Remove Cutoff');
    assert(!await warning.isVisible(), 'Removed cutoff still displays a warning.');
    assert.equal(content(), protectedSaved, 'Remove saved before the publisher chose Save.');
    assert(!(await editContent()).includes('[mepr-show'));
    assert((await editContent()).includes('Newer unsaved ending.'));
    await button('Insert Cutoff').waitFor(); await save(page, '#publish');
    assert(!content().includes('[mepr-show'));
    cli(['post', 'update', String(id), '--post_status=draft']); await page.reload();
    await page.locator('#content-html').click();
    await page.locator('#content').fill('[standardcta][mepr-show if="rule: 674"]Manually protected text[/mepr-show]');
    assert(await button('Insert Cutoff').isDisabled(), 'Manual protection can be overwritten.');
    await page.reload();
    const plain = await browser.newContext({ javaScriptEnabled: false, storageState: await isolated.storageState() });
    try {
      const plainPage = await plain.newPage(); await plainPage.goto(page.url());
      await plainPage.locator('#ehrman-preview-words').fill('15');
      await plainPage.locator('[name="ehrman_preview_paragraph"]').uncheck();
      await save(plainPage, '[name="ehrman_preview_action"][value="insert"]');
      assert.equal(visibleWords(), '15', 'No-JavaScript explicit insert failed.');
      assert(content().includes('[standardcta][mepr-show rules="674"]'), 'New cutoff did not use the updated site defaults.');
      await plainPage.locator('#ehrman-preview-words').fill('20'); await save(plainPage);
      assert.equal(visibleWords(), '15', 'No-JavaScript normal save changed the cutoff.');
      await save(plainPage, '[name="ehrman_preview_action"][value="update"]'); assert.equal(visibleWords(), '20');
      await save(plainPage, '[name="ehrman_preview_action"][value="remove"]'); assert(!content().includes('[mepr-show'));
    } finally { await plain.close(); }
    assert.deepEqual(errors, []);
    console.log('Public preview UI: explicit insert/update/remove, no automatic insertion, unsaved edits, undo/redo, stale-response protection, red highlighting, paragraph flow, defaults, panel order, mobile and no-JS: OK');
  } catch (error) {
    await page.screenshot({ path: path.join(output, 'preview-failure.png'), fullPage: true });
    console.error('Preview panel:', await panel.innerText().catch(() => 'unavailable'));
    throw error;
  } finally {
    await isolated.close();
    if (id) cli(['post', 'delete', String(id), '--force']);
    cli(['eval', oldCodes === false ? 'delete_option("ehrman_public_preview_shortcodes");' : `update_option("ehrman_public_preview_shortcodes",json_decode(base64_decode('${Buffer.from(JSON.stringify(oldCodes)).toString('base64')}'),true));`]);
    cli(['eval', old === false ? 'delete_option("ehrman_public_preview");' : `update_option("ehrman_public_preview",json_decode(base64_decode('${Buffer.from(JSON.stringify(old)).toString('base64')}'),true));`]);
  }
};
