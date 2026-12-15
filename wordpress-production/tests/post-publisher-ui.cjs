// Native WordPress form and saving, mocked metadata API. Isolated database only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('../../node_modules/playwright-core');
const { base, outputFor, composeFile } = require('./browser-config.cjs');
const root = path.resolve(__dirname, '../..');
const output = outputFor('post-publisher-ui');
const docker = args => execFileSync('docker', ['compose', '-f', composeFile, 'exec', '-T', 'wordpress', ...args], { cwd: root, encoding: 'utf8' }).trim();
const cli = args => docker(['wp', ...args, '--allow-root']);
const ids = new Set();
let authorId = 0;
(async () => {
  cli(['eval', 'if (!defined("DISABLE_WP_CRON") || !DISABLE_WP_CRON || !defined("WP_HTTP_BLOCK_EXTERNAL") || !WP_HTTP_BLOCK_EXTERNAL) throw new RuntimeException("Isolated site required.");']);
  fs.mkdirSync(output, { recursive: true });
  const oldMode = JSON.parse(cli(['eval', 'echo wp_json_encode(get_option("ehrman_ingestion_default_mode",false));']));
  const layoutUser = JSON.parse(cli(['eval', '$u=get_user_by("login",getenv("WORDPRESS_ADMIN_USER"));echo wp_json_encode(array("id"=>$u->ID,"layout"=>get_user_option("screen_layout_post",$u->ID),"order"=>get_user_option("meta-box-order_post",$u->ID),"closed"=>get_user_option("closedpostboxes_post",$u->ID)));']));
  const credentials = docker(['printenv', 'WORDPRESS_ADMIN_USER', 'WORDPRESS_ADMIN_PASSWORD']).split(/\r?\n/);
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
  const page = await context.newPage();
  const errors = []; page.on('pageerror', error => errors.push(error.message));
  let acceptDialog = true; let nativeSaves = 0;
  page.on('dialog', dialog => acceptDialog ? dialog.accept() : dialog.dismiss());
  page.on('request', request => {
    if (request.method() === 'POST' && new URL(request.url()).pathname === '/wp-admin/post.php') nativeSaves++;
  });
  let record = { configured: true, databaseAuthoritative: false, sourceChanged: false, hasPublished: false,
    draft: null, reviewUrl: base + '/wp-admin/admin.php?page=ehrman-post-ingestion' };
  let release; let approval; const actions = [];
  const topics = JSON.parse(fs.readFileSync(path.join(root, 'data/index/ehrman_post_topics.json'), 'utf8').replace(/^\uFEFF/, '')).topics.filter(item => item.name !== 'Ignore').slice(0, 2).map(item => item.name);
  await page.route(url => url.pathname.includes('/ehrman-discovery/v1/ingestion/post/'), async route => {
    if (route.request().method() === 'POST') {
      const action = new URL(route.request().url()).pathname.split('/').pop(); actions.push(action);
      if (action === 'analyze') {
        await new Promise(resolve => { release = resolve; });
        record.draft = { id: 999100, revision: 'publisher-ready', status: 'ready', description: 'Explains the publisher fixture.',
          searchSummary: 'Explores a temporary post used to verify publishing.', topics, secondaryKeywords: [], newSecondaryKeywords: [],
          embeddingStatus: 'not_requested', analysisActive: false, reviewNotes: [] };
      } else if (action === 'approve') {
        approval = route.request().postDataJSON();
        record.draft = { ...record.draft, revision: 'publisher-approved', status: 'approved', embeddingStatus: 'complete', approvalMode: 'manual',
          description: approval.proposal.description, topics: topics.filter(topic => !approval.proposal.removed_topics.includes(topic)) };
      } else throw new Error('Unexpected metadata action: ' + action);
    }
    await route.fulfill({ json: record });
  });
  const panel = page.locator('#ehrman-post-metadata');
  const modeControls = page.locator('#ehrman-post-metadata-mode');
  const button = name => panel.getByRole('button', { name, exact: true });
  async function save(selector) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator(selector).click()]);
    await page.locator('#ehrman-post-metadata-root').waitFor();
  }
  async function checkVisualDefault() {
    await page.waitForFunction(() => document.querySelector('#wp-content-wrap')?.classList.contains('tmce-active')
      && window.tinymce?.get('content') && !window.tinymce.get('content').isHidden());
    assert(await page.locator('#content-tmce').isVisible(), 'Visual tab is missing.');
    assert(await page.locator('#content-html').isVisible(), 'Code tab is no longer available.');
  }
  async function checkTitleLabel(target = page) {
    const label = target.locator('#title-prompt-text');
    assert.equal(await label.innerText(), 'Title');
    assert(await label.isVisible(), 'Title label disappears after typing.');
    const labelBox = await label.boundingBox();
    const inputBox = await target.locator('#title').boundingBox();
    assert(labelBox.height >= 19 && labelBox.y + labelBox.height <= inputBox.y, 'Title label is clipped or overlaps its input.');
  }
  async function checkAuthorPlacement(target = page) {
    const title = await target.locator('#titlediv').boundingBox();
    const author = await target.locator('#ehrman-post-author').boundingBox();
    const heading = await target.locator('.ehrman-post-heading').boundingBox();
    assert(author.y >= title.y + title.height && author.y + author.height <= heading.y, 'Author is not between Title and Post.');
    assert(Math.abs(author.x - title.x) <= 1 && Math.abs(author.width - title.width) <= 1, 'Author and Title have different alignment.');
    assert(await target.locator('#ehrman-post-author label').isVisible());
    assert.equal(await target.locator('#post_author_override').count(), 1, 'Duplicate author fields.');
    assert.equal(await target.locator('#wp-content-media-buttons').count(), 1, 'Native Add Media is missing.');
    assert.equal(await target.locator('#ehrman-add-video').count(), 0, 'Retired Add Video button is still shown.');
  }
  async function checkEditorHeading() {
    await page.locator('#wp-content-editor-tools').scrollIntoViewIfNeeded();
    await page.waitForFunction(() => {
      const heading = document.querySelector('.ehrman-post-heading');
      const tools = document.querySelector('#wp-content-editor-tools');
      const tabs = tools.querySelector('.wp-editor-tabs').getBoundingClientRect();
      const label = heading.getBoundingClientRect();
      const row = tools.getBoundingClientRect();
      const pane = document.querySelector('#wp-content-editor-container').getBoundingClientRect();
      return tools.contains(heading) && label.right + 12 <= tabs.left
        && Math.abs(label.y + label.height / 2 - tabs.y - tabs.height / 2) <= 1
        && Math.abs(pane.y - row.bottom) <= 2;
    }, null, { timeout: 5000 });
  }
  async function checkModePlacement(target = page) {
    const group = target.locator('#postbox-container-1 #submitdiv');
    const mode = group.locator('.ehrman-publisher-mode');
    assert.equal(await target.locator('#ehrman-post-settings').count(), 0);
    for (const selector of ['#ehrman-post-audience', '#ehrman-post-proofreading', '#ehrman-post-metadata-mode']) {
      assert.equal(await target.locator(selector).count(), 1, 'Duplicate settings field: ' + selector);
      assert.equal(await group.locator(selector).count(), 1, 'Field is outside Publish: ' + selector);
    }
    assert.equal(await group.locator('[name="ehrman_proofreading_nonce"]').count(), 1);
    assert.equal(await target.locator('.ehrman-publisher-mode').count(), 1, 'Duplicate metadata mode controls.');
    assert.equal(await target.locator('#ehrman-post-metadata input[type="radio"]').count(), 0, 'Mode controls remain in the review panel.');
    assert.equal(await target.locator('form#post input[name="ehrman_publisher_nonce"]').count(), 1);
    assert.equal(await group.locator('input[name="ehrman_publisher_nonce"]').count(), 1);
    assert.equal(await mode.locator('input[type="radio"]').count(), 2);
    // Read one layout frame: WordPress resizes TinyMCE asynchronously on viewport changes.
    const [groupBox, titleBox, editorBox, reviewBox, imageBox, contentBox] = await target.evaluate(() =>
      ['#submitdiv', '#titlediv', '#postdivrich', '#ehrman-post-metadata', '#postimagediv', '#post-body-content'].map(selector => document.querySelector(selector).getBoundingClientRect().toJSON()));
    assert(imageBox.y >= groupBox.bottom, 'Featured Image is not below Publish.');
    assert(Math.abs(imageBox.x - groupBox.x) <= 1, 'Sidebar controls do not align.');
    assert.equal(await target.locator('#post-body.columns-2').count(), 1, 'Publisher is not using the native sidebar.');
    assert.equal(await target.locator('#postbox-container-1 #postimagediv').count(), 1);
    assert.equal(await target.locator('#postbox-container-2 #ehrman-post-metadata').count(), 1, 'Metadata review left the main column.');
    if (target.viewportSize().width > 1100) {
      assert(groupBox.x >= titleBox.right + 16, 'Desktop controls are not to the right of the article.');
      assert(Math.abs(groupBox.y - titleBox.y) <= 2, 'Sidebar does not start beside Title.');
      assert(reviewBox.y >= contentBox.bottom && Math.abs(reviewBox.x - titleBox.x) <= 1, 'Review does not follow the editor in the main column.');
      assert(editorBox.width > 500, 'Desktop writing area became too narrow.');
    } else {
      assert(groupBox.y >= contentBox.bottom, 'Stacked publishing controls overlap the editor.');
      assert(reviewBox.y >= imageBox.bottom, 'Stacked review is not below publishing and Featured Image.');
      assert(Math.abs(groupBox.x - titleBox.x) <= 1 && Math.abs(groupBox.width - titleBox.width) <= 1, 'Stacked controls do not match the article width.');
    }
    const settingsBoxes = await group.evaluate(node => ['#post-preview', '#ehrman-post-audience', '#ehrman-post-proofreading', '#ehrman-post-metadata-mode', '#publish'].map(selector => node.querySelector(selector).getBoundingClientRect().toJSON()));
    assert(settingsBoxes.every((box, index) => !index || box.top >= settingsBoxes[index - 1].bottom), 'Publish controls overlap or are out of order.');
    for (const box of settingsBoxes) assert(box.left >= groupBox.left && box.right <= groupBox.right, 'Settings field escapes its panel.');
    assert.equal(await target.locator('#submitdiv #publish').count(), 1, 'Publish/Update moved out of its native panel.');
  }
  const typography = locator => locator.evaluate(element => {
    const style = getComputedStyle(element);
    return { family: style.fontFamily, size: style.fontSize, weight: style.fontWeight };
  });
  try {
    cli(['eval', `update_user_option(${layoutUser.id},"screen_layout_post",1);`]);
    cli(['eval', `update_user_option(${layoutUser.id},"meta-box-order_post",array("normal"=>"submitdiv,postimagediv","side"=>"ehrman-post-metadata"));update_user_option(${layoutUser.id},"closedpostboxes_post",array("postimagediv"));`]);
    cli(['option', 'update', 'ehrman_ingestion_default_mode', 'automatic']);
    authorId = Number(cli(['eval', '$id=wp_insert_user(array("user_login"=>"publisher-author-".wp_generate_uuid4(),"user_pass"=>wp_generate_password(),"display_name"=>"Publisher Author Fixture","role"=>"author"));if(is_wp_error($id))throw new RuntimeException($id->get_error_message());echo $id;']));
    assert(authorId > 0);
    await page.goto(base + '/wp-login.php');
    await page.waitForFunction(() => document.activeElement?.id === 'user_login');
    await page.locator('#user_login').fill(credentials[0]); await page.locator('#user_pass').fill(credentials[1]); credentials.fill('');
    await page.locator('#wp-submit').click(); await page.waitForURL('**/wp-admin/**');
    await require('./post-publisher-panel-defaults-ui.cjs')({ cli, context, base });
    await require('./post-public-preview-ui.cjs')({ cli, output, browser, context, base });
    await page.goto(base + '/wp-admin/post-new.php');
    await checkVisualDefault();
    const postId = Number(await page.locator('#post_ID').inputValue()); ids.add(postId);
    assert(postId > 0);
    await button('Create Metadata').waitFor();
    assert.doesNotMatch(await panel.innerText(), /\bJSON\b/i, 'Add Post displays internal data-source terminology');
    assert.equal(await page.locator('.block-editor').count(), 0);
    assert.equal(await page.locator('#title').count(), 1);
    assert.equal(await page.locator('#post_author_override').count(), 1);
    const originalAuthor = await page.locator('#post_author_override').inputValue();
    await checkAuthorPlacement();
    await checkEditorHeading();
    assert(await page.locator('#menu-media > a').isVisible(), 'Media Library navigation was removed.');
    assert.equal(await page.locator('#categorydiv, #tagsdiv-post_tag').count(), 0);
    assert.equal(await panel.getByRole('combobox').count(), 0);
    assert.equal(await modeControls.locator('.ehrman-mode-value:visible').innerText(), 'Automatic (site default)');
    assert.equal(await modeControls.getByRole('radio').count(), 0, 'Modes should start collapsed.');
    for (const width of [1440, 1024, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      await checkModePlacement();
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Add Post overflows at ' + width);
      await page.screenshot({ path: path.join(output, 'publisher-new-' + width + '.png'), fullPage: true });
      await page.locator('#title').scrollIntoViewIfNeeded();
      await page.screenshot({ path: path.join(output, 'publisher-first-view-' + width + '.png') });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.locator('.edit-timestamp').click();
    await page.locator('#timestampdiv').waitFor({ state: 'visible' });
    await page.locator('.cancel-timestamp').click();
    await page.locator('.edit-visibility').click();
    await page.locator('#post-visibility-select').waitFor({ state: 'visible' });
    await page.locator('.cancel-post-visibility').click();
    assert(await button('Create Metadata').isDisabled());
    await checkTitleLabel();
    const headingStyle = await typography(page.locator('.ehrman-post-heading'));
    assert.equal(headingStyle.size, '14px');
    assert.equal(headingStyle.weight, '600');
    for (const selector of ['#title-prompt-text', '#ehrman-post-author label', '#ehrman-post-audience legend', '#ehrman-post-proofreading label', '#ehrman-post-metadata-mode .ehrman-mode-label', '#submitdiv h2', '#ehrman-post-metadata h2']) {
      assert.deepEqual(await typography(page.locator(selector)), headingStyle, 'Inconsistent heading: ' + selector);
    }
    for (const action of [page.locator('#save-post'), page.locator('#post-preview'), page.locator('#publish'), button('Create Metadata')]) {
      assert.equal((await action.boundingBox()).height, 40, 'Publishing and metadata button heights differ.');
    }
    const history = panel.getByRole('link', { name: 'Open Post Metadata', exact: true });
    assert.equal(await history.getAttribute('href'), record.reviewUrl);
    assert.equal(await history.evaluate(element => getComputedStyle(element).marginTop), '16px');
    await modeControls.locator('summary').press('Enter');
    await modeControls.getByRole('radio', { name: 'Manual', exact: true }).check();
    await modeControls.locator('summary').press('Space');
    assert.equal(await modeControls.locator('.ehrman-mode-value:visible').innerText(), 'Manual');
    await page.locator('#post_author_override').selectOption(String(authorId));
    await page.locator('#title').fill('Native publisher UI fixture');
    await checkTitleLabel();
    await page.locator('#content-html').click();
    assert(await page.locator('#content').isVisible(), 'Code mode cannot be selected.');
    await page.locator('#content').fill('<p>Native publisher <strong>content</strong> and <a href="https://example.test/">link</a>.</p><p><img src="' + base + '/wp-includes/images/w-logo-blue.png" alt="Publisher image fixture" width="24" height="24" /></p>');
    await save('#save-post');
    await checkVisualDefault();
    assert.equal(await page.frameLocator('#content_ifr').locator('strong').innerText(), 'content', 'Visual mode did not render saved formatting.');
    await page.reload();
    await checkVisualDefault();
    // No changes to title or content: the mode alone must warn on navigation.
    const modeState = () => page.evaluate(() => {
      const event = new Event('beforeunload', { cancelable: true });
      window.dispatchEvent(event);
      return { dirty: window.EhrmanPostPublisher.read().isDirty, warned: event.defaultPrevented };
    });
    await modeControls.locator('summary').click();
    assert.deepEqual(await modeState(), { dirty: false, warned: false });
    await modeControls.locator('input[value="automatic"]').check();
    assert.deepEqual(await modeState(), { dirty: true, warned: true });
    await modeControls.locator('input[value="manual"]').check();
    assert.deepEqual(await modeState(), { dirty: false, warned: false });
    await modeControls.locator('summary').click();
    // Exercise WordPress's normal Visual-save formatting before unrelated status checks.
    await save('#save-post');
    await checkVisualDefault();
    await checkTitleLabel();
    assert.equal(await modeControls.locator('.ehrman-mode-value:visible').innerText(), 'Manual');
    await checkModePlacement();
    assert.equal(cli(['post', 'meta', 'get', String(postId), '_ehrman_form_editor']), '1');
    assert.equal(cli(['post', 'get', String(postId), '--field=post_status']), 'draft');
    assert.equal(cli(['post', 'get', String(postId), '--field=post_author']), String(authorId));
    assert.equal(await page.locator('#post_author_override').inputValue(), String(authorId));
    assert.equal(cli(['post', 'meta', 'get', String(postId), '_ehrman_metadata_mode']), 'manual');
    const content = cli(['post', 'get', String(postId), '--field=post_content']);
    assert(content.includes('<strong>content</strong>') && content.includes('href="https://example.test/"'), 'Saving changed rich-text markup.');
    assert(content.includes('<img ') && content.includes('alt="Publisher image fixture"'), 'Saving removed existing image markup.');
    await require('./post-proofreading-ui.cjs')({ page, cli, postId, output, context, browser, base });
    await require('./post-media-ui.cjs')({ page, cli, postId, output, base });
    await require('./post-audience-ui.cjs')({ page, cli, postId, output });
    await require('./post-publisher-panels-ui.cjs')({ page, cli, postId, output, browser, context });
    await require('./post-video-ui.cjs')({ page, cli, postId, output });
    assert.equal(cli(['option', 'get', 'ehrman_ingestion_default_mode']), 'automatic');
    const popupPromise = page.waitForEvent('popup');
    await page.locator('#post-preview').click();
    const preview = await popupPromise; await preview.waitForLoadState();
    assert(new URL(preview.url()).searchParams.has('preview'));
    await preview.close();
    record.hasPublished = true;
    await save('#publish');
    await checkTitleLabel();
    assert.equal(cli(['post', 'get', String(postId), '--field=post_status']), 'publish');
    assert.equal(cli(['post', 'get', String(postId), '--field=post_author']), String(authorId));
    assert.equal(cli(['post', 'meta', 'get', String(postId), '_ehrman_metadata_mode']), 'manual');
    assert.equal(cli(['eval', `$db=EhrmanBlogDiscovery\\Database::client();$table=EhrmanBlogDiscovery\\Database::tables()["ingestion_drafts"];echo $db->get_var($db->prepare("SELECT COUNT(*) FROM %i WHERE wordpress_post_id=%d",$table,${postId}));`]), '0');
    assert.equal(await modeControls.locator('summary').count(), 0, 'Published mode must not offer Edit.');
    assert(await modeControls.locator('input:checked').isDisabled());
    await button('Create Metadata').waitFor({ state: 'visible' });
    await page.waitForFunction(() => !window.EhrmanPostPublisher.read().isDirty);
    assert(await button('Create Metadata').isEnabled());
    await page.locator('#post_author_override').selectOption(originalAuthor);
    await page.waitForFunction(() => window.EhrmanPostPublisher.read().isDirty);
    assert(await button('Create Metadata').isDisabled(), 'Unsaved author changes bypassed the metadata source guard.');
    await page.locator('#post_author_override').selectOption(String(authorId));
    await page.waitForFunction(() => !window.EhrmanPostPublisher.read().isDirty);
    await page.locator('#title').fill('Unsaved publisher title');
    await page.waitForFunction(() => window.EhrmanPostPublisher.read().isDirty);
    assert(await button('Create Metadata').isDisabled());
    await page.locator('#title').fill('Native publisher UI fixture');
    await page.waitForFunction(() => !window.EhrmanPostPublisher.read().isDirty);
    await page.locator('#content-html').click();
    await page.locator('#content').fill('<p>Unsaved content must remain dirty after switching to Visual.</p>');
    await page.locator('#content-tmce').click();
    await page.waitForFunction(() => window.tinymce?.get('content')?.initialized);
    const writingStyle = await typography(page.frameLocator('#content_ifr').locator('body'));
    assert.equal(writingStyle.family, headingStyle.family, 'Writing area uses a different font family.');
    assert.equal(writingStyle.size, '16px');
    assert(await button('Create Metadata').isDisabled());
    await page.reload();
    await button('Create Metadata').waitFor();
    await page.waitForFunction(() => !window.EhrmanPostPublisher.read().isDirty);
    await button('Create Metadata').click();
    await panel.getByText('Creating metadata...', { exact: true }).waitFor();
    assert(await button('Create Metadata').isDisabled());
    const savedBeforeAnalysis = nativeSaves;
    await page.locator('#publish').click();
    await page.waitForTimeout(100);
    assert.equal(nativeSaves, savedBeforeAnalysis, 'Native saving interrupted metadata generation.');
    for (let i = 0; i < 100 && !release; i++) await page.waitForTimeout(20);
    assert(release); release();
    await panel.getByText('Metadata is ready for review.', { exact: true }).waitFor();
    assert(await button('Approve and Add to Search').isDisabled(), 'Publisher bypassed the approval guard.');
    assert.doesNotMatch(await panel.innerText(), /\bJSON\b/i, 'Review displays internal data-source terminology');
    record.databaseAuthoritative = true;
    await page.reload();
    await button('Approve and Add to Search').waitFor();
    for (const label of ['Description', 'Summary']) {
      const field = panel.getByLabel(label, { exact: true });
      const style = await typography(field);
      assert.equal(style.family, headingStyle.family);
      assert.equal(style.size, '14px');
    }
    // Measure in one frame because WordPress can resize the editor above this panel asynchronously.
    const reviewGap = await panel.evaluate(root => {
      const labels = [...root.querySelectorAll('label')];
      const description = labels.find(label => label.textContent.trim() === 'Description').control.getBoundingClientRect();
      const summary = labels.find(label => label.textContent.trim() === 'Summary').getBoundingClientRect();
      return summary.y - description.bottom;
    });
    assert(reviewGap >= 16, 'Review fields are crowded: ' + reviewGap + 'px');
    for (const width of [1440, 390]) {
      await page.setViewportSize({ width, height: 1100 });
      // WordPress updates the sticky editor width on a debounced resize handler.
      try {
        await page.waitForFunction(() => document.documentElement.scrollWidth <= innerWidth + 2, null, { timeout: 5000 });
      } catch (error) {
        await page.screenshot({ path: path.join(output, 'publisher-overflow-' + width + '.png'), fullPage: true });
        throw error;
      }
      await page.screenshot({ path: path.join(output, 'publisher-review-' + width + '.png'), fullPage: true });
    }
    await page.setViewportSize({ width: 1440, height: 1100 });
    assert(await page.locator('#publish').isEnabled(), 'Blocked save left Update unusable.');
    await panel.getByLabel('Description', { exact: true }).fill('Explains the revised publisher description.');
    acceptDialog = false;
    await page.locator('#publish').click();
    await page.waitForTimeout(100);
    assert.equal(nativeSaves, savedBeforeAnalysis, 'Native saving discarded metadata without confirmation.');
    assert.equal(await panel.getByLabel('Description', { exact: true }).inputValue(), 'Explains the revised publisher description.');
    acceptDialog = true;
    await panel.getByRole('button', { name: 'Remove topic: ' + topics[1], exact: true }).click();
    await panel.getByRole('button', { name: 'Restore topic: ' + topics[1], exact: true }).waitFor({ state: 'visible' });
    assert.equal(await panel.getByRole('button', { name: 'Add topic', exact: true }).count(), 1);
    assert.equal(await panel.getByRole('button', { name: 'Add keyword', exact: true }).count(), 1);
    await button('Approve and Add to Search').click();
    await panel.getByText('Added to Search', { exact: true }).waitFor();
    assert.equal(approval.proposal.description, 'Explains the revised publisher description.');
    assert.deepEqual(approval.proposal.removed_topics, [topics[1]]);
    assert.deepEqual(actions, ['analyze', 'approve']);
    assert.equal(await button('Edit Metadata').count(), 1);
    assert.equal(await button('Regenerate Metadata').count(), 1);
    assert((await panel.innerText()).includes('Complete'));
    for (const width of [1920, 1440, 1024, 390, 320]) {
      await page.setViewportSize({ width, height: 1100 });
      await page.evaluate(() => window.scrollTo(0, 0));
      await checkAuthorPlacement();
      await checkEditorHeading();
      await checkModePlacement();
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Publisher overflows at ' + width);
      await page.screenshot({ path: path.join(output, 'publisher-' + width + '.png'), fullPage: true });
      await page.locator('#content-html').click();
      await page.evaluate(() => window.scrollTo(0, 0));
      await checkEditorHeading();
      assert(await page.locator('#content').isVisible());
      assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'Code editor overflows at ' + width);
      await page.screenshot({ path: path.join(output, 'publisher-code-' + width + '.png'), fullPage: true });
      await page.locator('#content-tmce').click();
      await page.evaluate(() => window.scrollTo(0, 0));
      await checkEditorHeading();
    }
    // Without JavaScript, native saving and the persisted radio selection remain usable.
    const plain = await browser.newContext({ javaScriptEnabled: false, storageState: await context.storageState() });
    const plainPage = await plain.newPage();
    await plainPage.goto(base + `/wp-admin/post.php?post=${postId}&action=edit`);
    await checkTitleLabel(plainPage);
    await checkAuthorPlacement(plainPage);
    await checkModePlacement(plainPage);
    assert.equal(await plainPage.locator('#ehrman-post-metadata-mode .ehrman-mode-value:visible').innerText(), 'Manual');
    assert.equal(await plainPage.locator('#post_author_override').inputValue(), String(authorId));
    assert(await plainPage.locator('#content').isVisible());
    assert(await plainPage.locator('#publish').isEnabled());
    assert(await plainPage.locator('noscript').getByRole('link', { name: 'Open Post Metadata', exact: true }).isVisible());
    await plain.close();

    // Real native submissions queue metadata and return immediately, even without JavaScript.
    // Cron and external HTTP remain blocked; visiting the notice link must not start analysis.
    for (const scenario of ['automatic', 'no-js', 'queue-error']) {
      const automaticContext = await browser.newContext({ javaScriptEnabled: scenario !== 'no-js', storageState: await context.storageState(), viewport: { width: 1440, height: 1000 } });
      try {
        const automaticPage = await automaticContext.newPage();
        automaticPage.on('pageerror', error => errors.push(error.message));
        const metadataActions = [];
        automaticPage.on('request', request => {
          if (request.method() === 'POST' && new URL(request.url()).pathname.includes('/ehrman-discovery/v1/ingestion/')) metadataActions.push(request.url());
        });
        await automaticPage.goto(base + '/wp-admin/post-new.php');
        const automaticId = Number(await automaticPage.locator('#post_ID').inputValue()); ids.add(automaticId);
        await automaticPage.locator('#title').fill('Automatic publisher redirect fixture ' + scenario);
        if (scenario !== 'no-js') await automaticPage.locator('#content-html').click();
        await automaticPage.locator('#content').fill(scenario === 'queue-error'
          ? '<p>' + 'Written fixture. '.repeat(8000) + '</p>'
          : '<p>Automatic publication can leave the editor.</p>\r\n<p>Metadata processing does not depend on the browser.</p>');
        await automaticPage.locator('#ehrman-post-metadata-mode summary').click();
        if (scenario === 'no-js') {
          await automaticPage.locator('[name="ehrman_metadata_mode"][value="manual"]').check();
          assert.equal(await automaticPage.locator('.ehrman-mode-value:visible').innerText(), 'Manual');
        }
        await automaticPage.locator('[name="ehrman_metadata_mode"][value="automatic"]').check();
        assert.equal(await automaticPage.locator('.ehrman-mode-value:visible').innerText(), 'Automatic (site default)');
        await Promise.all([
          automaticPage.waitForURL(url => url.pathname.endsWith('/wp-admin/edit.php')),
          automaticPage.locator('#publish').click(),
        ]);
        assert.equal(cli(['post', 'get', String(automaticId), '--field=post_status']), 'publish');
        const publicationNotice = automaticPage.locator('#ehrman-publication-notice');
        await publicationNotice.waitFor();
        const state = JSON.parse(cli(['eval', `$s=new EhrmanBlogDiscovery\\Post_Ingestion_Service(); $d=$s->latest_for_post(${automaticId}); echo wp_json_encode($d ? array('id'=>(int)$d['id'],'status'=>$d['status'],'automatic'=>$d['automatic_status'],'input'=>(int)$d['input_tokens'],'output'=>(int)$d['output_tokens'],'scheduled'=>false!==wp_next_scheduled('ehrman_ingestion_process_draft',array((int)$d['id']))) : null);`]));
        const link = publicationNotice.getByRole('link', { name: 'View Metadata', exact: true });
        const metadataUrl = await link.getAttribute('href');
        if (scenario === 'queue-error') {
          assert.match(await publicationNotice.innerText(), /Post published, but metadata needs attention\./);
          assert.equal(state, null, 'Invalid content still queued analysis.');
          assert(new URL(metadataUrl).searchParams.has('search'), 'Missing-job link should select the post in the worklist.');
        } else {
          assert.match(await publicationNotice.innerText(), /Post published\. Metadata is being generated automatically\./);
          assert.equal(state.status, 'queued'); assert.equal(state.automatic, 'queued');
          assert.equal(state.input, 0); assert.equal(state.output, 0); assert(state.scheduled);
          assert.equal(new URL(metadataUrl).searchParams.get('draft'), String(state.id));
        }
        for (const width of scenario === 'no-js' ? [1440] : [1440, 390]) {
          await automaticPage.setViewportSize({ width, height: 1000 });
          const noticeBox = await publicationNotice.boundingBox();
          const linkBox = await link.boundingBox();
          assert(linkBox.x >= noticeBox.x && linkBox.x + linkBox.width <= noticeBox.x + noticeBox.width + 1, 'Metadata link escapes the publication notice.');
          assert(linkBox.y >= noticeBox.y && linkBox.y + linkBox.height <= noticeBox.y + noticeBox.height + 1, 'Metadata link overlaps the notice boundary.');
          await automaticPage.screenshot({ path: path.join(output, 'publisher-redirect-' + scenario + '-' + width + '.png'), fullPage: true });
        }
        await link.click();
        await automaticPage.waitForURL(url => url.searchParams.get('page') === 'ehrman-post-ingestion');
        assert.equal(new URL(automaticPage.url()).searchParams.get(scenario === 'queue-error' ? 'search' : 'draft'), new URL(metadataUrl).searchParams.get(scenario === 'queue-error' ? 'search' : 'draft'));
        assert.deepEqual(metadataActions, [], 'Viewing metadata started another generation request.');
        await automaticPage.goto(base + '/wp-admin/edit.php');
        assert.equal(await automaticPage.locator('#ehrman-publication-notice').count(), 0, 'Publication notice remained on later navigation.');
      } finally { await automaticContext.close(); }
    }
    await require('./post-video-autosave-ui.cjs')({ browser, context, cli, base, output });
    await require('./post-transcript-ui.cjs')({ browser, context, cli, base, output });
    assert.deepEqual(errors, []);
    assert.equal(cli(['eval', `echo get_user_option("screen_layout_post",${layoutUser.id});`]), '1', 'Publisher changed the stored layout preference.');
    console.log('Native publisher UI: automatic publication returns to Posts with scoped status/link, no-JS and queue failure, unchanged manual review, typography, author, modes, draft/preview/publish and desktop/tablet/mobile: OK');
  } finally {
    await browser.close();
    if (layoutUser.layout === false) cli(['eval', `delete_user_option(${layoutUser.id},"screen_layout_post");`]);
    else cli(['eval', `update_user_option(${layoutUser.id},"screen_layout_post",${Number(layoutUser.layout)});`]);
    for (const [key, option] of [['order', 'meta-box-order_post'], ['closed', 'closedpostboxes_post']]) {
      cli(['eval', layoutUser[key] === false ? `delete_user_option(${layoutUser.id},"${option}");` : `update_user_option(${layoutUser.id},"${option}",json_decode(base64_decode('${Buffer.from(JSON.stringify(layoutUser[key])).toString('base64')}'),true));`]);
    }
    if (oldMode === false) cli(['option', 'delete', 'ehrman_ingestion_default_mode']);
    else cli(['option', 'update', 'ehrman_ingestion_default_mode', oldMode]);
    for (const id of ids) cli(['post', 'delete', String(id), '--force']);
    if (authorId) cli(['user', 'delete', String(authorId), '--yes']);
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
