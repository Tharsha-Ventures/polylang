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
   notify(result.message || 'Translation pending; resuming the same job…');
   await sleep(Math.max(1, result.retry_after || 5) * 1000);
  }
  throw new Error('Preview is still pending. Click preview again to resume.');
 }
 const source = (kind, box) => {
  if (['saved','saved-fields'].includes(box?.dataset.mode)) return Object.fromEntries([...box.querySelectorAll('.et-item-source')].map(field => [field.dataset.field, field.value || '']));
  if (['inline', 'vendor-term', 'daily'].includes(box?.dataset.mode)) {
   const scope = box.dataset.mode === 'vendor-term' ? box.closest('.wcfm_add_new_taxonomy_form,.et-vendor-attribute-form') : box.dataset.mode === 'daily' ? (box.closest('.quiz-question-block') || box.closest('form')) : box.closest('form');
   let map = {}; try { map = JSON.parse(box.dataset.sourceMap || '{}'); } catch { return {}; }
   return Object.fromEntries(Object.entries(map).map(([field, selector]) => {
    const input = scope?.querySelector(selector);
    return [field, (input?.id && window.tinymce?.get(input.id)?.getContent()) || input?.value || ''];
   }));
  }
  if (kind === 'quiz-question' || kind === 'quiz-answer') return Object.fromEntries([...box.querySelectorAll('.et-item-source')].map(field => [field.dataset.field, field.value || '']));
  if (kind === 'user') return Object.fromEntries([...document.querySelectorAll('.et-profile-source')].map(field => [field.dataset.field, field.value || '']));
  if (kind === 'bp-group') return {title: document.querySelector('#bp-groups-name')?.value || '', content: window.tinymce?.get('bp-groups-description')?.getContent() || document.querySelector('#bp-groups-description')?.value || ''};
  if (kind === 'bp-activity') return {content: window.tinymce?.get('bp-activities-content')?.getContent() || document.querySelector('#bp-activities-content')?.value || ''};
  if (kind === 'term') return {title: (document.querySelector('input#name') || document.querySelector('#tag-name'))?.value || '', content: (document.querySelector('textarea#description') || document.querySelector('#tag-description'))?.value || ''};
  const editor = window.wp?.data?.select('core/editor');
  if (editor?.getEditedPostAttribute) return Object.fromEntries(['title','excerpt','content'].map(field => [field, editor.getEditedPostAttribute(field) || '']));
  return {title: document.querySelector('#title')?.value || '', excerpt: document.querySelector('#excerpt')?.value || '', content: window.tinymce?.get('content')?.getContent() || document.querySelector('#content')?.value || ''};
 };
 const initialized = new WeakSet();
 const initEditor = box => {
  if (initialized.has(box)) return;
  initialized.add(box);
  const hidden = box.querySelector('.et-data'), dirty = box.querySelector('.et-dirty'), fields = [...box.querySelectorAll('.et-field')], verified = box.querySelector('.et-verified'), status = box.querySelector('.et-status');
  let data; try {
   data = JSON.parse(hidden.value);
   // PHP's empty arrays encode as [], but locale keys must be object properties.
   // JSON.stringify drops named properties added to an Array.
   if (Array.isArray(data)) data = {};
   hidden.value = JSON.stringify(data);
  } catch { status.textContent = 'Translation data could not be loaded.'; return; }
  const initial = hidden.value;
  let locale = 'hi', generation = 0, busy = false;
  const stopButton = box.querySelector('.et-cancel');
  const showStop = running => { stopButton.hidden = !running; stopButton.disabled = !running; };
  showStop(false);
  const identity = () => ({kind: box.dataset.kind, id: Number(box.dataset.id), ...(['term','vendor-term'].includes(box.dataset.kind) && Number(box.dataset.id) === 0 ? {taxonomy: box.dataset.taxonomy} : {}), ...(box.dataset.mode ? {post_type:box.dataset.postType, form_nonce:box.dataset.formNonce} : {})});
  const persist = () => {
   hidden.value = JSON.stringify(data); dirty.value = '1';
   if (box.dataset.singleId === '1' && window.wp?.data?.dispatch) {
    const editor = window.wp.data.dispatch('core/editor');
    if (editor?.editPost) editor.editPost({et_pll_translations: JSON.parse(hidden.value)});
   }
  };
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
  box.querySelectorAll('.et-tab').forEach(tab => tab.addEventListener('click', () => { collect(); locale = tab.dataset.locale; display(); }));
  stopButton.addEventListener('click', () => { if (!busy || stopButton.disabled) return; generation++; showStop(false); status.textContent = 'Stopping translation…'; });
  box.querySelector('.et-preview').addEventListener('click', async () => {
   if (busy) return;
   collect(); const snapshot = ++generation, english = source(box.dataset.kind, box), sourceSnapshot = JSON.stringify(english), onlyMissing = box.querySelector('.et-fill').checked;
   const filled = value => String(value || '').replace(/<[^>]*>/g, '').replace(/&(?:nbsp|#160|#xA0);/gi, ' ').trim() !== '';
   if (!Object.values(english).some(filled)) { status.textContent = 'Enter the English source before translating.'; return; }
   const targets = [...box.querySelectorAll('.et-tab')].map(tab => tab.dataset.locale);
   const cancelled = () => generation !== snapshot || JSON.stringify(source(box.dataset.kind, box)) !== sourceSnapshot;
   busy = true; showStop(true); box.querySelector('.et-preview').disabled = true;
   try {
    const selectedDriver = box.querySelector('.et-driver').value;
    if (selectedDriver === 'runpod' || (selectedDriver === 'default' && config.driver === 'runpod')) {
     const input = Object.fromEntries(Object.entries(english).filter(([key, value]) => filled(value) && (!onlyMissing || targets.some(target => !filled(data[target]?.[key])))));
     if (Object.keys(input).length) {
      status.textContent = 'Translating all eight languages together…';
      const result = await preview({...identity(), locale: 'all', driver: selectedDriver, fields: input}, cancelled, text => { status.textContent = `All eight languages: ${text}`; });
      // Validate the entire response before changing any editor fields.
      if (targets.some(target => Object.keys(input).some(key => typeof result.translations?.[target]?.[key] !== 'string' || !filled(result.translations[target][key])))) throw new Error('The batch returned incomplete translations.');
      for (const target of targets) {
       const updates = Object.fromEntries(Object.entries(result.translations[target]).filter(([key]) => key in input && (!onlyMissing || !filled(data[target]?.[key]))));
       if (Object.keys(updates).length) data[target] = {...data[target], ...updates, meta: {verified: false, provider: result.provider}};
      }
      persist(); display();
     }
    } else {
    for (const [index, target] of targets.entries()) {
     if (cancelled()) throw new Error('Translation stopped. Completed languages were kept.');
     const input = {...english};
     Object.keys(input).forEach(key => { if (!filled(input[key]) || (onlyMissing && filled(data[target]?.[key]))) delete input[key]; });
     if (!Object.keys(input).length) continue;
     const label = config.locales?.[target]?.[0] || target;
     status.textContent = `Translating ${label} (${index + 1}/${targets.length})…`;
     const result = await preview({...identity(), locale: target, driver: box.querySelector('.et-driver').value, fields: input}, cancelled, text => { status.textContent = `${label}: ${text}`; });
     data[target] = {...data[target], ...result.fields, meta: {verified: false, provider: result.provider}};
     persist(); display();
    }
    }
    if (box.dataset.kind === 'quiz-question' || box.dataset.kind === 'quiz-answer') { status.textContent = 'All languages ready. Review the tabs, then Save translations for this item.'; return; }
    status.textContent = box?.dataset.mode === 'saved' ? 'All languages ready. Review the tabs, then Save translations.' : box.dataset.mode ? 'All languages ready. Review the tabs, then save the form.' : box.dataset.kind === 'user' ? (box.dataset.dashboard === '1' ? 'All languages ready. Review the tabs, then Save translations.' : 'All languages ready. Review the tabs, then Update User / Update Profile to save.') : (box.dataset.kind === 'term' ? 'All languages ready. Review the tabs, then Add or Update to save.' : 'All languages ready. Review the tabs, then save your draft or publish.');
   } catch (error) { status.textContent = `${error.message} Completed languages were kept; click Translate all languages to resume.`; }
   finally { busy = false; showStop(false); box.querySelector('.et-preview').disabled = false; }
  });
  box.querySelector('.et-render').addEventListener('click', () => {
   collect(); const frame = box.querySelector('.et-rendered');
   // Opaque sandbox + restrictive CSP prevents scripts, network requests and form submission.
   frame.srcdoc = '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'"><style>body{font:16px sans-serif;padding:12px}</style>' + (data[locale]?.content || ''); frame.hidden = false;
  });
  if (box.dataset.kind === 'term' && !box.dataset.mode && Number(box.dataset.id) === 0 && window.jQuery) {
   // Core clears visible fields after successful AJAX creation, but not our hidden JSON.
   window.jQuery(document).ajaxSuccess((_event, xhr, settings) => {
    const submitted = new URLSearchParams(typeof settings.data === 'string' ? settings.data : '');
    if (submitted.get('action') !== 'add-tag' || submitted.get('taxonomy') !== box.dataset.taxonomy || !xhr.responseXML || xhr.responseXML.getElementsByTagName('wp_error').length || source('term').title !== '') return;
    generation++; data = {}; hidden.value = '{}'; dirty.value = '0'; display();
    status.textContent = 'Translations saved. Enter the next English option to translate.';
   });
  }
  const save = box.querySelector('.et-form-save');
  if (save) save.addEventListener('click', async () => {
   const saveStatus = box.querySelector('.et-form-save-status');
   if (busy) { saveStatus.textContent = 'Wait for the translation preview to finish.'; return; }
   save.disabled = true; collect();
   try {
    await api('form-translations/' + Number(box.dataset.id), {translations:data, source_hash:box.dataset.sourceHash}, 'PUT');
    dirty.value = '0'; saveStatus.textContent = 'Translations saved.';
   } catch (error) { saveStatus.textContent = error.message; }
   finally { save.disabled = false; }
  });
  if (box.dataset.mode === 'vendor-term') box.addEventListener('et-reset-translations', () => { generation++; data = {}; hidden.value = '{}'; dirty.value = '0'; display(); status.textContent = 'Translations saved. Enter the next English option.'; });
  if (box.dataset.mode === 'inline') box.closest('form')?.addEventListener('reset',()=>{ generation++;data=JSON.parse(initial);hidden.value=initial;dirty.value='0';display(); });
  display();
 };
 const initEditors = root => root.querySelectorAll('.et-pll-editor').forEach(initEditor);
 initEditors(document);
 document.querySelectorAll('.et-profile-save').forEach(button => {
  button.addEventListener('click', async () => {
   const section = button.closest('.et-dashboard-translations'), status = section.querySelector('.et-profile-save-status');
   button.disabled = true;
   try {
    const translations = JSON.parse(section.querySelector('.et-data').value);
    await api('profile-translations/' + Number(button.dataset.id), {translations}, 'PUT');
    status.textContent = 'Translations saved.';
   } catch (error) { status.textContent = error.message; }
   finally { button.disabled = false; }
  });
 });
 const initializedQuizSaves = new WeakSet();
 const initQuizSaves = root => root.querySelectorAll('.et-quiz-save').forEach(button => {
  if (initializedQuizSaves.has(button)) return;
  initializedQuizSaves.add(button);
  button.addEventListener('click', async () => {
   const section = button.closest('.et-quiz-item'), box = section.querySelector('.et-pll-editor'), status = section.querySelector('.et-quiz-save-status');
   button.disabled = true;
   try { await api('quiz-translations', {kind:box.dataset.kind,id:Number(box.dataset.id),translations:JSON.parse(box.querySelector('.et-data').value)}, 'PUT'); box.querySelector('.et-dirty').value='0'; status.textContent = 'Translations saved.'; }
   catch(error) { status.textContent = error.message; }
   finally { button.disabled = false; }
  });
 });
 initQuizSaves(document);
 document.querySelectorAll('.et-course-translations').forEach(section => {
  const refresh = section.querySelector('.et-course-refresh'), status = section.querySelector('.et-course-refresh-status'), items = section.querySelector('.et-course-items');
  refresh.addEventListener('click', async () => {
   if ([...items.querySelectorAll('.et-dirty')].some(input=>input.value==='1') && !window.confirm('Discard unsaved translation changes and refresh saved content?')) return;
   refresh.disabled = true;
   try {
    const result = await api('course-translations/' + Number(section.dataset.courseId), null, 'GET');
    items.innerHTML = result.html; initEditors(items); initQuizSaves(items); status.textContent = 'Saved course content loaded.';
   } catch (error) { status.textContent = error.message; }
   finally { refresh.disabled = false; }
  });
 });
 const initVendorTerms = root => {
  const templates = [...document.querySelectorAll('template.et-vendor-term-template')];
  root.querySelectorAll('.wcfm_add_new_taxonomy_form').forEach(form => {
   if (form.querySelector('.et-pll-editor')) return;
   const button = form.querySelector('.wcfm_add_taxonomy_bt'), template = templates.find(item=>item.dataset.taxonomy===button?.dataset.taxonomy);
   if (template) { button.before(template.content.cloneNode(true)); initEditors(form); }
  });
 };
 initVendorTerms(document);
 document.querySelectorAll('.et-attribute-create').forEach(button=>button.addEventListener('click',async()=>{
  const section=button.closest('.et-vendor-attribute-form'), box=section.querySelector('.et-pll-editor'), input=section.querySelector('.et-attribute-name'), status=section.querySelector('.et-attribute-status');
  if(!input.value.trim()){status.textContent='Enter the English option name.';return;}
  if(box.dataset.taxonomy==='product_tag'&&input.value.includes(',')){status.textContent='Enter one tag name without commas.';return;}
  button.disabled=true;
  try {
   const result=await api('vendor-term',{taxonomy:box.dataset.taxonomy,form_nonce:box.dataset.formNonce,name:input.value,translations:JSON.parse(box.querySelector('.et-data').value)});
   if(result.taxonomy==='product_tag'){
    const tags=document.querySelector('#product_tags');
    if(tags){const names=tags.value.split(',').map(name=>name.trim()).filter(Boolean);if(!names.includes(result.name))names.push(result.name);tags.value=names.join(', ');tags.dispatchEvent(new Event('input',{bubbles:true}));tags.dispatchEvent(new Event('change',{bubbles:true}));}
   }
   document.querySelectorAll('input[name$="[tax_name]"]').forEach(field=>{
    if(field.value!==result.taxonomy)return;
    const select=field.closest('.multi_input_block')?.querySelector('select[name*="[value]"]');
    if(select && ![...select.options].some(option=>option.value===String(result.id)))select.append(new Option(result.name,String(result.id),false,false));
   });
   input.value='';box.dispatchEvent(new Event('et-reset-translations'));status.textContent=result.taxonomy==='product_tag'?'Tag saved. Save the product to assign it.':'Option saved. Select it in the product attribute list.';
  } catch(error){status.textContent=error.message;}finally{button.disabled=false;}
 }));
 if (window.jQuery?.ajaxPrefilter) window.jQuery.ajaxPrefilter((options) => {
  const params = new URLSearchParams(typeof options.data==='string'?options.data:'');
  if (['post_update','activity_post_update'].includes(params.get('action'))) {
   const box=document.querySelector('.et-pll-editor[data-kind="bp-activity"][data-mode="inline"]');
   if(box&&box.querySelector('.et-dirty').value==='1'){
    params.set('et_community_dirty','1');params.set('et_community_translations',box.querySelector('.et-data').value);
    params.set('et_pll_form_type','bp-activity');params.set('et_pll_form_origin',box.dataset.id);params.set('et_pll_form_nonce',box.dataset.formNonce);options.data=params.toString();
   }
   return;
  }
  if (params.get('action') !== 'wcfm_add_taxonomy_new_term') return;
  const form = [...document.querySelectorAll('.wcfm_add_new_taxonomy_form')].find(item=>item.querySelector('.wcfm_add_taxonomy_bt')?.dataset.taxonomy===params.get('taxonomy') && item.querySelector('.wcfm_new_tax_ele')?.value===params.get('new_term') && !item.classList.contains('wcfm_add_new_taxonomy_form_hide'));
  const box = form?.querySelector('.et-pll-editor[data-mode="vendor-term"]');
  if (!box || box.querySelector('.et-dirty').value !== '1') return;
  params.set('et_pll_term_nonce',box.dataset.formNonce); params.set('et_pll_term_translations',box.querySelector('.et-data').value); options.data=params.toString();
  const success=options.success;
  options.success=function(response,...args){ if (response && !response.error) box.dispatchEvent(new Event('et-reset-translations')); if (typeof success==='function') success.call(this,response,...args); };
 });
 if (typeof MutationObserver !== 'undefined' && document.body) {
  new MutationObserver(records=>{
   for(const record of records) for(const node of record.addedNodes) if(node.nodeType===1) {
    if(node.matches?.('.et-pll-editor')) initEditor(node);
    initEditors(node); initQuizSaves(node); initVendorTerms(node);
   }
  }).observe(document.body,{childList:true,subtree:true});
 }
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

