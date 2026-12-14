const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

async function checkTogglePosition(page) {
  const section = page.locator('#ehrman-additional-settings');
  const heading = section.locator(':scope > summary');
  const originalMode = await page.locator('#wp-content-wrap').evaluate(node => node.classList.contains('tmce-active') ? 'tmce' : 'html');
  const originalViewport = page.viewportSize();
  for (const width of [1440, 390, 320]) {
    await page.setViewportSize({ width, height: 1100 });
    for (const mode of ['tmce', 'html']) {
      await page.locator('#content-' + mode).click();
      if (mode === 'tmce') {
        await page.waitForFunction(() => window.tinymce?.get('content')?.initialized);
        await page.frameLocator('#content_ifr').locator('body').click();
      } else await page.locator('#content').click();
      // Let WordPress finish switching editors before positioning the toggle.
      await page.waitForTimeout(500);
      await heading.evaluate(node => { node.focus({ preventScroll: true }); node.scrollIntoView({ block: 'center' }); });
      await page.waitForTimeout(200);
      const position = await page.evaluate(() => ({ x: scrollX, y: scrollY }));
      for (const [action, expectedOpen] of [['click', true], ['click', false], ['Enter', true], ['Space', false]]) {
        if (action === 'click') await heading.click();
        else await heading.press(action);
        await page.waitForTimeout(500);
        const state = await heading.evaluate(node => ({ x: scrollX, y: scrollY, focused: document.activeElement === node, open: node.parentElement.open }));
        assert(Math.abs(state.y - position.y) <= 3 && Math.abs(state.x - position.x) <= 3, `Additional Settings moved the screen (${mode}, ${width}, ${action}).`);
        assert(state.focused, `Additional Settings moved focus into the editor (${mode}, ${width}, ${action}).`);
        assert.equal(state.open, expectedOpen);
      }
    }
  }
  await page.setViewportSize(originalViewport);
  await page.locator('#content-' + originalMode).click();
}

