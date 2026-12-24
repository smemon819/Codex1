// Measures pages on slow 4G (1.6 Mbit/s, 150 ms delay, 4x slower processor) with an empty cache: node plugin/tests/speed.js [http://localhost:8099] [any word, to list the biggest files]
const { chromium } = require('playwright');
const base = process.argv[2] || 'http://localhost:8099';
let failed = 0;

(async () => {
  const browser = await chromium.launch();
  for (const path of ['phones/galaxy-a57/', 'ur/phones/galaxy-a57/', 'ur/phones/', 'ur/used-phone-checklist/', 'find-a-phone/?budget=80000&need=camera']) {
    const page = await (await browser.newContext({ viewport: { width: 360, height: 800 } })).newPage();
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.emulateNetworkConditions', { offline: false, latency: 150, downloadThroughput: 1.6e6 / 8, uploadThroughput: 750e3 / 8 });
    await cdp.send('Emulation.setCPUThrottlingRate', { rate: 4 });
    const types = {}, sizes = [];
    cdp.on('Network.responseReceived', e => { types[e.requestId] = [e.response.url, e.type]; });
    cdp.on('Network.loadingFinished', e => sizes.push([...(types[e.requestId] || ['?', '?']), e.encodedDataLength]));
    await page.goto(`${base}/${path}`, { waitUntil: 'networkidle' });
    const m = await page.evaluate(() => new Promise(done => {
      let shift = 0;
      new PerformanceObserver(l => l.getEntries().forEach(e => { shift += e.value; })).observe({ type: 'layout-shift', buffered: true });
      new PerformanceObserver(l => setTimeout(() => done({ main: Math.round(l.getEntries().at(-1).startTime), server: Math.round(performance.getEntriesByType('navigation')[0].responseStart), shift, own: document.querySelector('.pa').outerHTML.length }), 200)).observe({ type: 'largest-contentful-paint', buffered: true });
    }));
    const font = sizes.filter(s => s[1] === 'Font').reduce((n, s) => n + s[2], 0);
    // Our share: the page part we print, our stylesheet and no scripts. The rest belongs to WordPress and the theme.
    const own = m.own + sizes.filter(s => s[0].includes('/plugins/phone-advisor/') && s[1] !== 'Font').reduce((n, s) => n + s[2], 0);
    if (path.startsWith('ur/') !== font > 0) { failed++; console.log('FAIL  the Urdu font belongs on Urdu pages only'); }
    const broken = sizes.filter(s => /\.(css|js)\//.test(s[0]));
    if (broken.length) { failed++; console.log('FAIL  missing file', broken[0][0]); }
    const total = sizes.reduce((n, s) => n + s[2], 0);
    const pass = m.main <= 3000 && own <= 60 * 1024 && m.shift <= 0.1;
    if (!pass) failed++;
    console.log(`${pass ? 'ok   ' : 'FAIL '} ${path}  main content ${m.main} ms, first byte ${m.server} ms, ours ${Math.round(own / 1024)} KB, font ${Math.round(font / 1024)} KB, all ${Math.round(total / 1024)} KB, movement ${m.shift.toFixed(3)}`);
    if (process.argv[3]) sizes.sort((a, b) => b[2] - a[2]).slice(0, 8).forEach(x => console.log('        ', Math.round(x[2] / 1024), 'KB', x[0].replace(base, '')));
    await page.close();
  }
  await browser.close();
  process.exit(failed ? 1 : 0);
})();
