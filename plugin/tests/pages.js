// Tests the public pages of a test site with the 30 phones imported: node plugin/tests/pages.js [http://localhost:8099] [folder for screenshots]
const { chromium } = require('playwright');
const [base = 'http://localhost:8099', shots] = process.argv.slice(2);
let failed = 0;
const ok = (name, pass, detail = '') => { if (!pass) { failed++; console.log('FAIL ', name, detail); } };

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  const list = await (await page.request.get(`${base}/phones/`)).text();
  const listed = [...new Set([...list.matchAll(/\/phones\/([a-z0-9-]+)\//g)].map(m => m[1]))];
  const gone = ['redmi-14c', 'spark-40', 'galaxy-a26'];
  ok('the list has only phones a shop has', listed.length === 27 && !gone.some(id => listed.includes(id)), listed.length);

  const paths = ['phones/', ...[...listed, ...gone].map(id => `phones/${id}/`)];
  for (const path of paths) {
    for (const lang of ['en', 'ur']) {
      const url = `${base}/${lang === 'ur' ? 'ur/' : ''}${path}`;
      const other = `${base}/${lang === 'ur' ? '' : 'ur/'}${path}`;
      const name = `${lang} ${path}`;
      await page.setViewportSize({ width: 360, height: 800 });
      const res = await page.goto(url);
      ok(`${name} opens`, res.status() === 200, res.status());
      const p = await page.evaluate(() => {
        const q = (s) => [...document.querySelectorAll(s)];
        // A copy without the language link and the left-to-right names, to look for text in the wrong language.
        const copy = document.querySelector('.pa').cloneNode(true);
        copy.querySelectorAll('.pa-nav, bdi, script').forEach(e => e.remove());
        return {
          lang: document.documentElement.lang, dir: document.documentElement.dir, title: document.title,
          h1: q('h1').length, canonical: q('link[rel=canonical]').map(e => e.href), alternate: q('link[hreflang]').length,
          description: q('meta[name=description]').map(e => e.content), otherLink: q('.pa-nav a[hreflang]').map(e => e.href),
          wide: document.documentElement.scrollWidth, text: copy.textContent, body: document.querySelector('.pa').textContent,
        };
      });
      ok(`${name} language`, p.lang === `${lang}-PK` && p.dir === (lang === 'ur' ? 'rtl' : 'ltr'), `${p.lang} ${p.dir}`);
      ok(`${name} search tags`, p.canonical.length === 1 && p.canonical[0] === url && p.alternate === 3 && p.description.length === 1 && p.description[0].length > 40, JSON.stringify([p.canonical, p.alternate, p.description]));
      ok(`${name} language link`, p.otherLink.length === 1 && p.otherLink[0] === other, p.otherLink);
      ok(`${name} one main heading`, p.h1 === 1, p.h1);
      ok(`${name} fits 360 px`, p.wide <= 360, p.wide);
      ok(`${name} no unfilled words`, !/\{\w+\}|undefined|Warning:|Notice:/.test(p.body + p.title));
      if (lang === 'en') ok(`${name} has no Urdu`, !/[\u0600-\u06ff]/.test(p.text + p.title));
      else {
        ok(`${name} title is Urdu`, /[\u0600-\u06ff]/.test(p.title), p.title);
        const english = p.text.match(/(?:\b[A-Za-z][a-z']+\b[ ,.]+){5,}/);
        ok(`${name} has no English sentence`, !english, english && english[0]);
      }
    }
  }

  const sizes = async (id) => { await page.goto(`${base}/phones/${id}/`); return page.$$eval('.pa-size', s => s.map(e => [e.querySelector('h3').innerText, ...[...e.querySelectorAll('li')].map(l => `${l.querySelector('a').innerText} ${l.querySelector('strong').innerText}${l.classList.contains('pa-low') ? ' LOW' : ''}`)])); };
  const a57 = (await sizes('galaxy-a57'))[2];
  ok('A57 12/512 hides PriceOye, which has no stock', JSON.stringify(a57) === JSON.stringify(['12GB + 512GB', 'Techroid Rs 201,999 LOW', 'Shophive Rs 204,999', 'Mega.pk Rs 211,999']), a57);
  const a18 = (await sizes('galaxy-a18'))[0];
  ok('a shop without PTA approval is never the lowest', JSON.stringify(a18) === JSON.stringify(['8GB + 128GB', 'Shophive Rs 91,999', 'PriceOye Rs 93,495 LOW']), a18);
  ok('and its label says so', (await page.innerText('.pa-size .pa-low')).includes('Lowest price with PTA approval'));
  await sizes('galaxy-a57');
  ok('the saving is against the next shop on the page', (await page.innerText('.pa-size .pa-low')).includes('Rs 1,004 less than the next shop'));
  await page.goto(`${base}/phones/cmf-phone-2-pro/`);
  const cmf = await page.innerText('.pa-prices');
  ok('one shop is not called the lowest', cmf.includes('Only one shop has it in stock') && !cmf.includes('Lowest price'));
  for (const id of gone) {
    await page.goto(`${base}/phones/${id}/`);
    ok(`${id} shows no shop`, (await page.$$('.pa-size')).length === 0 && (await page.innerText('.pa-prices')).includes('No shop we check'));
  }
  await page.goto(`${base}/phones/galaxy-a57/`);
  const schema = JSON.parse(await page.textContent('.pa script[type="application/ld+json"]'));
  ok('facts for Google', schema.offers.length === 3 && schema.offers[2].lowPrice === 201999 && !('aggregateRating' in schema), JSON.stringify(schema));
  ok('shop links are safe', (await page.$$eval('.pa-size a', a => a.every(x => x.rel === 'nofollow noopener' && x.href.startsWith('https://')))));

  for (const bad of ['phones/nope/', 'ur/phones/nope/', 'phones/%3Cscript%3E/']) ok(`${bad} is not found`, (await page.request.get(`${base}/${bad}`)).status() === 404);
  const map = await (await page.request.get(`${base}/wp-sitemap-phones-1.xml`)).text();
  ok('sitemap has every page', (map.match(/<loc>/g) || []).length === 62, map.slice(0, 200));
  ok('no script errors', errors.length === 0, errors);

  if (shots) {
    for (const [name, path, width] of [['en-phone', 'phones/galaxy-a57/', 900], ['ur-phone', 'ur/phones/galaxy-a57/', 360], ['en-small', 'phones/redmi-15c/', 360], ['ur-list', 'ur/phones/', 900], ['en-list', 'phones/', 360]]) {
      const tab = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 2 });
      await tab.goto(`${base}/${path}`);
      await tab.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
      await tab.close();
    }
  }
  await browser.close();
  console.log(failed ? `${failed} checks failed` : `All page checks passed on ${paths.length * 2} pages`);
  process.exit(failed ? 1 : 0);
})();
