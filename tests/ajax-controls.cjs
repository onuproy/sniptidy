// Run with node --test tests/ajax-controls.cjs. No WordPress installation required.
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const code = fs.readFileSync(require.resolve('../assets/controls.js'), 'utf8');

function fixture(response) {
	const sent = [];
	const listeners = {};
	const controls = {innerHTML:'old'};
	const form = {elements:{version:{value:4}}, querySelector:()=>({})};
	const app = {
		prepend(){}, append(){}, querySelectorAll:()=>[],
		querySelector: selector => selector === '#sniptidy-form' ? form : null,
		addEventListener: (name, fn) => { listeners[name] = fn; }
	};
	const button = {dataset:{stChange:'activate', id:'8', version:'4'}};
	const draft = { isDirty:()=>false, isBusy:()=>false };
	const context = {
		snipTidyControls:{nonce:'test', done:'updated', error:'failed', saveFirst:'save'},
		ajaxurl:'/wp-admin/admin-ajax.php', URLSearchParams,
		window:{snipTidyDraft:draft,snipTidyReview:{}},
		document:{
			addEventListener:app.addEventListener, querySelector:()=>app,
			createElement:()=>({setAttribute(){},classList:{toggle(){}},append(){},remove(){},showModal(){this.onclose();}}),
			getElementById:()=>controls, dispatchEvent(){}
		},
		CustomEvent:class {}, setTimeout(){}, clearTimeout(){},
		fetch:async (url, options)=>{
			sent.push(options);
			return {ok:true,json:async()=>response};
		}
	};
	vm.runInNewContext(code,context);
	const click = ()=>listeners.click({target:{closest:s=>s==='[data-st-change]'?button:null}});
	return {click, sent, controls, form, draft, button};
}

test('unsaved or busy editor blocks activation',async()=>{
	const f=fixture();
	f.draft.isDirty=()=>true;
	await f.click();
	f.draft.isDirty=()=>false;
	f.draft.isBusy=()=>true;
	await f.click();
	assert.equal(f.sent.length,0);
});

test('one POST for simultaneous clicks and no activation dialog',async()=>{
	const f=fixture({success:true,data:{status:'active', lock_version:5,controls:'live'}});
	await Promise.all([f.click(),f.click()]);
	assert.equal(f.sent.length,1);
	assert.equal(f.sent[0].method,'POST');
	assert.deepEqual(Object.fromEntries(f.sent[0].body),{
		action:'sniptidy_change',nonce:'test',operation:'activate',id:'8',version:'4'
	});
	assert.equal(f.controls.innerHTML,'live');
	assert.equal(Number(f.form.elements.version.value),5);
	assert.equal(f.form.inert,false);
});

test('rejected activation preserves old controls and version',async()=>{
	const f=fixture({success:false,data:'Invalid draft'});
	await f.click();
	assert.equal(f.sent.length,1);
	assert.equal(f.controls.innerHTML,'old');
	assert.equal(f.form.elements.version.value,4);
	assert.equal(f.button.disabled,false);
	assert.equal(f.form.inert,false);
});

test('cancelling archive or trash makes no request',async()=>{
	const f=fixture();
	for (const action of ['archive','trash']) {
		f.button.dataset.stChange=action;
		// The fake dialog is dismissed with Escape.
		await f.click();
	}
	assert.equal(f.sent.length,0);
});

test('list Off to On requires an explicit version confirmation',async()=>{
 const f=fixture();
 f.button.closest=()=>({dataset:{state:'inactive',draft:'10'},querySelector:()=>({textContent:'QA'})});
 await f.click();
 assert.equal(f.sent.length,0);
 assert.equal(f.button.disabled,undefined);
});
