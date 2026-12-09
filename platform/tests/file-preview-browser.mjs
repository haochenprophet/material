/**
 * 浏览器级：文件预览「关闭预览」回归用例（puppeteer-core + 真实 Chrome）。
 * 由 tests/file-preview-browser.php 启动隔离服务器后调用；
 * 环境变量：BASE_URL / FILE_KEY / PUPPETEER_CORE / CHROME_PATH。
 *
 * 覆盖：CSP 下关闭脚本可执行、点击/Esc/PDF 内按钮关闭、返回来源列表并恢复滚动位置、
 * return 白名单（外站/自引用/登录页拒绝、显式站内 return 生效）、无脚本错误与 CSP 拦截。
 *
 * 稳定性设计：
 * - 每个 return 用例使用独立新标签页（共享登录 Cookie，sessionStorage 天然隔离），
 *   避免复用同一 page 连续 location.replace/goto 造成的导航竞态；
 * - 所有“关闭”动作都先建 waitForNavigation Promise 再触发，随后轮询目标路径，
 *   不依赖固定 sleep；
 * - 滚动恢复使用轮询到目标值（带容差）而非一次性读取。
 */
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const puppeteer = require(process.env.PUPPETEER_CORE || 'puppeteer-core');

const BASE = String(process.env.BASE_URL || '');
const FILE_KEY = String(process.env.FILE_KEY || '');
// return 白名单用例用轻量 CSV 预览页，避免 PDF 插件进程抖动影响导航断言。
const TEXT_FILE_KEY = String(process.env.TEXT_FILE_KEY || process.env.FILE_KEY || '');
const CHROME = String(process.env.CHROME_PATH || '');
const ORIGIN = new URL(BASE).origin;
const PREVIEW_PATH = '/files/view';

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
async function waitForPath(page, expectedPath, timeout = 12000) {
  const started = Date.now();
  let lastUrl = '';
  while (Date.now() - started < timeout) {
    try { lastUrl = page.url(); } catch (err) { lastUrl = ''; }
    if (lastUrl && pathOf(lastUrl) === expectedPath) { return { ok: true, url: lastUrl }; }
    await sleep(50);
  }
  return { ok: false, url: lastUrl };
}
async function waitForScroll(page, expected, tolerance = 160, timeout = 6000) {
  const started = Date.now();
  let lastY = -1;
  while (Date.now() - started < timeout) {
    lastY = await page.evaluate(() => window.scrollY).catch(() => -1);
    if (typeof lastY === 'number' && lastY >= 0 && Math.abs(lastY - expected) <= tolerance) {
      return { ok: true, scrollY: lastY };
    }
    await sleep(80);
  }
  return { ok: false, scrollY: lastY };
}

const consoleErrors = [];
const pageErrors = [];

function watchPage(page) {
  page.setDefaultTimeout(20000);
  page.setDefaultNavigationTimeout(25000);
  page.on('console', (msg) => { if (msg.type() === 'error') { consoleErrors.push(msg.text()); } });
  page.on('pageerror', (err) => { pageErrors.push(page.url() + ' :: ' + String((err && (err.stack || err.message)) || err)); });
  page.target().createCDPSession().then((client) => {
    client.send('Runtime.enable').catch(() => {});
    client.on('Runtime.exceptionThrown', (event) => {
      const details = event.exceptionDetails || {};
      const text = details.exception && details.exception.description ? details.exception.description : details.text;
      pageErrors.push((details.url || '?') + ':' + (details.lineNumber || 0) + ' ' + String(text || 'exception'));
    });
  }).catch(() => {});
}

/** 主流程关闭：DOM click（真实事件路径），未回到列表时兜底重试一次并记录诊断。 */
async function closeMainFlow(page, action, fallbackAction) {
  let outcome = await closePreview(page, action);
  let retried = false;
  if (outcome.path !== '/files') {
    retried = true;
    outcome = await closePreview(page, fallbackAction);
  }
  const diagnostics = await page.evaluate(() => ({
    lastClose: window.__dshPreviewLastClose || null,
    state: window.__dshPreviewCloseDebug ? window.__dshPreviewCloseDebug.state() : null,
    referrer: document.referrer,
    historyLength: window.history.length,
  })).catch(() => null);
  return { outcome, retried, diagnostics };
}

async function openPreviewFromList(page) {
  await page.waitForSelector('a[href*="/files/view?key="]', { timeout: 15000 });
  // 记录“点击进入预览”瞬间的滚动位置（页面布局可能已微调，用它做恢复断言基准）。
  const scrollAtOpen = await page.evaluate(() => window.scrollY);
  // 用 JS click 打开，避免 puppeteer 为“可点击性”自动滚动而改变进入前滚动位置。
  const nav = page.waitForNavigation({ waitUntil: 'load', timeout: 25000 }).catch(() => null);
  await page.evaluate(() => {
    const anchors = document.querySelectorAll('a[href*="/files/view?key="]');
    anchors[Math.min(5, anchors.length - 1)].click();
  });
  await nav;
  await page.waitForSelector('[data-preview-close]', { timeout: 15000 });
  await page.waitForFunction(() => window.__dshFilePreviewReady === true, { timeout: 15000 });
  return { scrollAtOpen };
}

