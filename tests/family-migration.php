<?php
// Fixture e migração exclusivamente na homologação loopback, sem dados enviados ao Drive.
if(PHP_SAPI!=='cli')exit(1);
$stage=realpath(__DIR__.'/../../../tmp/homologacao');$app=$stage.'/app';
if(!str_contains(file_get_contents($app.'/app/google-drive.php'),'QA_TREE_DRIVE_SIMULATED'))throw new RuntimeException('Exige adaptador de homologação.');
require $app.'/app/bootstrap.php';require $app.'/app/records.php';
if(config('production')||config('db_host')!=='127.0.0.1'||(int)config('db_port')!==13316)throw new RuntimeException('Somente banco local isolado.');
$snapshot=$stage.'/family-migration-test.private.json';
if(($argv[1]??'')==='prepare'){
$fixture=json_decode(file_get_contents($stage.'/fixture.json'),true);$source=clientPayload($fixture['cid']);$suffix=bin2hex(random_bytes(4));$a='qa_family_import_a_'.$suffix;$b='qa_family_import_b_'.$suffix;
foreach([$a,$b] as $id){$c=$source;$c['id']=$id;$c['code']=$id;$c['name']=$id===$a?'QA legado A':'QA legado B';$c['email']=$id.'@example.invalid';$c['profile']['birthDate']='';$c['family']=['minors'=>[],'adultLinks'=>[],'payerClientId'=>''];foreach(['familyId','familyMemberId','familyMemberVersion','applicantAge','isApplicant','isPayer'] as $key)unset($c[$key]);if($id===$a){$c['family']['minors']=[['id'=>'dep_qa','name'=>'Dependente QA','birthDate'=>'2015-01-01']];$c['family']['adultLinks']=[['clientId'=>$b,'relation'=>'Irmã']];}query('INSERT INTO clients(id,data) VALUES(?,?)',[$id,encode($c)]);}
$people=array_map(fn($i)=>['name'=>$i===0?'QA legado A':($i===1?'Genitor QA':'Não informado'),'confirmed'=>false,'source'=>$i===1?'Certidão QA':''],range(0,14));query('INSERT INTO families(id,client_id,data) VALUES(?,?,?)',[$a,$a,encode(['id'=>$a,'client'=>$a,'people'=>$people])]);
$fid=uid('f');$did=uid('d');$storage=bin2hex(random_bytes(24));$bytes='Documento legado QA';file_put_contents($app.'/storage/uploads/'.$storage,$bytes);$uid=query("SELECT id FROM users WHERE username='qa_admin'")->fetchColumn();
query("INSERT INTO files(id,client_id,storage_name,original_name,mime,size,uploaded_by) VALUES(?,?,?,?,?,?,?)",[$fid,$a,$storage,'legado.txt','text/plain',strlen($bytes),$uid]);query('INSERT INTO documents(id,client_id,data) VALUES(?,?,?)',[$did,$a,encode(['id'=>$did,'client'=>$a,'name'=>'legado.txt','person'=>'Genitor QA','treeIndex'=>1,'fileId'=>$fid,'service'=>'pesquisa','status'=>'Recebido','date'=>'','note'=>'QA','size'=>'1 KB'])]);
$before=[];foreach(['clients','families','documents','files'] as $t)$before[$t]=query("SELECT * FROM `$t` ORDER BY id")->fetchAll();
file_put_contents($snapshot,encode(['before'=>$before,'a'=>$a,'b'=>$b]));echo "Fixture local de migração preparada.\n";exit;
}
$fixture=json_decode(file_get_contents($snapshot),true);$before=$fixture['before'];$a=$fixture['a'];$b=$fixture['b'];
foreach($before as $t=>$rows)if(query("SELECT * FROM `$t` ORDER BY id")->fetchAll()!==$rows)throw new RuntimeException('Dados originais alterados: '.$t);
$pa=familyMembership($a);$pb=familyMembership($b);if(!$pa||!$pb||$pa['familyId']!==$pb['familyId'])throw new RuntimeException('Vínculo familiar explícito perdido.');
$dep=array_filter(query('SELECT * FROM family_members WHERE family_id=?',[$pa['familyId']])->fetchAll(),fn($r)=>payload($r)['name']==='Dependente QA');$dep=payload(array_values($dep)[0]);if($dep['parentIds']!==[]||empty($dep['legacyLinks']))throw new RuntimeException('Dependência não deve presumir filiação.');
$genitor=query("SELECT id FROM family_members WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.legacyClientId'))=? AND JSON_EXTRACT(data,'$.legacyIndex')=1",[$a])->fetchColumn();if(!$genitor)throw new RuntimeException('Posição do documento legado perdida.');
$counts=[query('SELECT COUNT(*) FROM family_groups')->fetchColumn(),query('SELECT COUNT(*) FROM family_members')->fetchColumn()];
if(($argv[1]??'')==='verify-first'){ $fixture['counts']=$counts;file_put_contents($snapshot,encode($fixture)); }elseif($fixture['counts']!==$counts)throw new RuntimeException('Migração não idempotente.');
echo "OK migração, vínculos explícitos, dependente sem filiação presumida, documentos e tabelas originais preservados.\n";
