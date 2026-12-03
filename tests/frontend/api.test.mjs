import test from 'node:test';
import assert from 'node:assert/strict';
import {api,appUrl,validCitizenId} from '../../resources/js/lib.js';

test('citizen validation preserves checksum and leading digits',()=>{
  assert.ok(validCitizenId('1234567890121'));assert.ok(validCitizenId('3420900985501'));
  for(const value of ['0000000000000','1111111111111','1234567890122','123','342090098550a'])assert.equal(validCitizenId(value),false,value);
});
test('API uses the deployment base path and Laravel CSRF token',async()=>{
  const previousDocument=globalThis.document,previousFetch=globalThis.fetch;
  globalThis.document={querySelector:selector=>({content:selector.includes('app-base')?'/admission':'csrf-for-current-session'})};
  let captured;
  globalThis.fetch=async(url,options)=>{captured={url,...options};return {ok:true,status:201,json:async()=>({success:true,data:{admission_code:'7010001'}})};};
  try{
    assert.equal(appUrl('/search'),'/admission/search');
    const result=await api('/applications','POST',{name:'ทดสอบ'});
    assert.equal(result.admission_code,'7010001');assert.equal(captured.url,'/admission/api/v1/applications');
    assert.equal(captured.headers['X-CSRF-TOKEN'],'csrf-for-current-session');assert.equal(captured.credentials,'same-origin');
    assert.equal(JSON.parse(captured.body).name,'ทดสอบ');
  }finally{globalThis.document=previousDocument;globalThis.fetch=previousFetch;}
});
test('database failure references reach the form without reporting success',async()=>{
  const previousDocument=globalThis.document,previousFetch=globalThis.fetch;
  globalThis.document={querySelector:()=>null};
  globalThis.fetch=async()=>({ok:false,status:500,json:async()=>({success:false,error:{code:'DATABASE_ERROR',message:'บันทึกไม่สำเร็จ reference-123'}})});
  try{await assert.rejects(api('/applications','POST',{}),/reference-123/);}finally{globalThis.document=previousDocument;globalThis.fetch=previousFetch;}
});
