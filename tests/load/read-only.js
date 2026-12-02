import http from 'k6/http';
import { check, sleep } from 'k6';
export const options={stages:[{duration:'30s',target:50},{duration:'1m',target:200},{duration:'1m',target:500},{duration:'2m',target:2000},{duration:'30s',target:0}],thresholds:{http_req_failed:['rate<0.001'],http_req_duration:['p(95)<300']}};
export default function(){const base=__ENV.BASE_URL;if(!base)throw new Error('Set BASE_URL to staging only');const r=http.get(base.replace(/\/$/,'')+'/api/v1/config');check(r,{'200':x=>x.status===200,'JSON success':x=>{try{return x.json('success')===true}catch{return false}}});sleep(2+Math.random()*3);}
