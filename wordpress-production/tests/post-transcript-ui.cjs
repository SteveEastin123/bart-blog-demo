// Real native saving against the isolated suite; cron/HTTP are disabled by its caller.
const assert = require('node:assert/strict');
const path = require('node:path');
module.exports = async function checkTranscript({ browser, context, cli, base, output }) {
  const ids = [];
  const privateContext = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 1440, height: 1100 } });
  await privateContext.route(url => !['localhost', '127.0.0.1'].includes(url.hostname), route => route.abort());
  const page = await privateContext.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  const video = '[ehrman_video src="https://www.youtube-nocookie.com/embed/ScMzIvxBSi4?autoplay=0"]';
  const create = async () => {
    await page.goto(base + '/wp-admin/post-new.php');
    assert.equal(await page.locator('#ehrman-post-transcript').getAttribute('open'), null, 'Empty transcript is not collapsed on Add Post.');
    assert(!await page.locator('#ehrman-transcript').isVisible());
    const toggle = page.locator('#ehrman-post-transcript > summary');
    await toggle.focus(); await toggle.press('Enter');
    assert(await page.locator('#ehrman-transcript').isVisible(), 'Keyboard cannot open the transcript.');
    await toggle.press('Space');
    assert(!await page.locator('#ehrman-transcript').isVisible(), 'Keyboard cannot collapse the transcript.');
    await page.locator('#content-tmce').click();
    await page.waitForFunction(() => window.tinymce?.get('content')?.initialized);
    const id = Number(await page.locator('#post_ID').inputValue()); ids.push(id);
    await page.locator('#title').fill('Transcript publishing fixture');
    await page.locator('#content-html').click(); await page.locator('#content').fill(video);
    assert.equal(await page.locator('#content').inputValue(), video);
    return id;
  };
  const save = async selector => {
    // The Publish click first replaces the Add Post URL without completing a save.
    await Promise.all([page.waitForNavigation({ url: url => /\/wp-admin\/(?:post|edit)\.php$/.test(url.pathname), waitUntil: 'load' }), page.locator(selector).click()]);
  };
  try {
    cli(['option', 'update', 'ehrman_ingestion_default_mode', 'automatic']);
    const id = await create();
    await page.locator('#publish').click();
    await page.waitForFunction(() => document.activeElement?.id === 'ehrman-publisher-needs-text');
    assert(await page.locator('#ehrman-transcript').isVisible(), 'Missing-text publication did not open the transcript.');
    assert.equal(cli(['post', 'get', String(id), '--field=post_status']), 'auto-draft', 'Client guard published the video.');
    await page.locator('#ehrman-post-metadata-mode summary').click();
    assert(await page.getByRole('radio', { name: 'Automatic (site default)', exact: true }).isChecked());
    await page.getByRole('radio', { name: 'Manual', exact: true }).check();
    await save('#publish');
    assert.equal(cli(['post', 'get', String(id), '--field=post_status']), 'publish');
    await page.locator('#ehrman-post-metadata-root').getByText('Needs text. Add article text or a transcript before creating metadata.', { exact: true }).waitFor();
    assert(await page.getByRole('button', { name: 'Create Metadata', exact: true }).isDisabled());
    await page.goto(base + '/wp-admin/admin.php?page=ehrman-post-ingestion&status=needs_text&search=Transcript%20publishing%20fixture');
    const row = page.locator('[data-ebd-metadata-worklist] tbody tr').filter({ hasText: 'Transcript publishing fixture' });
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), row.getByRole('link', { name: 'Add text', exact: true }).click()]);
    assert(await page.locator('#ehrman-transcript').isVisible(), 'Needs text did not open the transcript on reload.');
    const transcript = 'PRIVATE TRANSCRIPT: Explains how textual criticism compares surviving manuscripts and reconstructs the history of a passage.';
    await page.getByLabel('Audio/Video Transcript (optional)', { exact: true }).fill(transcript);
    assert(await page.evaluate(() => {
      const event = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(event); return event.defaultPrevented;
    }), 'Unsaved transcript did not warn before leaving.');
    assert(await page.getByRole('button', { name: 'Create Metadata', exact: true }).isDisabled(), 'Unsaved transcript enabled metadata generation.');
    await save('#publish');
    await page.waitForFunction(() => ![...document.querySelectorAll('button')].find(button => button.textContent === 'Create Metadata')?.disabled);
    assert(await page.locator('#ehrman-transcript').isVisible(), 'Saved transcript unexpectedly collapsed.');
    assert.equal(await page.getByLabel('Audio/Video Transcript (optional)', { exact: true }).inputValue(), transcript);
    assert.equal(cli(['post', 'get', String(id), '--field=post_content']), video);
    for (const width of [1440, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      assert(await page.evaluate(() => {
        const rect = id => document.getElementById(id).getBoundingClientRect();
        const transcript = rect('ehrman-post-transcript');
        return rect('postdivrich').bottom <= transcript.top && transcript.bottom <= rect('ehrman-post-public-preview').top;
      }), 'Expanded transcript no longer follows the editor and precedes the cutoff at ' + width);
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Transcript form overflows at ' + width);
      await page.locator('#ehrman-post-transcript').screenshot({ path: path.join(output, `transcript-${width}.png`) });
    }
    await page.goto(base + '/?p=' + id);
    assert(!(await page.locator('body').innerText()).includes('PRIVATE TRANSCRIPT'), 'Public article leaked the private transcript.');
    await page.setViewportSize({ width: 1440, height: 1100 });
    // Bypass the client guard to exercise real server-side saving, including retained text.
    const blocked = await create();
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.evaluate(() => {
      const form = document.querySelector('form#post');
      const submit = document.createElement('input'); submit.type = 'hidden'; submit.name = 'publish'; submit.value = 'Publish'; form.append(submit);
      HTMLFormElement.prototype.submit.call(form);
    })]);
    assert.equal(cli(['post', 'get', String(blocked), '--field=post_status']), 'draft');
    await page.getByText('Post saved as a draft, not published. Automatic metadata requires article text or a transcript. Add text or choose Manual before publishing.', { exact: true }).waitFor();
    assert.equal(await page.locator('#title').inputValue(), 'Transcript publishing fixture');
    await page.getByLabel('Audio/Video Transcript (optional)', { exact: true }).fill(transcript);
    await save('#publish');
    assert.equal(new URL(page.url()).pathname, '/wp-admin/edit.php', 'Automatic transcript publication did not return to Posts.');
    const snapshot = JSON.parse(cli(['eval', `echo wp_json_encode((new EhrmanBlogDiscovery\\Post_Ingestion_Service())->latest_for_post(${blocked}));`]));
    assert.equal(snapshot.status, 'queued'); assert.equal(snapshot.post_text, transcript);
    assert.equal(Number(snapshot.input_tokens), 0);
    assert.deepEqual(errors, []);
    console.log('Transcript UI: default collapse, keyboard toggle, saved/needed expansion, Automatic guard, Manual, Needs text recovery, privacy, mobile, server fallback and queued transcript: OK');
  } catch (error) {
    console.error('Transcript test URL:', page.url());
    await page.screenshot({ path: path.join(output, 'transcript-failure.png'), fullPage: true });
    throw error;
  } finally {
    await privateContext.close();
    for (const id of ids) cli(['post', 'delete', String(id), '--force']);
  }
};
