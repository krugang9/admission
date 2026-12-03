export function scriptReports(ui){
 const {api,el,box,table,btn,field,grid,downloadFile}=ui;
 const thaiDate=value=>new Date(value+'T00:00:00+07:00').toLocaleDateString('th-TH');
 async function daily(p){
  const s=box('สรุปยอดรายวัน'),data=await api('/admin/script/daily');p.append(s);
  const sum=key=>data.reduce((n,row)=>n+Number(row[key]),0),g=grid();
  for(const [label,key] of [['ม.1','m1'],['ม.4','m4'],['รวมทั้งหมด','total']]){const card=el('div','',{class:'kpi'});card.append(el('h3',label),el('strong',sum(key).toLocaleString('th-TH')),el('small','คน'));g.append(card)}
  s.append(g);table(s,data.map(row=>({...row,day:thaiDate(row.day)})),[['day','วันที่สมัคร'],['m1','ม.1'],['m4','ม.4'],['total','รวม']]);
 }
 async function raw(p){
  const s=box('ข้อมูลทั้งหมด · 49 คอลัมน์ตาม Google Apps Script'),controls=el('form'),list=el('div'),pager=el('div','',{class:'actions'});p.append(s);s.append(el('p','ข้อมูลส่วนบุคคลสำหรับเจ้าหน้าที่เท่านั้น เลื่อนตารางแนวนอนเพื่อดูทุกช่อง',{class:'admission-help'}));
  const query=field(controls,'q','เลขสมัคร / ชื่อ / นามสกุล'),search=el('button','ค้นหา',{type:'submit'});controls.append(search);s.append(controls,btn('ดาวน์โหลด CSV ครบ 49 คอลัมน์',()=>downloadFile('/admin/script/raw.csv'),true),list,pager);let page=1;
  async function load(){const d=await api('/admin/script/raw?'+new URLSearchParams({page,limit:25,q:query.value.trim()}));list.replaceChildren();const items=d.rows.map(row=>Object.fromEntries(row.map((value,i)=>[String(i),value])));table(list,items,d.headers.map((name,i)=>[String(i),name]));const prev=btn('ก่อนหน้า',async()=>{page--;await load()},true),next=btn('ถัดไป',async()=>{page++;await load()},true);prev.disabled=page<=1;next.disabled=page*d.limit>=d.total;pager.replaceChildren(el('span','ทั้งหมด '+d.total+' รายการ · หน้า '+page),prev,next)}
  controls.onsubmit=async event=>{event.preventDefault();search.disabled=true;try{page=1;await load()}catch(e){list.replaceChildren(el('p',e.message,{class:'notice error'}))}finally{search.disabled=false}};await load();
 }
 async function catalog(p){
  const s=box('แผนรับสมัครจาก Google Apps Script V12.1'),preview=await api('/superadmin/script/catalog');p.append(s);
  s.append(el('p','อ้างอิง setting!G:I จากชีตที่ให้มา เพิ่มเฉพาะแผนที่ยังไม่มี โดยรักษาแผนเดิมและข้อมูลผู้สมัคร',{class:'admission-help'}));
  table(s,preview.items.map(row=>({...row,round_type:{SPECIAL:'ห้องเรียนพิเศษ',GENERAL:'ห้องเรียนทั่วไป',OLD_M3:'ม.3 เดิม'}[row.round_type],result:row.exists?'มีอยู่แล้ว':'รอเพิ่ม'})),[['round_type','รอบ'],['grade','ชั้น'],['name','แผน'],['result','สถานะ']]);
  const apply=btn('เพิ่มแผนที่ขาด '+preview.missing+' รายการ',async()=>{if(!confirm('เพิ่มเฉพาะแผนที่ขาดจากรายการตัวอย่างนี้หรือไม่?'))return;const result=await api('/superadmin/script/catalog','POST',{});p.replaceChildren();await catalog(p);p.prepend(el('p','เพิ่มแผนเรียบร้อย '+result.added+' รายการ',{class:'notice success'}))});apply.disabled=!preview.missing;s.append(apply);
 }
 async function password(p){
  const s=box('เปลี่ยนรหัสผ่านบัญชีของฉัน'),f=el('form');p.append(s);s.append(f);
  field(f,'current_password','รหัสผ่านปัจจุบัน',{type:'password',required:true});
  const next=field(f,'new_password','รหัสผ่านใหม่อย่างน้อย 6 ตัวอักษร',{type:'password',required:true});next.minLength=6;
  const confirm=field(f,'confirm_password','ยืนยันรหัสผ่านใหม่',{type:'password',required:true});
  const save=el('button','บันทึกรหัสผ่านใหม่',{type:'submit'}),feedback=el('p','',{role:'status'});f.append(save,feedback);
  f.onsubmit=async event=>{event.preventDefault();save.disabled=true;try{if(next.value!==confirm.value)throw Error('ยืนยันรหัสผ่านไม่ตรงกัน');await api('/auth/change-password','POST',{current_password:f.elements.current_password.value,new_password:next.value});await api('/auth/logout','POST',{});location.reload()}catch(error){feedback.className='notice error';feedback.textContent=error.message}finally{save.disabled=false}};
 }
 return {daily,raw,catalog,password};
}
