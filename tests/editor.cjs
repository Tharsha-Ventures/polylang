/* Browser tests: PLAYWRIGHT_MODULE may point to an existing Playwright installation. */
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || '@playwright/test');
const fs = require('fs');
const {execFileSync} = require('child_process');
const path = require('path');
const assert = require('node:assert/strict');
(async () => {
 const browser = await chromium.launch({headless:true, ...(process.env.CHROME_PATH ? {executablePath:process.env.CHROME_PATH} : {})});
 try {
  const page = await browser.newPage(); const errors = []; const requests = []; let hold = false; let release; let termPreviewRequests = 0;
  page.on('pageerror', error => errors.push(error.message));
  const fixture = execFileSync(process.env.PHP_BINARY || 'php', [path.join(__dirname, 'editor-fixture.php')], {encoding:'utf8', shell:process.platform === 'win32'});
  await page.route('https://et.test/**', async route => {
   if (!route.request().url().includes('/wp-json/')) return route.fulfill({contentType:'text/html',body:fixture});
   const request = route.request(); const payload = request.postDataJSON(); requests.push({url:request.url(),payload,method:request.method()});
   if (request.url().includes('/preview')) {
    if (payload.kind === 'term' && ++termPreviewRequests === 1) {
     return route.fulfill({status:202,json:{status:'pending',retry_after:1}});
    }
    if (hold) await new Promise(resolve => { release = resolve; });
    const fields = Object.fromEntries(Object.keys(payload.fields).map(key => [key, key === 'content' ? '<p>Translated {{name}}</p>' : 'Translated ' + key]));
    return route.fulfill({json:payload.locale === 'all' ? {status:'completed',translations:Object.fromEntries(['hi','ta','te','kn','mr','bn','ml','gu'].map(language => [language,fields])),provider:'runpod'} : {status:'completed',fields,provider:'sarvam'}});
   }
   return route.fulfill({json:{translations:{greeting:'Hello'}}});
  });
  await page.goto('https://et.test/editor');
  await page.evaluate(() => { window.etPll = {root:'https://et.test/wp-json/et-pll/v1/',nonce:'test',locales:{en:['English'],hi:['Hindi'],ta:['Tamil']}}; });
  await page.addScriptTag({content:fs.readFileSync(path.join(__dirname,'../src/elderstalent/editor.js'),'utf8')});
  const box = page.locator('.et-pll-editor[data-kind="post"]');
  await box.locator('[data-locale="ta"]').click();
  await box.locator('.et-preview').click();
  await page.waitForFunction(() => document.querySelector('[data-kind="post"] .et-status').textContent.includes('All languages ready'));
  assert.equal(requests[0].payload.fields.title,'Live English title');
  assert.equal(requests[0].payload.fields.content,'<p>Live content {{name}}</p>');
  assert.equal(await box.locator('.et-dirty').inputValue(),'1');
  let data = JSON.parse(await box.locator('.et-data').inputValue()); assert.equal(data.ta.meta.verified,false); assert.equal(data.ta.title,'Translated title');
  await box.locator('.et-verified').check();
  await box.locator('[data-field="title"]').fill('Manual correction');
  data = JSON.parse(await box.locator('.et-data').inputValue()); assert.equal(data.ta.title,'Manual correction'); assert.equal(data.ta.meta.verified,false);
  await box.locator('.et-render').click();
  assert.equal(await box.locator('.et-rendered').getAttribute('sandbox'),'');
  assert.match(await box.locator('.et-rendered').getAttribute('srcdoc'),/default-src 'none'/);
  await box.locator('.et-preview').click();
  assert.match(await box.locator('.et-status').textContent(),/All languages ready/);
  // Editing during a pending request must invalidate the result.
  await box.locator('.et-fill').uncheck(); hold = true;
  await box.locator('.et-preview').click();
  while (!release) await new Promise(resolve => setTimeout(resolve,10));
  await box.locator('[data-field="title"]').fill('Keep this newer edit'); release(); hold = false;
  await page.waitForFunction(() => document.querySelector('[data-kind="post"] .et-status').textContent.includes('stopped'));
  assert.equal(await box.locator('[data-field="title"]').inputValue(),'Keep this newer edit');
  const termBox = page.locator('.et-pll-editor[data-kind="term"]');
  await termBox.locator('[data-locale="ta"]').click();
  await termBox.locator('.et-driver').selectOption('runpod');
  await termBox.locator('.et-preview').click();
  await page.waitForFunction(() => document.querySelector('[data-kind="term"] .et-status').textContent.includes('resuming the same job'));
  assert.equal(await termBox.locator('.et-dirty').inputValue(),'0');
  await page.waitForFunction(() => document.querySelector('[data-kind="term"] .et-status').textContent.includes('All languages ready'));
  const termRequests = requests.filter(request => request.payload?.kind === 'term');
  assert.equal(termRequests.length,2);
  assert.deepEqual(termRequests[0].payload,{kind:'term',id:12,locale:'all',driver:'runpod',fields:{title:'Live term name',content:'Live term description'}});
  assert.deepEqual(termRequests[1].payload,termRequests[0].payload);
  assert.equal(JSON.parse(await termBox.locator('.et-data').inputValue()).ta.title,'Translated title');
  await page.locator('.et-string-preview').click();
  await page.waitForFunction(() => document.querySelector('[name="translation[ta][1]"]').value !== '');
  assert.match(await page.locator('[name="translation[ta][1]"]').inputValue(),/Translated/);
  await page.locator('#et-app-load').click();
  await page.waitForFunction(() => !document.querySelector('#et-app-save').disabled);
  await page.locator('#et-app-json').fill('{"greeting":"नमस्ते"}');
  await page.locator('#et-app-save').click();
  await page.waitForFunction(() => document.querySelector('#et-app-status').textContent === 'Strings saved.');
  assert.equal(requests.at(-1).method,'PUT'); assert.equal(requests.at(-1).payload.translations.greeting,'नमस्ते');
  await page.locator('#et-app-locale').selectOption('ta'); assert.equal(await page.locator('#et-app-save').isDisabled(),true);
  assert.deepEqual(errors,[]);
  console.log('PASS browser editor: live source, draft serialization, manual edits, verification, fill-missing, sandbox, stale-result cancellation, pending term preview polling, native strings, API strings save and locale isolation.');
 } finally { await browser.close(); }
})().catch(error => {console.error(error);process.exitCode=1;});
