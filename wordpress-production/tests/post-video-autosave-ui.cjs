const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function checkVideoAutosave({ browser, context, cli, base, output }) {
  const isolated = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 1100 } });
  await isolated.route(url => !['localhost', '127.0.0.1'].includes(url.hostname), route => route.abort());
  const page = await isolated.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  page.on('dialog', dialog => dialog.accept());
  let id;
  try {
    await page.goto(base + '/wp-admin/post-new.php');
    await page.locator('[name="ehrman_preview_mode"][value="public"]').check();
    id = Number(await page.locator('#post_ID').inputValue());
    assert.equal(cli(['post', 'meta', 'get', String(id), '_ehrman_form_editor']), '1');
    await page.locator('#title').fill('Video autosave UI fixture');
    const saved = page.waitForResponse(response => {
      const request = response.request();
      return response.url().includes('admin-ajax.php') && (request.postData() || '').includes('wp_autosave');
    });
    await page.evaluate(() => wp.autosave.server.triggerSave());
    const response = await (await saved).json();
    assert(response.wp_autosave?.success, JSON.stringify(response));
    assert.equal(cli(['post', 'get', String(id), '--field=post_status']), 'draft');
    const preview = async () => {
      await page.locator('#insert-media-button').click();
      const dialog = page.locator('.media-modal');
      await dialog.waitFor();
      await dialog.locator('.media-menu-item').filter({ hasText: /^Insert from URL$/ }).click();
      await dialog.locator('#embed-url-field').fill('https://www.youtube.com/watch?v=EKwtw8yMAG4');
      assert(await dialog.getByRole('button', { name: 'Insert into post', exact: true }).isEnabled());
      await dialog.locator('.media-modal-close').click();
      await dialog.waitFor({ state: 'hidden' });
    };
    await preview();
    await page.goto(base + `/wp-admin/post.php?post=${id}&action=edit`);
    await page.locator('#ehrman-post-metadata-root').waitFor();
    assert.equal(await page.locator('#title').inputValue(), 'Video autosave UI fixture');
    await preview();
    // Older already-open forms have no marker; their valid preview must also recover.
    cli(['post', 'meta', 'delete', String(id), '_ehrman_form_editor']);
    await preview();
    assert.equal(cli(['post', 'get', String(id), '--field=post_content']), '');
    assert.deepEqual(errors, []);
    console.log('Media autosave UI: native heartbeat promotion, URL insertion dialog, retained editor on reload and older open drafts: OK');
  } catch (error) {
    await page.screenshot({ path: path.join(output, 'video-autosave-failure.png'), fullPage: true });
    throw error;
  } finally {
    await isolated.close();
    if (id) cli(['post', 'delete', String(id), '--force']);
  }
};
