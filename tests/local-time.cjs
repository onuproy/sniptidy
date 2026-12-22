const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
const code=fs.readFileSync('assets/controls.min.js','utf8');
for(const tz of ['Asia/Dhaka','America/New_York']) test('Local timestamp '+tz,()=>{
 const time={dateTime:'2026-12-22T06:25:00Z'};
 const app={querySelectorAll:selector=>selector==='time.st-local-time'?[time]:[],querySelector:()=>null,append(){},prepend(){},addEventListener(){}};
 const document={querySelector:()=>app,addEventListener(){},createElement:()=>({setAttribute(){}})};
 const format=new Intl.DateTimeFormat('en-US',{timeZone:tz,year:'numeric',month:'short',day:'numeric',hour:'numeric',minute:'2-digit'});
 vm.runInNewContext(code,{snipTidyControls:{},document,window:{addEventListener(){}},Intl:{DateTimeFormat:function(){return format}}});
 assert.equal(time.textContent,format.format(new Date(time.dateTime)));
 assert.match(time.textContent,tz==='Asia/Dhaka'?/12:25/:/1:25/);
});
