<?php
function discardNewUpload(array $created): void {
    if (!empty($created['driveId'])) {
        try { driveApi('PATCH','https://www.googleapis.com/drive/v3/files/'.rawurlencode($created['driveId']).'?supportsAllDrives=true',googleAccessToken(),encode(['trashed'=>true]),['Content-Type: application/json']); }
        catch (Throwable $ignored) { error_log('PASE: não foi possível mover um envio incompleto para a lixeira do Drive.'); }
    }
    if (!empty($created['path'])&&is_file($created['path'])) unlink($created['path']);
}
function storeUpload(array $u, ?string $cid, array $f, ?string $treePerson=null, ?array &$created=null): array {
    if ($cid) clientAccess($u,$cid); elseif (!staff($u)) fail('Canal não autorizado.',403);
    if (($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) fail('Não foi possível receber o arquivo. Verifique o limite de 100 MB.');
    $max=max(104857600,(int)config('max_upload')); if ($f['size']<1||$f['size']>$max) fail('O arquivo deve ter entre 1 byte e 100 MB.');
    $name=basename(str_replace('\\','/',$f['name'])); $name=preg_replace('/[\x00-\x1F\x7F]/u','',$name); $name=txt($name,190,true);
    $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION)); $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $types=['pdf'=>['application/pdf'],'jpg'=>['image/jpeg'],'jpeg'=>['image/jpeg'],'png'=>['image/png'],'webp'=>['image/webp'],'txt'=>['text/plain'],'csv'=>['text/plain','text/csv'],'docx'=>['application/zip','application/vnd.openxmlformats-officedocument.wordprocessingml.document'],'xlsx'=>['application/zip','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']];
    if (!isset($types[$ext])||!in_array($mime,$types[$ext],true)) fail('Formato permitido: PDF, JPG, PNG, WEBP, TXT, CSV, DOCX ou XLSX. O conteúdo deve corresponder ao formato.');
    $dir=dirname(__DIR__).'/storage/uploads'; if (!is_dir($dir)&&!mkdir($dir,0700,true)) fail('Não foi possível preparar o armazenamento.',500);
    $id=uid('f'); $storage=bin2hex(random_bytes(24));
    if (!move_uploaded_file($f['tmp_name'],$dir.'/'.$storage)) fail('Não foi possível armazenar o arquivo.',500);
    try {
        $driveId=uploadPathToDrive($dir.'/'.$storage,$name,$mime,$cid,$cid?'Clientes':'Empresa',$treePerson);
        $created=['driveId'=>$driveId,'path'=>$dir.'/'.$storage];
        query("INSERT INTO files(id,client_id,storage_name,drive_id,drive_status,original_name,mime,size,uploaded_by) VALUES(?,?,?,?, 'ready',?,?,?,?)",[$id,$cid,$storage,$driveId,$name,$mime,$f['size'],$u['id']]);
    }
    catch(Throwable $e) { discardNewUpload($created??['path'=>$dir.'/'.$storage]); throw $e; }
    return ['id'=>$id,'name'=>$name,'size'=>number_format($f['size']/1024,0,',','.').' KB','url'=>'file.php?id='.$id];
}
function uploadTreeDocument(array $u): void {
    if(isset($_POST['familyMemberId'])){uploadFamilyPersonDocument($u);return;}
    if (!staff($u)) fail('Ação reservada à equipe.',403);
    $cid=ident($_POST['client']??''); clientAccess($u,$cid);
    $index=filter_var($_POST['treeIndex']??null,FILTER_VALIDATE_INT);
    if ($index===false||$index===null||$index<0||$index>14) fail('Pessoa da árvore inválida.');
    $person=['name'=>txt($_POST['name']??'',80,true),'confirmed'=>choice($_POST['confirmed']??'false',['true','false'])==='true','source'=>txt($_POST['source']??'',500)];
    if (mb_strtolower($person['name'])==='não informado') fail('Informe o nome da pessoa antes de enviar documentos.');
    if ($person['confirmed']&&!$person['source']) fail('Informe a fonte da confirmação do parentesco.');
    db()->beginTransaction(); query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $cr=record('clients',$cid,true); if (!$cr) fail('Requerente não encontrado.',404); $c=payload($cr);
    if ((int)($_POST['clientVersion']??-1)!==(int)$cr['version']) fail('O cadastro do requerente mudou. Recarregue antes de enviar.',409);
    if (empty($c['research'])) fail('Pesquisa não contratada.');
    treeDriveParent((string)($c['driveUrl']??''));
    $r=record('families',$cid,true);
    if ((int)($_POST['version']??-1)!==(int)($r['version']??0)) fail('A árvore foi alterada em outra sessão. Recarregue antes de enviar.',409);
    $family=$r?payload($r):['id'=>$cid,'client'=>$cid,'people'=>array_map(fn($i)=>['name'=>$i===0?$c['name']:'Não informado','confirmed'=>false,'source'=>''],range(0,14))];
    $family['people'][$index]=$person;
    [$family]=validate('families',$cid,$family,$u,$r?payload($r):null);
    $created=null;
    $f=storeUpload($u,$cid,$_FILES['file']??[],$person['name'],$created);
    try {
    $id=uid('d'); $d=['id'=>$id,'client'=>$cid,'name'=>$f['name'],'person'=>$person['name'],'treeIndex'=>$index,'service'=>'pesquisa','status'=>'Recebido','date'=>'','note'=>'Documento da árvore • aguardando conferência.','size'=>$f['size'],'fileId'=>$f['id']];
    query('INSERT INTO documents(id,client_id,data) VALUES(?,?,?)',[$id,$cid,encode($d)]);
    if ($r) query('UPDATE families SET data=?,version=version+1 WHERE id=?',[encode($family),$cid]);
    else query('INSERT INTO families(id,client_id,data) VALUES(?,?,?)',[$cid,$cid,encode($family)]);
    invalidateResearch($cid); audit($u,'upload','documents',$id); audit($u,'save','families',$cid); db()->commit();
    } catch (Throwable $e) { if(db()->inTransaction()) db()->rollBack(); discardNewUpload($created??[]); throw $e; }
}
function uploadCompanyDocument(array $u): void {
    admin($u); $f=storeUpload($u,null,$_FILES['file']??[]); $id=uid('e');
    $title=txt($_POST['title']??$f['name'],190,true); $category=txt($_POST['category']??'Empresa',100,true); $notes=txt($_POST['notes']??'',1000);
    query('INSERT INTO company_documents(id,file_id,title,category,notes) VALUES(?,?,?,?,?)',[$id,$f['id'],$title,$category,$notes]); audit($u,'upload','company_documents',$id);
}
function uploadDocument(array $u): void {
    $cid=ident($_POST['client']??''); clientAccess($u,$cid); $c=clientPayload($cid); $id=($_POST['id']??'')?:uid('d'); ident($id);
    db()->beginTransaction(); query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll(); $r=record('documents',$id,true); $old=$r?payload($r):null;
    if ($r && ($r['client_id']!==$cid||(int)$r['version']!==(int)($_POST['version']??0))) fail('Documento alterado em outra sessão.',409);
    $service=choice($_POST['service']??'', ['pesquisa','passaporte']); if (empty($old['familyMemberId'])&&!($service==='pesquisa'?$c['research']:$c['passport'])) fail('Serviço não contratado.');
    $person=txt($_POST['person']??'',80,true); $date=day($_POST['date']??'');
    if ($old && !staff($u) && ($old['service']!==$service || $old['person']!==$person)) fail('Preserve o titular e o serviço da solicitação da equipe.');
    if (isset($old['treeIndex'])||isset($old['familyMemberId'])) { $person=$old['person']; $service='pesquisa'; }
    $f=storeUpload($u,$cid,$_FILES['file']??[],isset($old['treeIndex'])||isset($old['familyMemberId'])?$person:null);
    $d=['id'=>$id,'client'=>$cid,'name'=>$f['name'],'person'=>$person,'service'=>$service,'status'=>'Recebido','date'=>$date,'note'=>'Recebido em '.date('d/m/Y H:i').' • aguardando conferência.','size'=>$f['size'],'fileId'=>$f['id']];
    if (isset($old['treeIndex'])) $d['treeIndex']=$old['treeIndex'];
    if (isset($old['familyMemberId'])) $d['familyMemberId']=$old['familyMemberId'];
    if ($r) query('UPDATE documents SET data=?,version=version+1 WHERE id=?',[encode($d),$id]); else query('INSERT INTO documents(id,client_id,data) VALUES(?,?,?)',[$id,$cid,encode($d)]);
    if ($service==='pesquisa') invalidateResearch($cid); audit($u,'upload','documents',$id); db()->commit();
}
