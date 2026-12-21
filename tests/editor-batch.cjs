/* DOM contract tests with an in-memory harness; no browser or paid requests. */
const vm = require('node:vm'), fs = require('node:fs'), assert = require('node:assert/strict');
const languages = ['hi','ta','te','kn','mr','bn','ml','gu'];
function harness(failAt, driver = 'runpod', kind = 'post', initialData = '{}') {
 const requests = [], edits = [];
 const node = (extra = {}) => Object.assign({ value:'', checked:false, dataset:{}, listeners:{}, addEventListener(name, callback){this.listeners[name]=callback;}, setAttribute(){}, hidden:true },extra);
 const fields = ['title','excerpt','content'].map(field=>node({dataset:{field}}));
 const tabs = languages.map(locale=>node({dataset:{locale}}));
 const elements = {'.et-data':node({value:initialData}),'.et-dirty':node({value:'0'}),'.et-verified':node(),'.et-status':node(),'.et-badge':node(),'.et-rendered':node(),'.et-driver':node({value:driver}),'.et-fill':node({checked:true}),'.et-preview':node(),'.et-cancel':node(),'.et-render':node()};
 const source = {title:'Live English title',excerpt:'',content:'<p>English content</p>'};
 let ajaxSuccess;
 const box = {dataset:{kind,id:kind==='term'?'0':'42',taxonomy:'job_listing_region',singleId:kind==='post'?'1':'0'},querySelector:selector=>elements[selector],querySelectorAll:selector=>selector==='.et-tab'?tabs:fields};
 const context = {
  window:{
   etPll:{root:'https://example.invalid/',nonce:'fixture',locales:Object.fromEntries(languages.map(code=>[code,[code]]))},
   wp:{data:{select:()=>({getEditedPostAttribute:field=>source[field]}),dispatch:()=>({editPost:edit=>edits.push(edit)})}},
   jQuery:()=>({ajaxSuccess:callback=>{ajaxSuccess=callback;}}),
  },
  document:{querySelector:selector=>['#name','#description'].includes(selector)?{}:selector==='#tag-name'?{get value(){return source.title;}}:selector==='#tag-description'?{get value(){return source.content;}}:null,querySelectorAll:selector=>selector==='.et-pll-editor'?[box]:selector==='.et-profile-source'?Object.keys(source).map(field=>({dataset:{field},get value(){return source[field];}})):[]},
  URLSearchParams,
  setTimeout:callback=>callback(),
 };
 let failure = failAt, onRequest;
 context.fetch = async (url, options) => {
  const payload = JSON.parse(options.body); requests.push(payload);
  if (onRequest) await onRequest(payload);
  const translated = language => Object.fromEntries(Object.keys(payload.fields).map(field=>[field,`${language} ${field}`]));
  if (failure==='pending' && requests.length===1) return {ok:true,json:async()=>({status:'pending',retry_after:1})};
  if (failure==='partial') return {ok:true,json:async()=>({status:'completed',provider:'runpod',translations:{hi:translated('hi')}})};
  return {ok:payload.locale!==failure,json:async()=>payload.locale===failure?{message:'Synthetic failure'}:payload.locale==='all'?{status:'completed',provider:'runpod',translations:Object.fromEntries(languages.map(language=>[language,translated(language)]))}:{status:'completed',provider:driver,fields:translated(payload.locale)}};
 };
 vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../src/elderstalent/editor.js'),'utf8'),context);
 return {requests,edits,elements,tabs,source,fields,ajax:(xhr,settings)=>ajaxSuccess(null,xhr,settings),run:()=>elements['.et-preview'].listeners.click(),stop:()=>elements['.et-cancel'].listeners.click(),data:()=>JSON.parse(elements['.et-data'].value),resume:()=>{failure=null;},onRequest:callback=>{onRequest=callback;}};
}
(async()=>{
 const empty=harness(null,'runpod','post','[]');
 for(const [index,language] of languages.entries()){empty.tabs[index].listeners.click();empty.fields[0].value=language+' manual';empty.fields[0].listeners.input();}
 for(const language of languages)assert.equal(empty.data()[language].title,language+' manual');
 const all=harness(); await all.run();
 assert.deepEqual(all.requests.map(request=>request.locale),['all']);
 assert.equal(all.requests.length,1);
 for(const language of languages){assert.equal(all.data()[language].title,`${language} title`);assert.equal(all.data()[language].meta.verified,false);}
 assert.deepEqual(all.requests[0].fields,{title:'Live English title',content:'<p>English content</p>'});
 assert.equal(Object.keys(all.edits.at(-1).et_pll_translations).length,8);
 await all.run(); assert.equal(all.requests.length,1); // fill-missing reuses completed languages
 assert.equal(all.elements['.et-preview'].disabled,false);
 const failed=harness('all');await failed.run();assert.equal(failed.requests.length,1);assert.equal(failed.data().hi?.title,undefined);
 failed.resume();await failed.run();assert.deepEqual(failed.requests.map(request=>request.locale),['all','all']);assert.equal(Object.keys(failed.data()).length,8);
 const stopped=harness();stopped.onRequest(()=>stopped.stop());await stopped.run();assert.equal(stopped.data().hi?.title,undefined);assert.equal(stopped.requests.length,1);
 const viewing=harness();viewing.onRequest(()=>viewing.tabs.at(-1).listeners.click());await viewing.run();assert.equal(viewing.requests.length,1);
 const changed=harness();changed.onRequest(()=>{changed.source.title='Edited English';});await changed.run();assert.equal(changed.requests.length,1);assert.equal(changed.data().hi?.title,undefined);
 const legacy=harness(null,'sarvam');await legacy.run();assert.deepEqual(legacy.requests.map(request=>request.locale),languages);
 const pending=harness('pending');await pending.run();assert.equal(pending.requests.length,2);assert.deepEqual(pending.requests[0],pending.requests[1]);assert.equal(Object.keys(pending.data()).length,8);
 const partial=harness('partial');await partial.run();assert.equal(partial.data().hi?.title,undefined);assert.match(partial.elements['.et-status'].textContent,/incomplete/);
 const missing=harness();await missing.run();missing.elements['.et-verified'].checked=true;missing.elements['.et-verified'].listeners.change();
 missing.tabs[1].listeners.click();missing.fields[0].value='';missing.fields[0].listeners.input();await missing.run();
 assert.deepEqual(missing.requests[1].fields,{title:'Live English title'});assert.equal(missing.data().hi.meta.verified,true);assert.equal(missing.data().ta.title,'ta title');assert.equal(missing.data().ta.content,'ta content');
 const option=harness(null,'runpod','term');await option.run();assert.equal(option.requests[0].id,0);assert.equal(option.requests[0].taxonomy,'job_listing_region');assert.equal(option.requests[0].locale,'all');assert.equal(option.edits.length,0);
 const savedRequest={data:'action=add-tag&taxonomy=job_listing_region'};
 option.source.title='';option.ajax({responseXML:{getElementsByTagName:()=>[{}]}},savedRequest);assert.equal(Object.keys(option.data()).length,8); // failed AJAX keeps draft
 option.ajax({responseXML:{getElementsByTagName:()=>[]}},savedRequest);assert.deepEqual(option.data(),{});assert.equal(option.elements['.et-dirty'].value,'0');assert.equal(option.fields[0].value,'');
 const profile=harness(null,'runpod','user');await profile.run();assert.equal(profile.requests[0].kind,'user');assert.equal(profile.requests[0].locale,'all');assert.deepEqual(profile.requests[0].fields,{title:'Live English title',content:'<p>English content</p>'});assert.equal(profile.edits.length,0);assert.equal(Object.keys(profile.data()).length,8);assert.match(profile.elements['.et-status'].textContent,/Update User/);
 console.log('PASS batch editor: all eight, staged REST save, fill-missing, resumable failure, stop, tab viewing and changed-source cancellation');
})().catch(error=>{console.error(error);process.exitCode=1;});
