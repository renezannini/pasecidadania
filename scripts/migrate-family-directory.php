<?php
// Execute pelo Terminal após backup. Nunca acessível pela web.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$appRoot=realpath($argv[1]??dirname(__DIR__));
if(!$appRoot||!is_file($appRoot.'/app/config.local.php')){fwrite(STDERR,"Informe o diretório da aplicação configurada, por exemplo /home/USUARIO/public_html/PASE.\n");exit(1);}
require $appRoot.'/app/bootstrap.php';require $appRoot.'/app/records.php';
if(!function_exists('familyAge'))require __DIR__.'/../app/family-directory.php';
try{
    $sql=file_get_contents(__DIR__.'/migrations/20261223_family_directory.sql');
    foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')query($statement);
    db()->beginTransaction();query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $count=0;$peopleCount=0;$imported=[];
    foreach(query('SELECT * FROM clients ORDER BY id')->fetchAll() as $row){
        $cid=$row['id'];if(query('SELECT id FROM family_members WHERE client_id=?',[$cid])->fetch())continue;
        $c=payload($row);$suffix=substr(hash('sha256',$cid),0,32);$gid='fg_legacy_'.$suffix;
        query('INSERT IGNORE INTO family_groups(id,name,notes) VALUES(?,?,?)',[$gid,mb_substr('Família '.$c['name'],0,190),'Grupo inicial importado do caso individual. Reúna famílias relacionadas após conferência; nenhuma associação foi presumida por sobrenome.']);
        $old=record('families',$cid);$legacy=$old?(payload($old)['people']??[]):[];
        $ids=array_map(fn($i)=>'fp_'.$suffix.'_'.$i,range(0,14));
        foreach(range(0,14) as $i){
            $x=$legacy[$i]??['name'=>$i===0?$c['name']:'Não informado','confirmed'=>false,'source'=>''];
            $birth=$i===0?($c['profile']['birthDate']??''):'';
            if($birth>date('Y-m-d'))$birth='';
            $p=['name'=>$x['name'],'birthDate'=>$birth,'ageClass'=>familyAge($birth),'isApplicant'=>$i===0?true:false,'isPayer'=>$i===0?null:false,'cpf'=>$i===0?($c['profile']['cpf']??''):'','email'=>$i===0?($c['email']??''):'','phone'=>$i===0?($c['phone']??''):'','parentIds'=>$i<7?[$ids[2*$i+1],$ids[2*$i+2]]:[],'partnerIds'=>[],'confirmed'=>(bool)($x['confirmed']??false),'source'=>$x['source']??'','legacyClientId'=>$cid,'legacyIndex'=>$i,'placeholder'=>$i!==0&&mb_strtolower(trim($x['name']))==='não informado','needsReview'=>true];
            query('INSERT INTO family_members(id,family_id,client_id,data) VALUES(?,?,?,?)',[$ids[$i],$gid,$i===0?$cid:null,encode($p)]);$peopleCount++;
        }
        foreach($c['family']['minors']??[] as $n=>$minor){
            $birth=$minor['birthDate']??'';if($birth>date('Y-m-d'))$birth='';
            $p=['name'=>$minor['name'],'birthDate'=>$birth,'ageClass'=>familyAge($birth,'minor'),'isApplicant'=>null,'isPayer'=>null,'cpf'=>'','email'=>'','phone'=>'','parentIds'=>[],'partnerIds'=>[],'legacyLinks'=>[['personId'=>$ids[0],'relation'=>'Dependente cadastrado; parentesco a confirmar']],'confirmed'=>false,'source'=>'Dependente preservado do cadastro anterior.','placeholder'=>false,'needsReview'=>true];
            query('INSERT INTO family_members(id,family_id,data) VALUES(?,?,?)',['fp_'.$suffix.'_dep_'.$n,$gid,encode($p)]);$peopleCount++;
        }
        $imported[$cid]=$c;$count++;
    }
    // Reúne somente vínculos familiares explícitos já existentes, nunca sobrenomes iguais.
    foreach($imported as $cid=>$c)foreach($c['family']['adultLinks']??[] as $link){
        $other=$link['clientId']??'';$a=query('SELECT * FROM family_members WHERE client_id=?',[$cid])->fetch();$b=query('SELECT * FROM family_members WHERE client_id=?',[$other])->fetch();if(!$a||!$b||$a['id']===$b['id'])continue;
        if($a['family_id']!==$b['family_id']){query('UPDATE family_members SET family_id=? WHERE family_id=?',[$a['family_id'],$b['family_id']]);query('UPDATE family_groups SET merged_into=? WHERE id=?',[$a['family_id'],$b['family_id']]);}
        $p=payload($a);$p['legacyLinks'][]=['personId'=>$b['id'],'relation'=>$link['relation']??'Familiar'];query('UPDATE family_members SET data=? WHERE id=?',[encode($p),$a['id']]);
    }
    $missing=(int)query('SELECT COUNT(*) FROM clients c LEFT JOIN family_members p ON p.client_id=c.id WHERE p.id IS NULL')->fetchColumn();
    if($missing)throw new RuntimeException('Há clientes sem família. Migração revertida.');
    db()->commit();echo "Famílias criadas: $count. Pessoas preservadas/importadas: $peopleCount. Clientes sem família: 0. Dados originais de clientes, documentos e árvores mantidos.\n";
}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();fwrite(STDERR,$e->getMessage()."\n");exit(1);}
