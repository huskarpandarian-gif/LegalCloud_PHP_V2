import {flushSync} from 'react-dom';
let page={markup:'',version:0};
const listeners=new Set();
export function currentPage(){return page;}
export function subscribe(fn){listeners.add(fn);return ()=>listeners.delete(fn);}
export function showPage(markup){
 flushSync(()=>{
  page={markup,version:page.version+1};
  for(const fn of listeners)fn();
 });
}
