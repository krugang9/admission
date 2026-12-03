export function appUrl(path=''){
    const base=document.querySelector('meta[name="app-base"]')?.content||'';
    return base.replace(/\/$/,'')+'/'+path.replace(/^\/+/, '');
}
export function validCitizenId(value){
    if(!/^[0-9]{13}$/.test(value)||value==='0000000000000')return false;
    let sum=0;for(let i=0;i<12;i++)sum+=Number(value[i])*(13-i);
    return (11-sum%11)%10===Number(value[12]);
}
export async function api(path,method='GET',data,options={}){
    const headers={'Accept':'application/json','X-Requested-With':'XMLHttpRequest',...options.headers};
    const token=document.querySelector('meta[name="csrf-token"]')?.content;
    if(token)headers['X-CSRF-TOKEN']=token;
    let body;if(data instanceof FormData)body=data;else if(data!==undefined){headers['Content-Type']='application/json';body=JSON.stringify(data);}
    const response=await fetch(appUrl('/api/v1'+path),{method,headers,body,credentials:'same-origin',signal:options.signal});
    let result;try{result=await response.json();}catch{throw Error('เซิร์ฟเวอร์ตอบกลับผิดรูปแบบ (HTTP '+response.status+')');}
    if(!response.ok||!result.success)throw Error(result.error?.message||result.error?.code||'ไม่สามารถทำรายการได้');
    return result.data;
}
