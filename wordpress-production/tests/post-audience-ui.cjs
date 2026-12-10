const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function checkAudience({ page, cli, postId, output }) {
  const tags = () => JSON.parse(cli(['eval', `echo wp_json_encode(wp_get_post_terms(${postId},'post_tag',array('fields'=>'names')));`])).sort();
  const original = tags();
  const termIds = () => JSON.parse(cli(['eval', "echo wp_json_encode(get_terms(array('taxonomy'=>'post_tag','hide_empty'=>false,'fields'=>'ids')));"]));
  const before = termIds();
  const unrelated = 'Publisher audience fixture';
  const radio = name => page.locator('#ehrman-post-audience').getByRole('radio', { name, exact: true });
  const save = async () => {
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('#save-post').click()]);
    await page.locator('#ehrman-post-audience').waitFor();
  };
  try {
    assert(await radio('All Users').isChecked());
    cli(['post', 'term', 'add', String(postId), 'post_tag', unrelated]);
    await page.reload();
    for (const [name, expected] of [['Gold', ['Gold', unrelated]], ['Platinum', ['Platinum', unrelated]], ['All Users', [unrelated]]]) {
      await radio(name).check();
      await page.waitForFunction(() => window.EhrmanPostPublisher.read().isDirty);
      await save();
      assert(await radio(name).isChecked(), 'Saved audience was not selected after reload.');
      assert.deepEqual(tags(), expected.sort(), 'Audience did not preserve unrelated native tags.');
    }
    // The form must reflect a tag set by Jen's existing workflow as well.
    cli(['post', 'term', 'add', String(postId), 'post_tag', 'Gold']);
    await page.reload();
    assert(await radio('Gold').isChecked());
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      const group = page.locator('#ehrman-post-audience');
      assert(await group.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
      await group.screenshot({ path: path.join(output, `audience-${width}.png`) });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    console.log('Audience UI: All Users default, native Gold/Platinum, level changes, existing tags, unrelated tags and mobile: OK');
  } finally {
    const encoded = Buffer.from(JSON.stringify(original)).toString('base64');
    cli(['eval', `wp_set_post_terms(${postId},json_decode(base64_decode('${encoded}'),true),'post_tag');`]);
    const after = termIds();
    for (const id of after.filter(id => !before.includes(id))) cli(['term', 'delete', 'post_tag', String(id)]);
    await page.reload();
    await page.locator('#ehrman-post-metadata-root').waitFor();
  }
};