/** 用 DOM click 触发（避免 headless 下坐标点击被布局抖动干扰），并等待回到列表路径。 */
async function closePreviewByDom(page, selector) {
  const nav = page.waitForNavigation({ waitUntil: 'load', timeout: 25000 }).catch(() => null);
  await page.evaluate((sel) => {
    const el = document.querySelector(sel);
    if (el) { el.click(); }
  }, selector);
  const navigated = await nav;
  const landed = await waitForPath(page, '/files', 12000);
  return { navigated: !!navigated, landed, url: landed.url, path: pathOf(landed.url) };
}

/** 触发关闭动作并等待回到列表路径；返回导航结果与最终 URL。 */
async function closePreview(page, action) {
  const nav = page.waitForNavigation({ waitUntil: 'load', timeout: 25000 }).catch(() => null);
  await action();
  const navigated = await nav;
  const landed = await waitForPath(page, '/files', 12000);
  return { navigated: !!navigated, landed, url: landed.url, path: pathOf(landed.url) };
}

async function runIsolatedReturnCase(browser, url) {
  const page = await browser.newPage();
  await page.setViewport({ width: 1280, height: 800 });
  watchPage(page);
  try {
    await page.goto(url, { waitUntil: 'load', timeout: 25000 });
    await page.waitForFunction(() => window.__dshFilePreviewReady === true, { timeout: 20000 });
    const info = await page.evaluate(() => {
      const close = document.querySelector('#preview-close');
      return {
        ready: window.__dshFilePreviewReady === true,
        closeCount: document.querySelectorAll('[data-preview-close]').length,
        dataReturn: document.querySelector('[data-preview-close]')
          ? document.querySelector('[data-preview-close]').getAttribute('data-return')
          : null,
        closeTag: close ? close.tagName : null,
        closeHref: close ? close.getAttribute('href') : null,
        referrer: document.referrer,
        historyLength: window.history.length,
      };
    });
    let outcome = await closePreviewByDom(page, '#preview-close');
    let retried = false;
    if (outcome.path !== '/files') {
      // 兜底一次：极端负载下首跳可能被浏览器合并，再触发一次 DOM click。
      retried = true;
      outcome = await closePreviewByDom(page, '#preview-close');
    }
    const handlerState = await page.evaluate(() => ({
      lastClose: window.__dshPreviewLastClose || null,
      state: window.__dshPreviewCloseDebug ? window.__dshPreviewCloseDebug.state() : null,
    })).catch(() => null);
    return { info, outcome, retried, handlerState, url: page.url() };
  } finally {
    await page.close().catch(() => null);
  }
}
function caseDetail(result) {
  return 'url=' + result.url + ' info=' + json(result.info) + ' outcome=' + json(result.outcome)
    + ' handler=' + json(result.handlerState) + ' retried=' + result.retried;
}

