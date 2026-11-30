/**
 * 浏览器 E2E：大文件分片上传 → 后台导入任务面板。
 *
 * 前置：
 *   - 本地 app 运行在 http://127.0.0.1:8095
 *   - qa-tools 已安装 puppeteer-core
 *   - Chrome 路径可用
 *
 * 运行：
 *   node material/platform/tests/e2e/demand-chunk-upload.js
 */
const fs = require('fs');
const path = require('path');
const puppeteer = require(path.resolve(__dirname, '../../storage/qa-tools/node_modules/puppeteer-core'));

const base = process.env.E2E_BASE || 'http://127.0.0.1:8095';
const chrome = process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
const account = process.env.E2E_ACCOUNT || 'dbadmin@demo';
const password = process.env.E2E_PASSWORD || 'demo123';
const outDir = path.resolve(__dirname, '../../storage/e2e');
if (!fs.existsSync(outDir)) fs.mkdirSync(outDir, { recursive: true });
const uploadFile = path.join(outDir, 'e2e-chunk-upload.csv');
fs.writeFileSync(uploadFile, '需求标题,料号,数量,目标单价,技术规格,品质要求\nE2E 分片上传,PART-E2E-CHUNK,6,1.25,规格E,品质E\n');

(async () => {
  const browser = await puppeteer.launch({
    executablePath: chrome,
    headless: 'new',
    args: ['--no-sandbox', '--disable-gpu', '--disable-dev-shm-usage'],
  });
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(25000);
    await page.setViewport({ width: 1280, height: 900 });
    await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
    await page.type('input[name="account"]', account);
    await page.type('input[name="password"]', password);
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
      page.click('button[type="submit"], input[type="submit"]'),
    ]);
    await page.goto(base + '/demands', { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('#chunkFile', { timeout: 25000 });
    await page.evaluate(() => {
      const input = document.querySelector('#chunkFile');
      const details = input && input.closest('details');
      if (details) details.open = true;
    });
    const input = await page.$('#chunkFile');
    await input.uploadFile(uploadFile);
    await page.click('#chunkUpload');
    await page.waitForFunction(() => location.search.includes('job_id='), { timeout: 45000 });
    await page.waitForFunction(() => document.body.innerText.includes('后台导入任务'), { timeout: 25000 });
    const body = await page.evaluate(() => document.body.innerText);
    await page.screenshot({ path: path.join(outDir, 'e2e-chunk-upload.png'), fullPage: true });
    if (!body.includes('后台导入任务')) throw new Error('未看到后台导入任务面板');
    console.log('E2E OK url=' + page.url());
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error('E2E FAIL ' + (error && error.stack ? error.stack : String(error)));
  process.exit(1);
});
