/**
 * 浏览器 E2E：英文文件页的自定义文件选择器显示 Choose file / No file chosen，
 * 选择文件后显示文件名。
 *
 * 前置：本地 app 运行在 http://127.0.0.1:8095；qa-tools 已安装 puppeteer-core。
 * 运行：node material/platform/tests/e2e/file-input-i18n.js
 */
const path = require('path');
const fs = require('fs');
const puppeteer = require(path.resolve(__dirname, '../../storage/qa-tools/node_modules/puppeteer-core'));

(async () => {
  const browser = await puppeteer.launch({
    executablePath: process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    headless: 'new',
    args: ['--no-sandbox', '--disable-gpu'],
  });
  const fixture = path.resolve(__dirname, '../../storage/e2e/file-input-fixture.csv');
  fs.mkdirSync(path.dirname(fixture), { recursive: true });
  fs.writeFileSync(fixture, 'part,qty\nFILE-I18N-1,10\n');
  try {
    const page = await browser.newPage();
    await page.setViewport({ width: 1440, height: 1000 });
    await page.goto((process.env.E2E_BASE || 'http://127.0.0.1:8095') + '/login', { waitUntil: 'networkidle2' });
    await page.type('input[name="account"]', process.env.E2E_ACCOUNT || 'dbadmin@demo');
    await page.type('input[name="password"]', process.env.E2E_PASSWORD || 'demo123');
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.click('button[type="submit"]')]);
    await page.goto((process.env.E2E_BASE || 'http://127.0.0.1:8095') + '/files?lang=en-US', { waitUntil: 'networkidle2' });
    const before = await page.evaluate(() => {
      const btn = document.querySelector('.file-i18n-btn');
      const name = document.querySelector('.file-i18n-name');
      return { button: btn ? btn.textContent.trim() : '', name: name ? name.textContent.trim() : '' };
    });
    const input = await page.$('.file-i18n input[type="file"]');
    if (!input) throw new Error('localized file input not found');
    await input.uploadFile(fixture);
    const after = await page.evaluate(() => {
      const name = document.querySelector('.file-i18n-name');
      return name ? name.textContent.trim() : '';
    });
    console.log('FILE I18N E2E before=' + JSON.stringify(before) + ' after=' + JSON.stringify(after));
    await page.screenshot({ path: path.resolve(__dirname, '../../storage/e2e/files-en-fixed.png'), fullPage: false });
    if (before.button !== 'Choose file' || before.name !== 'No file chosen' || !after.includes('file-input-fixture.csv')) process.exitCode = 1;
  } finally {
    fs.rmSync(fixture, { force: true });
    await browser.close();
  }
})().catch((error) => {
  console.error('FILE I18N E2E FAIL ' + (error && error.stack ? error.stack : String(error)));
  process.exit(1);
});
