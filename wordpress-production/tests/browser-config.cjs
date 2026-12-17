// Defaults preserve direct test runs; the full runner supplies an isolated site.
const path = require('node:path');
const engine = process.env.EHRMAN_TEST_BROWSER || 'edge';
if (!['edge', 'firefox', 'webkit'].includes(engine)) {
  throw new Error('EHRMAN_TEST_BROWSER must be edge, firefox or webkit.');
}

function launchBrowser() {
  const playwright = require('playwright-core');
  if (engine === 'edge') return playwright.chromium.launch({ channel: 'msedge', headless: true });
  return playwright[engine].launch({ headless: true });
}

const root = path.resolve(__dirname, '../..');
const base = process.env.EHRMAN_TEST_BASE_URL || 'http://localhost:8086';
const target = new URL(base);
if (target.protocol !== 'http:' || !['localhost', '127.0.0.1'].includes(target.hostname)
    || target.username || target.password || target.pathname !== '/' || target.search || target.hash) {
  throw new Error('Browser regression tests require a local HTTP origin.');
}

module.exports = {
  launchBrowser,
  base: target.origin,
  composeFile: path.join(root, 'wordpress-production/compose.local.yaml'),
  outputFor(name) {
    const directory = process.env.EHRMAN_TEST_OUTPUT_DIR || path.join(root, '.tmp');
    return path.resolve(directory, engine === 'edge' ? '.' : engine, name);
  },
};