module.exports = async function checkPanels({ page, cli, postId, output, browser, context }) {
  const fixture = fs.readFileSync(path.join(__dirname, 'post-publisher-panels-fixture.php')).toString('base64');
  const original = JSON.parse(cli(['eval', `echo wp_json_encode(array('comment'=>get_post(${postId})->comment_status,'ping'=>get_post(${postId})->ping_status,'image'=>get_post_thumbnail_id(${postId}),'format'=>get_post_format(${postId}),'default'=>get_option('default_comment_status')));`]));
  const section = page.locator('#ehrman-additional-settings');
  const open = async target => {
    const settings = target.locator('#ehrman-additional-settings');
    assert.equal(await settings.getAttribute('open'), null, 'Additional Settings is not collapsed by default.');
    await settings.locator(':scope > summary').click();
    const discussion = settings.locator('#commentstatusdiv');
    if ((await discussion.getAttribute('class')).split(' ').includes('closed')) await discussion.locator('.handlediv').click();
    return settings;
  };
  const save = async target => {
    await Promise.all([target.waitForNavigation({ waitUntil: 'load' }), target.locator('#save-post').click()]);
  };
  const checkFormat = async target => {
    assert.equal(await target.locator('#formatdiv').count(), 1);
    assert(await target.locator('#postbox-container-1 #formatdiv').isVisible());
    const order = await target.evaluate(() => ['#submitdiv', '#formatdiv', '#postimagediv'].map(s => document.querySelector(s).getBoundingClientRect().toJSON()));
    assert(order.every((box, index) => !index || box.top >= order[index - 1].bottom), 'Expected Publish, Format, then Featured Image.');
  };
  let attachment = 0;
  cli(['eval', `wp_mkdir_p(WPMU_PLUGIN_DIR);if(file_exists(WPMU_PLUGIN_DIR.'/ehrman-panels-fixture.php'))throw new RuntimeException('Fixture already exists');file_put_contents(WPMU_PLUGIN_DIR.'/ehrman-panels-fixture.php',base64_decode('${fixture}'));`]);
  try {
    await page.reload();
    await section.waitFor();
    assert.equal(await section.getAttribute('open'), null);
    assert.equal(await page.locator('#postimagediv').count(), 1, 'Exactly one native featured image is expected.');
    assert.equal(await page.locator('#postbox-container-1 #postimagediv').count(), 1);
    assert.equal(await section.locator('#submitdiv, #formatdiv, #postimagediv, #ehrman-post-metadata').count(), 0);
    assert.equal(await section.locator('#ehrman-extension-fixture').count(), 1, 'Third-party panel was not grouped intact.');
    await checkFormat(page);
    await page.locator('#formatdiv').getByRole('radio', { name: 'Video', exact: true }).check();
    await checkTogglePosition(page);
    await open(page);
    assert.equal(await section.locator('#commentstatusdiv .handlediv').count(), 1, 'Native panel collapse control was lost.');
    await section.locator('#commentstatusdiv .handlediv').click();
    assert(!await page.locator('#comment_status').isVisible());
    await section.locator('#commentstatusdiv .handlediv').click();
    const checkbox = page.locator('#comment_status');
    assert.equal(await checkbox.isChecked(), original.comment === 'open');
    await checkbox.setChecked(original.comment !== 'open');
    await page.locator('#extension-fixture-value').fill('Preserved extension setting');
    await section.locator(':scope > summary').click();
    await save(page);
    assert.equal(cli(['eval', `echo get_post_format(${postId});`]), 'video', 'Moving Format broke its native save.');
    assert.equal(cli(['post', 'get', String(postId), '--field=comment_status']), original.comment === 'open' ? 'closed' : 'open');
    assert.equal(cli(['post', 'meta', 'get', String(postId), '_extension_fixture_value']), 'Preserved extension setting');
    assert.equal(cli(['option', 'get', 'default_comment_status']), original.default, 'Per-post editing changed site-wide comment rules.');
    assert.equal(cli(['post', 'get', String(postId), '--field=ping_status']), original.ping);
    assert.equal(await page.locator('#postimagediv img').count(), 0, 'Image was required or assigned without selection.');

    attachment = Number(cli(['media', 'import', '/var/www/html/wp-includes/images/w-logo-blue.png', '--title=Publisher featured image fixture', '--porcelain']));
    assert(attachment > 0);
    await page.locator('#set-post-thumbnail').click();
    const modal = page.locator('.media-modal');
    await modal.getByRole('tab', { name: 'Media Library', exact: true }).click();
    await modal.locator('#media-search-input').fill('Publisher featured image fixture');
    await modal.locator(`.attachment[data-id="${attachment}"]`).click();
    await modal.getByRole('button', { name: 'Set featured image', exact: true }).click();
    await modal.waitFor({ state: 'hidden' });
    await page.locator('#postimagediv img').waitFor();
    await save(page);
    assert.equal(Number(cli(['post', 'meta', 'get', String(postId), '_thumbnail_id'])), attachment);
    await page.locator('#postimagediv img').waitFor();
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      await checkFormat(page);
      await open(page);
      assert(await page.locator('#comment_status').isVisible());
      assert(await page.locator('#extension-fixture-value').isVisible());
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Additional Settings overflow at ' + width);
      await page.screenshot({ path: path.join(output, `publisher-panels-${width}.png`), fullPage: true });
      await section.locator(':scope > summary').click();
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await section.locator(':scope > summary').focus();
    await page.keyboard.press('Enter');
    assert.notEqual(await section.getAttribute('open'), null, 'Keyboard cannot open Additional Settings.');
    await page.keyboard.press('Space');
    assert.equal(await section.getAttribute('open'), null, 'Keyboard cannot close Additional Settings.');
    await page.locator('#remove-post-thumbnail').click();
    await page.locator('#postimagediv img').waitFor({ state: 'hidden' });
    await save(page);
    assert.equal(Number(cli(['eval', `echo get_post_thumbnail_id(${postId});`])), 0);

    const plain = await browser.newContext({ javaScriptEnabled: false, storageState: await context.storageState() });
    try {
      const plainPage = await plain.newPage();
      await plainPage.goto(page.url());
      await checkFormat(plainPage);
      assert(await plainPage.locator('#post-format-video').isChecked());
      assert.equal(await plainPage.locator('#comment_status').count(), 1, 'No-JS fallback lost native comment controls.');
      assert.equal(await plainPage.locator('#ehrman-extension-fixture').count(), 1);
      await plainPage.locator('#comment_status').setChecked(original.comment === 'open');
      await plainPage.locator('#extension-fixture-value').fill('No-JS extension setting');
      await save(plainPage);
      assert.equal(cli(['post', 'get', String(postId), '--field=comment_status']), original.comment);
      assert.equal(cli(['post', 'meta', 'get', String(postId), '_extension_fixture_value']), 'No-JS extension setting');
    } finally { await plain.close(); }
    console.log('Publisher panels: stable toggle scroll/focus in Visual/Code on desktop/mobile, optional featured image set/remove, native/extension controls, comment defaults/save, keyboard and no-JS: OK');
  } catch (error) {
    await page.screenshot({ path: path.join(output, 'publisher-panels-failure.png'), fullPage: true });
    throw error;
  } finally {
    cli(['eval', `unlink(WPMU_PLUGIN_DIR.'/ehrman-panels-fixture.php');wp_update_post(array('ID'=>${postId},'comment_status'=>'${original.comment}','ping_status'=>'${original.ping}'));delete_post_meta(${postId},'_extension_fixture_value');`]);
    if (original.image) cli(['post', 'meta', 'update', String(postId), '_thumbnail_id', String(original.image)]);
    else cli(['eval', `delete_post_meta(${postId},'_thumbnail_id');`]);
    cli(['eval', `set_post_format(${postId},${JSON.stringify(original.format)});`]);
    if (attachment) cli(['post', 'delete', String(attachment), '--force']);
    await page.reload();
  }
};

module.exports.checkTogglePosition = checkTogglePosition;
