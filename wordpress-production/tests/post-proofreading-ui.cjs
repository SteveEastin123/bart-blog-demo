const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function checkProofreading({ page, cli, postId, output, context, browser, base }) {
  const field = page.getByRole('combobox', { name: 'Proofreading Status', exact: true });
  const original = cli(['post', 'get', String(postId), '--field=post_content']);
  const editorUrl = page.url();
  const save = async target => {
    await Promise.all([target.waitForNavigation({ waitUntil: 'load' }), target.locator('#save-post').click()]);
  };
  assert.equal(await field.inputValue(), 'in_progress');
  assert.deepEqual(await field.locator('option').allTextContents(), ['In Progress', 'Complete']);
  const panel = page.locator('#ehrman-post-proofreading');
  assert.equal(await page.locator('#submitdiv #misc-publishing-actions #ehrman-post-proofreading').count(), 1, 'Proofreading is missing from the Publish settings.');
  const order = await page.evaluate(() => ['#ehrman-post-audience', '#ehrman-post-proofreading', '#ehrman-post-metadata-mode'].map(selector => document.querySelector(selector).getBoundingClientRect().toJSON()));
  assert(order[1].top >= order[0].bottom && order[1].bottom <= order[2].top, 'Proofreading is not between Audience and Metadata.');
  await field.selectOption('complete');
  assert(await page.evaluate(() => {
    const event = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(event); return event.defaultPrevented;
  }), 'Unsaved proofreading selection has no navigation warning.');
  await save(page);
  assert.equal(await field.inputValue(), 'complete');
  assert.equal(cli(['post', 'meta', 'get', String(postId), '_ehrman_proofreading_status']), 'complete');
  assert.equal(cli(['post', 'get', String(postId), '--field=post_status']), 'draft');
  assert.equal(cli(['post', 'get', String(postId), '--field=post_content']), original);
  for (const width of [1440, 390, 320]) {
    await page.setViewportSize({ width, height: 1100 });
    // WordPress recalculates the editor height after a viewport resize.
    await page.waitForTimeout(600);
    await panel.evaluate(node => node.scrollIntoView({ block: 'center' }));
    await page.waitForTimeout(300);
    assert(await panel.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
    const label = await panel.locator('label').evaluate(node => ({ size: getComputedStyle(node).fontSize, weight: getComputedStyle(node).fontWeight }));
    assert.deepEqual(label, { size: '14px', weight: '600' });
    await panel.screenshot({ path: path.join(output, `proofreading-${width}.png`) });
  }
  await page.setViewportSize({ width: 1440, height: 1100 });
  await page.goto(base + '/wp-admin/edit.php?post_status=draft&post_type=post');
  const row = page.locator('#post-' + postId);
  assert.equal(await row.locator('.column-ehrman_proofreading_status').innerText(), 'Complete');
  await page.screenshot({ path: path.join(output, 'proofreading-list.png'), fullPage: true });
  const plain = await browser.newContext({ javaScriptEnabled: false, storageState: await context.storageState() });
  try {
    const plainPage = await plain.newPage(); await plainPage.goto(editorUrl);
    await plainPage.getByRole('combobox', { name: 'Proofreading Status', exact: true }).selectOption('in_progress');
    await save(plainPage);
    assert.equal(await plainPage.getByRole('combobox', { name: 'Proofreading Status', exact: true }).inputValue(), 'in_progress');
  } finally { await plain.close(); }
  await page.goto(editorUrl);
  assert.equal(await field.inputValue(), 'in_progress');
  console.log('Proofreading UI: default, draft persistence, unchanged article, staff Posts column, responsive styling and no-JS save: OK');
};
