/* Real editor event handlers with isolated DOM/transport; no native form submission. */
const vm=require('node:vm'),fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
async function test(kind,fail=false){
 const requests=[],status={textContent:''},data={value:JSON.stringify({ta:{title:'தமிழ்'}})};
 const editor={dataset:{kind:'quiz-answer',id:'9'},querySelector:()=>data};
 const section={querySelector:selector=>selector.endsWith('status')?status:selector==='.et-pll-editor'?editor:data};
 let click;const button={dataset:{id:'91'},closest:()=>section,addEventListener:(_name,fn)=>{click=fn;}};
 const document={querySelector:()=>null,querySelectorAll:selector=>selector===(kind==='profile'?'.et-profile-save':'.et-quiz-save')?[button]:[]};
 const context={document,window:{etPll:{root:'https://fixture/',nonce:'fixture'}},fetch:async(url,options)=>{requests.push({url,...options});assert.equal(button.disabled,true);return{ok:!fail,json:async()=>fail?{message:'Permission denied'}:{saved:true}};}};
 vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../src/elderstalent/editor.js'),'utf8'),context);
 await click();assert.equal(button.disabled,false);assert.equal(requests.length,1);assert.equal(requests[0].method,'PUT');assert.equal(requests[0].credentials,'same-origin');assert.equal(requests[0].headers['X-WP-Nonce'],'fixture');
 const body=JSON.parse(requests[0].body);assert.deepEqual(body.translations,{ta:{title:'தமிழ்'}});assert.equal('payment' in body,false);
 if(kind==='profile')assert.equal(requests[0].url,'https://fixture/profile-translations/91');else{assert.equal(requests[0].url,'https://fixture/quiz-translations');assert.equal(body.kind,'quiz-answer');assert.equal(body.id,9);}
 assert.equal(status.textContent,fail?'Permission denied':'Translations saved.');
}
(async()=>{await test('profile');await test('quiz');await test('profile',true);console.log('PASS dashboard and quiz explicit saves: scoped payload, nonce, no native form submit and recoverable errors');})().catch(e=>{console.error(e);process.exitCode=1;});
