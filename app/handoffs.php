<?php
declare(strict_types=1);

function activeAssignee(int $id): array {
    $u=query("SELECT id,name FROM users WHERE id=? AND active=1 AND role<>'client'",[$id])->fetch();
    if(!$u)fail('Selecione um usuário ativo da equipe.');return $u;
}
function protectStageOwner(array &$p,?array $old,array $u): void {
    $p['stageOwners']=$old['stageOwners']??[];$p['ownerHistory']=$old['ownerHistory']??[];$p['ownerId']=$old['ownerId']??null;
    if($old && $p['owner']!==$old['owner'])fail('Troque o responsável por uma solicitação de encaminhamento, sujeita ao aceite.',403);
    if(!$old || (string)$p['stage']!==(string)$old['stage']) {
        $from=$old['owner']??'';$assignment=$p['stageOwners'][(string)$p['stage']]??null;
        if($assignment){$target=activeAssignee((int)$assignment['id']);$p['owner']=$target['name'];$p['ownerId']=(int)$target['id'];}
        $p['ownerHistory'][]=['stage'=>(string)$p['stage'],'from'=>$from,'to'=>$p['owner'],'by'=>$u['id'],'at'=>date(DATE_ATOM),'event'=>$old?'Entrada na etapa':'Abertura'];
    }
}
function handoffRecord(string $entity,string $id,bool $lock=false): array {
    choice($entity,['consularCases','research','passport']);$dbEntity=$entity==='consularCases'?$entity:'clients';
    $row=record($dbEntity,$id,$lock);if(!$row)fail('Processo não encontrado.',404);$container=payload($row);
    $p=$entity==='consularCases'?$container:($container[$entity]??null);if(!$p)fail('Serviço não contratado.');
    return [$row,$container,$p,$entity==='consularCases'?$row['client_id']:$id];
}
function knownHandoffStage(string $entity,string $stage,array $p): void {
    if($entity==='research'){choice($stage,['0','1','2','3','4']);return;}
    if($entity==='passport'){choice($stage,['0','1','2','3','4','5']);return;}
    choice($stage,array_unique(array_merge([(string)$p['stage']],['Cadastro','Contrato e entrada','Proposta e negociação','Conferência dos documentos','Certidões e retificações','Tradução','Apostilamento','Montagem da pasta','Protocolo / ação ajuizada','Acompanhamento','Resultado','Cobrança do saldo','Entrega e próximo serviço','Documentos','AIRE / pré-requisitos','Agendamento','Em execução','Protocolo','Aguardando retorno','Agendado','Em atendimento','Concluído e próximo serviço','Concluído'])));
}
function handoffPayload(array $u,bool $pendingOnly=false): array {
    if(!staff($u))fail('Acesso reservado à equipe.',403);
    if(!featureTable('case_handoffs'))return ['available'=>false,'requests'=>[]];
    $where=$pendingOnly?" WHERE h.status='Pendente'":'';
    return ['available'=>true,'requests'=>query("SELECT h.*,JSON_UNQUOTE(JSON_EXTRACT(c.data,'$.name')) client_name FROM case_handoffs h JOIN clients c ON c.id=h.client_id".$where.' ORDER BY h.created_at DESC,h.id DESC LIMIT 200')->fetchAll()];
}
function requestHandoff(array $u,array $d): void {
    if(!staff($u))fail('Ação reservada à equipe.',403);requireFeature('case_handoffs');
    $entity=txt($d['entity']??'',30,true);$id=ident($d['process']??'');$stage=txt($d['stage']??'',190,true);$target=activeAssignee((int)number($d['target']??0,1,PHP_INT_MAX));$reason=txt($d['reason']??'',2000,true);
    if((int)$target['id']===$u['id'])fail('Selecione outro usuário para solicitar o encaminhamento.');
    db()->beginTransaction();query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    [$row,$container,$p,$cid]=handoffRecord($entity,$id,true);knownHandoffStage($entity,$stage,$p);
    if(query("SELECT id FROM case_handoffs WHERE entity=? AND record_id=? AND stage=? AND status='Pendente' LIMIT 1",[$entity,$id,$stage])->fetch())fail('Já existe uma solicitação pendente para esta etapa.',409);
    $from=$p['stageOwners'][$stage]['name']??$p['owner'];if($from===$target['name'])fail('Este usuário já é o responsável da etapa.');
    $request=uid('handoff');query('INSERT INTO case_handoffs(id,entity,record_id,client_id,stage,from_name,requester_id,requester_name,target_id,target_name,reason) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$request,$entity,$id,$cid,$stage,$from,$u['id'],$u['name'],$target['id'],$target['name'],$reason]);
    audit($u,'request','case_handoffs',$request);db()->commit();
}
function respondHandoff(array $u,array $d): void {
    if(!staff($u))fail('Ação reservada à equipe.',403);requireFeature('case_handoffs');
    $id=ident($d['id']??'');$action=choice($d['decision']??'',['accept','return','forward','cancel']);$response=txt($d['response']??'',2000,$action!=='accept');
    db()->beginTransaction();query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $r=query('SELECT * FROM case_handoffs WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)fail('Solicitação não encontrada.',404);
    if($action==='cancel'){if((int)$r['requester_id']!==$u['id']&&!in_array($u['role'],['admin','superadmin'],true))fail('Somente o solicitante ou administrador pode cancelar.',403);}
    elseif((int)$r['target_id']!==$u['id'])fail('Somente o usuário solicitado pode responder.',403);
    if($r['status']!=='Pendente')fail('Solicitação já respondida.',409);
    [$row,$container,$p,$cid]=handoffRecord($r['entity'],$r['record_id'],true);
    $status=['accept'=>'Aceita','return'=>'Devolvida','forward'=>'Encaminhada','cancel'=>'Cancelada'][$action];
    if($action==='accept') {
        activeAssignee($u['id']);
        $current=(string)$p['stage']===$r['stage'];
        $owner=$current?$p['owner']:($p['stageOwners'][$r['stage']]['name']??$r['from_name']);
        if($owner!==$r['from_name'])fail('O responsável mudou desde a solicitação. Cancele e solicite novamente.',409);
        $p['stageOwners'][$r['stage']]=['id'=>$u['id'],'name'=>$u['name'],'acceptedAt'=>date(DATE_ATOM),'request'=>$id];
        if($current){$p['owner']=$u['name'];$p['ownerId']=$u['id'];}
        $p['ownerHistory'][]=['stage'=>$r['stage'],'from'=>$r['from_name'],'to'=>$u['name'],'by'=>$u['id'],'at'=>date(DATE_ATOM),'event'=>'Aceite','request'=>$id];
        if($r['entity']==='consularCases')query('UPDATE consularcases SET data=?,version=version+1 WHERE id=?',[encode($p),$r['record_id']]);
        else{$container[$r['entity']]=$p;query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($container),$r['record_id']]);}
    }
    if($action==='forward') {
        $target=activeAssignee((int)number($d['target']??0,1,PHP_INT_MAX));if((int)$target['id']===$u['id'])fail('Selecione outra pessoa.');
        if($target['name']===$r['from_name'])fail('Para devolver ao responsável atual, use Recusar e devolver.');
        $next=uid('handoff');query('INSERT INTO case_handoffs(id,entity,record_id,client_id,stage,from_name,requester_id,requester_name,target_id,target_name,reason,parent_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[$next,$r['entity'],$r['record_id'],$cid,$r['stage'],$r['from_name'],$u['id'],$u['name'],$target['id'],$target['name'],$response,$id]);
        audit($u,'forward','case_handoffs',$next);
    }
    query('UPDATE case_handoffs SET status=?,response=?,decided_at=NOW() WHERE id=?',[$status,$response,$id]);
    audit($u,$action,'case_handoffs',$id);db()->commit();
}
