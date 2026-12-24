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

  const paths = ['phones/', 'find-a-phone/', 'find-a-phone/?budget=100000&need=battery', 'compare-phones/', 'compare-phones/?a=galaxy-a57&b=honor-x9d&c=redmi-14c', 'phones/?ram=12&max=60000', 'phones/?f%5B%5D=nfc&sort=camera', ...[...listed, ...gone].map(id => `phones/${id}/`)];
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
        copy.querySelectorAll('.pa-nav, bdi, script, select').forEach(e => e.remove());
        return {
          lang: document.documentElement.lang, dir: document.documentElement.dir, title: document.title,
          h1: q('h1').length, canonical: q('link[rel=canonical]').map(e => e.href), alternate: q('link[hreflang]').length,
          description: q('meta[name=description]').map(e => e.content), otherLink: q('.pa-nav a[hreflang]').map(e => e.href),
          wide: document.documentElement.scrollWidth, text: copy.textContent, body: document.querySelector('.pa').textContent,
        };
      });
      ok(`${name} language`, p.lang === `${lang}-PK` && p.dir === (lang === 'ur' ? 'rtl' : 'ltr'), `${p.lang} ${p.dir}`);
      ok(`${name} search tags`, p.canonical.length === 1 && p.canonical[0] === url.split('?')[0] && p.alternate === 3 && p.description.length === 1 && p.description[0].length > 40, JSON.stringify([p.canonical, p.alternate, p.description]));
      ok(`${name} language link`, p.otherLink.length === 1 && decodeURIComponent(p.otherLink[0]) === decodeURIComponent(other), p.otherLink);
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

  // Phone list with filters and search.
  const open = async (path) => { const res = await page.goto(`${base}/${path}`); return res.status(); };
  const cards = () => page.$$eval('.pa-list li', l => l.map(e => ({ id: e.querySelector('a').href.split('/').at(-2), price: +e.querySelector('strong').innerText.replace(/\D/g, ''), size: e.querySelector('.pa-from bdi').innerText })));
  const names = async (path) => { await open(path); return (await cards()).map(c => c.id); };
  await open('phones/?brand[]=Samsung&max=100000');
  let found = await cards();
  ok('brand and budget together', found.length > 1 && found.every(c => c.id.startsWith('galaxy-') && c.price <= 100000), JSON.stringify(found));
  await open('phones/?ram=8&max=80000');
  found = await cards();
  ok('the card shows the size that matches', found.length > 0 && found.every(c => parseInt(c.size) >= 8 && c.price <= 80000), JSON.stringify(found));
  await open('phones/?ram=12&max=60000');
  ok('nothing found says what to remove', (await cards()).length === 0 && (await page.innerText('.pa-count')).includes('Try removing one'));
  const loosen = await page.$$eval('.pa-count a', l => l.map(a => [a.href, +a.innerText.match(/(\d+) found/)[1]]));
  for (const [url, count] of loosen) { await page.goto(url); ok('the promised number is right', (await cards()).length === count, url); }
  ok('there is something to remove', loosen.length === 2, loosen);
  await open('phones/?f[]=nfc');
  ok('unconfirmed phones are counted, not hidden in silence', /\d+ more phones? may match/.test(await page.innerText('.pa-count')));
  for (const bad of ['min=abc', 'sort=x', 'f[]=x', 'brand=a', 'q[]=1', 'ram[]=8', 'ram=7', 'max=-5', 'brand[][]=a', 'q=%FF%FE']) {
    const status = await open(`phones/?${bad}`);
    ok(`bad filter ${bad} is dropped`, status === 200 && (await cards()).length === 27, `${status} ${(await cards()).length}`);
  }
  ok('search by name', (await names('phones/?q=redmi+note+15')).every(id => id.startsWith('redmi-note-15')) && (await cards()).length === 3);
  ok('search "sasta mobile"', (await names('phones/?q=sasta+mobile'))[0] === 'redmi-a7-pro' && (await cards()).length === 27);
  await open('phones/?q=achi+battery');
  const scores = await page.$$eval('.pa-list li b', l => l.map(b => +b.innerText));
  ok('search "achi battery" puts the best battery first', scores.length === 27 && scores[0] > scores[5], scores);
  await open(`ur/phones/?q=${encodeURIComponent('سام سنگ 80 ہزار')}`);
  found = await cards();
  ok('search in Urdu with a budget', found.length > 0 && found.every(c => c.id.startsWith('galaxy-') && c.price <= 80000), JSON.stringify(found));
  await open('phones/?q=%22%3E%3Cscript%3Ealert(1)%3C/script%3E');
  ok('search text cannot add code', !(await page.content()).includes('<script>alert(1)'));
  await open('phones/');
  await page.click('summary');
  await page.check('input[value=Honor]');
  await page.fill('[name=min]', '100,000');
  await page.click('details button');
  ok('the form works', (await cards()).map(c => c.id).join() === 'honor-x9d' && (await page.innerText('summary')).includes('2 on'), page.url());
  ok('filtered lists stay out of Google', (await page.$$('meta[name=robots][content*=noindex]')).length > 0);
  await open('phones/?fbclid=1');
  ok('a Facebook link stays in Google', (await page.$$('meta[name=robots][content*=noindex]')).length === 0);

  // Finder.
  for (const need of ['camera', 'gaming', 'battery', 'long_life', 'parents', 'student_work']) {
    for (const budget of [40000, 80000, 200000]) {
      await open(`find-a-phone/?budget=${budget}&need=${need}`);
      const groups = await page.$$eval('.pa-group', g => g.map(e => [...e.querySelectorAll('.pa-pick')].map(p => ({ id: p.querySelector('a').href.split('/').at(-2), price: +p.querySelector('strong').textContent.replace(/\D/g, ''), text: p.textContent }))));
      const all = groups.flat();
      const name = `finder ${need} ${budget}`;
      ok(`${name} has three groups`, groups.length === 3 && groups[0].length > 0 && groups.every(g => g.length <= 3), groups.length);
      ok(`${name} stays in budget`, all.every(p => p.price <= budget));
      ok(`${name} shows no phone twice`, new Set(all.map(p => p.id)).size === all.length);
      ok(`${name} cheaper is 15% cheaper`, groups[1].every(p => p.price <= groups[0][0].price * 0.85));
      ok(`${name} shows only phones in stock`, all.every(p => listed.includes(p.id)));
    }
  }
  await open('find-a-phone/?budget=5000&need=camera');
  ok('a very low budget says why', (await page.innerText('.pa-group')).includes('No phone we can recommend'));
  await open('find-a-phone/?budget=80000&need=camera');
  ok('an empty group names the phone above', (await page.innerText('.pa-group >> nth=2')).includes('Already shown above: Xiaomi Redmi Note 15'));
  await open('find-a-phone/?budget=40000&need=camera');
  ok('no promise is invented', (await page.innerText('.pa-group >> nth=2')).includes('confirmed update promise'));
  await open('find-a-phone/?budget=abc&need=camera');
  ok('a bad budget asks again', (await page.innerText('.pa')).includes('Please give your budget'));
  await open('find-a-phone/');
  await page.fill('[name=budget]', '80,000');
  await page.check('[value=gaming]');
  await page.click('.pa button');
  ok('the finder form works', (await page.$$('.pa-pick')).length > 2);
  await page.click('text=Compare the top phones');
  ok('finder to compare', (await page.$$('.pa-compare thead th')).length >= 2);

  // Compare.
  await open('compare-phones/?a=galaxy-a57&b=galaxy-a57');
  ok('the same phone twice is explained', (await page.innerText('.pa')).includes('chosen twice') && (await page.$$('.pa-compare')).length === 0);
  await open('compare-phones/?a=galaxy-a57&b=nope&c=honor-x9d');
  ok('an unknown phone is left out', (await page.$$('.pa-compare thead th')).length === 2 && (await page.innerText('.pa')).includes('We left out'));
  await open('compare-phones/?a=galaxy-a57&b=honor-x9d&c=edge-70-fusion');
  const score = (name) => page.$$eval('.pa-compare tbody', (all, n) => { const i = all.findIndex(b => b.querySelector('.pa-head')); return [...all.slice(i).find(b => b.innerText.startsWith(n)).querySelectorAll('td')].map(td => td.innerText + (td.querySelector('.pa-win') ? ' WIN' : '')); }, name);
  const heat = await score('Staying cool');
  ok('a phone without a heat test cannot win on heat', JSON.stringify(heat) === JSON.stringify(['0.2', 'Not known', '4.1 WIN']), heat);
  ok('a[] is safe', await open('compare-phones/?a[]=1&b[]=2') === 200);

  for (const bad of ['phones/nope/', 'ur/phones/nope/', 'phones/%3Cscript%3E/']) ok(`${bad} is not found`, (await page.request.get(`${base}/${bad}`)).status() === 404);
  const map = await (await page.request.get(`${base}/wp-sitemap-phones-1.xml`)).text();
  ok('sitemap has every page', (map.match(/<loc>/g) || []).length === 66, map.slice(0, 200));
  ok('no script errors', errors.length === 0, errors);

  if (shots) {
    for (const [name, path, width] of [['en-phone', 'phones/galaxy-a57/', 900], ['ur-phone', 'ur/phones/galaxy-a57/', 360], ['en-small', 'phones/honor-x9d/', 360], ['ur-list', 'ur/phones/', 900], ['en-list', 'phones/', 360], ['ur-finder', 'ur/find-a-phone/?budget=80000&need=camera', 360], ['en-finder', 'find-a-phone/?budget=80000&need=camera', 900], ['ur-compare', 'ur/compare-phones/?a=galaxy-a57&b=honor-x9d&c=edge-70-fusion', 360], ['en-compare', 'compare-phones/?a=galaxy-a57&b=honor-x9d&c=edge-70-fusion', 900], ['en-filters', 'phones/?brand%5B%5D=Samsung&brand%5B%5D=Xiaomi&max=100000&f%5B%5D=amoled', 900]]) {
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
