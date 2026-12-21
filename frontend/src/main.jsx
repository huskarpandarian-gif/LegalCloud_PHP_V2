import React,{createElement,useLayoutEffect} from 'react';
import {createRoot} from 'react-dom/client';
import {useSyncExternalStore} from 'react';
import {subscribe,currentPage} from './pages.js';
import layout from './layout.html?raw';

const template=document.createElement('template');
template.innerHTML=layout;
const props={class:'className',for:'htmlFor',tabindex:'tabIndex',maxlength:'maxLength',minlength:'minLength',readonly:'readOnly',autocomplete:'autoComplete',autofocus:'autoFocus',inputmode:'inputMode',spellcheck:'spellCheck',srcset:'srcSet',colspan:'colSpan',value:'defaultValue',checked:'defaultChecked',viewbox:'viewBox'};
const flags=new Set(['required','disabled','multiple','hidden','open','readonly','autofocus','checked','novalidate','controls']);
function WorkspacePage(){
 const {markup,version}=useSyncExternalStore(subscribe,currentPage);
 const page=document.createElement('template');
 page.innerHTML=markup;
 return <React.Fragment key={version}>{Array.from(page.content.childNodes,renderNode)}</React.Fragment>;
}
function renderNode(node,key){
 if(node.nodeType===3)return node.textContent;
 if(node.nodeType!==1)return null;
 const tag=node.localName;
 const attrs={key};
 for(const {name,value} of node.attributes){
  if(name==='style'){
   attrs.style=Object.fromEntries([...node.style].map(k=>[k.startsWith('--')?k:k.replace(/-([a-z])/g,(_,s)=>s.toUpperCase()),node.style.getPropertyValue(k)]));
  }else if(name==='value'&&tag!=='input')attrs.value=value;
  else if(name!=='selected')attrs[props[name]||name]=flags.has(name)?true:value;
 }
 if(attrs.id==='page-content')return <section key={key} className={attrs.className} id={attrs.id} aria-live="polite"><WorkspacePage/></section>;
 if(tag==='textarea')return createElement(tag,{...attrs,defaultValue:node.value});
 if(tag==='select'&&node.querySelector('option[selected]'))attrs.defaultValue=node.value;
 if(tag==='svg'){attrs.dangerouslySetInnerHTML={__html:node.innerHTML};return createElement(tag,attrs);}
 return createElement(tag,attrs,...Array.from(node.childNodes,renderNode));
}
function LegalCloud(){
 useLayoutEffect(()=>{document.body.inert=true; import('./js/app.js').then(()=>{document.body.inert=false;});},[]);
 return <>{Array.from(template.content.childNodes,renderNode)}</>;
}
const path=location.pathname.split('/')[1];
document.documentElement.dataset.initialView=({expedientes:'cases',documentos:'documents',categorias:'categories',busqueda:'search',asistente:'assistant',usuarios:'users',notificaciones:'notifications',auditoria:'audit',ocr:'ocr',settings:'settings'})[path]||'dashboard';
document.documentElement.dataset.initialSettingsSection=location.pathname.split('/')[2]||'profile';
createRoot(document.body).render(<LegalCloud/>);
