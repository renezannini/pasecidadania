<?php
declare(strict_types=1);

function featureTable(string $table): bool {
    return (bool)query('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn();
}
function requireFeature(string $table): void {if(!featureTable($table)) fail('Aplique a migração de recebimentos e encaminhamentos antes de usar esta função.',503);}
function installmentCents(mixed $value): int {
    $amount=number($value,0.01,999999999);
    if (abs($amount*100-round($amount*100))>0.00001) fail('Informe o valor com até duas casas decimais.');
    return (int)round($amount*100);
}
function receivablesPayload(array $u): array {
    admin($u); if(!featureTable('quote_receipts')) return ['available'=>false,'installments'=>[],'receipts'=>[]];
    $receipts=query('SELECT * FROM quote_receipts ORDER BY created_at,id')->fetchAll(); $sums=[];
    foreach($receipts as $receipt) if(!$receipt['voided_at']) $sums[$receipt['quote_id']][(int)$receipt['installment_number']]=($sums[$receipt['quote_id']][(int)$receipt['installment_number']]??0)+(int)$receipt['amount_cents'];
    $rows=[]; $totals=[];
    foreach(query('SELECT id,client_id,data FROM quotes')->fetchAll() as $record) {
        $q=payload($record); if($q['status']!=='Aprovado'||empty($q['processLink'])) continue;
        foreach($q['schedule']??[] as $p) {
            $amount=(int)round($p['amount']*100);$paid=$sums[$record['id']][$p['number']]??0;$remaining=max(0,$amount-$paid);
            $status=$remaining===0?'Quitada':($p['due']<date('Y-m-d')?'Vencida':($paid?'Parcial':'Em aberto'));
            $rows[]=['quote'=>$record['id'],'client'=>$record['client_id'],'process'=>$q['processLink'],'currency'=>$q['currency'],'number'=>$p['number'],'type'=>$p['type'],'due'=>$p['due'],'amount'=>$amount/100,'paid'=>$paid/100,'remaining'=>$remaining/100,'status'=>$status];
            $code=$q['currency']; $totals[$code]??=['scheduledCents'=>0,'paidCents'=>0,'remainingCents'=>0,'overdueCents'=>0];
            $totals[$code]['scheduledCents']+=$amount;$totals[$code]['paidCents']+=$paid;$totals[$code]['remainingCents']+=$remaining;
            if($status==='Vencida')$totals[$code]['overdueCents']+=$remaining;
        }
    }
    usort($rows,fn($a,$b)=>[$a['due'],$a['quote'],$a['number']]<=>[$b['due'],$b['quote'],$b['number']]);
    return ['available'=>true,'installments'=>$rows,'receipts'=>$receipts,'totals'=>$totals];
}
function receiveInstallment(array $u,array $d): void {
    admin($u); requireFeature('quote_receipts');
    $id=ident($d['id']??'');$quote=ident($d['quote']??'');$n=number($d['number']??-1,0,120);if(floor($n)!==$n)fail('Parcela inválida.');$n=(int)$n;
    $cents=installmentCents($d['amount']??0);$date=day($d['paidAt']??'',true);if($date>date('Y-m-d'))fail('A baixa deve ter uma data de recebimento já ocorrida.');
    $method=txt($d['method']??'',100,true);$notes=txt($d['notes']??'',2000);
    db()->beginTransaction(); query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $row=record('quotes',$quote,true);if(!$row)fail('Orçamento não encontrado.',404);$q=payload($row);
    if($q['status']!=='Aprovado'||empty($q['processLink']))fail('Baixa disponível para orçamento aprovado e vinculado.');
    $existing=query('SELECT * FROM quote_receipts WHERE id=?',[$id])->fetch();
    if($existing){if($existing['quote_id']!==$quote||(int)$existing['installment_number']!==$n||(int)$existing['amount_cents']!==$cents||$existing['paid_at']!==$date||$existing['method']!==$method||$existing['notes']!==$notes)fail('Identificador de recebimento já utilizado.',409);db()->commit();return;}
    $plan=null;foreach($q['schedule']??[] as $p)if($p['number']===$n)$plan=$p;if(!$plan)fail('Parcela não encontrada.');
    $paid=(int)query('SELECT COALESCE(SUM(amount_cents),0) FROM quote_receipts WHERE quote_id=? AND installment_number=? AND voided_at IS NULL',[$quote,$n])->fetchColumn();
    if($paid+$cents>(int)round($plan['amount']*100))fail('O recebimento supera o saldo da parcela.',409);
    query('INSERT INTO quote_receipts(id,quote_id,installment_number,amount_cents,paid_at,method,notes,created_by,created_by_name) VALUES(?,?,?,?,?,?,?,?,?)',[$id,$quote,$n,$cents,$date,$method,$notes,$u['id'],$u['name']]);
    audit($u,'receive','quote_receipts',$id);db()->commit();
}
function voidInstallmentReceipt(array $u,array $d): void {
    admin($u);requireFeature('quote_receipts');$id=ident($d['id']??'');$reason=txt($d['reason']??'',1000,true);
    db()->beginTransaction();query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $r=query('SELECT * FROM quote_receipts WHERE id=? FOR UPDATE',[$id])->fetch();if(!$r)fail('Recebimento não encontrado.',404);
    if(!$r['voided_at']){query('UPDATE quote_receipts SET voided_at=NOW(),voided_by=?,void_reason=? WHERE id=?',[$u['id'],$reason,$id]);audit($u,'void','quote_receipts',$id);}
    db()->commit();
}
