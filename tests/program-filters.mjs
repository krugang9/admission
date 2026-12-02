import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const source=readFileSync(new URL('../public/assets/app.js',import.meta.url),'utf8');
const controls=new Map();let shown=[];
const node=()=>({children:[],value:'',append(...items){this.children.push(...items)},replaceChildren(...items){this.children=items}});
const datasets={
  '/superadmin/rounds':[{id:1,year_id:1,type:'SPECIAL'},{id:2,year_id:1,type:'GENERAL'},{id:3,year_id:2,type:'OLD_M3'}],
  '/superadmin/years':[{id:1,year_be:2570},{id:2,year_be:2571}],
  '/superadmin/programs':[{id:1,round_id:1,grade:1,active:1},{id:2,round_id:1,grade:4,active:1},{id:3,round_id:2,grade:1,active:0},{id:4,round_id:3,grade:4,active:1}]
};
const context=vm.createContext({
  api:async path=>datasets[path],rounds:{SPECIAL:'พิเศษ',GENERAL:'ทั่วไป',OLD_M3:'ม.3 เดิม'},
  box:node,grid:node,el:(_,text,attrs={})=>Object.assign(node(),{textContent:text,...attrs}),
  field(parent,key,label,opts={}){const result=Object.assign(node(),{value:opts.value||String(opts.options?.[0][0]||'')});parent.append(result);controls.set(key,result);return result},
  form:()=>[node(),()=>{}],btn:(label,click)=>({label,click}),table:(_,items)=>{shown=items}
});
vm.runInContext(source.slice(source.indexOf('async function programSettings('),source.indexOf('async function templates('))+';globalThis.renderPrograms=programSettings;',context);
await context.renderPrograms(node());
assert.equal(shown.length,4);
assert.match(shown[0].round_label,/2570/);
const type=controls.get('program_type_filter'),round=controls.get('program_round_filter'),grade=controls.get('program_grade_filter');
type.value='SPECIAL';type.onchange();assert.equal(shown.length,2);
grade.value='4';grade.onchange();assert.equal(shown.length,1);assert.equal(shown[0].id,2);
grade.value='';type.value='';type.onchange();round.value='2';round.onchange();assert.equal(shown.length,1);assert.equal(shown[0].id,3);
type.value='OLD_M3';type.onchange();assert.equal(round.value,'');assert.equal(shown.length,1);assert.equal(shown[0].id,4);
grade.value='1';grade.onchange();assert.equal(shown.length,0);
await context.renderPrograms(node(),{type:'SPECIAL',round:'1',grade:'4'});assert.equal(shown.length,1);assert.equal(shown[0].id,2);
console.log('PASS program filters: type, round, grade, combined, empty results, retained selection, year labels');
