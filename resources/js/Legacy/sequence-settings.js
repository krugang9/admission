export async function renderSequenceSettings(parent,state,{api,el,box,btn,field,rounds},success='') {
  const section=box('ตั้งค่าเลขสมัคร');section.classList.add('sequence-settings');
  const sequences=await api('/superadmin/sequences');
  section.append(el('p','ตั้งรหัสนำหน้าและรีเซ็ตเลขเริ่มต้นแยกตามรอบของปีการศึกษาปัจจุบัน',{class:'admission-help'}));
  if(success)section.append(el('p',success,{class:'notice success',role:'status'}));
  for(const round of state.rounds){
    const sequence=sequences.find(s=>String(s.round_id)===String(round.id)&&+s.active);
    const card=el('div','',{class:'sequence-card'});card.append(el('h3',rounds[round.type]||round.type));
    section.append(card);
    if(!sequence){card.append(el('p','ไม่พบการตั้งค่าลำดับเลข',{class:'notice error'}));continue;}
    const locked=+sequence.last_number>0||sequence.has_applications;
    const prefixForm=el('form','',{class:'sequence-prefix-form'});
    const prefix=field(prefixForm,'prefix','รหัสนำหน้า',{value:sequence.prefix,required:true,max:6,disabled:locked});
    prefix.inputMode='numeric';prefix.pattern='[0-9]{1,6}';
    const next=el('p','เลขว่างถัดไป: '+(sequence.next_code||'เลขเต็มแล้ว'),{class:'sequence-next'});
    prefixForm.append(next);
    if(locked)prefixForm.append(el('span','รหัสนำหน้าถูกล็อก เนื่องจากออกเลขหรือมีใบสมัครแล้ว',{class:'admission-help'}));
    else{
      const save=el('button','บันทึกรหัสนำหน้า',{type:'submit'});prefixForm.append(save);
      prefixForm.onsubmit=async event=>{
        event.preventDefault();save.disabled=true;
        try{await api('/superadmin/sequences/'+round.id,'PATCH',{prefix:prefix.value});await refresh('บันทึกรหัสนำหน้าเรียบร้อยแล้ว');}
        catch(error){showError(prefixForm,error.message);save.disabled=false;}
      };
    }
    card.append(prefixForm);
    const resetForm=el('form','',{class:'sequence-reset-form',id:'sequence-reset-'+round.id});resetForm.hidden=true;
    const toggle=btn('รีเซ็ตเลขเริ่มต้น',()=>{
      resetForm.hidden=!resetForm.hidden;toggle.setAttribute('aria-expanded',String(!resetForm.hidden));
      if(resetForm.hidden)password.value='';else start.focus();
    },true);
    toggle.setAttribute('aria-controls',resetForm.id);toggle.setAttribute('aria-expanded','false');
    toggle.classList.add('sequence-reset-toggle');card.append(toggle,resetForm);
    resetForm.append(el('h4','ยืนยันรีเซ็ตเลขเริ่มต้น'),el('p','ใบสมัครเดิมยังคงอยู่ เลขที่มีผู้ใช้อยู่จะถูกข้ามไปเลขว่างถัดไป โดยจะไม่เปลี่ยนเลขของผู้สมัครเดิม',{class:'sequence-reset-help'}));
    const inputs=el('div','',{class:'sequence-reset-inputs'});
    const start=field(inputs,'start_number','เริ่มนับจากลำดับ',{type:'number',value:1,required:true});start.min='1';start.max='9999';start.step='1';
    const password=field(inputs,'password','รหัสผ่าน Superadmin ของคุณ',{type:'password',required:true,max:255});password.autocomplete='current-password';
    const example=el('p','',{class:'sequence-reset-preview','aria-live':'polite'});
    function preview(){const number=+start.value;example.textContent=number>=1&&number<=9999&&Number.isInteger(number)?'เริ่มค้นหาเลขว่างตั้งแต่ '+sequence.prefix+String(number).padStart(4,'0')+(number===1?' · เลขว่างแรกตอนนี้: '+(sequence.first_available_code||'ไม่มีเลขว่าง'):''):'';}
    start.addEventListener('input',preview);preview();
    const feedback=el('p','',{class:'sequence-reset-error',role:'alert'});feedback.hidden=true;
    const actions=el('div','',{class:'sequence-reset-actions'});
    const submit=el('button','ยืนยันรีเซ็ตเลขเริ่มต้น',{type:'submit',class:'sequence-reset-submit'});
    const cancel=btn('ยกเลิก',()=>{resetForm.hidden=true;password.value='';toggle.setAttribute('aria-expanded','false');toggle.focus();},true);
    actions.append(cancel,submit);resetForm.append(inputs,example,feedback,actions);
    resetForm.onsubmit=async event=>{
      event.preventDefault();feedback.hidden=true;
      const payload={year_id:+sequence.year_id,prefix:sequence.prefix,last_number:+sequence.last_number,start_number:+start.value,password:password.value};
      const controls=[start,password,submit,cancel,toggle];controls.forEach(c=>c.disabled=true);
      try{
        const result=await api('/superadmin/sequences/'+round.id+'/reset','POST',payload);
        await refresh('รีเซ็ตเลขเริ่มต้นของรอบ'+(rounds[round.type]||round.type)+'แล้ว · เลขสมัครว่างถัดไป '+result.next_code);
      }catch(error){feedback.textContent=error.message;feedback.hidden=false;}
      finally{password.value='';controls.forEach(c=>c.disabled=false);}
    };
  }
  async function refresh(message){
    const target=el('div');await renderSequenceSettings(target,state,{api,el,box,btn,field,rounds},message);
    const replacement=target.firstElementChild;section.replaceWith(replacement);replacement.querySelector('[role=status]')?.scrollIntoView({behavior:'smooth',block:'center'});
  }
  function showError(form,message){form.querySelector('.sequence-reset-error')?.remove();form.append(el('p',message,{class:'sequence-reset-error',role:'alert'}));}
  parent.append(section);
}
