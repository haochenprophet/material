/**
 * 浏览器 E2E：英文页面的原生 date 输入显示本地化占位（YYYY-MM-DD），
 * 不显示 Chrome 的“年/月/日”。
 *
 * 前置：本地 app 运行在 http://127.0.0.1:8095；qa-tools 已安装 puppeteer-core。
 * 运行：node material/platform/tests/e2e/date-input-i18n.js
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
    await page.setViewport({ width: 1440, height: 1100 });
    await page.goto((process.env.E2E_BASE || 'http://127.0.0.1:8095') + '/login', { waitUntil: 'domcontentloaded' });
    await page.type('input[name="account"]', process.env.E2E_ACCOUNT || 'dbadmin@demo');
    await page.type('input[name="password"]', process.env.E2E_PASSWORD || 'demo123');
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button[type="submit"]')]);
    await page.goto((process.env.E2E_BASE || 'http://127.0.0.1:8095') + '/demands?lang=en-US', { waitUntil: 'domcontentloaded' });
    const dates = await page.$$eval('input[type="date"]', (els) => els.map((el) => ({
      hint: el.parentElement.getAttribute('data-date-placeholder'),
      before: getComputedStyle(el.parentElement, '::before').content,
      color: getComputedStyle(el).color,
    })));
    await page.screenshot({ path: path.resolve(__dirname, '../../storage/e2e/demand-date-en-fixed.png'), fullPage: false });
    console.log('DATE I18N E2E dates=' + JSON.stringify(dates));
    const ok = dates.length > 0 && dates.every((d) => d.hint === 'YYYY-MM-DD' && d.before.includes('YYYY-MM-DD'));
    if (!ok) process.exitCode = 1;
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error('DATE I18N E2E FAIL ' + (error && error.stack ? error.stack : String(error)));
  process.exit(1);
});
