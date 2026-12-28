// Tests the approval screen on a throwaway site, after admin-setup.php: node plugin/tests/admin.js [http://localhost:8099] [folder for screenshots]
const { chromium } = require('playwright');
const [base = 'http://localhost:8099', shots] = process.argv.slice(2);
let failed = 0;
const ok = (name, pass, detail = '') => { console.log(pass ? 'ok   ' : 'FAIL ', name, pass ? '' : detail); if (!pass) failed++; };

(async () => {
  const browser = await chromium.launch();
  const login = async (user) => {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    page.setDefaultTimeout(5000);
    await page.goto(`${base}/wp-login.php`);
    await page.fill('#user_login', user);
    await page.fill('#user_pass', 'test');
    await Promise.all([page.waitForURL(/wp-admin/, { waitUntil: 'commit', timeout: 20000 }), page.click('#wp-submit')]);
    return page;
  };
  const screen = `${base}/wp-admin/admin.php?page=phone-advisor`;
  const post = (page, form) => page.request.post(`${base}/wp-admin/admin-post.php`, { form: { action: 'phone_advisor', ...form }, maxRedirects: 0 });
  const [admin, editor] = await Promise.all([login('admin'), login('editor')]);
  const visitor = await (await browser.newContext()).newPage();
  const price = async () => { await visitor.goto(`${base}/en/phones/redmi-note-15/`); return visitor.innerText('.pa-size'); };
  const notice = () => admin.innerText('.pa-admin .notice');

  await admin.goto(screen);
  ok('the menu shows how many wait', (await admin.innerText('#toplevel_page_phone-advisor .pending-count')) === '1');
  const box = await admin.innerText('.pa-box');
  ok('old and new price side by side', /69,995\s+60,000/.test(box), box);
  ok('the reason is shown', box.includes('PriceOye price changed by 10% or more'), box);
  ok('proposed text cannot run code', !(await admin.title()).includes('hacked') && box.includes('<script>'));
  ok('the shop link is there', (await admin.getAttribute('.pa-box td a', 'href')).startsWith('https://priceoye.pk/'));
  if (shots) await admin.screenshot({ path: `${shots}/admin-waiting.png` });
  const id = await admin.getAttribute('.pa-box [name=id]', 'value');
  const nonce = await admin.getAttribute('.pa-box [name=_wpnonce]', 'value');

  ok('an Editor cannot open the screen', (await editor.goto(screen)).status() === 403);
  ok('an Editor cannot approve', (await post(editor, { do: 'approve', id, _wpnonce: nonce })).status() === 403);
  ok('approving without the secret key fails', (await post(admin, { do: 'approve', id })).status() === 403);
  await post(visitor, { do: 'approve', id, _wpnonce: nonce });
  ok('none of these changed the live page', (await price()).includes('69,995'));

  const second = await admin.context().newPage();
  await second.goto(screen);
  await admin.click('.pa-box button.button-primary');
  ok('approve works', (await notice()).includes('Approved') && (await price()).includes('60,000'));
  await second.click('.pa-box button.button-primary');
  ok('the same change cannot be approved twice', (await second.innerText('.pa-admin .notice')).includes('Nothing was changed'));
  ok('the waiting number is gone', (await admin.$$('#toplevel_page_phone-advisor .pending-count')).length === 0);

  await admin.goto(`${screen}&screen=history`);
  const shown = async () => [(await admin.$$('.pa-box')).length, (await admin.$$('[data-phone=redmi-note-15]')).length, (await admin.$$('[data-phone=redmi-note-15] button')).length];
  ok('the newest decision comes first, with undo', String(await shown()) === '50,1,1' && (await admin.getAttribute('.pa-box', 'data-phone')) === 'redmi-note-15', await shown());
  await admin.click('text=Older changes');
  await admin.waitForURL(/older=50/);
  ok('older changes have their own page, undo only on the newest of a phone', String(await shown()) === '50,1,0', await shown());
  await admin.click('text=Older changes');
  await admin.waitForURL(/older=100/);
  ok('the last page has the rest', String(await shown()) === '11,0,0' && (await admin.$$('text=Older changes')).length === 0, await shown());
  await admin.click('text=Newer changes');
  await admin.waitForURL(/older=50/);
  await admin.click('text=Newer changes');
  await admin.waitForURL(/older=0/);
  await admin.click('[data-phone=redmi-note-15] button');
  ok('undo works', (await notice()).includes('Undone') && (await price()).includes('69,995'));

  await admin.goto(`${screen}&screen=prices`);
  await admin.selectOption('[name=phone]', 'redmi-note-15');
  await admin.click('.pa-admin form[method=get] button');
  await admin.waitForSelector('.pa-offer');
  const add = async (value, url) => {
    const f = admin.locator('.pa-box').first().locator('form.pa-offer').last();
    await f.locator('[name=shop]').selectOption('samsung');
    await f.locator('[name=price]').fill(value);
    await f.locator('[name=pta]').selectOption('yes');
    await f.locator('[name=url]').fill(url);
    await f.locator('button').click();
  };
  if (shots) await admin.screenshot({ path: `${shots}/admin-prices.png` });
  await add('71,000', 'https://example.com/x');
  ok('a link to another site is refused with the reason', (await notice()).includes('Samsung Store link is not on samsung.com'), await notice());
  await add('71,000', 'https://www.samsung.com/pk/x');
  ok('a typed price goes live', (await notice()).includes('Saved. The price is live.') && (await price()).includes('Samsung Store'), await notice());
  const first = admin.locator('.pa-box').first().locator('form.pa-offer').first();
  await first.locator('[name=price]').fill('40000');
  await first.locator('button').click();
  ok('a very low typed price waits', (await notice()).includes('waits for your approval') && !(await price()).includes('40,000'), await notice());
  await admin.goto(screen);
  await admin.click('.pa-box button:not(.button-primary)');
  ok('refuse works', (await notice()).includes('Refused') && (await admin.$$('.pa-box')).length === 0 && !(await price()).includes('40,000'));

  await admin.goto(`${screen}&screen=collector`);
  ok('no shop is switched on at the start', (await admin.$$('.pa-ticks input:checked')).length === 0 && (await admin.$$('.pa-ticks [type=checkbox]')).length === 5);
  await admin.click('text=Read pages now');
  ok('reading needs a shop', (await notice()).includes('Switch on a shop first'));
  await admin.check('[name=shop_mega]');
  await admin.click('.pa-ticks button');
  ok('a shop can be switched on', (await notice()).includes('every night') && (await admin.isChecked('[name=shop_mega]')) && !(await admin.isChecked('[name=shop_priceoye]')));
  // The test site blocks outside addresses, so the shop cannot answer.
  await admin.click('text=Read pages now');
  ok('a shop that does not answer is shown with the reason', (await notice()).includes('0 pages read, 1 failed') && (await admin.innerText('[data-shop=mega]')).includes('Stopped: robots.txt: no answer'), await notice());
  if (shots) await admin.screenshot({ path: `${shots}/admin-collector.png`, fullPage: true });
  ok('an Editor cannot start it', (await post(editor, { do: 'run', _wpnonce: nonce })).status() === 403);
  ok('odd addresses are safe', (await admin.goto(`${screen}&screen[]=x`)).status() === 200 && (await admin.goto(`${screen}&screen=prices&phone[]=x`)).status() === 200);

  await browser.close();
  console.log(failed ? `${failed} checks failed` : 'All admin checks passed');
  process.exit(failed ? 1 : 0);
})();
