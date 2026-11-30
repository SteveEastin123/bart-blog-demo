// Runs inside the isolated publisher suite. Provider players are deterministic fixtures.
const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function checkVideo({ page, cli, postId, output }) {
  const original = cli(['post', 'get', String(postId), '--field=post_content']);
  const video = '[data-wpview-type="ehrman_video"]';
  const frame = page.frameLocator('#content_ifr');
  const playerRoute = url => ['www.youtube-nocookie.com', 'player.vimeo.com', 'customer-example.cloudflarestream.com'].includes(url.hostname);
  await page.route(playerRoute, route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body style="margin:0;background:#171717;color:white;display:grid;place-items:center;height:100vh;font:18px sans-serif">Test video player</body></html>' }));
  const save = async () => {
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('#save-post').click()]);
    await page.locator('#ehrman-add-video').waitFor();
  };
  const dialog = page.getByRole('dialog');
  const setVideo = async (url, replace = false) => {
    await dialog.getByLabel('Video link or embed code').fill(url);
    await dialog.getByRole('button', { name: 'Preview Video', exact: true }).click();
    await dialog.locator('iframe').waitFor();
    assert.equal(await dialog.locator('iframe').getAttribute('srcdoc'), null);
    await dialog.getByRole('button', { name: replace ? 'Replace Video' : 'Insert Video', exact: true }).click();
    await frame.locator(video + ' iframe').waitFor();
  };
  try {
    await page.locator('#content-tmce').click();
    await page.waitForFunction(() => window.tinymce?.get('content')?.initialized);
    await page.evaluate(() => {
      const editor = tinymce.get('content'); editor.focus(); editor.selection.select(editor.getBody(), true); editor.selection.collapse(false);
    });
    await page.getByRole('button', { name: 'Add Video', exact: true }).click();
    await dialog.getByLabel('Video link or embed code').fill('https://youtube.com.evil.test/watch?v=ScMzIvxBSi4');
    await dialog.getByRole('button', { name: 'Preview Video', exact: true }).click();
    await dialog.getByText('Enter a supported YouTube, Vimeo, or Cloudflare Stream video link or embed code.', { exact: true }).waitFor();
    assert(await dialog.getByRole('button', { name: 'Insert Video', exact: true }).isDisabled());
    assert.equal(await dialog.locator('iframe').count(), 0);
    await setVideo('https://youtu.be/ScMzIvxBSi4?t=23');
    await save();
    const stored = cli(['post', 'get', String(postId), '--field=post_content']);
    assert.match(stored, /\[ehrman_video src="https:\/\/www\.youtube-nocookie\.com\/embed\/ScMzIvxBSi4\?start=23&autoplay=0"\]/);
    assert(stored.includes('<strong>content</strong>') && stored.includes('Publisher image fixture'), 'Video insertion lost existing article content.');
    await frame.locator(video + ' iframe').waitFor();
    await frame.locator(video + ' .mce-shim').click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await setVideo('<div><iframe src="https://player.vimeo.com/video/123456789?h=abc123def4&amp;title=0" onload="alert(1)"></iframe><script>alert(2)</script></div>', true);
    await save();
    const replaced = cli(['post', 'get', String(postId), '--field=post_content']);
    assert(replaced.includes('h=abc123def4') && !replaced.includes('ScMzIvxBSi4'));
    assert(!replaced.includes('onload') && !replaced.includes('<script'));
    const source = cli(['eval', `echo EhrmanBlogDiscovery\\Post_Ingestion_Post_Source::input(get_post(${postId}))['post_text'];`]);
    assert(!source.includes('ehrman_video') && !source.includes('vimeo.com'), 'Metadata source includes video markup.');
    for (const width of [1440, 390, 320]) {
      console.log('Checking video modal at width', width);
      // WordPress's debounced auto-resize focuses TinyMCE; finish it before testing dialog focus.
      const resized = page.evaluate(() => new Promise(resolve => jQuery(document).one('wp-window-resized', () => requestAnimationFrame(() => resolve()))));
      await page.setViewportSize({ width, height: 1000 });
      await resized;
      await page.getByRole('button', { name: 'Add Video', exact: true }).click();
      await dialog.getByLabel('Video link or embed code').fill('https://customer-example.cloudflarestream.com/0123456789abcdef0123456789abcdef/iframe');
      await dialog.getByRole('button', { name: 'Preview Video', exact: true }).click();
      await dialog.locator('iframe').waitFor();
      const bounds = await dialog.boundingBox();
      assert(bounds.x >= 0 && bounds.x + bounds.width <= width + 1, 'Video dialog escapes viewport.');
      assert(await dialog.evaluate(node => node.scrollWidth <= node.clientWidth + 1), 'Video dialog overflows.');
      await dialog.screenshot({ path: path.join(output, `publisher-video-${width}.png`) });
      await page.keyboard.press('Escape');
      await dialog.waitFor({ state: 'detached' });
      await page.waitForFunction(() => document.activeElement?.id === 'ehrman-add-video');
      assert(await page.getByRole('button', { name: 'Add Video', exact: true }).evaluate(node => node === document.activeElement));
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await frame.locator(video + ' .mce-shim').click();
    await page.getByRole('button', { name: 'Remove', exact: true }).click();
    await save();
    assert(!cli(['post', 'get', String(postId), '--field=post_content']).includes('ehrman_video'));
    // Code-mode insertion uses the same validation and survives a Visual round trip.
    await page.locator('#content-html').click();
    await page.locator('#content').evaluate(node => { node.selectionStart = node.selectionEnd = node.value.length; });
    await page.getByRole('button', { name: 'Add Video', exact: true }).click();
    await dialog.getByLabel('Video link or embed code').fill('https://youtu.be/ScMzIvxBSi4');
    await dialog.getByRole('button', { name: 'Preview Video', exact: true }).click();
    await dialog.locator('iframe').waitFor();
    await dialog.getByRole('button', { name: 'Insert Video', exact: true }).click();
    assert((await page.locator('#content').inputValue()).includes('[ehrman_video '));
    await page.locator('#content-tmce').click();
    await frame.locator(video + ' iframe').waitFor();
    const denied = await page.evaluate(async () => {
      const data = new URLSearchParams({ action: 'ehrman_post_video', _ajax_nonce: 'invalid', post_id: document.getElementById('post_ID').value, video: 'https://youtu.be/ScMzIvxBSi4' });
      return (await fetch(ajaxurl, { method: 'POST', body: data })).status;
    });
    assert.equal(denied, 403, 'Preview accepted an invalid nonce.');
    console.log('Video UI: safe URL/embed preview, insert, replace, remove, private hash, Code/Visual, desktop/mobile and nonce: OK');
  } catch (error) {
    await page.screenshot({ path: path.join(output, 'publisher-video-failure.png'), fullPage: true });
    console.error('Video dialog:', await dialog.allTextContents());
    console.error('Active element:', await page.evaluate(() => ({ tag: document.activeElement?.tagName, id: document.activeElement?.id, text: document.activeElement?.textContent?.slice(0, 80) })));
    throw error;
  } finally {
    await page.unroute(playerRoute);
    cli(['post', 'update', String(postId), '--post_content=' + original]);
    await page.reload();
    await page.locator('#ehrman-post-metadata-root').waitFor();
  }
};
