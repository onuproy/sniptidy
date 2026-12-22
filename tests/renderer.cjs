const test = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const source = require('node:fs').readFileSync(__dirname + '/../src/DomActions.php','utf8');
const renderer = source.split("<<<'JS'")[1].split(/\r?\nJS;/)[0];
function simulate(matches, protectedNode, children = 0) {
    const classes = new Set(['old']);
    const node = {style:{}, matches:()=>true, closest:()=>protectedNode, childElementCount:children,
        classList:{add:x=>classes.add(x),remove:x=>classes.delete(x),toggle:x=>classes.has(x)?classes.delete(x):classes.add(x)}};
    const logs = [];
    const document = {readyState:'complete',querySelector:s=>s==='#target'?node:null};
    const actions = [['add','new'],['remove','old'],['toggle','selected'],['style.fontSize','18px'],['style.textAlign','center'],['style.fontWeight','700'],['textContent','বাংলা']].map(pair=>['#target',...pair]);
    actions.unshift(['#missing','add','ignored']);
    actions.push(['','log','ready']);
    vm.runInNewContext(renderer+'(actions,"screen")',{actions,document,console:{log:v=>logs.push(v),warn:v=>logs.push(v)},window:{matchMedia:()=>({matches})}});
    return {classes,node,logs};
}
test('JS actions render in order',()=>{
    const {classes,node,logs}=simulate(true,false);
    assert.deepEqual([...classes],['new','selected']);
    assert.deepEqual(node.style,{fontSize:'18px',textAlign:'center',fontWeight:'700'});
    assert.equal(node.textContent,'বাংলা');
    assert.deepEqual(logs,['ready']);
});
test('JS skips unmatched screen, protected nodes and nested text',()=>{
    assert.deepEqual(simulate(false,false).logs,[]);
    assert.deepEqual(simulate(true,true).node.style,{});
    assert.equal(simulate(true,false,1).node.textContent,undefined); assert.match(simulate(true,false,1).logs[0],/nested content/);
});

