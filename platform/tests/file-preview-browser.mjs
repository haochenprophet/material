/**
 * 浏览器级：文件预览「关闭预览」回归用例（puppeteer-core + 真实 Chrome）。
 * 由 tests/file-preview-browser.php 启动隔离服务器后调用；
 * 环境变量：BASE_URL / FILE_KEY / PUPPETEER_CORE / CHROME_PATH。
 *
 * 覆盖：CSP 下关闭脚本可执行、点击/Esc/PDF 内按钮关闭、返回来源列表并恢复滚动位置、
 * return 白名单（外站/自引用/登录页拒绝、显式站内 return 生效）、无脚本错误与 CSP 拦截。
 */
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const puppeteer = require(process.env.PUPPETEER_CORE || 'puppeteer-core');

const BASE = String(process.env.BASE_URL || '');
const FILE_KEY = String(process.env.FILE_KEY || '');
const CHROME = String(process.env.CHROME_PATH || '');
const ORIGIN = new URL(BASE).origin;

let pass = 0;
let fail = 0;
function check(label, ok, detail = '') {
  if (ok) { pass++; console.log('  PASS  ' + label); }
  else { fail++; console.log('  FAIL  ' + label + (detail ? '  (' + detail + ')' : '')); }
}
function pathOf(url) {
  try { return new URL(url).pathname; } catch (err) { return ''; }
}
function searchOf(url) {
  try { return new URL(url).search; } catch (err) { return ''; }
}
function json(value) {
  try { return JSON.stringify(value); } catch (err) { return String(value); }
}
function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}
function readStoredScroll(page) {
  return page.evaluate(() => {
    try {
      const raw = window.sessionStorage.getItem('dshFilePreviewScroll');
      return raw ? JSON.parse(raw) : null;
    } catch (err) {
      return null;
    }
  });
}

let browser = null;
const consoleErrors = [];
const pageErrors = [];

