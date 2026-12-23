<?php
declare(strict_types=1);

/** Plano em centavos; parcelas mensais ancoradas no dia escolhido. */
function quoteSchedule(array &$q): void {
    $q['firstDueDate']=day($q['firstDueDate']??'');
    $q['entryDueDate']=day($q['entryDueDate']??'');
    $q['schedule']=[];
    $total=(int)round($q['totals']['net']*100);
    $entry=(int)round($q['downPayment']*100);
    if ($entry>$total) fail('A entrada supera o total.');
    $balance=$total-$entry;
    if ($balance>0 && $q['installments']>$balance) fail('O número de parcelas geraria valores inferiores a um centavo.');
    if (($entry && !$q['entryDueDate']) || ($balance && !$q['firstDueDate'])) return;
    if ($entry && $balance && $q['entryDueDate']>$q['firstDueDate']) fail('A entrada deve vencer até a primeira parcela.');
    if ($entry) $q['schedule'][]=['number'=>0,'type'=>'Entrada','due'=>$q['entryDueDate'],'amount'=>$entry/100];
    if (!$balance) return;
    $first=new DateTimeImmutable($q['firstDueDate']); $day=(int)$first->format('d');
    $month=$first->modify('first day of this month');
    $base=intdiv($balance,$q['installments']); $remainder=$balance%$q['installments'];
    for($i=0;$i<$q['installments'];$i++) {
        $date=$month->modify('+'.$i.' months');
        $date=$date->setDate((int)$date->format('Y'),(int)$date->format('m'),min($day,(int)$date->format('t')));
        $q['schedule'][]=['number'=>$i+1,'type'=>'Parcela','due'=>$date->format('Y-m-d'),'amount'=>($base+($i<$remainder?1:0))/100];
    }
}

function linkQuote(array $u,array $input): void {
    if (!staff($u)) fail('Ação reservada à equipe.',403);
    $id=ident($input['quote']??'');
    db()->beginTransaction();
    query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $row=record('quotes',$id,true); if (!$row) fail('Orçamento não encontrado.',404);
    $q=payload($row);
    if (!empty($q['processLink'])) {
        $link=$q['processLink'];
        if (($input['mode']??'')==='new' || (($input['entity']??'')===$link['entity'] && ($input['process']??'')===$link['id'])) {db()->commit();return;}
        fail('Este orçamento já está vinculado a outro processo.',409);
    }
    if ((int)($input['version']??0)!==(int)$row['version']) fail('Orçamento alterado. Recarregue antes de vincular.',409);
    if ($q['status']!=='Aprovado') fail('Aprove o orçamento antes de vinculá-lo.');
    $root=$q['parentQuoteId']?:$id;
    foreach(query('SELECT id,data FROM quotes WHERE client_id=?',[$row['client_id']])->fetchAll() as $other) {
        $proposal=payload($other);
        if ($other['id']!==$id && ($proposal['parentQuoteId']?:$other['id'])===$root && !empty($proposal['processLink'])) fail('Outra versão deste orçamento já foi vinculada.',409);
    }
    quoteSchedule($q);
    if ($q['totals']['net']>0 && !$q['schedule']) fail('Defina os vencimentos da entrada e das parcelas antes de vincular.');
    $entity=choice($input['entity']??'consularCases',['consularCases','research']);
    $cid=$row['client_id'];
    if (($input['mode']??'existing')==='new') {
        if ($entity!=='consularCases') fail('Para pesquisa genealógica, selecione a pesquisa existente do cliente.');
        $processId=uid('case'); $data=$input['case']??null;
        if (!is_array($data)) fail('Informe os dados do novo processo.');
        $data['client']=$cid; $data['id']=$processId;
        [$case,$caseClient]=validate('consularCases',$processId,$data,$u,null);
        query('INSERT INTO consularcases(id,client_id,data) VALUES(?,?,?)',[$processId,$caseClient,encode($case)]);
        audit($u,'create','consularCases',$processId);
    } else {
        choice($input['mode']??'existing',['existing']);
        $processId=ident($input['process']??'');
        if ($entity==='research') {
            if ($processId!==$cid || empty(clientPayload($cid)['research'])) fail('Pesquisa não pertence a este cliente.');
        } else {
            $process=record('consularCases',$processId,true);
            if (!$process || $process['client_id']!==$cid) fail('Processo não pertence a este cliente.');
        }
    }
    if ($entity==='consularCases') {
        $process=record('consularCases',$processId,true); $case=payload($process);
        $case['quoteIds']=array_values(array_unique(array_merge($case['quoteIds']??[],[$id])));
        query('UPDATE consularcases SET data=?,version=version+1 WHERE id=?',[encode($case),$processId]);
    }
    $q['processLinked']=true;
    $q['processLink']=['entity'=>$entity,'id'=>$processId,'linkedAt'=>date(DATE_ATOM),'by'=>$u['id']];
    query('UPDATE quotes SET data=?,version=version+1 WHERE id=?',[encode($q),$id]);
    audit($u,'link-process','quotes',$id);
    db()->commit();
}
