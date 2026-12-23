/* Exercise the real translated option handler without a browser or database. */
const fs=require('node:fs'),vm=require('node:vm'),path=require('node:path'),assert=require('node:assert/strict');
async function verify(existing,fail=false,name='New QA tag'){
 const requests=[],events=[],status={textContent:''},input={value:name};
 const tags={value:existing,dispatchEvent:event=>events.push(event.type)};
 const data={value:JSON.stringify({ta:{title:'தமிழ் குறிச்சொல்'}})};
 const box={dataset:{taxonomy:'product_tag',formNonce:'form-fixture'},querySelector:()=>data,dispatchEvent:event=>events.push(event.type)};
 const section={querySelector:selector=>selector==='.et-pll-editor'?box:selector==='.et-attribute-name'?input:status};
 let click;const button={closest:()=>section,addEventListener:(_type,handler)=>{click=handler;}};
 const document={querySelector:selector=>selector==='#product_tags'?tags:null,querySelectorAll:selector=>selector==='.et-attribute-create'?[button]:[]};
 const context={document,window:{etPll:{root:'https://fixture/',nonce:'rest-fixture'}},Event:class{constructor(type){this.type=type;}},fetch:async(url,options)=>{requests.push({url,...options});assert.equal(button.disabled,true);return{ok:!fail,json:async()=>fail?{message:'Permission denied'}:{id:81,name:'New QA tag',taxonomy:'product_tag'}};}};
 vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../src/elderstalent/editor.js'),'utf8'),context);
 await click();
 if(name.includes(',')){assert.equal(requests.length,0);assert.equal(tags.value,existing);assert.equal(input.value,name);assert.equal(status.textContent,'Enter one tag name without commas.');return;}
 assert.equal(requests.length,1);assert.equal(requests[0].url,'https://fixture/vendor-term');assert.equal(requests[0].headers['X-WP-Nonce'],'rest-fixture');
 assert.deepEqual(JSON.parse(requests[0].body),{taxonomy:'product_tag',form_nonce:'form-fixture',name:'New QA tag',translations:{ta:{title:'தமிழ் குறிச்சொல்'}}});
 assert.equal(button.disabled,false);
 if(fail){assert.equal(tags.value,existing);assert.equal(input.value,'New QA tag');assert.equal(status.textContent,'Permission denied');assert.deepEqual(events,[]);}
 else{assert.equal(tags.value,'Existing tag, New QA tag');assert.equal(input.value,'');assert.deepEqual(events,['input','change','et-reset-translations']);assert.equal(status.textContent,'Tag saved. Save the product to assign it.');}
}
(async()=>{await verify('Existing tag');await verify('Existing tag, New QA tag');await verify('Existing tag',true);await verify('Existing tag',false,'One, Two');console.log('PASS translated tag creation preserves existing tags, avoids duplicates, rejects comma-separated names and retains input on failure');})().catch(e=>{console.error(e);process.exitCode=1;});
