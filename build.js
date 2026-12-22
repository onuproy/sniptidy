const fs=require('node:fs'), es=require('esbuild');
for(const [out,inputs] of Object.entries({'editor.js':['admin','review','autosave'],'controls.js':['controls'],'admin.css':['admin'],'review.css':['review'],'organize.js':['organize'],'stop.js':['stop']})){
 const lang=out.split('.')[1];
 const input=inputs.map(n=>fs.readFileSync('assets/'+n+'.'+lang,'utf8')).join(lang==='js'?'\n;\n':'\n');
 fs.writeFileSync('assets/'+out.replace('.', '.min.'),es.transformSync(input,{loader:lang,minify:true,target:'es2020'}).code);
}
