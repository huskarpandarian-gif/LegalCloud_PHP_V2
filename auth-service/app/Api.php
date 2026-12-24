<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

global $user,$org;
require_once __DIR__.'/Accounts.php';
require_once __DIR__.'/Invitations.php';
$r = request();
$m = $r->method();
[$t,$id,$op] = pathx();
if ($t === 'health') {
    return healthx();
}
if ($t === 'superadmin') {
    return require __DIR__.'/Admin.php';
}
function visible($x, $plan)
{
    $p = json_decode(file_get_contents(__DIR__.'/permissions.json'), true);
    $perms = $p[$x['role'] === 'administrator' ? 'ALL_PERMISSIONS' : $x['role']] ?? [];
    if ($plan === 'free') {
        $perms = array_values(array_intersect($perms, $p['FREE_PERMISSIONS']));
    }
    return outrow($x) + ['permissions' => $perms];
}
function newuser($org, $role, $email, $name, $password, $google = null, $temporary = true)
{
    abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($name) >= 2 && ($google || strlen($password) >= 12) && in_array($role, ['administrator', 'records_manager', 'analyst', 'consultant']), 422, 'Datos inválidos. Usa una contraseña de al menos 12 caracteres.');
    abort_if(one('select id from users where lower(email)=?', $email), 422, 'Correo ya registrado.');
    return addMembership(createIdentity($email,$name,$google,$password,$temporary),$org,$role);
}
function neworg($name, $plan)
{
    abort_unless(mb_strlen($name) >= 2 && in_array($plan, ['free', 'pro', 'enterprise']), 422);
    return addrow('organizations', ['id' => uid(), 'name' => $name, 'slug' => Str::slug($name).'-'.bin2hex(random_bytes(4)), 'plan' => $plan]);
}
$email = strtolower(trim((string)$r->input('email')));
$pass = (string)$r->input('password');
$name = trim((string)$r->input('name'));
$token = $r->bearerToken();
$hash = hash('sha256', $token ?? '');
$billing = $m === 'POST' && in_array($t, ['billing', 'pagos']) && $id === 'checkout';
$plan = $billing ? request('plan') : 'free';
if ($billing) {
    abort_unless(in_array($plan, ['pro', 'enterprise']), 422);
    $annual = request('billingCycle') === 'annual';
    $amount = $plan === 'enterprise' ? ($annual ? 3360 : 350) : ($annual ? 480 : 50);
    $method = request('paymentMethod', 'card');
    abort_unless(in_array($method, ['card', 'yape', 'transfer']), 422);
    if ($method === 'card') {
        abort_unless(preg_match('/^\d{4}$/', (string)request('cardLast4')) && request('cardHolder'), 422);
    } elseif ($method === 'yape') {
        abort_unless(strlen(request('payerPhone', '')) >= 9, 422);
    }
    $payment = $method === 'card' ? request('cardBrand', 'Tarjeta').' **** '.request('cardLast4') : ucfirst($method);
    if (env('STRIPE_SECRET_KEY') && $method === 'card') {
        $price = ['currency' => 'usd', 'unit_amount' => $amount * 100, 'recurring' => ['interval' => $annual ? 'year' : 'month'], 'product_data' => ['name' => 'LegalCloud AI '.ucfirst($plan)]];
        $base = env('APP_URL', 'http://localhost:3000');
        $stripe = Http::asForm()->withToken(env('STRIPE_SECRET_KEY'))->post('https://api.stripe.com/v1/checkout/sessions', ['mode' => 'subscription', 'line_items' => [['price_data' => $price, 'quantity' => 1]], 'success_url' => $base.'/dashboard', 'cancel_url' => $base.'/']);
        abort_unless($stripe->successful(), 502);
        return ['mode' => 'stripe', 'checkoutUrl' => $stripe->json('url')];
    }
}
if ($t==='auth' && $id==='invitation' && $m==='POST') {
    $preview=inviteLink(request('invitation'));
    $a=accountByMail($preview['email']);
    return ['company'=>$preview['company'],'role'=>$preview['role'],'email'=>$preview['email'],
        'mode'=>!$a?'new':($a['password_hash']?'password':'google'),
        'rotate'=>$a && needsRotation($a),'google'=>(bool)($a['google_uid'] ?? false)];
}
if ($t==='auth' && $m==='POST') {
    if ($id==='forgot') return beginReset($email);
    if ($id==='reset') return finishReset(request('key'),$pass);
    if ($id==='join') {
        $email=inviteLink(request('invitation'))['email'];
        throttleAccount('password',$email);
        $u=joinCompany(request('invitation'),$email,null,$name);
        $issue=true;
    }
}
$issue = $issue ?? false;
$google = null;
if ($t === 'auth' && $id === 'google' && $m === 'POST') {
    $firebase=json_decode(file_get_contents(__DIR__.'/firebase.json'),true);
    $jwt=request('idToken',$token);
    abort_unless(is_string($jwt) && substr_count($jwt,'.')===2,401);
    // Firebase validates the ID token before any claims are used.
    $response=Http::timeout(10)->post('https://identitytoolkit.googleapis.com/v1/accounts:lookup?key='.urlencode($firebase['apiKey']),['idToken'=>$jwt]);
    $g=$response->json('users.0');
    $claims=json_decode(base64_decode(strtr(explode('.',$jwt)[1],'-_','+/')),true);
    abort_unless($response->successful() && ($g['emailVerified'] ?? false) && !empty($g['email'])
        && ($claims['aud']??null)===$firebase['projectId']
        && ($claims['iss']??null)==='https://securetoken.google.com/'.$firebase['projectId']
        && ($claims['firebase']['sign_in_provider']??null)==='google.com'
        && ($claims['sub']??null)===($g['localId']??'')
        && ($claims['email_verified']??false)===true
        && strtolower($claims['email']??'')===strtolower($g['email'])
        && in_array('google.com',array_column($g['providerUserInfo']??[],'providerId'),true),401,'Verifica tu cuenta con Google.');
    $email = strtolower($g['email']);
    $google = $g['localId'];
    $name = $g['displayName'] ?? $email;
    abort_unless(is_string($google) && $google!=='' && empty($g['disabled']),401);
    if ($r->filled('accountAction')) {
        throttleAccount('password',$email);
        return googleSettings($hash,$email,$google,request('accountAction'),$pass);
    }
    if ($r->has('invitation')) {
        $u=joinCompany(request('invitation'),$email,$google,$name);
        $issue=true;
    } elseif ($a=accountByMail($email)) {
        abort_unless($a['google_uid']===$google,409,'Entra con tu contraseña de LegalCloud y vincula Google en Seguridad.');
        $profiles=activeProfiles($a['id']);
        if(count($profiles)>1 && !$r->filled('profileId')) return optionsFor($profiles);
        $u=selectMembership($profiles,request('profileId'));
        $issue=true;
    } else {
        abort_if(one('select id from accounts where google_uid=?',$google),409,'Consulta al administrador.');
    }
}
if ($t==='auth' && $id==='switch' && $m==='POST') {
    $source=validSession($hash);
    $profiles=activeProfiles($source['account_id']);
    if (!$r->filled('profileId')) return optionsFor($profiles);
    $u=selectMembership($profiles,request('profileId'));
    $issue=true;
}

