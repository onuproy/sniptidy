const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const src = require('node:fs').readFileSync(require.resolve('../assets/admin.js'),'utf8');
test('Enter reaches the active WordPress completion without inserting the first fallback', () => {
 const editor = {state:{completionActive:{}},getWrapperElement:()=>surface};
 let handler;
 const surface = {addEventListener:(_,fn)=>handler=fn};
 const offer = {firstElementChild:{click:()=>assert.fail('fallback inserted')}};
 vm.runInNewContext(src.slice(src.indexOf('const surface ='),src.indexOf('}, true);',src.indexOf('const surface ='))+9),{editor,surface,offer});
 for (const key of ['ArrowDown','Enter','Tab']) handler({key,preventDefault:()=>assert.fail('intercepted')});
 editor.state.completionActive=null;
 handler({key:'Enter',preventDefault:()=>assert.fail('fallback intercepted newline')});
});
const css = vm.runInNewContext(src.slice(src.indexOf('const colors ='),src.indexOf('if (editor?.showHint)')) + '\ncssChoices');
const choices = text => css('body {\n\tcolor:red;\n\t' + text)?.list;
test('CSS menus follow the property and prefix', () => {
 assert.ok(choices('font-').includes('font-family'));
 assert.ok(choices('font-family:').includes('Arial'));
 assert.ok(choices('font-family: Arial, op').includes('"Open Sans"'));
 assert.ok(choices('font-family: "Ar').includes('"Arial"'));
 assert.equal(choices('font-size:').length,200);
 assert.ok(choices('font-size: 20').includes('200px'));
 assert.ok(choices('font-size:').every(v=>/^\d+px$/.test(v)));
 assert.ok(choices('font-weight:').includes('700'));
 assert.ok(choices('background-color:').includes('red'));
 assert.equal(choices('font-size: absolute').length,0);
 assert.equal(choices('unknown:'),undefined);
 assert.ok(choices('font-size:16px !i').includes('!important'));
});
test('CSS declaration boundaries leave Enter free until typing or Ctrl+Space', () => {
 for (const tail of ['', ' ', '\t', '\n', '\n    ', '\r\n\t']) {
  const before = 'body { font-family:Arial;' + tail;
  assert.equal(css(before), null);
  assert.ok(css(before,true).list.includes('color'));
 }
 assert.equal(css('body {\n  '), null);
 assert.ok(css('body { font-family:Arial;\n co').list.includes('color'));
 assert.ok(css('body { font-family:').list.includes('Arial'));
});
test('CodeMirror options cannot accidentally trigger a manual completion', () => {
 const hint = vm.runInNewContext(src.slice(src.indexOf('const colors ='),src.indexOf('if (editor?.showHint)')) + '\ncssHints');
 const line = 'body{font-family:Arial;';
 const cm = {getCursor:()=>({line:0,ch:line.length}),getRange:()=>line,getLine:()=>line,indexFromPos:p=>p.ch,posFromIndex:ch=>({line:0,ch})};
 assert.equal(hint(cm,{completeSingle:false}),null);
 assert.equal(hint(cm,true).from.ch,line.length);
});

test('manual CSS brace consumes an auto-closed brace on the following line',()=>{
 const part=src.slice(src.indexOf("if (editor) editor.on('beforeChange'"),src.indexOf('let dirty'));
 let fn;
 vm.runInNewContext(part,{editor:{on:(k,f)=>{fn=f}},fields:{language:{value:'css'}}});
 let got;
 fn({somethingSelected:()=>false,getLine:i=>['.x {',' display: flex;','  ','}'][i]},{origin:'+input',text:['}'],from:{line:2,ch:2},update:(a,b,c)=>{got=[a.line,b.line,c.join('')]}});
 assert.deepEqual(got,[2,3,'}']);
});
