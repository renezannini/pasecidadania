<?php
function listUsers(array $u): array { admin($u); return query('SELECT id,username,name,email,role,client_id,active,can_review,version,created_at FROM users ORDER BY name')->fetchAll(); }
function saveUser(array $u,array $d): void {
    admin($u); $id=(int)($d['id']??0); db()->beginTransaction();
    $all=query('SELECT * FROM users ORDER BY id FOR UPDATE')->fetchAll(); $old=null; foreach($all as $r) if ((int)$r['id']===$id) $old=$r;
    if ($id && !$old) fail('Usuário não encontrado.',404);
    if ($old && (int)($d['version']??0)!==(int)$old['version']) fail('O usuário foi alterado em outra sessão.',409);
    if (($old['role']??'')==='superadmin' && $u['role']!=='superadmin') fail('Somente o superadministrador pode editar este perfil.',403);
    if (($d['action']??'')==='delete') {
        if ($id===$u['id']) fail('Você não pode excluir seu próprio usuário.');
        if ($old['role']==='superadmin' && count(array_filter($all,fn($r)=>$r['role']==='superadmin'&&$r['active']))<=1) fail('Mantenha pelo menos um superadministrador ativo.');
        query('DELETE FROM users WHERE id=?',[$id]); audit($u,'delete','users',(string)$id); db()->commit(); return;
    }
    $username=txt($d['username']??'',80,true); if (!preg_match('/^[a-zA-Z0-9_.-]{3,80}$/',$username)) fail('Use um login de 3 a 80 letras, números, ponto, hífen ou sublinhado.');
    $name=txt($d['name']??'',100,true); $email=txt($d['email']??'',190); if ($email&&!filter_var($email,FILTER_VALIDATE_EMAIL)) fail('E-mail inválido.');
    $role=choice($d['role']??'', ['superadmin','admin','staff','client']); if ($role==='superadmin'&&$u['role']!=='superadmin') fail('Não é permitido criar este perfil.',403);
    $active=(int)(bool)($d['active']??false); $review=$role==='client'?0:(int)(bool)($d['can_review']??false);
    $cid=$role==='client'?ident($d['client_id']??''):null; if ($cid) clientPayload($cid);
    if ($id===$u['id']&&(!$active||$role!==$old['role'])) fail('Não desative nem altere seu próprio perfil.');
    if (($old['role']??'')==='superadmin'&&(!$active||$role!=='superadmin')&&count(array_filter($all,fn($r)=>$r['role']==='superadmin'&&$r['active']))<=1) fail('Mantenha pelo menos um superadministrador ativo.');
    if (query('SELECT id FROM users WHERE username=? AND id<>?',[$username,$id])->fetch()) fail('Este login já está em uso.');
    $password=$d['password']??''; if (!is_string($password)||strlen($password)>72) fail('Senha inválida.'); if (!$old||$password!=='') { if (strlen($password)<12) fail('A senha deve conter de 12 a 72 caracteres.'); $hash=password_hash($password,PASSWORD_DEFAULT); } else $hash=$old['password_hash'];
    if ($old) query('UPDATE users SET username=?,name=?,email=?,password_hash=?,role=?,client_id=?,active=?,can_review=?,version=version+1,session_version=session_version+1 WHERE id=?',[$username,$name,$email,$hash,$role,$cid,$active,$review,$id]);
    else { query('INSERT INTO users(username,name,email,password_hash,role,client_id,active,can_review) VALUES(?,?,?,?,?,?,?,?)',[$username,$name,$email,$hash,$role,$cid,$active,$review]); $id=(int)db()->lastInsertId(); }
    if ($id===$u['id']) $_SESSION['sv']++;
    audit($u,$old?'update':'create','users',(string)$id); db()->commit();
}