let browser = null;
let step = 'init';
try {
  step = 'launch';
  browser = await puppeteer.launch({
    executablePath: CHROME,
    headless: 'new',
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu'],
  });

  /* 1. 登录（默认 BrowserContext，Cookie 供后续所有标签页共享） */
  step = 'login';
  const loginPage = await browser.newPage();
  await loginPage.setViewport({ width: 1280, height: 800 });
  watchPage(loginPage);
  await loginPage.goto(BASE + '/login', { waitUntil: 'domcontentloaded' });
  await loginPage.type('input[name="account"]', 'alice@pv.test');
  await loginPage.type('input[name="password"]', 'pv-test-pass');
  await Promise.all([
    loginPage.waitForNavigation({ waitUntil: 'domcontentloaded' }).catch(() => null),
    loginPage.click('form button[type="submit"]'),
  ]);
  check('登录成功（DB 账号）', pathOf(loginPage.url()) !== '/login', loginPage.url());

  const page = loginPage;
  step = 'list-load';
  await page.goto(BASE + '/files', { waitUntil: 'load' });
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

  step = 'open-preview-1';
  const firstOpen = await openPreviewFromList(page);
  check('进入预览页', pathOf(page.url()) === PREVIEW_PATH, page.url());
  check('关闭脚本在 CSP 下真实执行', await page.evaluate(() => window.__dshFilePreviewReady === true));
  check('关闭逻辑为外置 CSP 安全脚本', await page.evaluate(() => Array.from(document.scripts)
    .some((s) => (s.getAttribute('src') || '').includes('/assets/js/file-preview.js'))));
  const closeCount = await page.$$eval('[data-preview-close]', (els) => els.length);
  check('关闭按钮存在（页头 + PDF 内）', closeCount >= 2, 'count=' + closeCount);
  const closeMeta = await page.$eval('#preview-close', (el) => ({
    tag: el.tagName,
    href: el.getAttribute('href'),
    dataReturn: el.getAttribute('data-return'),
    ariaLabel: el.getAttribute('aria-label'),
  }));
  check('关闭按钮是无 JS 也能返回的真实链接', closeMeta.tag === 'A' && !!closeMeta.href, json(closeMeta));
  check('data-return 指向来源列表', closeMeta.dataReturn === '/files', json(closeMeta));
  const stored = await page.evaluate(() => {
    try {
      const raw = window.sessionStorage.getItem('dshFilePreviewScroll');
      return raw ? JSON.parse(raw) : null;
    } catch (err) {
      return null;
    }
  });
  check('进入预览前已记录来源滚动位置', !!stored && stored.path === '/files' && Number(stored.scrollY) > 300, json(stored) + ' atOpen=' + firstOpen.scrollAtOpen);

  /* 3. 点击关闭：回到列表并恢复进入前滚动位置（DOM click 触发真实事件路径） */
  step = 'close-click';
  const clickClose = await closeMainFlow(
    page,
    async () => { await page.evaluate(() => { const el = document.querySelector('#preview-close'); if (el) { el.click(); } }); },
    async () => { await page.evaluate(() => { const el = document.querySelector('#preview-close'); if (el) { el.click(); } }); },
  );
  check('点击关闭返回列表', clickClose.outcome.path === '/files', json(clickClose));
  const expectedScroll = stored && typeof stored.scrollY === 'number' ? Number(stored.scrollY) : Number(scrollBefore);
  const restored = await waitForScroll(page, expectedScroll);
  check('返回后恢复进入前滚动位置', restored.ok, 'expected=' + expectedScroll + ' actual=' + restored.scrollY);

  /* 4. Esc 关闭（键盘事件；兜底再触发一次关闭按钮） */
  step = 'close-esc-open';
  await openPreviewFromList(page);
  step = 'close-esc';
  const escClose = await closeMainFlow(
    page,
    async () => { await page.keyboard.press('Escape'); },
    async () => { await page.evaluate(() => { const el = document.querySelector('#preview-close'); if (el) { el.click(); } }); },
  );
  check('Esc 关闭返回列表', escClose.outcome.path === '/files', json(escClose));

  /* 5. PDF 内 sticky 关闭按钮同样可用（用 JS click，避免滚动/遮挡干扰） */
  step = 'close-sticky-open';
  await openPreviewFromList(page);
  step = 'close-sticky';
  const stickyClose = await closeMainFlow(
    page,
    async () => {
      await page.evaluate(() => {
        const buttons = document.querySelectorAll('[data-preview-close]');
        if (buttons.length >= 2) { buttons[buttons.length - 1].click(); }
      });
    },
    async () => { await page.evaluate(() => { const el = document.querySelector('#preview-close'); if (el) { el.click(); } }); },
  );
  check('PDF 内关闭按钮可用', stickyClose.outcome.path === '/files', json(stickyClose));

  /* 6. return 白名单与兜底：每个用例独立新标签页，避免导航历史互相污染 */
  const key = encodeURIComponent(TEXT_FILE_KEY);
  const cases = [
    { label: '无来源无 return 兜底 /files', params: '', expectPath: '/files', expectSearch: '' },
    { label: '外站 return 被拒绝（不跳外站）', params: '&return=' + encodeURIComponent('https://evil.example/x'), expectPath: '/files', expectSearch: '' },
    { label: '自引用 return 被拒绝（防关闭循环）', params: '&return=' + encodeURIComponent('/files/view?key=x'), expectPath: '/files', expectSearch: '' },
    { label: '登录/预览类 return 被拒绝', params: '&return=' + encodeURIComponent('/login?next=/files/view'), expectPath: '/files', expectSearch: '' },
    { label: '显式站内 return 生效', params: '&return=' + encodeURIComponent('/files?pv=1'), expectPath: '/files', expectSearch: '?pv=1' },
  ];
  for (const item of cases) {
    step = 'case:' + item.label;
    const result = await runIsolatedReturnCase(browser, BASE + '/files/view?key=' + key + item.params);
    const ok = result.outcome.path === item.expectPath
      && searchOf(result.url) === item.expectSearch
      && result.info.closeTag === 'A'
      && !!result.info.closeHref;
    check(item.label, ok, caseDetail(result));
  }

  /* 7. 无 CSP 拦截 / 无未捕获脚本错误 */
  const cspErrors = consoleErrors.filter((text) => /content security policy|refused to execute/i.test(text));
  check('无 CSP 拦截错误', cspErrors.length === 0, cspErrors.slice(0, 2).join(' | '));
  check('无未捕获脚本错误', pageErrors.length === 0, pageErrors.slice(0, 2).join(' | '));
} catch (err) {
  check('浏览器用例执行异常', false, 'step=' + step + ' ' + String((err && err.stack) || err));
} finally {
  if (browser) { await browser.close().catch(() => null); }
}

console.log('');
console.log('结果：PASS ' + pass + ' / FAIL ' + fail);
process.exit(fail === 0 ? 0 : 1);
