/**
 * 浏览器 E2E：非中文页面的原生 date / datetime-local / month 输入显示本地化占位
 * （YYYY-MM-DD / YYYY-MM-DD HH:MM / YYYY-MM），不显示 Chrome 的“年/月/日”“--:--”。
 *
 * 前置：本地 app 运行在 http://127.0.0.1:8095；qa-tools 已安装 puppeteer-core。
 * 运行：node material/platform/tests/e2e/date-input-i18n.js
 */
const path = require('path');
const puppeteer = require(path.resolve(__dirname, '../../storage/qa-tools/node_modules/puppeteer-core'));

const base = process.env.E2E_BASE || 'http://127.0.0.1:8095';
const snap = (name) => path.resolve(__dirname, '../../storage/e2e/' + name);

(async () => {
  const browser = await puppeteer.launch({
    executablePath: process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    headless: 'new',
    // 用中文浏览器语言复现原生“年/月/日”，页面语言由 ?lang= 决定。
    args: ['--no-sandbox', '--disable-gpu', '--lang=zh-CN', '--accept-lang=zh-CN'],
  });
  try {
    const page = await browser.newPage();
    await page.setViewport({ width: 1440, height: 1100 });
    await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
    await page.type('input[name="account"]', process.env.E2E_ACCOUNT || 'dbadmin@demo');
    await page.type('input[name="password"]', process.env.E2E_PASSWORD || 'demo123');
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button[type="submit"]')]);

    const read = (selector) => page.$$eval(selector, (els) => els.map((el) => {
      const wrap = el.parentElement;
      const wrapped = wrap && wrap.classList.contains('date-i18n');
      return {
        hint: wrapped ? wrap.getAttribute('data-date-placeholder') : null,
        before: wrapped ? getComputedStyle(wrap, '::before').content : null,
        color: getComputedStyle(el).color,
      };
    }));

    await page.goto(base + '/demands?lang=en-US', { waitUntil: 'domcontentloaded' });
    await new Promise((r) => setTimeout(r, 250));
    const dates = await read('input[type="date"]');
    await page.screenshot({ path: snap('demand-date-en-fixed.png'), fullPage: false });

    await page.goto(base + '/issues/new?lang=en-US', { waitUntil: 'domcontentloaded' });
    await new Promise((r) => setTimeout(r, 250));
    const datetimes = await read('input[type="datetime-local"]');
    const whenField = await page.$('fieldset[data-dim="when"]');
    if (whenField) await whenField.screenshot({ path: snap('issue-date-en-fixed.png') });

    await page.goto(base + '/demands/finance?lang=en-US', { waitUntil: 'domcontentloaded' });
    await new Promise((r) => setTimeout(r, 250));
    const months = await read('input[type="month"]');

    console.log('DATE I18N E2E dates=' + JSON.stringify(dates));
    console.log('DATE I18N E2E datetimes=' + JSON.stringify(datetimes));
    console.log('DATE I18N E2E months=' + JSON.stringify(months));
    const okDate = dates.length > 0 && dates.every((d) => d.hint === 'YYYY-MM-DD' && d.before.includes('YYYY-MM-DD'));
    const okDateTime = datetimes.length > 0
      && datetimes.every((d) => d.hint === 'YYYY-MM-DD HH:MM' && d.before.includes('YYYY-MM-DD HH:MM') && d.color === 'rgba(0, 0, 0, 0)');
    const okMonth = months.length > 0 && months.every((d) => d.hint === 'YYYY-MM');
    if (!okDate || !okDateTime || !okMonth) process.exitCode = 1;
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error('DATE I18N E2E FAIL ' + (error && error.stack ? error.stack : String(error)));
  process.exit(1);
});
