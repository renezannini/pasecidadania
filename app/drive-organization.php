<?php
declare(strict_types=1);

// Metadados em system_settings; não altera cadastros, links antigos ou arquivos.
function driveCompanyUpdate(callable $change): void {
    $own=!db()->inTransaction();if($own)db()->beginTransaction();
    try{$r=query('SELECT company_data FROM system_settings WHERE id=1 FOR UPDATE')->fetch();
        $company=json_decode($r['company_data']??'{}',true)?:[];
        query('UPDATE system_settings SET company_data=? WHERE id=1',[encode($change($company))]);
        if($own)db()->commit();
    }catch(Throwable $e){if($own&&db()->inTransaction())db()->rollBack();throw $e;}
}
function driveOrganization(): array { $r=driveRow();return (json_decode($r['company_data']?:'{}',true)?:[])['_drive']??[]; }
function driveFolderUrl(?string $id): string {return $id?'https://drive.google.com/drive/folders/'.rawurlencode($id):'';}
function driveOrganizationPayload(): array {
    $o=driveOrganization();$r=driveRow();$out=['rootUrl'=>driveFolderUrl($r['drive_folder_id']),'pickerKey'=>$o['pickerKey']??'','projectNumber'=>$o['projectNumber']??''];
    foreach(['families','internal','other'] as $k)$out[$k.'Url']=driveFolderUrl($o[$k.'Id']??null);
    return $out;
}
function driveRemember(array $values): void {driveCompanyUpdate(function($c)use($values){$c['_drive']=array_replace($c['_drive']??[],$values);return $c;});}
function driveWithLock(callable $work): mixed {
    if((int)query("SELECT GET_LOCK('pase-drive-organization',30)")->fetchColumn()!==1)fail('Outra operação está preparando o Drive. Tente novamente.',409);
    try{return $work();}finally{query("SELECT RELEASE_LOCK('pase-drive-organization')");}
}
function driveWritableFolder(string $id,string $token,?string $parent=null): array {
    try{$m=driveApi('GET','https://www.googleapis.com/drive/v3/files/'.rawurlencode($id).'?fields=id,name,mimeType,trashed,parents,capabilities(canAddChildren)&supportsAllDrives=true',$token);}
    catch(AppError $e){fail('A PASE não tem acesso a esta pasta. Autorize-a em Escolher pasta no Google ou use uma pasta criada pelo sistema.',409);}
    if(($m['mimeType']??'')!=='application/vnd.google-apps.folder'||($m['trashed']??false)||!($m['capabilities']['canAddChildren']??false))fail('Selecione uma pasta ativa com permissão para adicionar documentos.',409);
    if($parent&&!in_array($parent,$m['parents']??[],true))fail('A pasta deve estar diretamente dentro da pasta indicada na organização da PASE.',409);
    return $m;
}
function driveCheckAccount(string $token): void {
    $m=driveApi('GET','https://www.googleapis.com/drive/v3/about?fields=user(emailAddress)',$token);
    if(strcasecmp($m['user']['emailAddress']??'',driveRow()['drive_email'])!==0)fail('A conta autorizada difere do e-mail configurado. Reconecte o Drive na conta da PASE.',409);
}
function drivePrepareStructure(string $token): array {
    $root=ensureDriveRoot($token);driveWritableFolder($root,$token);$o=driveOrganization();$changes=[];
    foreach(['families'=>'Famílias','internal'=>'Assuntos internos PASE','other'=>'Outros Assuntos'] as $k=>$name){
        $id=$o[$k.'Id']??'';
        if($id)driveWritableFolder($id,$token,$root);else{$id=ensureDriveFolder($name,$root,$token);$changes[$k.'Id']=$id;}
        $o[$k.'Id']=$id;
    }
    if($changes)driveRemember($changes);return $o;
}
function driveEnsureFamily(string $gid,string $token): string {
    $g=familyGroup($gid);$o=driveOrganization();$link=$o['groups'][$gid]??null;
    // Vínculos já cadastrados são estáveis mesmo se o nome mudar.
    if($link){driveWritableFolder($link['id'],$token);return $link['id'];}
    $o=drivePrepareStructure($token);$id=ensureDriveFolder($g['name'].' ['.$gid.']',$o['familiesId'],$token);
    $groups=driveOrganization()['groups']??[];$groups[$gid]=['id'=>$id];driveRemember(['groups'=>$groups]);return $id;
}
function driveEnsurePerson(string $pid,string $token): string {
    $r=query('SELECT * FROM family_members WHERE id=?',[$pid])->fetch();if(!$r)fail('Pessoa não encontrada.',404);
    $p=familyMemberPayload($r);if(($p['placeholder']??false)||mb_strtolower($p['name'])==='não informado')fail('Preencha o nome da pessoa antes de preparar a pasta.');
    $parent=driveEnsureFamily($r['family_id'],$token);$o=driveOrganization();$link=$o['people'][$pid]??null;
    if($link&&($link['parentId']??'')===$parent){driveWritableFolder($link['id'],$token,$parent);return $link['id'];}
    $id=ensureDriveFolder($p['name'].' ['.$pid.']',$parent,$token);
    $people=$o['people']??[];$people[$pid]=['id'=>$id,'parentId'=>$parent,'previous'=>$link?array_values(array_unique(array_merge($link['previous']??[],[$link['id']]))):[]];
    driveRemember(['people'=>$people]);return $id;
}
function driveProvision(array $u,array $d): array {
    if(!staff($u))fail('Acesso reservado à equipe.',403);requireFamilyDirectory();
    return driveWithLock(function()use($u,$d){$token=googleAccessToken();driveCheckAccount($token);drivePrepareStructure($token);
        $gid=isset($d['familyId'])?ident($d['familyId']):null;$pid=isset($d['memberId'])?ident($d['memberId']):null;
        if($pid)driveEnsurePerson($pid,$token);
        elseif($gid)driveEnsureFamily($gid,$token);
        else{admin($u);foreach(query('SELECT id FROM family_groups WHERE merged_into IS NULL ORDER BY id')->fetchAll() as $g)driveEnsureFamily($g['id'],$token);}
        audit($u,'prepare','drive',$pid??$gid??'structure');return driveOrganizationPayload();
    });
}
function driveProvisionAfterSave(array $u,?string $gid=null,?string $pid=null): void {
    if(!driveRow()['google_refresh_token'])return;
    try{driveProvision($u,$pid?['memberId'=>$pid]:['familyId'=>$gid]);}
    catch(Throwable $e){$_SESSION['driveNotice']='Cadastro salvo; pasta do Drive pendente. '.$e->getMessage();}
}
function saveDriveOrganization(array $u,array $d): void {
    admin($u);driveWithLock(function()use($u,$d){$token=googleAccessToken();driveCheckAccount($token);$r=driveRow();$o=driveOrganization();
        $root=txt($d['rootUrl']??'',500);$root=$root!==''?treeDriveParent($root):($r['drive_folder_id']??'');
        if(!$root)fail('Prepare a estrutura ou escolha a pasta principal.');driveWritableFolder($root,$token);
        if($r['drive_folder_id']&&$root!==$r['drive_folder_id']&&!empty($o['groups']))fail('Há famílias vinculadas. Preserve a pasta principal e os vínculos existentes.',409);
        $ids=[];foreach(['families','internal','other'] as $k){$url=txt($d[$k.'Url']??'',500);$id=$url!==''?treeDriveParent($url):($o[$k.'Id']??'');if($id){driveWritableFolder($id,$token,$root);$ids[$k.'Id']=$id;}}
        if(count(array_unique(array_values($ids)))!==count($ids))fail('Use uma pasta diferente para cada assunto.');
        $key=txt($d['pickerKey']??'',190);$project=txt($d['projectNumber']??'',30);if($project!==''&&!ctype_digit($project))fail('O número do projeto deve conter apenas números.');
        query('UPDATE system_settings SET drive_folder_id=? WHERE id=1',[$root]);driveRemember($ids+['pickerKey'=>$key,'projectNumber'=>$project]);audit($u,'update','settings','drive-organization');
    });
}
function saveFamilyDrive(array $u,array $d): void {
    if(!staff($u))fail('Acesso reservado à equipe.',403);requireFamilyDirectory();
    driveWithLock(function()use($u,$d){$gid=ident($d['familyId']??'');$g=familyGroup($gid);if((int)($d['version']??0)!==(int)$g['version'])fail('A família mudou. Reabra o vínculo.',409);
        $pid=!empty($d['memberId'])?ident($d['memberId']):null;$token=googleAccessToken();driveCheckAccount($token);
        $id=treeDriveParent(txt($d['folderUrl']??'',500,true));$o=drivePrepareStructure($token);
        if($pid){$r=query('SELECT * FROM family_members WHERE id=?',[$pid])->fetch();if(!$r||$r['family_id']!==$gid)fail('Pessoa de outra família.',403);$parent=driveEnsureFamily($gid,$token);$type='people';$key=$pid;}
        else{$parent=$o['familiesId'];$type='groups';$key=$gid;}
        driveWritableFolder($id,$token,$parent);$o=driveOrganization();
        foreach($o[$type]??[] as $other=>$v)if($other!==$key&&$v['id']===$id)fail('Esta pasta já pertence a outro cadastro.',409);
        $links=$o[$type]??[];$old=$links[$key]??null;
        $links[$key]=['id'=>$id,'parentId'=>$parent,'previous'=>$old?array_values(array_unique(array_merge($old['previous']??[],[$old['id']]))):[]];
        driveRemember([$type=>$links]);audit($u,'link','drive',$key);
    });
}
function drivePickerConfig(array $u): array {
    if(!staff($u))fail('Acesso reservado à equipe.',403);$o=driveOrganization();
    if(empty($o['pickerKey'])||empty($o['projectNumber']))fail('Configure a chave do Google Picker e o número do projeto nas configurações do Drive.',409);
    return ['token'=>googleAccessToken(),'key'=>$o['pickerKey'],'appId'=>$o['projectNumber']];
}
function driveUploadDestination(?string $cid,string $area,?string $person,?string $pid,string $token): string {
    return driveWithLock(function()use($cid,$area,$person,$pid,$token){driveCheckAccount($token);
        if($pid){$r=query('SELECT * FROM family_members WHERE id=?',[$pid])->fetch();if(!$r)fail('Pessoa não encontrada.',404);
            if($cid){$link=familyMembership($cid);if(!$link||$link['familyId']!==$r['family_id'])fail('Pessoa de outra família.',403);}
            return driveEnsurePerson($pid,$token);
        }
        if($cid&&($link=familyMembership($cid))){
            if($person!==null){$matches=[];foreach(query('SELECT * FROM family_members WHERE family_id=?',[$link['familyId']])->fetchAll() as $r)if(familyMemberPayload($r)['name']===$person)$matches[]=$r['id'];
                if(count($matches)!==1)fail('Selecione a pessoa pela árvore da família para evitar nomes ambíguos.',409);return driveEnsurePerson($matches[0],$token);}
            return driveEnsurePerson($link['id'],$token);
        }
        // Documentos corporativos e anexos internos não entram em pastas de clientes.
        if(!$cid){$o=drivePrepareStructure($token);return $area==='Outros Assuntos'?$o['otherId']:$o['internalId'];}
        // Compatibilidade anterior à migração do cadastro de famílias.
        if($person!==null)return treeDriveFolder($cid,$person,$token);
        fail('Vincule o cliente a uma família antes de enviar documentos.',409);
    });
}
