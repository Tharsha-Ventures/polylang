/* EldersTalent translation editor. Copyright 2026 Tharsha Ventures. GPL-3.0-or-later. */
(() => {
 'use strict';
 const config = window.etPll;
 if (!config) return;
 const api = async (path, data, method = 'POST') => {
  const response = await fetch(config.root + path, {method, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce}, ...(method !== 'GET' ? {body: JSON.stringify(data)} : {})});
  const result = await response.json();
  if (!response.ok) throw new Error(result.message || 'Translation request failed.');
  return result;
 };
 const sleep = (ms) => new Promise(resolve => setTimeout(resolve, ms));
 async function preview(payload, cancelled, notify) {
  for (let count = 0; count < 120; count++) {
   if (cancelled()) throw new Error('Preview stopped. Existing translations were kept.');
   const result = await api('preview', payload);
   if (cancelled()) throw new Error('Preview stopped. Existing translations were kept.');
   if (result.status === 'completed') return result;
   notify('Translation pending; resuming the same job…');
   await sleep(Math.max(1, result.retry_after || 5) * 1000);
  }
  throw new Error('Preview is still pending. Click preview again to resume.');
 }
 const source = kind => {
  if (kind === 'term') return {title: document.querySelector('#name')?.value || '', content: document.querySelector('#description')?.value || ''};
  const editor = window.wp?.data?.select('core/editor');
  if (editor?.getEditedPostAttribute) return Object.fromEntries(['title','excerpt','content'].map(field => [field, editor.getEditedPostAttribute(field) || '']));
  return {title: document.querySelector('#title')?.value || '', excerpt: document.querySelector('#excerpt')?.value || '', content: window.tinymce?.get('content')?.getContent() || document.querySelector('#content')?.value || ''};
 };
 document.querySelectorAll('.et-pll-editor').forEach(box => {
  const hidden = box.querySelector('.et-data'), dirty = box.querySelector('.et-dirty'), fields = [...box.querySelectorAll('.et-field')], verified = box.querySelector('.et-verified'), status = box.querySelector('.et-status');
  let data; try { data = JSON.parse(hidden.value); } catch { status.textContent = 'Translation data could not be loaded.'; return; }
  let locale = 'hi', generation = 0, busy = false;
  const persist = () => { hidden.value = JSON.stringify(data); dirty.value = '1'; };
  const badge = () => { const meta = data[locale]?.meta || {}; box.querySelector('.et-badge').textContent = meta.verified ? 'Verified ✓' : meta.provider ? 'AI draft · ' + meta.provider : 'Manual draft'; };
  const collect = () => {
   data[locale] = {...data[locale], ...Object.fromEntries(fields.map(field => [field.dataset.field, field.value])), meta: {...(data[locale]?.meta || {}), verified: verified.checked}};
  };
  const display = () => {
   fields.forEach(field => { field.value = data[locale]?.[field.dataset.field] || ''; });
   verified.checked = !!data[locale]?.meta?.verified;
   box.querySelectorAll('.et-tab').forEach(tab => tab.setAttribute('aria-selected', String(tab.dataset.locale === locale)));
   box.querySelector('.et-rendered').hidden = true; badge();
  };
  fields.forEach(field => field.addEventListener('input', () => { generation++; verified.checked = false; collect(); persist(); badge(); }));
  verified.addEventListener('change', () => { generation++; collect(); persist(); badge(); });
  box.querySelectorAll('.et-tab').forEach(tab => tab.addEventListener('click', () => { generation++; collect(); locale = tab.dataset.locale; display(); }));
  box.querySelector('.et-cancel').addEventListener('click', () => { generation++; status.textContent = 'Stopping preview…'; });
  box.querySelector('.et-preview').addEventListener('click', async () => {
   if (busy) return;
   collect(); const target = locale, snapshot = ++generation, input = source(box.dataset.kind), onlyMissing = box.querySelector('.et-fill').checked;
   if (onlyMissing) Object.keys(input).forEach(key => { if (data[target]?.[key]) delete input[key]; });
   if (!Object.keys(input).length) { status.textContent = 'All fields already have translations.'; return; }
   busy = true; status.textContent = 'Requesting translation…';
   try {
    const result = await preview({kind: box.dataset.kind, id: Number(box.dataset.id), locale: target, driver: box.querySelector('.et-driver').value, fields: input}, () => generation !== snapshot, text => { status.textContent = text; });
    data[target] = {...data[target], ...result.fields, meta: {verified: false, provider: result.provider}};
    persist(); display(); status.textContent = 'Draft ready. Review it, then save the post or term.';
   } catch (error) { status.textContent = error.message; } finally { busy = false; }
  });
  box.querySelector('.et-render').addEventListener('click', () => {
   collect(); const frame = box.querySelector('.et-rendered');
   // Opaque sandbox + restrictive CSP prevents scripts, network requests and form submission.
   frame.srcdoc = '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><style>body{font:16px sans-serif;padding:12px}</style>' + (data[locale]?.content || ''); frame.hidden = false;
  });
  display();
 });
 // Native Polylang string rows retain native save handling; preview only fills the input.
 document.querySelectorAll('[name^="translation["]').forEach(input => {
  const locale = input.name.match(/^translation\[([^\]]+)\]/)?.[1];
  if (!locale || locale === 'en' || !config.locales[locale] || input.disabled) return;
  const button = document.createElement('button'); button.type = 'button'; button.className = 'button et-string-preview'; button.textContent = 'AI preview'; input.after(button);
  button.addEventListener('click', async () => {
   if (input.value && !window.confirm('Replace this unsaved translation with an AI preview?')) return;
   const text = input.closest('tr')?.querySelector('.column-string')?.textContent || ''; const original = input.value;
   button.disabled = true;
   try { const result = await preview({kind:'strings', locale, driver:'default', fields:{content:text}}, () => input.value !== original, message => { button.textContent = message; }); input.value = result.fields.content; input.dispatchEvent(new Event('input', {bubbles:true})); button.textContent = 'Draft ready — save changes'; }
   catch (error) { button.textContent = error.message; } finally { button.disabled = false; }
  });
 });
 const app = document.querySelector('#et-app-strings');
 if (app) {
  const locale = app.querySelector('#et-app-locale'), text = app.querySelector('#et-app-json'), status = app.querySelector('#et-app-status'), save = app.querySelector('#et-app-save'), load = app.querySelector('#et-app-load');
  let loadedLocale = null;
  locale.addEventListener('change', () => { loadedLocale = null; text.disabled = true; save.disabled = true; status.textContent = 'Load the selected language before editing.'; });
  load.addEventListener('click', async () => {
   load.disabled = true; save.disabled = true; text.disabled = true; const selected = locale.value;
   try { const result = await api('app-strings?locale=' + selected, null, 'GET'); if (selected !== locale.value) return; text.value = JSON.stringify(result.translations || result.strings || result.data || {}, null, 2); loadedLocale = selected; text.disabled = false; save.disabled = false; status.textContent = 'Loaded. Changes require Save strings.'; }
   catch (error) { status.textContent = error.message; } finally { load.disabled = false; }
  });
  save.addEventListener('click', async () => {
   if (loadedLocale !== locale.value) return; save.disabled = true;
   try { const translations = JSON.parse(text.value); if (!translations || Array.isArray(translations) || typeof translations !== 'object' || Object.values(translations).some(value => typeof value !== 'string')) throw new Error('Enter a JSON object containing string values.'); await api('app-strings', {locale: loadedLocale, translations}, 'PUT'); status.textContent = 'Strings saved.'; }
   catch (error) { status.textContent = error.message; } finally { save.disabled = false; }
  });
 }
})();
