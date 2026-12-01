/**
 * 浏览器 E2E：主菜单搜索框点击 → /search/all → 搜索页输入 → 全站搜索。
 *
 * 前置：本地 app 运行在 http://127.0.0.1:8095；qa-tools 已安装 puppeteer-core。
 * 运行：node material/platform/tests/e2e/header-search.js
 */
const path = require('path');
const puppeteer = require(path.resolve(__dirname, '../../storage/qa-tools/node_modules/puppeteer-core'));

(async () => {
  const browser = await puppeteer.launch({
    executablePath: process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    headless: 'new',
    args: ['--no-sandbox', '--disable-gpu'],
  });
  try {
    const page = await browser.newPage();
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto((process.env.E2E_BASE || 'http://127.0.0.1:8095') + '/', { waitUntil: 'domcontentloaded' });
    await page.click('.app-search-entry');
    await page.waitForFunction(() => location.pathname === '/search/all', { timeout: 10000 });
    await page.type('.app-search-page input[name="q"]', 'TE');
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.keyboard.press('Enter')]);
    const url = page.url();
    await page.screenshot({ path: path.resolve(__dirname, '../../storage/e2e/header-search.png'), fullPage: true });
    console.log('HEADER SEARCH E2E OK url=' + url);
    if (!url.includes('/search/all') || !url.includes('q=TE')) process.exitCode = 1;
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error('HEADER SEARCH E2E FAIL ' + (error && error.stack ? error.stack : String(error)));
  process.exit(1);
});