try {
  browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: 'new',
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu'],
  });

  const page = await browser.newPage();
  await page.setViewport({ width: 1280, height: 800 });
  page.on('console', (msg) => { if (msg.type() === 'error') { consoleErrors.push(msg.text()); } });
  page.on('pageerror', (err) => { pageErrors.push(String((err && err.message) || err)); });

  /* 1. 登录并打开文件列表（来源页应加载返回脚本） */
  await page.goto(BASE + '/login', { waitUntil: 'domcontentloaded' });
  await page.type('input[name="account"]', 'alice@pv.test');
  await page.type('input[name="password"]', 'pv-test-pass');
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
    page.click('form button[type="submit"]'),
  ]);
  check('登录成功（DB 账号）', pathOf(page.url()) !== '/login', page.url());

  await page.goto(BASE + '/files', { waitUntil: 'load' });
  await page.waitForSelector('a[href*="/files/view?key="]', { timeout: 5000 }).catch(() => null);
  const sourceReady = await page.evaluate(() => window.__dshPreviewSourceReady === true);
  check('列表页加载预览返回脚本', sourceReady === true);
  const links = await page.$$eval('a[href*="/files/view?key="]', (els) => els.map((e) => e.getAttribute('href') || ''));
  check('列表包含文件预览链接', links.length >= 30, 'links=' + links.length);
  check('预览链接携带 return 参数', links.length > 0 && links[0].includes('return='), links[0] || '');

  /* 2. 滚动到列表下部，记录“进入前画面” */
  await page.evaluate(() => { window.scrollTo(0, 900); });
  await sleep(200);
  const scrollBefore = await page.evaluate(() => window.scrollY);
  check('列表可滚动（进入前画面基线）', scrollBefore > 300, 'scrollY=' + scrollBefore);

  async function openPreviewFromList() {
    await page.waitForSelector('a[href*="/files/view?key="]', { timeout: 5000 });
    // 用 JS click 打开，避免 puppeteer 为“可点击性”自动滚动而改变进入前滚动位置。
    await Promise.all([
      page.waitForNavigation({ waitUntil: 'load' }).catch(() => null),
      page.evaluate(() => {
        const anchors = document.querySelectorAll('a[href*="/files/view?key="]');
        anchors[Math.min(5, anchors.length - 1)].click();
      }),
    ]);
    await page.waitForSelector('[data-preview-close]', { timeout: 5000 });
  }

  await openPreviewFromList();
  check('进入预览页', pathOf(page.url()) === '/files/view', page.url());
  const scriptReady = await page.evaluate(() => window.__dshFilePreviewReady === true);
  check('关闭脚本在 CSP 下真实执行', scriptReady === true);
  const externalScript = await page.evaluate(() => Array.from(document.scripts)
    .some((s) => (s.getAttribute('src') || '').includes('/assets/js/file-preview.js')));
  check('关闭逻辑为外置 CSP 安全脚本', externalScript === true);
  const closeCount = await page.$$eval('[data-preview-close]', (els) => els.length);
  check('关闭按钮存在（页头 + PDF 内）', closeCount >= 2, 'count=' + closeCount);
  const dataReturn = await page.$eval('[data-preview-close]', (el) => el.getAttribute('data-return'));
  check('data-return 指向来源列表', dataReturn === '/files', String(dataReturn));
  const stored = await readStoredScroll(page);
  check('进入预览前已记录来源滚动位置', !!stored && Math.abs(Number(stored.scrollY) - scrollBefore) <= 8, json(stored));

  /* 3. 点击关闭：回到列表并恢复进入前滚动位置 */
  const clickDebug = await page.evaluate(() => (window.__dshPreviewCloseDebug ? window.__dshPreviewCloseDebug.resolve() : null));
  const beforeUrl = page.url();
  await page.click('#preview-close');
  await page.waitForFunction(() => location.pathname !== '/files/view', { timeout: 5000 }).catch(() => null);
  await sleep(700); // 等来源页的滚动恢复（load / pageshow / rAF / 二次校正）
  check('点击关闭返回列表', pathOf(page.url()) === '/files', beforeUrl + ' => ' + page.url() + ' ' + json(clickDebug));
  const scrollAfter = await page.evaluate(() => window.scrollY);
  const scrollExpected = stored && typeof stored.scrollY === 'number' ? Number(stored.scrollY) : scrollBefore;
  check('返回后恢复进入前滚动位置', Math.abs(scrollAfter - scrollExpected) <= 120, 'expected=' + scrollExpected + ' after=' + scrollAfter);

  /* 4. Esc 关闭 */
  await openPreviewFromList();
  const escDebug = await page.evaluate(() => (window.__dshPreviewCloseDebug ? window.__dshPreviewCloseDebug.resolve() : null));
  await page.keyboard.press('Escape');
  await page.waitForFunction(() => location.pathname !== '/files/view', { timeout: 5000 }).catch(() => null);
  check('Esc 关闭返回列表', pathOf(page.url()) === '/files', page.url() + ' ' + json(escDebug));

  /* 5. PDF 内 sticky 关闭按钮同样可用 */
  await openPreviewFromList();
  const bottomClose = await page.$$('[data-preview-close]');
  if (bottomClose.length >= 2) {
    await bottomClose[bottomClose.length - 1].click();
  }
  await page.waitForFunction(() => location.pathname !== '/files/view', { timeout: 5000 }).catch(() => null);
  check('PDF 内关闭按钮可用', pathOf(page.url()) === '/files', page.url());

  /* 6. return 白名单与兜底（新页面，避免污染主流程历史/来源） */
  const fresh = await browser.newPage();
  const freshNav = [];
  fresh.on('console', (msg) => { if (msg.type() === 'error') { consoleErrors.push(msg.text()); } });
  fresh.on('pageerror', (err) => { pageErrors.push(String((err && err.message) || err)); });
  fresh.on('framenavigated', (frame) => {
    if (frame === fresh.mainFrame()) { freshNav.push('nav:' + frame.url()); }
  });
  fresh.on('requestfailed', (req) => { freshNav.push('fail:' + req.url()); });

  async function closeAndGetCase(url) {
    await fresh.goto(url, { waitUntil: 'load' });
    await fresh.waitForFunction(() => window.__dshFilePreviewReady === true, { timeout: 5000 }).catch(() => null);
    const info = await fresh.evaluate(() => ({
      ready: window.__dshFilePreviewReady === true,
      closeCount: document.querySelectorAll('[data-preview-close]').length,
      dataReturn: document.querySelector('[data-preview-close]')
        ? document.querySelector('[data-preview-close]').getAttribute('data-return')
        : null,
      referrer: document.referrer,
      historyLength: window.history.length,
    }));
    await fresh.click('#preview-close');
    await sleep(500);
    const afterClick = await fresh.evaluate(() => (window.__dshPreviewCloseDebug
      ? { state: window.__dshPreviewCloseDebug.state(), resolve: window.__dshPreviewCloseDebug.resolve() }
      : null)).catch(() => 'page-unloaded');
    await sleep(800);
    return { url: fresh.url(), info, afterClick, nav: freshNav.slice(-6) };
  }
  function caseDetail(res) {
    return res.url + ' info=' + json(res.info) + ' after=' + json(res.afterClick) + ' nav=' + json(res.nav);
  }

  const key = encodeURIComponent(FILE_KEY);
  const missingRes = await closeAndGetCase(BASE + '/files/view?key=' + key);
  check('无来源无 return 兜底 /files', pathOf(missingRes.url) === '/files', caseDetail(missingRes));

  const evilRes = await closeAndGetCase(BASE + '/files/view?key=' + key + '&return=' + encodeURIComponent('https://evil.example/x'));
  check('外站 return 被拒绝（不跳外站）', new URL(evilRes.url).origin === ORIGIN && pathOf(evilRes.url) === '/files', caseDetail(evilRes));

  const selfRes = await closeAndGetCase(BASE + '/files/view?key=' + key + '&return=' + encodeURIComponent('/files/view?key=x'));
  check('自引用 return 被拒绝（防关闭循环）', pathOf(selfRes.url) === '/files', caseDetail(selfRes));

  const loginRes = await closeAndGetCase(BASE + '/files/view?key=' + key + '&return=' + encodeURIComponent('/login?next=/files/view'));
  check('登录/预览类 return 被拒绝', pathOf(loginRes.url) === '/files', caseDetail(loginRes));

  const customRes = await closeAndGetCase(BASE + '/files/view?key=' + key + '&return=' + encodeURIComponent('/files?pv=1'));
  check('显式站内 return 生效', pathOf(customRes.url) === '/files' && searchOf(customRes.url) === '?pv=1', caseDetail(customRes));

  /* 7. 无 CSP 拦截 / 无未捕获脚本错误 */
  const cspErrors = consoleErrors.filter((text) => /content security policy|refused to execute/i.test(text));
  check('无 CSP 拦截错误', cspErrors.length === 0, cspErrors.slice(0, 2).join(' | '));
  check('无未捕获脚本错误', pageErrors.length === 0, pageErrors.slice(0, 2).join(' | '));
} catch (err) {
  check('浏览器用例执行异常', false, String((err && err.stack) || err));
} finally {
  if (browser) { await browser.close().catch(() => null); }
}

console.log('');
console.log('结果：PASS ' + pass + ' / FAIL ' + fail);
process.exit(fail === 0 ? 0 : 1);
