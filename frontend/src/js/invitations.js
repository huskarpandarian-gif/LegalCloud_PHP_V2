import {request} from './api';
import {apiBase,roleLabel,writeSession,readSession,state,canManageUsers} from './store';
import {escapeHtml as esc} from './format';
import {signInWithGoogle} from '../lib/firebase';

function modal(title,markup){
    const box=document.createElement('dialog');
    box.className='modal';
    box.innerHTML=`<div class="modal-close-row"><button type="button" class="icon-button" aria-label="Cerrar">×</button></div>
        <div class="modal-eyebrow">LegalCloud</div><h2>${title}</h2>${markup}<p role="alert"></p>`;
    box.querySelector('button').onclick=()=>box.close();
    box.onclose=()=>box.remove();
    document.body.append(box);
    box.showModal();
    return box;
}

const path='/auth/invitations';
function send(endpoint,data={}){
    return request(endpoint,{method:'POST',body:JSON.stringify(data)});
}

export async function listInvitations(){
    const panel=document.querySelector('#page-content [data-invite-panel]');
    const button=document.querySelector('#page-content [data-invite-new]');
    const token=readSession()?.accessToken;
    const active=()=>panel?.isConnected && state.view==='users' && canManageUsers()
        && token && readSession()?.accessToken===token;
    if(!button || !active())return;
    const states={pending:['Pendiente','processing'],accepted:['Aceptada','open'],cancelled:['Cancelada','closed'],expired:['Vencida','failed'],failed:['Envío fallido','failed'],sending:['Sin confirmar','processing']};
    panel.innerHTML=`<header style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:16px 18px">
        <h2 style="margin:0 auto 0 0;font-size:17px">Invitaciones</h2>
        <select class="filter-select" aria-label="Estado de invitación"><option value="all">Todos los estados</option>
        ${Object.entries(states).map(([id,[name]])=>`<option value="${id}">${name}</option>`).join('')}</select>
        <button class="button button-quiet" data-refresh>Actualizar</button></header>
        <div class="table-wrap"></div>
        <footer style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:12px 18px">
        <span role="status" style="margin-right:auto"></span><small></small>
        <button class="button button-quiet" data-prev>Anterior</button>
        <button class="button button-quiet" data-next>Siguiente</button></footer>`;
    const info=panel.querySelector('[role=status]'),filter=panel.querySelector('select');
    const prev=panel.querySelector('[data-prev]'),next=panel.querySelector('[data-next]');
    let current=1,seq=0;
    const date=value=>new Date(value).toLocaleString('es-PE',{dateStyle:'short',timeStyle:'short'});
    function row(i){
        const [label,tone]=states[i.state];
        const finished=['accepted','cancelled'].includes(i.state);
        return `<tr><td><span class="file-copy"><strong>${esc(i.email)}</strong><small>${i.attempts} ${i.attempts===1?'intento':'intentos'} · ${date(i.sent_at)}</small></span></td>
            <td>${esc(roleLabel[i.role])}</td><td><span class="status-pill ${tone}">${label}</span></td>
            <td>${date(i.resolved_at||i.expires_at)}</td>
            <td>${finished?'—':`<button class="button button-quiet" data-resend="${esc(i.id)}">Reenviar</button>
            <button class="button button-quiet" style="color:var(--danger)" data-cancel="${esc(i.id)}">Cancelar</button>`}</td></tr>`;
    }
    async function refresh(){
        if(!active())return;
        const ticket=++seq;
        try{
            const {items,total,page}=await request(path+'?state='+filter.value+'&page='+current,{cache:'no-store'});
            if(ticket!==seq || !active())return;
            current=page;
            panel.querySelector('.table-wrap').innerHTML=items.length?`<table class="data-table"><thead><tr><th>Correo y último intento</th><th>Rol</th><th>Estado</th><th>Vence o finalizó</th><th>Acciones</th></tr></thead><tbody>${items.map(row).join('')}</tbody></table>`:'<p style="padding:0 18px">No hay invitaciones para mostrar.</p>';
            panel.querySelector('footer small').textContent=total?((page-1)*10+1)+'–'+Math.min(page*10,total)+' de '+total:'';
            prev.hidden=next.hidden=total<=10;
            prev.disabled=page===1;
            next.disabled=page*10>=total;
         }catch(e){
            if(active() && ticket===seq){
                panel.querySelector('.table-wrap').replaceChildren();
                panel.querySelector('footer small').textContent='';
                info.textContent=e.message;
            }
        }
    }
    filter.onchange=()=>{current=1;info.textContent='';refresh();};
    prev.onclick=()=>{current--;refresh();};
    next.onclick=()=>{current++;refresh();};
    panel.querySelector('[data-refresh]').onclick=()=>{info.textContent='';refresh();};
    panel.onclick=async e=>{
        const b=e.target.closest('[data-resend],[data-cancel]');
        if(!b || !active())return;
        const {cancel,resend}=b.dataset;
        if(cancel && !confirm('¿Cancelar esta invitación e invalidar su enlace?'))return;
        b.disabled=true;
        try{
            await send(path+'/'+(cancel||resend)+'/'+(cancel?'cancel':'resend'));
            info.textContent=cancel?'Invitación cancelada.':'Invitación reenviada. El enlace anterior dejó de funcionar.';
        }catch(err){info.textContent=err.message;}
        finally{b.disabled=false;await refresh();}
    };
    button.onclick=()=>{
        if(!active())return;
        const box=modal('Invitar usuario',`<p class="modal-description">Enviaremos un enlace válido por 48 horas. La persona podrá usar su cuenta de LegalCloud o crear una con el correo invitado.</p>
        <form class="form-stack"><label>Correo electrónico<input type="email" name="email" required maxlength="254"></label>
        <label>Rol<select name="role"><option value="consultant">Usuario consultor</option><option value="analyst">Especialista / analista</option><option value="records_manager">Responsable documental</option><option value="administrator">Administrador</option></select></label>
        <div class="form-actions"><button class="button button-primary">Enviar invitación</button></div></form>`);
        box.dataset.inviteForm='';
        box.querySelector('form').onsubmit=async e=>{
            e.preventDefault();e.stopPropagation();
            if(!active()){box.close();return;}
            const b=e.currentTarget.querySelector('button');
            b.disabled=true;
            try{
                await send(path,Object.fromEntries(new FormData(e.currentTarget)));
                filter.value='all';current=1;box.close();info.textContent='Invitación enviada.';
            }catch(err){box.querySelector('p[role=alert]').textContent=err.message;}
            finally{b.disabled=false;await refresh();}
        };
    };
    await refresh();
}