if (($m === 'POST' && $t === 'auth' && $id === 'register') || ($billing && !$token) || ($google && !$issue)) {
    abort_if(!$billing && $r->filled('plan'), 422);
    dbx()->beginTransaction();
    $o = neworg(request('organization') ?: request('organizationName') ?: ($google ? "Equipo $name" : ''), $plan);
    $org = $o['id'];
    $u = newuser($org, 'administrator', $email, $name, $pass, $google, false);
    $user = visible($u, $plan);
    auditx('usuario.creado', 'usuario', $u['id'], $name);
    dbx()->commit();
    if (!$billing && !$google) {
        return datax($user, 201);
    }
    $issue = true;
} elseif ($m === 'POST' && $t === 'auth' && $id === 'login') {
    throttleAccount('password',$email);
    $configured = strtolower(env('SUPERADMIN_EMAIL', '') ?: '');
    if ($configured && $email === $configured && strlen(env('SUPERADMIN_PASSWORD', '') ?: '') >= 12 && !one('select id from super_admins where lower(email)=?', $email)) {
        addrow('super_admins', ['id' => uid(), 'name' => env('SUPERADMIN_NAME') ?: 'Administrador', 'email' => $email, 'password_hash' => password_hash(env('SUPERADMIN_PASSWORD'), PASSWORD_BCRYPT)]);
    }
    if ($admin = one('select * from super_admins where lower(email)=? and status=?', $email, 'active')) {
        abort_unless(password_verify($pass, $admin['password_hash']), 401);
        $cookie = bin2hex(random_bytes(32));
        addrow('super_admin_sessions', ['session_hash' => hash('sha256', $cookie), 'super_admin_id' => $admin['id'], 'expires_at' => gmdate('c', time() + 28800)]);
        return response()->json(['home' => '/superadmin', 'redirect' => '/superadmin', 'platform' => true])->cookie('lc_admin', $cookie, 480, '/superadmin', null, $r->secure(), true, false, 'strict');
    }
    $a=accountByMail($email);
    abort_unless($a && password_verify($pass,$a['password_hash']),401,'Correo o contraseña incorrectos.');
    $profiles=activeProfiles($a['id']);
    if(count($profiles)>1 && !$r->filled('profileId')) return optionsFor($profiles);
    $u=selectMembership($profiles,request('profileId'));
    $issue = true;
} elseif (!$issue) {
    $u = one('select u.* from users u join access_tokens a on u.id=a.user_id and a.organization_id=u.organization_id where a.token_hash=? and a.expires_at>now()', $hash);
}
abort_unless($u && $u['status'] === 'active', 401);
$org = $u['organization_id'];
$o = one("select * from organizations where id=? and status='active'", $org);
abort_unless($o, 403);
if ($billing) {
    abort_unless($u['role'] === 'administrator', 403);
    $o = editrow('organizations', ['plan' => $plan], 'id=?', $org);
}
unset($u['company']);
$user = visible($u, $o['plan']);
$who = ['home' => '/dashboard', 'user' => $user, 'organization' => outrow($o)];
if ($issue) {
    if ($id==='switch') abort_unless(one('delete from access_tokens where token_hash=? and expires_at>now() returning user_id',$hash),401);
    $token = bin2hex(random_bytes(32));
    $expires = gmdate('c', time() + 86400 * 7);
    addrow('access_tokens', ['token_hash' => hash('sha256', $token), 'user_id' => $u['id'], 'organization_id' => $org, 'expires_at' => $expires]);
    auditx('sesion.inicio', 'sesion', $u['id'], $u['email']);
    $who += ['accessToken' => $token, 'token' => $token, 'expiresAt' => $expires];
}
if ($billing) {
    return response()->json($who + ['mode' => 'sandbox', 'upgraded' => !$issue, 'receipt' => ['transactionRef' => uid(), 'plan' => $plan, 'planLabel' => ucfirst($plan), 'billingCycle' => request('billingCycle'), 'paymentMethod' => request('paymentMethod'), 'paidAt' => nowdb(), 'amountUsd' => $amount, 'paymentSummary' => $payment, 'nextBillingDate' => gmdate('c', strtotime($annual ? '+1 year' : '+1 month'))]], $issue ? 201 : 200);
}
if ($issue || ($t === 'auth' && $id === 'me')) {
    return $who;
}
if ($t === 'auth' && $id === 'logout' && $m === 'POST') {
    auditx('sesion.cierre', 'sesion', $u['id'], $u['email']);
    rows('delete from access_tokens where token_hash=?', $hash);
    return response()->noContent();
}
if ($t === 'internal' && $id === 'log' && $m === 'POST') {
    secure('documents', 'ai');
    auditx(request('accion'), request('tipo_objeto'), request('objeto_id'), request('objeto_nombre'), request('detalle', []));
    return ['ok' => true];
}
if ($t==='auth' && $id==='security' && $m==='POST') {
    $a=accountByMail($u['email']);
    if(request('changeEmail')) {
        throttleAccount('password',$u['email']);
        abort_unless($a['verified_at'] && !$a['google_uid'] && password_verify($pass,$a['password_hash']),403,'Revisa tu contraseña y métodos de acceso.');
        abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL) && !accountByMail($email),422,'Correo inválido o en uso.');
        return beginReset($a['email'],true,$email);
    }
    if(request('verifyMail')) {
        throttleAccount('password',$u['email']);
        abort_unless(!$a['verified_at'] && password_verify($pass,$a['password_hash']),403,'Revisa tu contraseña.');
        return beginReset($a['email'],true);
    }
    if(request('closeOthers')) {
        rows('delete from access_tokens where user_id in (select id from users where account_id=?) and token_hash<>?', $a['id'],$hash);
        return ['ok'=>true];
    }
    $sessions=rows("select o.name company,s.created_at,s.expires_at,(s.token_hash=?) as current_session from access_tokens s join users u on s.user_id=u.id and s.organization_id=u.organization_id join organizations o on o.id=u.organization_id where u.account_id=? and s.expires_at>now() order by s.created_at desc",$hash,$a['id']);
    if(request('unlink')) {
        throttleAccount('password',$u['email']);
        return inviteTransaction(function()use($u,$pass,$hash){
            $a=accountByMail($u['email'],true);
            abort_unless($a['google_uid'] && password_verify($pass,$a['password_hash']),403,'Debes confirmar una contraseña activa.');
            editrow('accounts',['google_uid'=>null],'id=?',$a['id']);
            rows('delete from access_tokens where user_id in (select id from users where account_id=?) and token_hash<>?', $a['id'],$hash);
            return ['ok'=>true];
        });
    }
    return ['rotate'=>needsRotation($a),'sessions'=>$sessions,'google'=>!!$a['google_uid'],'password'=>!!$a['password_hash'],'verified'=>!!$a['verified_at']];
}
if ($t==='auth' && $id==='invitations') {
    return manageInvitations($m,$op,pathx()[3],$email,request('role'),$o,$u);
}
if ($t === 'settings') {
    if ($m === 'PATCH' && $id === 'profile') {
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($name) > 1, 422);
        abort_unless($email===strtolower($u['email']),409,'El correo de identidad no se cambia desde el perfil.');
        $v = visible(editrow('users', ['name'=>$name], 'id=? and organization_id=?', $u['id'],$org), $o['plan']);
        auditx('usuario.perfil_actualizado', 'usuario', $u['id'], $name);
        return ['data' => $v, 'user' => $v];
    }
    if ($m === 'PUT' && $id === 'password') {
        throttleAccount('password',$u['email']);
        inviteTransaction(function()use($u,$pass,$hash){
            $a=accountByMail($u['email'],true);
            abort_unless(password_verify(request('currentPassword',''),$a['password_hash']) && request('password_confirmation')===$pass,422);
            replaceSecret($a,$pass,$hash);
        });
        auditx('usuario.contrasena_cambiada', 'usuario', $u['id'], $u['name']);
        return ['ok' => true];
    }
    if ($m === 'DELETE' && $id === 'profile') {
        rows('delete from access_tokens where user_id=?', $u['id']);
        auditx('usuario.suspendido', 'usuario', $u['id'], $u['name']);
        editrow('users', ['status' => 'suspended'], 'id=?', $u['id']);
        return response()->noContent();
    }
}
if ($t === 'organization') {
    if ($m === 'GET') {
        return datax(outrow($o));
    }
    permit('users.manage');
    $a = $m === 'PATCH' ? $r->only(['name', 'icon']) : ($m === 'POST' && $id === 'desactivar' ? ['status' => 'suspended'] : []);
    abort_unless($a, 422);
    $v = editrow('organizations', $a, 'id=?', $org);
    auditx('organizacion.actualizada', 'organizacion', $org, $v['name']);
    return datax(outrow($v));
}
if ($t === 'users') {
    permit('users.manage');
    if ($m === 'GET') {
        return paged(array_map(fn ($x) => visible($x, $o['plan']), rows('select * from users where organization_id=? order by name', $org)));
    }
    if (!$id && $m === 'POST') {
        abort(403,'Usa Invitar usuario para añadir miembros.');
    } else {
        abort_if($id === $u['id'], 403);
        if (in_array($m, ['PATCH', 'PUT'])) {
            $role = request('role') ?? request('roles.0');
            abort_unless(in_array($role, ['administrator', 'records_manager', 'analyst', 'consultant']), 422);
            $change = compact('role');
            $act = 'rol_cambiado';
        } else {
            abort_unless($m === 'DELETE' || ($m === 'POST' && in_array($op,['reactivar', 'reactivate', 'suspender', 'suspend'])), 405);
            $active = in_array($op,['reactivar', 'reactivate']);
            $change = ['status' => $active ? 'active' : 'suspended'];
            $act = $active ? 'reactivado' : 'suspendido';
        }
        $v = editrow('users',$change,'id=? and organization_id=?',$id,$org);
        if ($v['status'] !== 'active') {
            rows('delete from access_tokens where user_id=?',$id);
        }
    }
    auditx('usuario.'.$act,'usuario',$v['id'],$v['name']);
    return datax(visible($v,$o['plan']),$id ? 200 : 201);
}
if (in_array($t,['audit', 'audit-events'])) {
    return require __DIR__.'/Audit.php';
}
abort(404);
