<?php

function accountByMail($email, $lock=false) {
    return one('select * from accounts where email=?'.($lock?' for update':''), strtolower(trim($email)));
}
function newSecret($value) {
    abort_unless(is_string($value) && strlen($value)>=12 && strlen($value)<=72 && !str_contains($value,chr(0)),422,'La contraseña debe tener entre 12 y 72 bytes.');
    return password_hash($value,PASSWORD_BCRYPT);
}
function needsRotation($a) {
    return !$a['verified_at'] && ($a['password_origin'] ?? 'unknown') !== 'personal';
}
// Call only after proof of both the current password and the email address.
function confirmLocalOwner($a,$keep='') {
    if ($a['verified_at']) return;
    if (needsRotation($a)) {
        replaceSecret($a,(string)request('newPassword'),$keep);
    } else {
        rows('delete from access_tokens where user_id in (select id from users where account_id=?) and token_hash<>?', $a['id'],$keep);
        rows('delete from account_resets where account_id=?',$a['id']);
    }
}
function createIdentity($email,$name,$google,$pass,$temporary=false) {
    abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL) && mb_strlen($name)>=2,422,'Revisa el nombre y el correo.');
    return addrow('accounts',['id'=>uid(),'email'=>$email,'name'=>mb_substr($name,0,150),
        'password_hash'=>$google?'':newSecret($pass),'google_uid'=>$google,
        'password_origin'=>$google?'google':($temporary?'temporary':'personal'),
        'verified_at'=>$google?nowdb():null]);
}
function addMembership($a,$org,$role) {
    return addrow('users',['id'=>uid(),'organization_id'=>$org,'account_id'=>$a['id'],
        'name'=>$a['name'],'email'=>$a['email'],'role'=>$role,'password_hash'=>'']);
}
function activeProfiles($account) {
    return rows("select u.*,o.name company from users u join organizations o on o.id=u.organization_id
        where u.account_id=? and u.status='active' and o.status='active' order by o.name,u.id",$account);
}
function optionsFor($profiles) {
    return ['profiles'=>array_map(fn($x)=>['id'=>$x['id'],'company'=>$x['company'],'role'=>$x['role']],$profiles)];
}
function selectMembership($profiles,$profileId) {
    if (!$profileId && count($profiles)===1) return $profiles[0];
    foreach ($profiles as $p) if ($p['id']===$profileId) return $p;
    abort(403,'La membresía no está disponible.');
}
function throttleAccount($purpose,$email,$max=15) {
    $bucket=hash('sha256',$purpose.'|'.$email);
    $row=one("insert into account_attempts values (?,1,now()+interval '10 minutes')
        on conflict(bucket) do update set hits=case when account_attempts.until_at<now() then 1 else account_attempts.hits+1 end,
        until_at=case when account_attempts.until_at<now() then excluded.until_at else account_attempts.until_at end returning hits",$bucket);
    abort_if($row['hits']>$max,429,'Demasiados intentos. Espera 10 minutos.');
    if(random_int(1,100)===1) rows('delete from account_attempts where until_at<now()');
}
function replaceSecret($a,$pass,$keep='') {
    abort_if(password_verify($pass,$a['password_hash']),422,'Elige una contraseña diferente.');
    editrow('accounts',['password_hash'=>newSecret($pass),'password_origin'=>($a['verified_at'] ? 'personal' : $a['password_origin'])],'id=?',$a['id']);
    rows('delete from access_tokens where user_id in (select id from users where account_id=?) and token_hash<>?', $a['id'],$keep);
    rows('delete from account_resets where account_id=?',$a['id']);
}
function beginReset($email,$verify=false,$newEmail=null) {
    throttleAccount('reset',$email,4);
    $a=accountByMail($email);
    if ($a && ($a['verified_at'] || $verify) && $a['password_hash']!=='') {
        $key=bin2hex(random_bytes(32));
        $ok=one("insert into account_resets(account_id,token_hash,new_email,expires_at) values (?,?,?,now()+interval '20 minutes')
            on conflict(account_id) do update set new_email=excluded.new_email,token_hash=excluded.token_hash,expires_at=excluded.expires_at,sent_at=now()
            where account_resets.sent_at<now()-interval '1 minute' returning account_id",$a['id'],hash('sha256',$key),$newEmail);
        if ($verify && !$ok) abort(429,'Espera un minuto para volver a solicitarlo.');
        if ($ok) {
            try { sendInvitation(['email'=>$newEmail??$email], '', $key,$newEmail?'change':($verify?(needsRotation($a)?'verify':'confirm'):'reset')); }
            catch(Throwable $e) { rows('delete from account_resets where token_hash=?',hash('sha256',$key)); error_log('LegalCloud: error SMTP al recuperar acceso'); if ($verify) abort(502,'No se pudo enviar. Revisa SMTP.'); }
        }
    }
    return ['ok'=>true];
}
function finishReset($raw,$pass) {
    abort_unless(is_string($raw) && strlen($raw)===64,410);
    return inviteTransaction(function()use($raw,$pass){
        $digest=hash('sha256',$raw);
        $a=one("select a.*,r.new_email from accounts a join account_resets r on r.account_id=a.id where r.token_hash=? and r.expires_at>now() for update of a",$digest);
        abort_unless($a && one('delete from account_resets where token_hash=? and expires_at>clock_timestamp() returning account_id',$digest),410,'Enlace vencido o utilizado.');
        if ($a['new_email']) {
            abort_unless(!$a['google_uid'] && $a['verified_at'] && password_verify((string)request('currentPassword'),$a['password_hash']),403,'Confirma tu contraseña de LegalCloud.');
            abort_if(accountByMail($a['new_email']),409,'Ese correo está en uso.');
            editrow('accounts',['email'=>$a['new_email'],'verified_at'=>nowdb()],'id=?',$a['id']);
            rows('update users set email=? where account_id=?',$a['new_email'],$a['id']);
            rows('delete from access_tokens where user_id in (select id from users where account_id=?)',$a['id']);
            return ['ok'=>true];
        }
        if (request('confirmOnly')===true) {
            abort_unless(!$a['verified_at'] && !needsRotation($a) && password_verify((string)request('currentPassword'),$a['password_hash']),403,'Comprueba tu contraseña de LegalCloud.');
            confirmLocalOwner($a);
            editrow('accounts',['verified_at'=>nowdb()],'id=?',$a['id']);
            return ['ok'=>true];
        }
        if (!$a['verified_at']) {
            abort_unless(password_verify((string)request('currentPassword'),$a['password_hash']),403,'Confirma tu contraseña de LegalCloud.');
            editrow('accounts',['verified_at'=>nowdb()],'id=?',$a['id']);
        }
        replaceSecret($a,$pass);
        return ['ok'=>true];
    });
}
function validSession($hash) {
    return need(one("select u.* from users u join access_tokens s on s.user_id=u.id and s.organization_id=u.organization_id
        join organizations o on o.id=u.organization_id where s.token_hash=? and s.expires_at>now() and u.status='active' and o.status='active'",$hash));
}
function googleSettings($hash,$email,$google,$action,$pass) {
    return inviteTransaction(function()use($hash,$email,$google,$action,$pass){
        $u=validSession($hash);
        $a=accountByMail($email,true);
        abort_unless($a && $a['id']===$u['account_id'],403,'Selecciona la misma dirección de tu cuenta.');
        if ($action==='set') {
            abort_unless($a['google_uid']===$google && !$a['password_hash'],403);
            replaceSecret($a,$pass,$hash);
        } else {
            abort_unless($action==='link' && !$a['google_uid'] && password_verify($pass,$a['password_hash']),403,'Confirma tu contraseña de LegalCloud.');
            confirmLocalOwner($a,$hash);
            editrow('accounts',['google_uid'=>$google,'verified_at'=>nowdb()],'id=?',$a['id']);
        }
        return ['ok'=>true];
    });
}
