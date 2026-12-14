const assert = require('node:assert/strict');

module.exports = async function checkPanelDefaults({ cli, context, base }) {
  const options = ['ehrman_publisher_additional_panel', 'ehrman_publisher_transcript_panel'];
  const prior = options.map(key => JSON.parse(cli(['eval', `echo wp_json_encode(get_option('${key}',false));`])));
  const page = await context.newPage();
  let id;
  try {
    for (const key of options) cli(['eval', `delete_option('${key}');`]);
    await page.goto(base + '/wp-admin/post-new.php');
    id = Number(await page.locator('#post_ID').inputValue());
    assert(id > 0);
    const edit = base + '/wp-admin/post.php?post=' + id + '&action=edit';
    const additional = page.locator('#ehrman-additional-settings');
    const transcript = page.locator('#ehrman-post-transcript');
    const state = async (a, t) => {
      await additional.waitFor();
      assert.equal(await additional.evaluate(el => el.open), a);
      assert.equal(await transcript.evaluate(el => el.open), t);
    };
    const choose = async (group, value) => {
      const panel = page.locator(`[data-ebd-panel="${group}"]`);
      const saved = page.waitForResponse(r => r.request().method() === 'POST' && r.request().postData()?.includes(group));
      await panel.getByRole('radio', { name: value, exact: true }).check();
      assert((await saved).ok());
      await panel.getByText('Saved', { exact: true }).waitFor();
    };
    const settings = base + '/wp-admin/admin.php?page=ehrman-blog-discovery';
    await state(false, false);
    await page.goto(settings);
    await choose(options[0], 'Expanded');
    await page.goto(edit); await state(true, false);
    await additional.locator('summary').first().click();
    await page.reload(); await state(true, false);
    await page.goto(settings);
    await choose(options[0], 'Collapsed'); await choose(options[1], 'Expanded');
    await page.goto(edit); await state(false, true);
    await page.goto(settings); await choose(options[1], 'Collapsed');
    cli(['post', 'meta', 'update', String(id), '_ehrman_metadata_transcript', 'Existing private transcript.']);
    await page.goto(edit); await state(false, true);
    cli(['post', 'meta', 'delete', String(id), '_ehrman_metadata_transcript']);
    cli(['post', 'update', String(id), '--post_status=draft', '--post_title=Panel readiness fixture']);
    await page.reload(); await state(false, true);
    console.log('Post editor panel defaults: independent autosave, default state, temporary toggling, saved transcript and Needs Text exceptions: OK');
  } finally {
    await page.close();
    if (id) cli(['post', 'delete', String(id), '--force']);
    for (const [index, key] of options.entries()) {
      if (prior[index] === false) cli(['eval', `delete_option('${key}');`]);
      else cli(['option', 'update', key, prior[index]]);
    }
  }
};
