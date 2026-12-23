<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/google-drive.php';
require __DIR__.'/app/records.php';
require __DIR__.'/app/users.php';
require __DIR__.'/app/uploads.php';
require __DIR__.'/app/exchange.php';
require __DIR__.'/app/digisac.php';
require __DIR__.'/app/workflow-settings.php';
try {
    $action=$_GET['action']??'';
    if ($_SERVER['REQUEST_METHOD']!=='GET') csrf();
    if ($action==='session') jsonOut(['user'=>user(false),'csrf'=>$_SESSION['csrf']]);
    if ($action==='login') {
        if ($_SERVER['REQUEST_METHOD']!=='POST') fail('Método não permitido.',405);
        $d=jsonBody(); $username=txt($d['username']??'',80,true); $password=$d['password']??''; if (!is_string($password)||strlen($password)>200) fail('Dados de acesso inválidos.');
        $ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'local'); $key=hash('sha256',mb_strtolower($username));
        query('DELETE FROM login_attempts WHERE created_at < DATE_SUB(NOW(),INTERVAL 1 DAY)');
        foreach([$ip,$key] as $k) if ((int)query('SELECT COUNT(*) FROM login_attempts WHERE login_key=? AND created_at>DATE_SUB(NOW(),INTERVAL 15 MINUTE)',[$k])->fetchColumn()>=8) fail('Muitas tentativas. Tente novamente em 15 minutos.',429);
        $u=query('SELECT * FROM users WHERE username=?',[$username])->fetch();
        $valid=password_verify($password,$u['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi');
        if (!$u||!$u['active']||!$valid) { foreach([$ip,$key] as $k) query('INSERT INTO login_attempts(login_key) VALUES(?)',[$k]); fail('Usuário ou senha incorretos.',401); }
        session_regenerate_id(true); $_SESSION['uid']=(int)$u['id']; $_SESSION['sv']=(int)$u['session_version']; $_SESSION['csrf']=bin2hex(random_bytes(32));
        query('DELETE FROM login_attempts WHERE login_key=?',[$key]); audit($u,'login','users',(string)$u['id']); jsonOut(bootstrapData(user()));
    }
    $u=user();
    // Preparar esquema antes de qualquer transação de cadastro/upload (DDL pode fazer COMMIT implícito).
    ensureDriveSchema();
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        if ($action==='receivables') jsonOut(receivablesPayload($u));
        if ($action==='handoffs') jsonOut(handoffPayload($u));
        if ($action==='bootstrap') jsonOut(bootstrapData($u));
        if ($action==='users') jsonOut(['users'=>listUsers($u)]);
        if ($action==='audit') { admin($u); jsonOut(['audit'=>query('SELECT a.*,u.name FROM audit_log a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 200')->fetchAll()]); }
        if ($action==='workflow-data') { if (!staff($u)) fail('Acesso reservado à equipe.',403); jsonOut(workflowPayload()); }
        if ($action==='settings-data') { admin($u); jsonOut(settingsPayload()); }
        if ($action==='google-auth-url') { admin($u); jsonOut(['url'=>googleAuthUrl()]); }
        if ($action==='digisac-data') { if (!staff($u)) fail('Acesso reservado à equipe.',403); jsonOut(digisacPayload()); }
        fail('Rota não encontrada.',404);
    }
    if ($_SERVER['REQUEST_METHOD']!=='POST') fail('Método não permitido.',405);
    if ($action==='logout') { $_SESSION=[]; session_destroy(); jsonOut(['ok'=>true]); }
    if ($action==='upload-document') { uploadDocument($u); jsonOut(bootstrapData($u)); }
    if ($action==='upload-tree-document') { uploadTreeDocument($u); jsonOut(bootstrapData($u)); }
    if ($action==='upload-attachment') { $channel=$_POST['channel']??''; $cid=$channel==='internal'?null:ident($channel); if ($cid) clientPayload($cid); $f=storeUpload($u,$cid,$_FILES['file']??[]); jsonOut(['file'=>$f]); }
    if ($action==='upload-company-document') { uploadCompanyDocument($u); jsonOut(settingsPayload()); }
    if ($action==='refresh-rates') { refreshExchangeRates($u); jsonOut(bootstrapData($u)); }
    $d=jsonBody();
    if($action==='drive-picker-config'){jsonOut(drivePickerConfig($u));}
    if($action==='prepare-drive-folders'){driveProvision($u,$d);jsonOut(bootstrapData($u)+['settings'=>staff($u)&&in_array($u['role'],['superadmin','admin'],true)?settingsPayload():null]);}
    if($action==='save-drive-organization'){saveDriveOrganization($u,$d);jsonOut(settingsPayload());}
    if($action==='save-family-drive'){saveFamilyDrive($u,$d);jsonOut(bootstrapData($u));}
    if($action==='save-family-group'){saveFamilyGroup($u,$d);if(!empty($d['id']))driveProvisionAfterSave($u,$d['id']);jsonOut(bootstrapData($u));}
    if($action==='save-family-person'){saveFamilyPerson($u,$d);if(!empty($d['id']))driveProvisionAfterSave($u,null,$d['id']);jsonOut(bootstrapData($u));}
    if($action==='merge-families'){mergeFamilyGroups($u,$d);jsonOut(bootstrapData($u));}
    if ($action==='save-company-settings') { saveCompanySettings($u,$d); jsonOut(settingsPayload()); }
    if ($action==='save-drive-credentials') { saveDriveCredentials($u,$d); jsonOut(settingsPayload()); }
    if ($action==='migrate-drive-files') { $done=migrateDriveFiles($u,(int)($d['limit']??3)); jsonOut(['migrated'=>$done]+settingsPayload()); }
    if ($action==='digisac-sync') jsonOut(digisacSync($u));
    if ($action==='digisac-kanban-sync') jsonOut(digisacKanbanSync($u));
    if ($action==='digisac-kanban-copy') jsonOut(digisacKanbanCopy($u,$d));
    if ($action==='digisac-kanban-move') jsonOut(digisacKanbanMove($u,$d));
    if ($action==='postal-code') jsonOut(postalAddress($u,$d));
    if ($action==='save-workflow') jsonOut(saveWorkflow($u,$d));
    if ($action==='digisac-link') jsonOut(digisacLink($u,$d));
    if ($action==='receive-installment') { receiveInstallment($u,$d); jsonOut(receivablesPayload($u)); }
    if ($action==='void-installment-receipt') { voidInstallmentReceipt($u,$d); jsonOut(receivablesPayload($u)); }
    if ($action==='request-handoff') { requestHandoff($u,$d); jsonOut(bootstrapData($u)); }
    if ($action==='respond-handoff') { respondHandoff($u,$d); jsonOut(bootstrapData($u)); }
    if ($action==='digisac-fill-missing') { fillMissingDigiClient($u,$d); jsonOut(bootstrapData($u)); }
    if ($action==='digisac-client-draft') jsonOut(digisacClientDraft($u,$d));
    if ($action==='link-quote') { linkQuote($u,$d); jsonOut(bootstrapData($u)); }
    if ($action==='commit') { commitRecords($u,$d);foreach($d['operations']??[] as $op)if($op['entity']==='clients'&&($op['action']??'')==='save'&&($p=familyMembership($op['id'])))driveProvisionAfterSave($u,null,$p['id']);jsonOut(bootstrapData($u)); }
    if ($action==='save-user') { saveUser($u,$d); jsonOut(['users'=>listUsers(user())]); }
    if ($action==='password') {
        $hash=query('SELECT password_hash FROM users WHERE id=?',[$u['id']])->fetchColumn();
        if (!password_verify($d['current']??'',$hash)) fail('Senha atual incorreta.');
        $password=$d['password']??''; if (!is_string($password)||strlen($password)<12||strlen($password)>72) fail('Use uma senha de 12 a 72 caracteres.');
        query('UPDATE users SET password_hash=?,session_version=session_version+1,version=version+1 WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$u['id']]); $_SESSION['sv']++; session_regenerate_id(true); audit($u,'password','users',(string)$u['id']); jsonOut(['ok'=>true]);
    }
    if (in_array($action,['review','deliver','revoke-review'],true)) {
        if (!staff($u)) fail('Ação reservada à equipe.',403);
        $cid=ident($d['client']??''); db()->beginTransaction(); query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll(); $r=record('clients',$cid,true); if (!$r) fail('Caso não encontrado.',404);
        if ((int)($d['version']??0)!==(int)$r['version']) fail('O caso foi atualizado. Recarregue antes de revisar.',409);
        $c=payload($r); if (!$c['research']||$c['research']['stage']<3) fail('Encaminhe a pesquisa à revisão.');
        if ($action==='review') { if (!$u['can_review']) fail('Seu usuário não está habilitado como revisor.',403); query('INSERT IGNORE INTO research_reviews(client_id,user_id) VALUES(?,?)',[$cid,$u['id']]); }
        if ($action==='revoke-review') { query('DELETE FROM research_reviews WHERE client_id=? AND user_id=?',[$cid,$u['id']]); $c['research']['delivered']=false; $c['research']['stage']=3; }
        if ($action==='deliver') { if (count(approvals($cid))<2) fail('São necessárias aprovações de dois usuários revisores distintos.'); $c['research']['delivered']=true; $c['research']['stage']=4; }
        $c['research']['approvals']=approvals($cid); query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cid]); audit($u,$action,'research',$cid); db()->commit(); jsonOut(bootstrapData($u));
    }
    if ($action==='sign') {
        $cid=ident($d['client']??''); clientAccess($u,$cid); db()->beginTransaction(); $r=record('clients',$cid,true); if (!$r) fail('Caso não encontrado.',404);
        if ((int)($d['version']??0)!==(int)$r['version']) fail('O contrato foi alterado. Recarregue antes de confirmar.',409);
        $c=payload($r); if ($c['contract']!==1||!($d['agree']??false)) fail('Este contrato não está aguardando aceite.');
        $name=txt($d['name']??'',100,true); $c['contract']=2; $c['signed']=date('d/m/Y H:i').' • aceite de '.$name; $c['activity']=array_merge([['text'=>'Aceite do contrato registrado por '.$u['name'].'.','when'=>date('d/m/Y H:i')]],$c['activity']);
        query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cid]); audit($u,'accept','clients',$cid); db()->commit(); jsonOut(bootstrapData($u));
    }
    if ($action==='rating') { $cid=ident($d['client']??''); clientAccess($u,$cid); if (staff($u)) fail('A avaliação é registrada pelo cliente.',403); db()->beginTransaction(); $r=record('clients',$cid,true); $c=payload($r); if (!$c['chatClosed']) fail('Finalize o atendimento antes de avaliar.'); $c['rating']=['score'=>(int)number($d['score']??0,1,5),'comment'=>txt($d['comment']??'',700)]; query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cid]); audit($u,'rating','clients',$cid); db()->commit(); jsonOut(bootstrapData($u)); }
    if (in_array($action,['message','edit-message','delete-message'],true)) {
        db()->beginTransaction(); query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
        if ($action==='message') {
            $channel=txt($d['channel']??'',190,true); $cid=$channel==='internal'?null:ident($channel); if ($cid) { clientAccess($u,$cid); clientPayload($cid); } elseif (!staff($u)) fail('Canal não autorizado.',403);
            $text=txt($d['text']??'',10000); $files=$d['files']??[]; if (!is_array($files)||count($files)>5||(!$text&&!$files)) fail('Informe texto ou até cinco anexos.');
            $attachments=[]; foreach($files as $fid) { $f=query('SELECT * FROM files WHERE id=? AND uploaded_by=?',[$fid,$u['id']])->fetch(); if (!$f||$f['client_id']!==$cid) fail('Anexo não autorizado.',403); $attachments[]=['id'=>$f['id'],'name'=>$f['original_name'],'size'=>number_format($f['size']/1024,0,',','.').' KB']; }
            $id=uid('m'); $m=['id'=>$id,'channel'=>$channel,'who'=>staff($u)?'team':'client','author'=>$u['name'],'authorId'=>$u['id'],'text'=>$text,'time'=>date('d/m/Y H:i'),'createdAt'=>microtime(true),'files'=>$attachments];
            query('INSERT INTO messages(id,client_id,data) VALUES(?,?,?)',[$id,$cid,encode($m)]);
            if ($cid) { $r=record('clients',$cid,true); $c=payload($r); $c['chatClosed']=false; query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cid]); }
        } else {
            $id=ident($d['id']??''); $r=record('messages',$id,true); if (!$r) fail('Mensagem não encontrada.',404); $m=payload($r);
            if ((!staff($u)&&$r['client_id']!==$u['client_id']) || ($m['authorId']!==$u['id']&&!in_array($u['role'],['admin','superadmin'],true))) fail('Você não pode alterar esta mensagem.',403);
            if ((int)($d['version']??0)!==(int)$r['version']) fail('Mensagem alterada em outra sessão.',409);
            if ($action==='delete-message') query('DELETE FROM messages WHERE id=?',[$id]);
            else { $m['text']=txt($d['text']??'',10000,true); $m['edited']=true; query('UPDATE messages SET data=?,version=version+1 WHERE id=?',[encode($m),$id]); }
        }
        audit($u,$action,'messages',$id); db()->commit(); jsonOut(bootstrapData($u));
    }
    fail('Rota não encontrada.',404);
} catch(AppError $e) { if (db()->inTransaction()) db()->rollBack(); jsonOut(['error'=>$e->getMessage()],$e->getCode()?:422); }
catch(Throwable $e) { if (isset($config)) { try { if(db()->inTransaction()) db()->rollBack(); } catch(Throwable $ignored) {} } error_log('PASE: '.$e->getMessage()); jsonOut(['error'=>'Não foi possível concluir a operação. Consulte o registro do servidor.'],500); }
