<?php
declare(strict_types=1);

function familyDirectoryReady(): bool {
    static $ready=null;
    return $ready??=featureTable('family_groups')&&featureTable('family_members');
}
function requireFamilyDirectory(): void {
    if(!familyDirectoryReady()) fail('Aplique a migração de famílias e execute o importador dos cadastros existentes.',503);
}
function familyAge(string $birth,string $fallback='unknown'): string {
    if($birth==='')return $fallback;
    if($birth>date('Y-m-d'))fail('Nascimento não pode estar no futuro.');
    return (new DateTimeImmutable($birth))->diff(new DateTimeImmutable('today'))->y>=18?'adult':'minor';
}
function familyMemberPayload(array $row): array {
    $p=payload($row);$p['id']=$row['id'];$p['familyId']=$row['family_id'];$p['clientId']=$row['client_id'];$p['version']=(int)$row['version'];
    $p['ageClass']=familyAge($p['birthDate']??'',$p['ageClass']??'unknown');return $p;
}
function familyDirectoryPayload(array $u): array {
    $ready=familyDirectoryReady();
    if(!$ready||!staff($u))return ['available'=>$ready,'groups'=>[],'people'=>[]];
    $groups=query('SELECT * FROM family_groups WHERE merged_into IS NULL ORDER BY name,id')->fetchAll();
    $people=array_map('familyMemberPayload',query('SELECT * FROM family_members ORDER BY id')->fetchAll());
    $drive=driveOrganization();
    foreach($groups as &$g)$g['driveUrl']=driveFolderUrl($drive['groups'][$g['id']]['id']??null);unset($g);
    foreach($people as &$p)$p['driveUrl']=driveFolderUrl($drive['people'][$p['id']]['id']??null);unset($p);
    $missing=(int)query('SELECT COUNT(*) FROM clients c LEFT JOIN family_members p ON p.client_id=c.id WHERE p.id IS NULL')->fetchColumn();
    return ['available'=>true,'groups'=>$groups,'people'=>$people,'unassignedClients'=>$missing];
}
function familyMembership(string $cid): ?array {
    if(!familyDirectoryReady())return null;
    $r=query('SELECT * FROM family_members WHERE client_id=?',[$cid])->fetch();return $r?familyMemberPayload($r):null;
}
function familyLock(): void {
    db()->beginTransaction();query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    query('SELECT id FROM family_groups ORDER BY id FOR UPDATE')->fetchAll();
}
function familyGroup(string $id): array {
    $g=query('SELECT * FROM family_groups WHERE id=? AND merged_into IS NULL',[$id])->fetch();
    if(!$g)fail('Família não encontrada.',404);return $g;
}
function saveFamilyGroup(array $u,array $d): void {
    if(!staff($u))fail('Acesso reservado à equipe.',403);requireFamilyDirectory();familyLock();
    $id=ident($d['id']??uid('fg'));$name=txt($d['name']??'',190,true);$notes=txt($d['notes']??'',3000);
    $old=query('SELECT * FROM family_groups WHERE id=?',[$id])->fetch();
    if((int)($d['version']??0)!==(int)($old['version']??0))fail('A família foi alterada em outra sessão.',409);
    if($old&&$old['merged_into'])fail('Esta família já foi reunida a outra.',409);
    if($old)query('UPDATE family_groups SET name=?,notes=?,version=version+1 WHERE id=?',[$name,$notes,$id]);
    else query('INSERT INTO family_groups(id,name,notes) VALUES(?,?,?)',[$id,$name,$notes]);
    audit($u,$old?'update':'create','family_groups',$id);db()->commit();
}
function familyValidateRelations(string $id,string $gid,array $parents,array $partners): void {
    $rows=query('SELECT id,data FROM family_members WHERE family_id=?',[$gid])->fetchAll();$map=[];$couples=[];
    foreach($rows as $r){$p=payload($r);$map[$r['id']]=$p['parentIds']??[];$couples[$r['id']]=$p['partnerIds']??[];}
    foreach(array_merge($parents,$partners) as $other)if($other===$id||!isset($map[$other]))fail('O parentesco deve ligar pessoas diferentes da mesma família.');
    $map[$id]=$parents;$couples[$id]=$partners;$visiting=[];$done=[];
    $walk=function($node)use(&$walk,&$visiting,&$done,$map){if(isset($visiting[$node]))fail('O parentesco criaria um ciclo entre ascendentes e descendentes.');if(isset($done[$node]))return;$visiting[$node]=true;foreach($map[$node]??[] as $parent)$walk($parent);unset($visiting[$node]);$done[$node]=true;};
    foreach(array_keys($map) as $node)$walk($node);
    // Parceiros não podem ser ascendentes ou descendentes entre si.
    $ancestors=function($node,$target)use($map){$todo=$map[$node]??[];$seen=[];while($todo){$p=array_pop($todo);if($p===$target)return true;if(isset($seen[$p]))continue;$seen[$p]=true;foreach($map[$p]??[] as $ancestor)$todo[]=$ancestor;}return false;};
    foreach($couples as $person=>$links)foreach($links as $other)if($ancestors($person,$other)||$ancestors($other,$person))fail('Ascendentes e descendentes não podem ser ligados como casal.');
}
function normalizeFamilyPerson(array $d,?array $old=null): array {
    $name=txt($d['name']??'',100,true);if(mb_strtolower($name)==='não informado')fail('Informe o nome da pessoa.');
    $birth=day($d['birthDate']??'');$age=choice($d['ageClass']??'', ['adult','minor']);$age=familyAge($birth,$age);
    $app=choice($d['isApplicant']??null,[true,false]);$payer=$app?choice($d['isPayer']??null,[true,false]):false;
    $parents=$d['parentIds']??[];$partners=$d['partnerIds']??[];
    if(!is_array($parents)||!is_array($partners)||count($parents)>2||count($partners)>10)fail('Informe até dois genitores e até dez vínculos conjugais.');
    $parents=array_values(array_unique(array_map('ident',$parents)));$partners=array_values(array_unique(array_map('ident',$partners)));
    $email=txt($d['email']??'',190);if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))fail('E-mail inválido.');
    $out=['name'=>$name,'birthDate'=>$birth,'ageClass'=>$age,'isApplicant'=>$app,'isPayer'=>$payer,'cpf'=>txt($d['cpf']??'',190),'email'=>$email,'phone'=>txt($d['phone']??'',40),'parentIds'=>$parents,'partnerIds'=>$partners,'confirmed'=>(bool)($d['confirmed']??false),'source'=>txt($d['source']??'',500),'placeholder'=>false];
    if($out['confirmed']&&!$out['source'])fail('Informe a fonte documental da confirmação.');
    foreach(['legacyClientId','legacyIndex','needsReview','legacyLinks'] as $key)if(isset($old[$key]))$out[$key]=$old[$key];$out['needsReview']=false;
    return $out;
}
function saveFamilyPerson(array $u,array $d): void {
    if(!staff($u))fail('Acesso reservado à equipe.',403);requireFamilyDirectory();familyLock();
    $gid=ident($d['familyId']??'');familyGroup($gid);$id=ident($d['id']??uid('fp'));
    $row=query('SELECT * FROM family_members WHERE id=? FOR UPDATE',[$id])->fetch();$old=$row?payload($row):null;
    if($row&&$row['family_id']!==$gid)fail('Use Reunir famílias para preservar todos os parentescos ao mudar a família.',409);
    if((int)($d['version']??0)!==(int)($row['version']??0))fail('A pessoa foi alterada em outra sessão.',409);
    $p=normalizeFamilyPerson($d,$old);familyValidateRelations($id,$gid,$p['parentIds'],$p['partnerIds']);
    if($row&&$row['client_id']){
        $cr=record('clients',$row['client_id'],true);if((int)($d['clientVersion']??-1)!==(int)$cr['version'])fail('O cadastro do cliente mudou. Reabra a pessoa antes de salvar.',409);
        if($p['email']==='')fail('Informe o e-mail da pessoa vinculada ao cadastro de cliente.');
        $c=payload($cr);$c['name']=$p['name'];$c['phone']=$p['phone'];if($p['email']!=='')$c['email']=$p['email'];$c['profile']['birthDate']=$p['birthDate'];$c['profile']['cpf']=$p['cpf'];
        $c['familyId']=$gid;$c['familyMemberId']=$id;$c['applicantAge']=$p['ageClass'];$c['isApplicant']=$p['isApplicant'];$c['isPayer']=$p['isPayer'];
        query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cr['id']]);
    }
    if($row)query('UPDATE family_members SET data=?,version=version+1 WHERE id=?',[encode($p),$id]);
    else query('INSERT INTO family_members(id,family_id,data) VALUES(?,?,?)',[$id,$gid,encode($p)]);
    query('UPDATE family_groups SET version=version+1 WHERE id=?',[$gid]);
    foreach(query('SELECT client_id FROM family_members WHERE family_id=? AND client_id IS NOT NULL',[$gid])->fetchAll() as $c)invalidateResearch($c['client_id']);
    audit($u,$row?'update':'create','family_members',$id);db()->commit();
}
function mergeFamilyGroups(array $u,array $d): void {
    admin($u);requireFamilyDirectory();familyLock();$from=ident($d['from']??'');$to=ident($d['to']??'');if($from===$to)fail('Selecione famílias diferentes.');
    $a=familyGroup($from);$b=familyGroup($to);
    if((int)($d['fromVersion']??0)!==(int)$a['version']||(int)($d['toVersion']??0)!==(int)$b['version'])fail('As famílias foram alteradas. Reabra a reunião.',409);
    query('UPDATE family_members SET family_id=?,version=version+1 WHERE family_id=?',[$to,$from]);
    query('UPDATE family_groups SET merged_into=?,version=version+1 WHERE id=?',[$to,$from]);query('UPDATE family_groups SET version=version+1 WHERE id=?',[$to]);
    foreach(query('SELECT client_id FROM family_members WHERE family_id=? AND client_id IS NOT NULL',[$to])->fetchAll() as $c)invalidateResearch($c['client_id']);
    audit($u,'merge','family_groups',$from.' > '.$to);db()->commit();
}
function validateClientFamily(string $id,array &$d,?array $old): void {
    if(!familyDirectoryReady()){if(!$old)requireFamilyDirectory();return;}
    $link=familyMembership($id);
    if($old&&!$link)fail('Execute a migração dos clientes existentes para famílias antes de editar este cadastro.',409);
    if(!$link&&empty($d['familyId']))fail('Cadastre e selecione uma família antes de cadastrar a pessoa.');
    $gid=ident($d['familyId']??$link['familyId']??'');
    if($link&&$gid!==$link['familyId']){
        $alias=$gid;$seen=[];while($alias!==$link['familyId']&&!isset($seen[$alias])){$seen[$alias]=true;$next=query('SELECT merged_into FROM family_groups WHERE id=?',[$alias])->fetchColumn();if(!$next)break;$alias=$next;}
        if($alias!==$link['familyId'])fail('Reúna as famílias antes de mover este cliente.',409);$gid=$link['familyId'];
    }
    familyGroup($gid);
    $member=$d['familyMemberId']??$link['id']??'';
    if($link&&$member!==''&&$member!==$link['id'])fail('Este cliente já possui uma pessoa vinculada.',409);
    if($member!==''){$r=query('SELECT * FROM family_members WHERE id=?', [ident($member)])->fetch();if(!$r||$r['family_id']!==$gid||($r['client_id']&&$r['client_id']!==$id))fail('Pessoa não disponível nesta família.');if(!$old&&(int)($d['familyMemberVersion']??-1)!==(int)$r['version'])fail('A pessoa foi alterada. Reabra o cadastro.',409);}
    $d['familyId']=$gid;$d['familyMemberId']=$member;
    if(!$old||array_key_exists('applicantAge',$d)){
        $birth=$d['profile']['birthDate']??'';
        $d['applicantAge']=$birth!==''?familyAge($birth):choice($d['applicantAge']??$link['ageClass']??'', ['adult','minor']);
        $d['isApplicant']=choice($d['isApplicant']??true,[true,false]);$d['isPayer']=$d['isApplicant']?choice($d['isPayer']??null,[true,false]):false;
    }
}
function uploadFamilyPersonDocument(array $u): void {
    if(!staff($u))fail('Acesso reservado à equipe.',403);requireFamilyDirectory();familyLock();
    $id=ident($_POST['familyMemberId']??'');$r=query('SELECT * FROM family_members WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)fail('Pessoa não encontrada.',404);$p=familyMemberPayload($r);
    if((int)($_POST['memberVersion']??0)!==(int)$r['version'])fail('A pessoa foi alterada. Reabra antes de enviar.',409);
    if($p['placeholder']??false)fail('Preencha o nome da pessoa antes de enviar documentos.');
    $cid=($_POST['client']??'')!==''?ident($_POST['client']):null;
    if($cid){clientAccess($u,$cid);$link=familyMembership($cid);
        if(!$link||$link['familyId']!==$r['family_id'])fail('Selecione um cadastro desta família.',403);
        $cr=record('clients',$cid,true);if((int)($_POST['clientVersion']??0)!==(int)$cr['version'])fail('O cadastro mudou. Reabra antes de enviar.',409);
    }
    $created=null;$f=storeUpload($u,$cid,$_FILES['file']??[],$p['name'],$created,$id);
    try{
        $docId=uid('d');$d=['id'=>$docId,'client'=>$cid??'','name'=>$f['name'],'person'=>$p['name'],'familyMemberId'=>$id,'service'=>'pesquisa','status'=>'Recebido','date'=>'','note'=>'Documento da pessoa na árvore familiar • aguardando conferência.','size'=>$f['size'],'fileId'=>$f['id']];
        query('INSERT INTO documents(id,client_id,data) VALUES(?,?,?)',[$docId,$cid,encode($d)]);
        foreach(query('SELECT client_id FROM family_members WHERE family_id=? AND client_id IS NOT NULL',[$r['family_id']])->fetchAll() as $c)invalidateResearch($c['client_id']);
        audit($u,'upload','documents',$docId);db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();discardNewUpload($created??[]);throw $e;}
}
function syncClientFamily(string $id,array $d): void {
    if(!familyDirectoryReady())return;
    $link=familyMembership($id);$gid=$d['familyId']??$link['familyId']??'';if($gid==='')return;
    $row=$link?query('SELECT * FROM family_members WHERE id=?',[$link['id']])->fetch():(!empty($d['familyMemberId'])?query('SELECT * FROM family_members WHERE id=?',[$d['familyMemberId']])->fetch():null);
    $p=$row?payload($row):['parentIds'=>[],'partnerIds'=>[],'confirmed'=>false,'source'=>''];
    $p=array_replace($p,['name'=>$d['name'],'birthDate'=>$d['profile']['birthDate']??'','cpf'=>$d['profile']['cpf']??'','email'=>$d['email'],'phone'=>$d['phone'],'ageClass'=>$d['applicantAge']??$p['ageClass']??'unknown','isApplicant'=>$d['isApplicant']??$p['isApplicant']??true,'isPayer'=>$d['isPayer']??$p['isPayer']??null,'placeholder'=>false]);
    if($row){if($row['client_id']&&$row['client_id']!==$id)fail('Pessoa já vinculada a outro cliente.',409);query('UPDATE family_members SET data=?,client_id=?,version=version+1 WHERE id=?',[encode($p),$id,$row['id']]);}
    else query('INSERT INTO family_members(id,family_id,client_id,data) VALUES(?,?,?,?)',[uid('fp'),$gid,$id,encode($p)]);
    query('UPDATE family_groups SET version=version+1 WHERE id=?',[$gid]);
}