async function post(path,body){
    const r=await fetch(apiBase+path,{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json'},body:JSON.stringify(body)});
    const result=await r.json().catch(()=>({}));
    if(!r.ok)throw new Error(result.message||'No se pudo completar la solicitud.');
    return result;
}

export async function googleSession(body){
    return chooseCompany(await post('/auth/google',body),'/auth/google',body);
}

export async function chooseCompany(session,path,body,submit=post){
    if(!session.profiles)return session;
    const profileId=await new Promise(resolve=>{
        const box=modal('Elige una empresa','<p class="modal-description">Accede con el rol asignado en cada equipo.</p><div class="form-stack"></div>');
        box.addEventListener('close',()=>resolve(null));
        for(const profile of session.profiles){
            const b=document.createElement('button');
            b.className='button button-quiet';
            b.textContent=profile.company+' · '+roleLabel[profile.role];
            b.onclick=()=>{resolve(profile.id);box.close();};
            box.querySelector('.form-stack').append(b);
        }
    });
    return profileId?submit(path,{...body,profileId}):null;
}

function enter(session){
    writeSession({accessToken:session.accessToken,user:{...session.user,home:session.home},organization:session.organization});
    location.replace('/dashboard');
}

const passwordField=(name,label,kind='current-password')=>
    '<label>'+label+'<input type="password" required minlength="12" autocomplete="'+kind+'" name="'+name+'"></label>';

function newFields(name){
    return passwordField(name,'Nueva contraseña personal (mínimo 12 caracteres)','new-password')
        +passwordField('confirm','Repite la nueva contraseña','new-password');
}

function actionForm(box,fields,label,callback){
    const form=document.createElement('form');
    form.className='form-stack';
    form.innerHTML=fields+'<button type="submit" class="button button-primary">'+esc(label)+'</button>';
    box.querySelector('[role=alert]').before(form);
    form.onsubmit=async event=>{
        event.preventDefault();
        const data=Object.fromEntries(new FormData(form));
        const alert=box.querySelector('[role=alert]');
        alert.textContent='';
        if(data.confirm && data.confirm!==(data.newPassword||data.password)){
            alert.textContent='Las contraseñas nuevas no coinciden.';
            return;
        }
        delete data.confirm;
        const button=form.querySelector('button');
        button.disabled=true;
        try{await callback(data);}
        catch(e){alert.textContent=e.message;}
        finally{button.disabled=false;}
    };
    return form;
}

function recover(key,verify=false){
    const box=modal(verify?'Verifica tu correo':key?'Recuperar acceso':'¿Olvidaste tu contraseña?',key?
        '<p>Se cerrarán las sesiones de todas tus empresas.</p>':
        '<p>Usa el correo verificado de tu cuenta de LegalCloud.</p>');
    actionForm(box,key?(verify?passwordField('currentPassword','Contraseña actual de LegalCloud'):'')+newFields('password'):'<label>Correo electrónico<input type="email" name="email" required></label>',
        key?'Guardar contraseña':'Enviar enlace',async data=>{
            await post(key?'/auth/reset':'/auth/forgot',{...data,key});
            box.querySelector('form').remove();
            box.querySelector('p').textContent=key?'Contraseña actualizada. Vuelve a iniciar sesión.':
                'Si el correo está verificado y tiene contraseña, recibirás un enlace válido durante 20 minutos. Si usas Google, continúa con Google.';
            if(key)box.addEventListener('close',()=>{sessionStorage.removeItem('legalcloud.session');location.replace('/');});
        });
}

function googleButton(form){
    const btn=form.querySelector('button[type=submit]');
    btn.className='button button-google';
    const icon=document.querySelector('[data-google-login] svg');
    if(icon)btn.prepend(icon.cloneNode(true));
}
function paintSecurity(panel,status){
    const button=panel.querySelector('button');
    const hint=panel.querySelector('p');
    const slot=panel.querySelector('[data-password-slot]');
    button.textContent=status.password?'Gestionar Google y métodos de acceso':'Crear contraseña';
    hint.textContent=!status.password?'Accedes con Google. Puedes crear una contraseña personal confirmando tu identidad con Google.':
        status.google?'Google y contraseña activos.':'También puedes vincular Google para acceder con tu misma cuenta.';
    if(!status.password)slot.replaceChildren();
    else if(!slot.firstElementChild)slot.append(panel.querySelector('template').content.cloneNode(true));
}

export async function loadSecurity(){
    const panel=document.querySelector('[data-security-panel]');
    if(!panel)return;
    try{
        const status=await send('/auth/security');
        if(panel.isConnected)paintSecurity(panel,status);
    }catch{
        panel.querySelector('p').textContent='No se pudieron consultar tus métodos. Vuelve a abrir Seguridad.';
    }
}

async function accountSecurity(message=''){
    const box=modal('Seguridad','<p>Consultando métodos de acceso…</p>');
    try{
        const status=await send('/auth/security');
        const panel=document.querySelector('[data-security-panel]');
        if(panel)paintSecurity(panel,status);
        const summary=box.querySelector('p');
        summary.className='modal-description';
        summary.textContent='Google '+(status.google?'vinculado':'sin vincular')+' · Contraseña '+(status.password?'activa':'sin configurar');
        if(message){
            const feedback=document.createElement('p');
            feedback.setAttribute('role','status');
            feedback.textContent=message;
            summary.before(feedback);
        }
        if(status.rotate)summary.append(' · Por seguridad, sustituye tu contraseña temporal o anterior al verificar tu identidad.');
        const current=passwordField('password','Contraseña actual de LegalCloud');
        const list=document.createElement('details');
        list.innerHTML='<summary>Sesiones activas ('+status.sessions.length+')</summary>';
        for(const session of status.sessions){
            const row=document.createElement('p');
            row.textContent=session.company+' · '+new Date(session.created_at).toLocaleString()+(session.current_session?' · Actual':'');
            list.append(row);
        }
        const close=document.createElement('button');
        close.className='button button-quiet';close.textContent='Cerrar las otras sesiones';
        close.onclick=async()=>{
            try{await send('/auth/security',{closeOthers:true});box.close();await accountSecurity();}
            catch(e){box.querySelector('[role=alert]').textContent=e.message;}
        };
        list.append(close);box.append(list);
        if(status.verified && !status.google){
            const details=document.createElement('details');
            details.innerHTML='<summary>Cambiar el correo de todas mis empresas</summary>';
            box.append(details);
            actionForm(box,'<label>Nuevo correo<input name="email" type="email" required></label>'+current,'Enviar confirmación',async data=>{
                await send('/auth/security',{...data,changeEmail:true});
                box.querySelector('[role=alert]').textContent='Abre el enlace que enviamos a tu nueva dirección.';
            });
            details.append(box.querySelector('form'));
        }
        if(status.google && status.password){
            const details=document.createElement('details');
            details.innerHTML='<summary>Desvincular Google</summary><p>Seguirás entrando con tu contraseña de LegalCloud. Se cerrarán las otras sesiones.</p>';
            const form=actionForm(box,current,'Confirmar desvinculación',async data=>{
                await send('/auth/security',{...data,unlink:true});
                box.close();await accountSecurity('Google se desvinculó correctamente.');
            });
            details.append(form);
            list.before(details);
        }else{
            const form=actionForm(box,status.google?newFields('password'):current+(status.rotate?newFields('newPassword'):''),
                status.google?'Confirmar con Google y crear contraseña':'Vincular Google',async data=>{
                    const {user}=await signInWithGoogle();
                    const idToken=await user.getIdToken(true);
                    await send('/auth/google',{...data,idToken,accountAction:status.google?'set':'link'});
                    box.close();await accountSecurity(status.google?'Contraseña creada. Puedes entrar con Google o con tu contraseña.':'Google vinculado. Puedes usar ambos métodos de acceso.');
                });
            googleButton(form);
            if(!status.verified){
                const verify=document.createElement('button');
                verify.type='button';
                verify.className='button button-quiet';
                verify.textContent='Verificar por correo sin Google';
                verify.onclick=async()=>{
                    const field=form.elements.namedItem('password');
                    if(!field.reportValidity())return;
                    verify.disabled=true;
                    const alert=box.querySelector('[role=alert]');
                    try{
                        await send('/auth/security',{password:field.value,verifyMail:true});
                        form.reset();
                        alert.textContent='Revisa tu correo. El enlace de verificación vence en 20 minutos.';
                    }catch(e){alert.textContent=e.message;}
                    finally{verify.disabled=false;}
                };
                form.querySelector('label').after(verify);
                if(status.rotate){
                    const help=document.createElement('p');
                    help.textContent='Para vincular Google ahora, elige tu nueva contraseña.';
                    verify.after(help);
                }
            }
        }
    }catch(e){box.querySelector('[role=alert]').textContent=e.message;}
}

document.addEventListener('click',async event=>{
    if(event.target.closest('[data-forgot]'))recover();
    if(event.target.closest('[data-account-security]'))accountSecurity();
    if(event.target.closest('[data-switch-company]') && readSession()?.accessToken){
        try{
            const path='/auth/switch';
            const session=await chooseCompany(await send(path),path,{},send);
            if(session)enter(session);
        }catch(e){modal('Cambiar de empresa','<p>'+esc(e.message)+'</p>');}
    }
});

export async function invitationBoot(){
    const welcome=sessionStorage.getItem('lc.welcome');
    if(welcome){
        sessionStorage.removeItem('lc.welcome');
        const session=readSession();
        if(session?.accessToken && welcome===JSON.stringify(session.user.id) && !location.hash){
            const box=modal('¡Bienvenido a LegalCloud!',`
                <p class="modal-description">Ya formas parte de ${esc(session.organization?.name || 'tu equipo')}.
                Puedes iniciar sesión con tu correo y contraseña. Si prefieres, vincula Google ahora o más tarde desde Configuración → Seguridad.</p>
                <div class="form-stack">
                    <button class="button button-primary" data-link>Vincular Google</button>
                    <button class="button button-quiet" data-later>Más tarde</button>
                </div>`);
            box.querySelector('[data-link]').onclick=()=>{box.close();accountSecurity();};
            box.querySelector('[data-later]').onclick=()=>box.close();
        }
    }
    const params=new URLSearchParams(location.hash.slice(1));
    if(params.has('confirmarcorreo')){
        const key=params.get('confirmarcorreo');
        history.replaceState(null,'',location.pathname);
        const box=modal('Verifica tu correo','<p>Confirma la contraseña que elegiste al registrarte. Se cerrarán las sesiones de todas tus empresas.</p>');
        actionForm(box,passwordField('currentPassword','Contraseña actual de LegalCloud'),'Verificar correo',async data=>{
            await post('/auth/reset',{key,...data,confirmOnly:true});
            box.querySelector('form').remove();
            box.querySelector('p').textContent='Correo verificado. Inicia sesión con tu misma contraseña.';
            box.addEventListener('close',()=>{sessionStorage.removeItem('legalcloud.session');location.replace('/');});
        });
        return;
    }
    if(params.has('cambiarcorreo')){
        const key=params.get('cambiarcorreo');
        history.replaceState(null,'',location.pathname);
        const box=modal('Confirmar correo','<p>Tu dirección cambiará en todas tus empresas. Se cerrarán las sesiones.</p>');
        actionForm(box,passwordField('currentPassword','Contraseña actual de LegalCloud'),'Confirmar cambio',async data=>{
            await post('/auth/reset',{key,...data});
            sessionStorage.removeItem('legalcloud.session');
            location.replace('/');
        });
        return;
    }
    if(params.has('verificar')){
        const key=params.get('verificar');
        history.replaceState(null,'',location.pathname);
        return recover(key,true);
    }
    if(params.has('recuperar')){
        const key=params.get('recuperar');
        history.replaceState(null,'',location.pathname);
        return recover(key);
    }
    const invitation=params.get('invitacion');
    if(!invitation)return;
    const box=modal('Invitación al equipo','<p class="modal-description">Comprobando el enlace…</p>');
    const p=box.querySelector('.modal-description');
    box.addEventListener('close',()=>history.replaceState(null,'',location.pathname));
    try{
        const data=await post('/auth/invitation',{invitation});
        p.textContent='Te invitan a '+data.company+' como '+roleLabel[data.role]+'. Correo invitado: '+data.email+'.';
        if(data.mode!=='new' && data.google){
            const google=actionForm(box,'','Aceptar con Google',async()=>{
                const {user}=await signInWithGoogle();
                enter(await googleSession({invitation,idToken:await user.getIdToken(true)}));
            });
            googleButton(google);
            if(data.mode!=='google')google.insertAdjacentHTML('afterend','<div class="auth-divider" style="margin-block:14px">o</div>');
        }
        if(data.mode!=='google'){
            const create=data.mode==='new';
            const fields=create?'<label>Nombre<input name="name" minlength="2" maxlength="150" required></label>'+newFields('password'):
                passwordField('password','Contraseña actual de LegalCloud')+(data.rotate?
                '<p>Primer acceso verificado. Elige una clave personal distinta. Se cerrarán las demás sesiones.</p>'+newFields('newPassword'):'');
            actionForm(box,fields,create?'Crear cuenta y aceptar':'Iniciar sesión y aceptar',async values=>{
                const session=await post('/auth/join',{...values,invitation,create});
                if(create)sessionStorage.setItem('lc.welcome',JSON.stringify(session.user.id));
                enter(session);
            });
            if(!create && !data.rotate){
                const forgot=document.createElement('button');
                forgot.className='auth-text-link';forgot.textContent='¿Olvidaste tu contraseña?';
                forgot.onclick=()=>recover();box.append(forgot);
            }
        }
    }catch(e){p.textContent=e.message;}
}
