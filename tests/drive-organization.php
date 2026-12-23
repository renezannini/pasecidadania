<?php
// Apenas banco local de homologação e Google Drive inteiramente simulado.
declare(strict_types=1);
$stage=dirname(__DIR__,3).'/tmp/homologacao/app';
require $stage.'/app/bootstrap.php';
if(config('production')||!in_array(config('db_host'),['127.0.0.1','localhost'],true))exit("Exige banco local.\n");
require dirname(__DIR__).'/app/records.php';
require dirname(__DIR__).'/app/drive-organization.php';
function driveRow(): array{return query('SELECT * FROM system_settings WHERE id=1')->fetch();}
function googleAccessToken(): string{return 'SIMULATED';}
function ensureDriveRoot(?string $token=null): string{return 'simulated_root_0001';}
$folders=['simulated_root_0001'=>['id'=>'simulated_root_0001','name'=>'PASE','parents'=>[]]];
function ensureDriveFolder(string $name,?string $parent,string $token): string{
    global $folders;foreach($folders as $id=>$f)if($f['name']===$name&&$f['parents']===[$parent])return $id;
    $id='simulated_'.bin2hex(random_bytes(8));$folders[$id]=['id'=>$id,'name'=>$name,'parents'=>[$parent]];return $id;
}
function driveApi(string $method,string $url,string $token,?string $body=null,array $headers=[]): array{
    global $folders;if($method!=='GET')throw new RuntimeException('Teste bloqueou gravação remota.');
    if(str_contains($url,'/about?'))return ['user'=>['emailAddress'=>'qa@example.invalid']];
    $id=basename(parse_url($url,PHP_URL_PATH));if(!isset($folders[$id]))fail('Sem acesso.',404);
    return $folders[$id]+['mimeType'=>'application/vnd.google-apps.folder','trashed'=>false,'capabilities'=>['canAddChildren'=>true]];
}
function treeDriveParent(string $url): string{if(!preg_match('~^https://drive.google.com/drive/folders/([A-Za-z0-9_-]+)$~',$url,$m))fail('Link inválido.');return $m[1];}
function check(bool $ok,string $why): void{if(!$ok)throw new RuntimeException($why);}
function rejected(callable $fn,int $code): void{try{$fn();}catch(AppError $e){check($e->getCode()===$code,'Código de bloqueio');return;}throw new RuntimeException('Esperava bloqueio.');}
$saved=driveRow();$gid=uid('qa_drive_');$other=uid('qa_drive_');$p1=uid('qa_person_');$p2=uid('qa_person_');$u=['id'=>null,'role'=>'superadmin'];
try{
    query("UPDATE system_settings SET company_data='{}',drive_email='qa@example.invalid',drive_folder_id='simulated_root_0001' WHERE id=1");
    foreach([$gid,$other] as $id)query('INSERT INTO family_groups(id,name,notes) VALUES(?,?,?)',[$id,'Família QA','']);
    foreach([$p1,$p2] as $id)query('INSERT INTO family_members(id,family_id,data) VALUES(?,?,?)',[$id,$gid,encode(['name'=>'Pessoa homônima','birthDate'=>'','ageClass'=>'adult','placeholder'=>false])]);
    $a=driveProvision($u,['memberId'=>$p1]);$folder=driveOrganization()['people'][$p1]['id'];$family=driveOrganization()['groups'][$gid]['id'];
    check($folders[$folder]['parents']===[$family],'Pessoa dentro da família');
    $count=count($folders);driveProvision($u,['memberId'=>$p1]);check(count($folders)===$count,'Repetição não duplica');
    driveProvision($u,['memberId'=>$p2]);check(driveOrganization()['people'][$p2]['id']!==$folder,'Homônimos separados');
    query('UPDATE family_members SET data=? WHERE id=?',[encode(['name'=>'Nome corrigido','birthDate'=>'','ageClass'=>'adult']),$p1]);
    check(driveEnsurePerson($p1,'SIMULATED')===$folder,'Renomear preserva pasta');
    check(driveUploadDestination(null,'Clientes',null,$p1,'SIMULATED')===$folder,'Documento sem cliente vai para pessoa');
    check(driveUploadDestination(null,'Empresa',null,null,'SIMULATED')===driveOrganization()['internalId'],'Documentos internos separados');
    driveCompanyUpdate(fn($c)=>array_replace($c,['tradeName'=>'PASE QA']));check(driveOrganization()['people'][$p1]['id']===$folder,'Salvar empresa preserva vínculos');
    rejected(fn()=>driveProvision(['role'=>'client'],['memberId'=>$p1]),403);
    rejected(fn()=>saveFamilyDrive($u,['familyId'=>$other,'memberId'=>$p1,'version'=>1,'folderUrl'=>driveFolderUrl($folder)]),403);
    rejected(fn()=>saveFamilyDrive($u,['familyId'=>$gid,'version'=>0,'folderUrl'=>driveFolderUrl($folder)]),409);
    $foreign=ensureDriveFolder('Outra pasta','simulated_root_0001','SIMULATED');
    rejected(fn()=>saveFamilyDrive($u,['familyId'=>$gid,'memberId'=>$p1,'version'=>1,'folderUrl'=>driveFolderUrl($foreign)]),409);
    $copy=ensureDriveFolder('Cópia do Muse',$family,'SIMULATED');saveFamilyDrive($u,['familyId'=>$gid,'memberId'=>$p1,'version'=>1,'folderUrl'=>driveFolderUrl($copy)]);
    check(in_array($folder,driveOrganization()['people'][$p1]['previous'],true),'Vínculo anterior preservado');
    check(isset($folders[$folder]),'Original nunca excluído');
    echo "OK estrutura, repetição, homônimos, renomeação, destino individual, documentos internos, configuração, permissões, hierarquia e vínculo anterior.\n";
}finally{
    if(db()->inTransaction())db()->rollBack();
    query('DELETE FROM family_members WHERE family_id IN (?,?)',[$gid,$other]);query('DELETE FROM family_groups WHERE id IN (?,?)',[$gid,$other]);
    query('UPDATE system_settings SET company_data=?,drive_email=?,drive_folder_id=? WHERE id=1',[$saved['company_data'],$saved['drive_email'],$saved['drive_folder_id']]);
}
