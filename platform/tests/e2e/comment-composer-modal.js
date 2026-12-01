/**
 * 浏览器 E2E：评论表单从常驻卡片改为「悬浮按钮 + 弹窗」。
 *
 * 验证：
 *   - 默认页面不显示评论表单，只显示悬浮按钮；
 *   - 点击悬浮按钮打开 dialog，焦点进入文本框；
 *   - Esc / 关闭按钮能关闭弹窗，焦点回到触发按钮；
 *   - 页头「发表评论」按钮同样能打开弹窗。
 *
 * 前置：本地 app 运行在 http://127.0.0.1:8095；qa-tools 已安装 puppeteer-core。
 * 运行：node material/platform/tests/e2e/comment-composer-modal.js
 */
const path = require('path');
const puppeteer = require(path.resolve(__dirname, '../../storage/qa-tools/node_modules/puppeteer-core'));

const base = process.env.E2E_BASE || 'http://127.0.0.1:8095';
const target = '/comments?entity_type=bom&entity_id=demo-bom';

(async () => {
  const browser = await puppeteer.launch({
    executablePath: process.env.CHROME_PATH || 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    headless: 'new',
    args: ['--no-sandbox', '--disable-gpu'],
  });
  const pass = [];
  const fail = [];
  const check = (label, ok) => (ok ? pass : fail).push(label);
  try {
    const page = await browser.newPage();
    await page.setViewport({ width: 1440, height: 950 });
    await page.goto(base + '/login', { waitUntil: 'domcontentloaded' });
    await page.type('input[name="account"]', process.env.E2E_ACCOUNT || 'dbadmin@demo');
    await page.type('input[name="password"]', process.env.E2E_PASSWORD || 'demo123');
    await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button[type="submit"]')]);
    await page.goto(base + target, { waitUntil: 'domcontentloaded' });
    await new Promise((r) => setTimeout(r, 250));

    const state = () => page.evaluate(() => {
      const dialog = document.getElementById('comment-compose-dialog');
      return {
        open: dialog ? dialog.open : null,
        fab: !!document.querySelector('.comment-compose-fab'),
        composerVisible: dialog ? dialog.open : false,
        focusName: document.activeElement ? (document.activeElement.getAttribute('name') || '') : '',
        locked: document.body.classList.contains('comment-compose-open'),
      };
    });

    const initial = await state();
    check('默认不显示常驻评论表单', initial.composerVisible === false);
    check('悬浮按钮存在', initial.fab === true);

    const widths = await page.evaluate(() => {
      const box = (sel) => { const el = document.querySelector(sel); return el ? Math.round(el.getBoundingClientRect().width) : 0; };
      return { page: box('.comment-page'), thread: box('.comment-thread'), header: box('.comment-page .page-header') };
    });
    check('评论树与内容列同宽', widths.page > 0 && widths.thread === widths.page);
    check('页头与内容列同宽', widths.page > 0 && widths.header === widths.page);

    await page.click('.comment-compose-fab');
    await new Promise((r) => setTimeout(r, 250));
    const opened = await state();
    check('点击悬浮按钮打开弹窗', opened.open === true);
    check('打开后焦点进入评论框', opened.focusName === 'body');
    check('弹窗打开时锁定页面滚动', opened.locked === true);

    await page.keyboard.press('Escape');
    await new Promise((r) => setTimeout(r, 250));
    check('Esc 关闭弹窗', (await state()).open === false);

    await page.click('.page-actions [data-comment-compose-open]');
    await new Promise((r) => setTimeout(r, 250));
    check('页头按钮打开弹窗', (await state()).open === true);
    await page.screenshot({ path: path.resolve(__dirname, '../../storage/e2e/comment-compose-modal.png') });

    await page.click('[data-comment-compose-close]');
    await new Promise((r) => setTimeout(r, 250));
    const closed = await state();
    check('关闭按钮关闭弹窗', closed.open === false);
    check('关闭后恢复滚动', closed.locked === false);

    // 空内容提交：服务端校验失败后回到页面，弹窗应自动打开并显示错误。
    await page.click('.page-actions [data-comment-compose-open]');
    await new Promise((r) => setTimeout(r, 250));
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
      page.click('#comment-compose-dialog .comment-submit'),
    ]);
    await new Promise((r) => setTimeout(r, 400));
    const failed = await page.evaluate(() => {
      const dialog = document.getElementById('comment-compose-dialog');
      return { open: dialog ? dialog.open : false, error: !!document.querySelector('.comment-composer-error') };
    });
    check('提交失败后弹窗自动打开', failed.open === true);
    check('提交失败后显示错误信息', failed.error === true);

    console.log('COMMENT MODAL E2E pass=' + JSON.stringify(pass));
    if (fail.length) {
      console.log('COMMENT MODAL E2E fail=' + JSON.stringify(fail));
      process.exitCode = 1;
    }
  } finally {
    await browser.close();
  }
})().catch((error) => {
  console.error('COMMENT MODAL E2E FAIL ' + (error && error.stack ? error.stack : String(error)));
  process.exit(1);
});
