<?php
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

const INV_ROLES = ['administrator'=>'Administrador','analyst'=>'Analista','consultant'=>'Consultor','records_manager'=>'Responsable documental'];

function inviteTransaction(callable $operation) {
    dbx()->beginTransaction();
    try {
        $result = $operation();
        dbx()->commit();
        return $result;
    } catch (Throwable $e) {
        dbx()->rollBack();
        throw $e;
    }
}

function inviteCompany($id) {
    return need(one("select * from organizations where id=? and status='active' for update", $id));
}

function checkSeat($company) {
    if ($company['plan']==='free') {
        abort_if(one("select count(*) n from users where organization_id=? and status='active'", $company['id'])['n']>=3,409,'La empresa alcanzó el límite de tres usuarios activos.');
    }
}

function inviteLink($key) {
    abort_unless(is_string($key) && preg_match('/^[a-f0-9]{64}$/D',$key),422);
    $hash=hash('sha256',$key);
    $i=one("select i.*,o.name company from organization_invitations i join organizations o on o.id=i.organization_id where i.token_hash=? and i.status='pending' and i.expires_at>clock_timestamp() and o.status='active'", $hash);
    abort_unless($i,410,'El enlace venció, fue cancelado o ya se utilizó. Pide un nuevo envío.');
    return $i;
}

function joinCompany($key,$email,$google,$name) {
    return inviteTransaction(function() use($key,$email,$google,$name) {
        global $org,$user;
        $initial=inviteLink($key);
        $org=$initial['organization_id'];
        $company=inviteCompany($org);
        $i=inviteLink($key);
        abort_unless($i['email']===$email,403,'Elige la cuenta de Google que recibió la invitación.');
        checkSeat($company);
        abort_if(one('select id from users where organization_id=? and (lower(email)=? or uid=?)',$org,$email,$google),409,'Ya hay una cuenta en esta empresa. Consulta al administrador.');
        $a=accountByMail($email,true);
        $pass=(string)request('password');
        if (!$a) {
            abort_if($google !== null,409,'Crea tu contraseña personal y vincula Google desde Seguridad.');
            abort_unless(request('create')===true,409,'Revisa el enlace y vuelve a intentarlo.');
            $a=createIdentity($email,$name,null,$pass);
        } elseif ($google) {
            abort_unless($a['google_uid']===$google,409,'Usa tu contraseña de LegalCloud o vincula Google en Seguridad.');
        } else {
            abort_unless(!request('create') && password_verify($pass,$a['password_hash']),403,'Verifica tu contraseña de LegalCloud.');
            confirmLocalOwner($a);
        }
        editrow('accounts',['verified_at'=>nowdb()],'id=?',$a['id']);
        $user=addMembership($a,$org,$i['role']);
        $ok=one("update organization_invitations set status='accepted',token_hash=null,accepted_by=?,resolved_at=now() where id=? and token_hash=? and status='pending' and expires_at>clock_timestamp() returning id",$user['id'],$i['id'],$i['token_hash']);
        abort_unless($ok,410);
        auditx('invitacion.aceptada','invitacion',$i['id'],$email);
        return $user;
    });
}

function sendInvitation($i,$company,$key,$reset=false) {
    $from=env('LC_GMAIL_USER');
    $password=str_replace(' ','',(string)env('LC_GMAIL_APP_PASSWORD'));
    $base=rtrim((string)env('LC_INVITE_URL','http://localhost:3000'),'/');
    if (!filter_var($from,FILTER_VALIDATE_EMAIL) || !$password ||
        !preg_match('~^https://[a-z0-9.-]+(:[0-9]+)?$|^http://(localhost|127\.0\.0\.1)(:[0-9]+)?$~iD',$base)) {
        throw new RuntimeException('Configuración de correo incompleta');
    }
    if ($reset==='change') {
        $message=(new Email())->from($from)->to($i['email'])->subject('Confirma tu nueva dirección en LegalCloud')
          ->text("Para cambiar tu correo en todas tus empresas, abre este enlace en 20 minutos y confirma tu contraseña. Si no lo pediste, ignora el mensaje.\n".$base.'/#cambiarcorreo='.$key);
    } elseif ($reset==='confirm') {
        $message=(new Email())->from($from)->to($i['email'])->subject('Confirma tu correo en LegalCloud')
            ->text("Confirma tu correo con tu contraseña actual de LegalCloud en los próximos 20 minutos. Si no creaste esta cuenta, ignora este mensaje.\n".$base.'/#confirmarcorreo='.$key);
    } elseif ($reset) {
        $message=(new Email())->from($from)->to($i['email'])->subject($reset==='verify'?'Verifica tu correo en LegalCloud':'Recupera tu acceso a LegalCloud')
          ->text("Elige una contraseña en los próximos 20 minutos. Si no lo pediste, ignora este mensaje.\n".$base.($reset==='verify'?'/#verificar=':'/#recuperar=').$key);
    } else {
    $url=$base.'/#invitacion='.$key;
    $role=INV_ROLES[$i['role']];
    $message=(new Email())->from($from)->to($i['email'])->subject('Invitación a LegalCloud')
        ->text("Se te invita a ".$company." como $role. Abre el enlace con la dirección invitada antes de 48 horas.\n$url\nSi desconoces la empresa, ignora este correo.")
        ->html('<div style="font:16px/1.6 Arial;color:#182943;max-width:540px;margin:auto;padding:24px"><b style="color:#1254cc">LegalCloud</b><h2>Invitación a un equipo</h2><p>Te invitan a <strong>'.e($company).'</strong> como '.e($role).'.</p><p>Usa tu cuenta de LegalCloud o crea una con la dirección invitada.</p><p style="margin:32px 0"><a style="padding:13px 22px;background:#1254cc;color:white;border-radius:24px;text-decoration:none" href="'.e($url).'">Revisar invitación</a></p><small>El enlace vence en 48 horas. Si desconoces la empresa, ignora este correo.</small></div>');
    }
    $smtp=new EsmtpTransport('smtp.gmail.com',465,true);
    $smtp->setUsername($from);
    $smtp->setPassword($password);
    $smtp->getStream()->setTimeout(10);
    $smtp->send($message);
}

