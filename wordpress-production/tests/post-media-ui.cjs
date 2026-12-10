// Real native media dialog/upload/save; only remote oEmbed responses/players are fixtures.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

module.exports = async function checkMedia({ page, cli, postId, output, base }) {
  const original = cli(['post', 'get', String(postId), '--field=post_content']);
  const fixture = Buffer.from(fs.readFileSync(path.join(__dirname, 'post-media-fixture.php'))).toString('base64');
  const provider = url => ['www.youtube.com', 'player.vimeo.com'].includes(url.hostname);
  const frame = page.frameLocator('#content_ifr');
  const modal = page.locator('.media-modal');
  let attachment = 0;
  const open = async () => {
    await page.locator('#insert-media-button').click();
    await modal.waitFor();
  };
  const save = async () => {
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('#save-post').click()]);
    await page.locator('#insert-media-button').waitFor();
  };
  cli(['eval', `wp_mkdir_p(WPMU_PLUGIN_DIR);if(file_exists(WPMU_PLUGIN_DIR.'/ehrman-media-fixture.php'))throw new RuntimeException('Fixture already exists');file_put_contents(WPMU_PLUGIN_DIR.'/ehrman-media-fixture.php',base64_decode('${fixture}'));`]);
  // Earlier root-run CLI regressions can create the monthly upload directory.
  cli(['eval', '$u=wp_upload_dir();foreach(array($u["basedir"],dirname($u["path"]),$u["path"]) as $p){chown($p,"www-data");chgrp($p,"www-data");}']);
  await page.route(provider, route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body style="background:#171717;color:white">Fixture video player</body></html>' }));
  try {
    await page.locator('#content-tmce').click();
    await page.waitForFunction(() => window.tinymce?.get('content')?.initialized);
    await page.evaluate(() => { const e = tinymce.get('content'); e.focus(); e.selection.select(e.getBody(), true); e.selection.collapse(false); });
    await open();
    await modal.getByRole('tab', { name: 'Upload files', exact: true }).click();
    const uploaded = page.waitForResponse(response => response.url().includes('async-upload.php') && response.request().method() === 'POST');
    await page.locator('input[type="file"]').first().setInputFiles({
      name: 'publisher-media-fixture.png', mimeType: 'image/png',
      buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a1p8AAAAASUVORK5CYII=', 'base64'),
    });
    const upload = await (await uploaded).json();
    assert(upload.success, JSON.stringify(upload)); attachment = Number(upload.data.id);
    await modal.getByRole('button', { name: 'Insert into post', exact: true }).click();
    await modal.waitFor({ state: 'hidden' });
    await frame.locator('img[src*="publisher-media-fixture"]').waitFor();
    await save();
    assert(cli(['post', 'get', String(postId), '--field=post_content']).includes('publisher-media-fixture'));
    await open();
    await modal.getByRole('tab', { name: 'Media Library', exact: true }).click();
    await modal.locator('#media-search-input').fill('publisher-media-fixture');
    await modal.locator(`.attachment[data-id="${attachment}"]`).click();
    await modal.getByRole('button', { name: 'Insert into post', exact: true }).click();
    await modal.waitFor({ state: 'hidden' });
    for (const [url, host, codeMode] of [
      ['https://www.youtube.com/watch?v=ScMzIvxBSi4', 'www.youtube.com', false],
      ['https://vimeo.com/123456789', 'player.vimeo.com', true],
    ]) {
      if (codeMode) {
        await page.locator('#content-html').click();
        await page.locator('#content').evaluate(node => { node.focus(); node.selectionStart = node.selectionEnd = node.value.length; });
      } else {
        await page.evaluate(() => { const e = tinymce.get('content'); e.focus(); e.selection.select(e.getBody(), true); e.selection.collapse(false); });
      }
      await open();
      await modal.locator('.media-menu-item').filter({ hasText: /^Insert from URL$/ }).click();
      await modal.locator('#embed-url-field').fill(url);
      await modal.getByRole('button', { name: 'Insert into post', exact: true }).click();
      await modal.waitFor({ state: 'hidden' });
      if (codeMode) await page.locator('#content-tmce').click();
      await frame.locator(`iframe[src*="${host}"]`).waitFor();
      await save();
      assert(cli(['post', 'get', String(postId), '--field=post_content']).includes(url));
    }
    const saved = cli(['post', 'get', String(postId), '--field=post_content']);
    assert(saved.includes('<strong>content</strong>') && saved.includes('Publisher image fixture'), 'Media insertion lost existing content.');
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      await open();
      if (!await modal.locator('#menu-item-embed').isVisible()) await modal.locator('.media-frame-menu-toggle').click();
      await modal.locator('.media-menu-item').filter({ hasText: /^Insert from URL$/ }).click();
      await modal.locator('#embed-url-field').fill('https://www.youtube.com/watch?v=ScMzIvxBSi4');
      assert(await modal.evaluate(node => node.scrollWidth <= node.clientWidth + 1), 'Native media dialog overflows.');
      await modal.screenshot({ path: path.join(output, `media-${width}.png`) });
      await modal.locator('.media-modal-close').click();
      await modal.waitFor({ state: 'hidden' });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.locator('#content-html').click();
    for (const markup of [
      '[video src="' + base + '/fixture.mp4"][/video]',
      '[audio src="' + base + '/fixture.mp3"][/audio]',
      '[playlist ids="123"]', '[gallery ids="123"]',
      '[embed]https://www.youtube.com/watch?v=ScMzIvxBSi4[/embed]',
    ]) {
      await page.locator('#content').fill(markup);
      const readiness = await page.evaluate(() => ({
        needsText: window.EhrmanPostPublisher.read().needsText,
        value: document.getElementById('content').value,
        stripped: wp.shortcode.replace('video', document.getElementById('content').value, () => ' '),
        visualHidden: tinymce.get('content').isHidden(),
        transcript: document.getElementById('ehrman-transcript').value,
      }));
      assert(readiness.needsText, 'Media shortcode was mistaken for article text: ' + JSON.stringify(readiness));
    }
    console.log('Native media UI: upload, library, YouTube/Vimeo, Code/Visual, save/reload, text guard and responsive dialog: OK (provider responses mocked)');
  } catch (error) {
    await page.screenshot({ path: path.join(output, 'media-failure.png'), fullPage: true });
    console.error('Native media dialog:', await modal.allTextContents());
    throw error;
  } finally {
    await page.unroute(provider);
    cli(['post', 'update', String(postId), '--post_content=' + original]);
    if (attachment) cli(['post', 'delete', String(attachment), '--force']);
    cli(['eval', "unlink(WPMU_PLUGIN_DIR.'/ehrman-media-fixture.php');"]);
    await page.reload();
    await page.locator('#ehrman-post-metadata-root').waitFor();
  }
};