function manageInvitations($method,$id,$action,$email,$role,$company,$actor) {
    permit('users.manage');
    abort_unless($actor['role']==='administrator',403);
    $org=$company['id'];
    if ($method==='GET' && !$id) {
        $filter=(string)request('state','all');
        abort_unless(in_array($filter,['all','pending','expired','failed','accepted','cancelled','sending'],true),422);
        $page=max(1,min(100000,(int)request('page',1)));
        $base="with history as (
            select id,email,role,expires_at,delivery,sent_at,resolved_at,attempts,
                case when status <> 'pending' then status
                     when expires_at <= now() then 'expired'
                     when delivery <> 'sent' then delivery
                     else 'pending' end state
            from organization_invitations where organization_id=? and invited_by=?
        ) ";
        $where=$filter==='all'?'':' where state=?';
        $args=[$org,$actor['id']];
        if ($filter!=='all') $args[]=$filter;
        $total=(int)one($base.'select count(*) n from history'.$where,...$args)['n'];
        $page=min($page,max(1,(int)ceil($total/10)));
        $items=rows($base.'select * from history'.$where.' order by coalesce(resolved_at,sent_at) desc,id limit 10 offset '.(($page-1)*10),...$args);
        return response()->json(['items'=>$items,'page'=>$page,'total'=>$total])->header('Cache-Control','private, no-store');
    }
    abort_unless($method==='POST' && ((!$id && !$action) || ($id && in_array($action,['resend','cancel'],true))),405);
    $key=bin2hex(random_bytes(32));
    $i=inviteTransaction(function() use($org,$id,$action,$email,$role,$actor,$key) {
        $current=inviteCompany($org);
        if ($id) {
            $old=need(one("select * from organization_invitations where id=? and organization_id=? and invited_by=? and status='pending' for update",$id,$org,$actor['id']));
            $email=$old['email'];
            $role=$old['role'];
            if ($action==='cancel') {
                rows("update organization_invitations set status='cancelled',token_hash=null,resolved_at=now() where id=? and organization_id=? and invited_by=?",$id,$org,$actor['id']);
                auditx('invitacion.cancelada','invitacion',$id,$email);
                return null;
            }
            abort_if(strtotime($old['sent_at'])>time()-60,429,'Espera un minuto para reenviar.');
        }
        abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL) && is_string($role) && isset(INV_ROLES[$role]),422,'Revisa el correo y el rol.');
        checkSeat($current);
        abort_if(one("select id from users where organization_id=? and lower(email)=?",$org,$email),409,'Este usuario ya pertenece a la empresa.');
        abort_if(!$id && one("select id from organization_invitations where organization_id=? and email=? and status='pending'",$org,$email),409,'No se puede crear otra invitación para ese correo en esta empresa.');
        abort_if(one("select count(*) n from organization_invitations where organization_id=? and sent_at>now()-interval '1 hour'",$org)['n']>=30,429,'Límite de envíos por hora alcanzado.');
        $data=['token_hash'=>hash('sha256',$key),'sent_at'=>nowdb(),'expires_at'=>gmdate('c',time()+172800),'delivery'=>'sending'];
        $i=$id ? editrow('organization_invitations',$data+['attempts'=>$old['attempts']+1],'id=? and organization_id=? and invited_by=?',$id,$org,$actor['id'])
               : addrow('organization_invitations',$data+['id'=>uid(),'organization_id'=>$org,'invited_by'=>$actor['id'],'email'=>$email,'role'=>$role]);
        auditx($id?'invitacion.reenvio':'invitacion.creada','invitacion',$i['id'],$email,['role'=>$role]);
        return $i;
    });
    if (!$i) return ['ok'=>true];
    try {
        sendInvitation($i,$company['name'],$key);
    } catch (Throwable $e) {
        rows("update organization_invitations set delivery='failed',token_hash=null where id=? and token_hash=? and organization_id=? and invited_by=?",$i['id'],$i['token_hash'],$org,$actor['id']);
        return response()->json(['message'=>'Envío sin confirmar. Revisa Gmail SMTP y reenvía en un minuto.'],502);
    }
    rows("update organization_invitations set delivery='sent' where id=? and token_hash=? and organization_id=? and invited_by=?",$i['id'],$i['token_hash'],$org,$actor['id']);
    return ['ok'=>true];
}
