<?php
declare(strict_types=1);
require_once __DIR__.'/quote-math.php';
require_once __DIR__.'/quote-contract.php';
require_once __DIR__.'/receivables.php';
require_once __DIR__.'/handoffs.php';
require_once __DIR__.'/digisac-draft.php';
require_once __DIR__.'/family-directory.php';
const ENTITIES=['clients','documents','tasks','diary','families','applicantData','intakeData','leads','messages','payments','templates','reports','services','suppliers','quotes','researchPending','researchFindings','alerts','expenses','shipments','exchangeRates','consularCases'];
// A API mantém suas chaves; os nomes físicos SQL são minúsculos também no Linux.
function entityTable(string $entity): string {
    if (!in_array($entity,ENTITIES,true)) throw new InvalidArgumentException('Entidade inválida.');
    return strtolower($entity);
}
function txt(mixed $v, int $max = 400, bool $required = false): string { if (!is_string($v) || mb_strlen($v)>$max || ($required && trim($v)==='')) fail('Texto obrigatório ausente ou acima do limite.'); return trim($v); }
function number(mixed $v, float $min, float $max): float { if (!is_numeric($v) || !is_finite((float)$v) || $v<$min || $v>$max) fail('Valor numérico fora do intervalo permitido.'); return (float)$v; }
function choice(mixed $v, array $options): mixed { if (!in_array($v,$options,true)) fail('Opção inválida.'); return $v; }
function day(mixed $v, bool $required = false): string { $v=txt($v,10,$required); if ($v!=='' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v) || !checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))) fail('Data inválida.'); return $v; }
function keys(array $d, array $keys): void { if (array_diff(array_keys($d),$keys)) fail('Campo não permitido.'); }
function record(string $e, string $id, bool $lock = false): ?array { $table=entityTable($e); $r=query("SELECT * FROM `$table` WHERE id=?".($lock?' FOR UPDATE':''),[$id])->fetch(); return $r?:null; }
function payload(array $r): array { return json_decode($r['data'],true,64,JSON_THROW_ON_ERROR); }
function clientPayload(string $id): array { $r=record('clients',$id); if (!$r) fail('Cliente não encontrado.',404); return payload($r); }
function paid(string $id): float { return (float)query("SELECT COALESCE(SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(data,'$.amount')) AS DECIMAL(12,2))),0) FROM payments WHERE client_id=?",[$id])->fetchColumn(); }
function approvals(string $id): array { return query('SELECT u.name FROM research_reviews r JOIN users u ON u.id=r.user_id WHERE r.client_id=? ORDER BY r.created_at,u.id',[$id])->fetchAll(PDO::FETCH_COLUMN); }
function validate(string $e, string $id, array $d, array $u, ?array $old): array {
    $cid=$e==='clients'?$id:($d['client']??($e==='families'||$e==='intakeData'||$e==='reports'?$id:null));
    if (in_array($e,['families','intakeData','reports'],true)) { if (isset($d['client'])&&$d['client']!==$id) fail('O registro deve usar o identificador de seu cliente.'); $cid=$id; }
    if ($e==='applicantData') $cid=explode('|',$id,2)[0];
    if ($e==='messages') $cid=$d['channel']==='internal'?null:$d['channel'];
    if ($cid) { ident($cid); clientAccess($u,$cid); if ($e!=='clients') clientPayload($cid); }
    if (!staff($u) && !in_array($e,['applicantData','intakeData'],true)) fail('Seu perfil não permite alterar este registro.',403);
    if (in_array($e,['services','suppliers','expenses','shipments','exchangeRates'],true)) admin($u);
    switch ($e) {
    case 'clients':
        keys($d,['id','name','email','phone','code','contract','signed','owner','value','paid','due','research','passport','activity','chatClosed','rating','terms','profile','family','services','driveUrl','lastContactAt','leadSource','digisacId','familyId','familyMemberId','familyMemberVersion','applicantAge','isApplicant','isPayer']);
        $d['id']=$id; $d['name']=txt($d['name']??'',100,true); $d['email']=txt($d['email']??'',190,true); if (!filter_var($d['email'],FILTER_VALIDATE_EMAIL)) fail('E-mail inválido.');
        $d['phone']=txt($d['phone']??'',40); $d['code']=txt($d['code']??'',40,true); $d['owner']=txt($d['owner']??'',100,true); $d['terms']=txt($d['terms']??'',10000);
        foreach(['pesquisa'=>'research','passaporte'=>'passport'] as $service=>$key) if ($old && !($d[$key]??null) && !empty($old[$key])) {
            if (query("SELECT id FROM documents WHERE client_id=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.service'))=? LIMIT 1",[$id,$service])->fetch()) fail('Remova os documentos deste serviço antes de descontratá-lo.');
            if(featureTable('case_handoffs') && query('SELECT id FROM case_handoffs WHERE client_id=? AND entity=? LIMIT 1',[$id,$key])->fetch())fail('Preserve o histórico de responsáveis do serviço.',409);
            if ($service==='pesquisa' && query("SELECT id FROM quotes WHERE client_id=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.processLink.entity'))='research' LIMIT 1",[$id])->fetch()) fail('Pesquisa possui orçamento vinculado. Preserve o histórico.');
            if ($service==='pesquisa' && (query('SELECT id FROM diary WHERE client_id=? LIMIT 1',[$id])->fetch() || query('SELECT id FROM reports WHERE client_id=? LIMIT 1',[$id])->fetch())) fail('Remova o relatório e as buscas antes de descontratar a pesquisa.');
        }
        if (query("SELECT id FROM clients WHERE id<>? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.code'))=?",[$id,$d['code']])->fetch()) fail('O código já está em uso.');
        if (!empty($d['digisacId']) && query("SELECT id FROM clients WHERE id<>? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.digisacId'))=?",[$id,$d['digisacId']])->fetch()) fail('Este contato DigiSac já possui cadastro na PASE.',409);
        $d['contract']=(int)number($d['contract']??0,0,3); $d['value']=round(number($d['value']??0,0,999999999),2); $d['paid']=paid($id); if ($d['paid']>$d['value']) fail('O valor do contrato não pode ser inferior aos pagamentos.');
        $d['due']=day($d['due']??''); $d['signed']=txt($d['signed']??'',100); $d['chatClosed']=(bool)($d['chatClosed']??false);
        $d['activity']=array_slice($d['activity']??[],0,100); foreach ($d['activity'] as &$a) { keys($a,['text','when']); $a=['text'=>txt($a['text']??'',1000,true),'when'=>txt($a['when']??'',100)]; } unset($a);
        $profile=is_array($d['profile']??null)?$d['profile']:[]; keys($profile,['cpf','birthDate','preferredContact','eyeColor','height','civilStatus','address','spouse']);
        foreach(['cpf','preferredContact','eyeColor','civilStatus'] as $k)$profile[$k]=txt($profile[$k]??'',190); $profile['birthDate']=day($profile['birthDate']??''); $profile['height']=txt($profile['height']??'',20);
        $address=is_array($profile['address']??null)?$profile['address']:[]; keys($address,['zip','street','number','complement','district','city','state','country']); foreach($address as $k=>$v)$address[$k]=txt($v,300); $profile['address']=$address;
        $spouse=is_array($profile['spouse']??null)?$profile['spouse']:[]; keys($spouse,['name','birthDate','birthPlace']); $spouse['name']=txt($spouse['name']??'',190); $spouse['birthDate']=day($spouse['birthDate']??''); $spouse['birthPlace']=txt($spouse['birthPlace']??'',300); $profile['spouse']=$spouse; $d['profile']=$profile;
        $family=is_array($d['family']??null)?$d['family']:[]; keys($family,['minors','adultLinks','payerClientId']);
        $family['minors']=array_slice(is_array($family['minors']??null)?$family['minors']:[],0,30); foreach($family['minors'] as &$m){keys($m,['id','name','birthDate']);$m=['id'=>txt($m['id']??uid('dep'),190,true),'name'=>txt($m['name']??'',190,true),'birthDate'=>day($m['birthDate']??'')];}unset($m);
        $family['adultLinks']=array_slice(is_array($family['adultLinks']??null)?$family['adultLinks']:[],0,30); foreach($family['adultLinks'] as &$l){keys($l,['clientId','relation']);$l=['clientId'=>txt($l['clientId']??'',190,true),'relation'=>txt($l['relation']??'',100,true)];}unset($l); $family['payerClientId']=txt($family['payerClientId']??'',190); $d['family']=$family;
        $d['services']=array_slice(is_array($d['services']??null)?$d['services']:[],0,30); foreach($d['services'] as &$s){keys($s,['kind','status']);$s=['kind'=>choice($s['kind']??'Cidadania',['Cidadania','Pesquisa','Traduções e apostilamento','Passaporte','AIRE','Vistos']),'status'=>choice($s['status']??'Contratado',['Contratado','Planejado'])];}unset($s);
        foreach(['driveUrl','lastContactAt','leadSource','digisacId'] as $k)$d[$k]=txt($d[$k]??'',500);
        $d['driveUrl']=clientDriveUrl($d['driveUrl']);
        validateClientFamily($id,$d,$old);
        if (isset($d['rating'])) { $d['rating']=['score'=>(int)number($d['rating']['score']??0,1,5),'comment'=>txt($d['rating']['comment']??'',700)]; }
        if ($d['research']??null) {
            $r=$d['research']; keys($r,['stage','owner','next','updated','approvals','delivered','ownerId','stageOwners','ownerHistory']);
            $r['stage']=(int)number($r['stage']??0,0,4); $r['owner']=txt($r['owner']??'',100,true); $r['next']=txt($r['next']??'',1000,true); $r['updated']=txt($r['updated']??'',100);
            $r['approvals']=approvals($id); $r['delivered']=(bool)($old['research']['delivered']??false);
            if ($r['stage']===4 && !$r['delivered']) fail('Libere o relatório pela ação de entrega.');
            if ($old && ($r['stage']!==($old['research']['stage']??0) || $r['next']!==($old['research']['next']??''))) {
                query('DELETE FROM research_reviews WHERE client_id=?',[$id]); $r['approvals']=[]; $r['delivered']=false;
                if ($r['stage']===4) $r['stage']=3;
            }
            protectStageOwner($r,$old['research']??null,$u);
            $d['research']=$r;
        } else $d['research']=null;
        if ($d['passport']??null) {
            $p=$d['passport']; keys($p,['stage','owner','type','consulate','next','date','applicants','completed','ownerId','stageOwners','ownerHistory']);
            $p['stage']=(int)number($p['stage']??0,0,5); foreach(['owner','type','consulate','next'] as $k) $p[$k]=txt($p[$k]??'',400,true);
            $p['date']=txt($p['date']??'',16); if ($p['date']!=='' && !DateTime::createFromFormat('!Y-m-d\TH:i',$p['date'])) fail('Horário inválido.');
            if (!is_array($p['applicants']) || count($p['applicants'])<1 || count($p['applicants'])>30) fail('Informe entre 1 e 30 requerentes.');
            $p['applicants']=array_values(array_unique(array_map(fn($n)=>txt($n,80,true),$p['applicants']))); $p['completed']=(bool)($p['completed']??false);
            $advance=$p['stage']>($old['passport']['stage']??-1)||$p['date']!==($old['passport']['date']??'')||($p['completed']&&!($old['passport']['completed']??false));
            if ($advance && $p['stage']>=3 && query("SELECT id FROM documents WHERE client_id=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.service'))='passaporte' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.status'))<>'Conferido'",[$id])->fetch()) fail('Confira os documentos antes de avançar o passaporte.');
            if ($p['stage']>=4 && !$p['date']) fail('Registre o agendamento antes de avançar.');
            if ($p['completed'] && $p['stage']!==5) fail('Conclua na etapa Atendimento.'); protectStageOwner($p,$old['passport']??null,$u); $d['passport']=$p;
        } else $d['passport']=null;
        if (!$d['research']&&!$d['passport']&&!$d['services']) fail('Selecione ao menos um serviço para o cliente.');
        if ($d['contract']===3 && (($d['research']&&!$d['research']['delivered'])||($d['passport']&&!$d['passport']['completed']))) fail('Conclua os serviços antes de encerrar o contrato.');
        break;
    case 'documents':
        keys($d,['id','client','name','person','service','status','date','note','size','fileId','url','treeIndex','familyMemberId']);
        if(isset($old['familyMemberId'])){$d['familyMemberId']=$old['familyMemberId'];$d['person']=$old['person'];$d['service']='pesquisa';}
        elseif(isset($d['familyMemberId']))fail('Envie o documento pelo cadastro da pessoa.');
        if (isset($old['treeIndex'])) { $d['treeIndex']=$old['treeIndex']; $d['person']=$old['person']; $d['service']='pesquisa'; }
        else { if (isset($d['treeIndex'])) fail('Envie o documento pela pessoa da árvore.'); unset($d['treeIndex']); }
        foreach(['name','person'] as $k) $d[$k]=txt($d[$k]??'',190,true);
        $d['service']=choice($d['service'],['pesquisa','passaporte']); $c=clientPayload($cid); if (empty($old['familyMemberId'])&&!($d['service']==='pesquisa'?$c['research']:$c['passport'])) fail('O cliente não possui este serviço.');
        $d['status']=choice($d['status'],['Aguardando envio','Recebido','Atualizar','Conferido']); $d['date']=day($d['date']??''); $d['note']=txt($d['note']??'',1000); $d['size']=txt($d['size']??'',40);
        unset($d['url']); $d['fileId']=$old['fileId']??null;
        if (in_array($d['status'],['Conferido','Recebido'],true) && !$d['fileId']) fail('Envie o arquivo antes de registrar o recebimento ou a conferência.'); break;
    case 'tasks':
        keys($d,['id','client','title','owner','due','done','type']); $d['title']=txt($d['title']??'',150,true); $d['owner']=txt($d['owner']??'',100,true); $d['due']=day($d['due']??'',true); $d['done']=(bool)($d['done']??false); $d['type']=choice($d['type'],['pesquisa','passaporte','contrato']); break;
    case 'diary':
        keys($d,['id','client','date','person','author','title','source','result','text','next','category','institution','city','state','country','returnDate','status','cost','documentIds']); $d['date']=day($d['date']??'',true); foreach(['person','title','source','text','next'] as $k) $d[$k]=txt($d[$k]??'',2000,true); foreach(['institution','city','state','country','status'] as $k)$d[$k]=txt($d[$k]??'',500); $d['category']=choice($d['category']??'Arquivos',['Cartórios','Órgãos','Arquivos']); $d['returnDate']=day($d['returnDate']??''); $d['cost']=round(number($d['cost']??0,0,999999999),2); $d['documentIds']=array_values(array_unique(array_map(fn($x)=>txt($x,190,true),is_array($d['documentIds']??null)?$d['documentIds']:[]))); $d['author']=$old['author']??$u['name']; $d['result']=choice($d['result'],['Evidência localizada','Sem resultado','Divergência encontrada']); break;
    case 'families':
        keys($d,['id','client','people']); if (!is_array($d['people'])||count($d['people'])!==15) fail('A árvore deve ter as 15 posições de quatro gerações.');
        foreach($d['people'] as &$p) { keys($p,['name','confirmed','source']); $p=['name'=>txt($p['name']??'',80,true),'confirmed'=>(bool)($p['confirmed']??false),'source'=>txt($p['source']??'',500)]; if ($p['confirmed'] && !$p['source']) fail('Informe a fonte da confirmação do parentesco.'); } unset($p); break;
    case 'applicantData':
        keys($d,['id','client','person','birth','civil','eyes','height','spouse','spousePlace','access']); $c=clientPayload($cid); $person=explode('|',$id,2)[1]??''; if (!in_array($person,$c['passport']['applicants']??[],true)) fail('Requerente não cadastrado neste caso.'); $d['person']=$person;
        $d['birth']=day($d['birth']??'',true); $d['height']=number($d['height']??0,30,250); foreach(['civil','eyes','spouse','spousePlace','access'] as $k) $d[$k]=txt($d[$k]??'',180); break;
    case 'intakeData':
        keys($d,['id','client','goal','ancestor','place','period','story','documents']); if (!clientPayload($cid)['research']) fail('Pesquisa não contratada.'); foreach(['goal','ancestor','place','period','story','documents'] as $k) $d[$k]=txt($d[$k]??'',3000,in_array($k,['goal','story'])); break;
    case 'leads':
        keys($d,['id','name','service','stage','note','objection','due']); $d['name']=txt($d['name']??'',100,true); $d['service']=choice($d['service'],['Pesquisa genealógica','Passaporte']); $d['stage']=(int)number($d['stage']??0,0,4); $d['note']=txt($d['note']??'',1000,true); $d['objection']=txt($d['objection']??'',400); $d['due']=day($d['due']??'',true); break;
    case 'payments':
        admin($u); keys($d,['id','client','amount','date','method','note']); $d['amount']=round(number($d['amount']??0,0.01,999999999),2); $d['date']=day($d['date']??'',true); $d['method']=txt($d['method']??'',100,true); $d['note']=txt($d['note']??'',1000); break;
    case 'templates':
        keys($d,['id','title','text']); $d['title']=txt($d['title']??'',100,true); $d['text']=txt($d['text']??'',4000,true); break;
    case 'reports':
        keys($d,['id','client','goal','limitations','conclusions']); foreach(['goal','limitations','conclusions'] as $k) $d[$k]=txt($d[$k]??'',10000,$k==='goal'); break;
    case 'services':
        keys($d,['id','code','name','category','parentId','description','salePrice','estimatedCost','officialFee','currency','unit','quantity','estimatedDays','supplierIds','status','notes']);
        foreach(['code','name','category'] as $k) $d[$k]=txt($d[$k]??'',190,true); foreach(['parentId','description','unit','notes'] as $k) $d[$k]=txt($d[$k]??'',2000);
        $d['salePrice']=round(number($d['salePrice']??0,0,999999999),2); $d['estimatedCost']=round(number($d['estimatedCost']??0,0,999999999),2); $d['officialFee']=round(number($d['officialFee']??0,0,999999999),2); $d['quantity']=number($d['quantity']??1,0.01,999999); $d['estimatedDays']=(int)number($d['estimatedDays']??0,0,3650);
        $d['currency']=choice($d['currency']??'BRL',['BRL','EUR','USD','GBP']); $d['status']=choice($d['status']??'Ativo',['Ativo','Inativo']); if (!is_array($d['supplierIds']??null)||count($d['supplierIds'])>100) fail('Fornecedores inválidos.'); $d['supplierIds']=array_values(array_unique(array_map(fn($x)=>txt($x,190,true),$d['supplierIds']))); break;
    case 'suppliers':
        keys($d,['id','name','category','contacts','serviceIds','currency','avgDays','notes','status']); foreach(['name','category'] as $k) $d[$k]=txt($d[$k]??'',190,true); foreach(['contacts','notes'] as $k) $d[$k]=txt($d[$k]??'',3000); $d['currency']=choice($d['currency']??'BRL',['BRL','EUR','USD','GBP']); $d['avgDays']=(int)number($d['avgDays']??0,0,3650); $d['status']=choice($d['status']??'Ativo',['Ativo','Inativo']); if (!is_array($d['serviceIds']??null)||count($d['serviceIds'])>100) fail('Serviços inválidos.'); $d['serviceIds']=array_values(array_unique(array_map(fn($x)=>txt($x,190,true),$d['serviceIds']))); break;
    case 'quotes':
        keys($d,['id','client','status','versionNumber','parentQuoteId','items','discountType','discountValue','currency','exchangeRate','rateSource','rateAt','paymentTerms','downPayment','installments','notes','validUntil','totals','approvedAt','processLinked','calculationVersion','rateSnapshots','firstDueDate','entryDueDate','schedule','processLink']);
        $d['status']=choice($d['status']??'Rascunho',['Rascunho','Enviado','Em negociação','Aprovado','Recusado','Expirado']); $d['versionNumber']=(int)number($d['versionNumber']??1,1,9999); $d['parentQuoteId']=txt($d['parentQuoteId']??'',190); $d['discountType']=choice($d['discountType']??'fixed',['fixed','percent']); $d['discountValue']=round(number($d['discountValue']??0,0,999999999),2); $d['currency']=choice($d['currency']??'BRL',['BRL','EUR','USD','GBP']); $d['exchangeRate']=1; $d['rateSource']=txt($d['rateSource']??'',500); $d['rateAt']=txt($d['rateAt']??'',40); $d['paymentTerms']=txt($d['paymentTerms']??'',2000); $d['downPayment']=round(number($d['downPayment']??0,0,999999999),2); $d['installments']=number($d['installments']??1,1,120); if(floor($d['installments'])!==$d['installments']) fail('Use um número inteiro de parcelas.'); $d['installments']=(int)$d['installments']; $d['notes']=txt($d['notes']??'',4000); $d['validUntil']=day($d['validUntil']??''); $d['approvedAt']=txt($d['approvedAt']??'',40); $d['processLinked']=(bool)($d['processLinked']??false);
        $available=[]; foreach(query('SELECT data FROM exchangerates')->fetchAll() as $r) { $rate=json_decode($r['data'],true); if(is_array($rate) && (!isset($available[$rate['code']]) || strtotime($rate['fetchedAt'])>strtotime($available[$rate['code']]['fetchedAt']))) $available[$rate['code']]=$rate; }
        $d['processLink']=$old['processLink']??null; $d['processLinked']=!empty($d['processLink']);
        quoteTotals($d,$old,$available); quoteSchedule($d);
        if (!empty($old['processLink'])) {
            foreach(['client','status','currency','items','discountType','discountValue','downPayment','installments','firstDueDate','entryDueDate','totals','parentQuoteId','versionNumber','approvedAt'] as $key) if (($d[$key]??null)!=($old[$key]??null)) fail('Orçamento vinculado: valores, vencimentos e aprovação estão preservados. Crie outra proposta para renegociar.',409);
            $d['schedule']=$old['schedule'];
        }
        break;
    case 'researchPending':
        keys($d,['id','client','information','reason','process','requestedAt','owner','due','status','response','responseAt','notes','documentIds']); foreach(['information','reason','process','owner'] as $k)$d[$k]=txt($d[$k]??'',2000,true); foreach(['response','notes'] as $k)$d[$k]=txt($d[$k]??'',4000); $d['requestedAt']=day($d['requestedAt']??'',true); $d['due']=day($d['due']??''); $d['responseAt']=day($d['responseAt']??''); $d['status']=choice($d['status']??'Pendente',['Pendente','Solicitada','Respondida','Resolvida']); $d['documentIds']=array_values(array_unique(array_map(fn($x)=>txt($x,190,true),is_array($d['documentIds']??null)?$d['documentIds']:[]))); break;
    case 'researchFindings':
        keys($d,['id','client','process','date','type','description','people','names','dates','locations','source','confidence','notes','documentIds','owner']); foreach(['process','type','description','source','owner'] as $k)$d[$k]=txt($d[$k]??'',4000,true); foreach(['people','names','dates','locations','notes'] as $k)$d[$k]=txt($d[$k]??'',4000); $d['date']=day($d['date']??'',true); $d['confidence']=choice($d['confidence']??'A confirmar',['A confirmar','Provável','Confirmada','Divergente']); $d['documentIds']=array_values(array_unique(array_map(fn($x)=>txt($x,190,true),is_array($d['documentIds']??null)?$d['documentIds']:[]))); break;
    case 'alerts':
        keys($d,['id','client','process','type','description','owner','priority','due','status','completedAt']); foreach(['process','type','description','owner'] as $k)$d[$k]=txt($d[$k]??'',2000,true); $d['priority']=choice($d['priority']??'Média',['Baixa','Média','Alta','Crítica']); $d['due']=day($d['due']??'',true); $d['status']=choice($d['status']??'Pendente',['Pendente','Em acompanhamento','Concluído','Cancelado']); $d['completedAt']=day($d['completedAt']??''); break;
    case 'expenses':
        keys($d,['id','client','process','category','description','supplierId','planned','actual','passThrough','currency','date','notes']); foreach(['process','category','description'] as $k)$d[$k]=txt($d[$k]??'',2000,true); $d['supplierId']=txt($d['supplierId']??'',190); $d['planned']=round(number($d['planned']??0,0,999999999),2); $d['actual']=round(number($d['actual']??0,0,999999999),2); $d['passThrough']=(bool)($d['passThrough']??false); $d['currency']=choice($d['currency']??'BRL',['BRL','EUR','USD','GBP']); $d['date']=day($d['date']??''); $d['notes']=txt($d['notes']??'',3000); break;
    case 'shipments':
        keys($d,['id','client','process','type','carrier','origin','destination','scope','tracking','value','currency','postedAt','expectedAt','proofFileId','notes']); foreach(['process','type','carrier','origin','destination'] as $k)$d[$k]=txt($d[$k]??'',1000,true); foreach(['tracking','proofFileId','notes'] as $k)$d[$k]=txt($d[$k]??'',3000); $d['scope']=choice($d['scope']??'Nacional',['Nacional','Internacional']); $d['value']=round(number($d['value']??0,0,999999999),2); $d['currency']=choice($d['currency']??'BRL',['BRL','EUR','USD','GBP']); $d['postedAt']=day($d['postedAt']??''); $d['expectedAt']=day($d['expectedAt']??''); break;
    case 'exchangeRates':
        keys($d,['id','code','rate','source','fetchedAt','status']); $d['code']=choice($d['code']??'EUR',['EUR','USD','GBP']); $d['rate']=number($d['rate']??0,0.000001,999999); $d['source']=txt($d['source']??'',500,true); $d['fetchedAt']=txt($d['fetchedAt']??'',40,true); $d['status']=choice($d['status']??'Atual',['Atual','Desatualizada','Indisponível']); break;
    case 'consularCases':
        keys($d,['id','client','kind','serviceId','serviceName','nationality','modality','consulate','stage','status','owner','supplierId','applicants','openedAt','due','appointmentAt','protocol','next','notes','documentIds','caseFiles','substage','stageEnteredAt','route','destination','lawyer','linkedResearchId','linkedCaseId','standalone','language','supplierName','tripDate','serviceType','history','notifiedAt','country','authorityId','quoteIds','ownerId','stageOwners','ownerHistory']);
        $d['quoteIds']=$old['quoteIds']??[];
        $d['kind']=choice($d['kind']??'Consular',['Cidadania','Traduções e apostilamento','Consular','Vistos']);
        foreach(['serviceName','nationality','modality','consulate','owner','next'] as $k) $d[$k]=txt($d[$k]??'',1000,true);
        foreach(['serviceId','supplierId','protocol','linkedResearchId','linkedCaseId','country','authorityId'] as $k) $d[$k]=txt($d[$k]??'',190);
        if(!$old || $d['modality']!==$old['modality'])choice($d['modality'],['Consular','Judicial','Administrativa']);
        $d['stage']=choice($d['stage']??'Contrato e entrada',['Cadastro','Contrato e entrada','Proposta e negociação','Conferência dos documentos','Certidões e retificações','Tradução','Apostilamento','Montagem da pasta','Protocolo / ação ajuizada','Acompanhamento','Resultado','Cobrança do saldo','Entrega e próximo serviço','Documentos','AIRE / pré-requisitos','Agendamento','Em execução','Protocolo','Aguardando retorno','Agendado','Em atendimento','Concluído e próximo serviço','Concluído']);
        $flows=['Passaporte'=>['Contrato e entrada','Conferência dos documentos','AIRE / pré-requisitos','Agendamento','Em atendimento','Cobrança do saldo','Entrega e próximo serviço'], 'AIRE'=>['Contrato e entrada','Documentos','Protocolo','Aguardando retorno','Resultado','Cobrança do saldo','Entrega e próximo serviço']];
        $type=$d['serviceType']??'';
        if(isset($flows[$type]) && (!$old || $d['stage']!==($old['stage']??'') || $type!==($old['serviceType']??'')) && !in_array($d['stage'],$flows[$type],true)) fail('Etapa não pertence ao serviço selecionado.');
        $d['status']=choice($d['status']??'Ativo',['Ativo','Pendente','Bloqueado','Concluído','Cancelado']);
        $d['openedAt']=day($d['openedAt']??'',true); $d['due']=day($d['due']??'');
        $d['appointmentAt']=txt($d['appointmentAt']??'',16); if ($d['appointmentAt']!=='' && !DateTime::createFromFormat('!Y-m-d\TH:i',$d['appointmentAt'])) fail('Horário consular inválido.');
        if (!is_array($d['applicants']??null)||count($d['applicants'])<1||count($d['applicants'])>50) fail('Informe entre 1 e 50 requerentes.');
        $d['applicants']=array_values(array_unique(array_map(fn($x)=>txt($x,100,true),$d['applicants'])));
        foreach(['substage','route','destination','lawyer','language','supplierName','serviceType','notifiedAt'] as $k)$d[$k]=txt($d[$k]??'',500); $d['stageEnteredAt']=day($d['stageEnteredAt']??$d['openedAt']); $d['tripDate']=day($d['tripDate']??''); $d['standalone']=(bool)($d['standalone']??false);
        $d['history']=array_slice(is_array($d['history']??null)?$d['history']:[],0,100); foreach($d['history'] as &$h){keys($h,['event','note','when','owner','notified']);$h=['event'=>txt($h['event']??'',500,true),'note'=>txt($h['note']??'',2000),'when'=>txt($h['when']??'',100,true),'owner'=>txt($h['owner']??'',100),'notified'=>(bool)($h['notified']??false)];}unset($h);
        $d['notes']=txt($d['notes']??'',5000); $d['documentIds']=array_values(array_unique(array_map(fn($x)=>txt($x,190,true),is_array($d['documentIds']??null)?$d['documentIds']:[])));
        if (!is_array($d['caseFiles']??[])||count($d['caseFiles']??[])>100) fail('Arquivos do processo inválidos.');
        $d['caseFiles']=array_map(function($f){ keys($f,['id','name','size','url']); $fileId=txt($f['id']??'',190,true); return ['id'=>$fileId,'name'=>txt($f['name']??'',190,true),'size'=>txt($f['size']??'',40),'url'=>'file.php?id='.rawurlencode($fileId)]; },$d['caseFiles']??[]); protectStageOwner($d,$old,$u); break;
    case 'messages': fail('Use a ação específica de mensagens.');
    }
    $d['id']=$id; if ($e!=='clients' && $cid) $d['client']=$cid; return [$d,$cid];
}
function invalidateResearch(string $cid): void {
    $r=record('clients',$cid,true); if (!$r) return; $c=payload($r); if (!$c['research']) return;
    query('DELETE FROM research_reviews WHERE client_id=?',[$cid]); $c['research']['approvals']=[]; $c['research']['delivered']=false; if ($c['research']['stage']>=3) $c['research']['stage']=2;
    $c['research']['updated']=date('d/m/Y'); query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cid]);
}
function bootstrapData(array $u): array {
    $data=[]; $versions=[];
    foreach(ENTITIES as $e) {
        $table=entityTable($e);
        $where=''; $params=[];
        if (!staff($u)) {
            if (in_array($e,['leads','tasks','templates','services','suppliers','quotes','researchPending','researchFindings','alerts','expenses','shipments','exchangeRates'],true)) { $data[$e]=[]; continue; }
            $where=($e==='clients'?'id':'client_id').'=?'; $params=[$u['client_id']];
            if (in_array($e,['diary','reports'],true) && !(clientPayload($u['client_id'])['research']['delivered']??false)) { $data[$e]=[]; continue; }
        }
        $rows=query("SELECT * FROM `$table`".($where?' WHERE '.$where:''),$params)->fetchAll(); $data[$e]=[];
        foreach($rows as $row) {
            $d=payload($row); $d['id']=$row['id']; $versions[$e][$row['id']]=(int)$row['version'];
            if ($e==='clients') { $d['paid']=paid($row['id']); if ($d['research']) $d['research']['approvals']=approvals($row['id']); }
            if ($e==='documents' && !empty($d['fileId'])) $d['url']='file.php?id='.rawurlencode($d['fileId']);
            if ($e==='messages') foreach($d['files']??[] as $i=>$f) $d['files'][$i]['url']='file.php?id='.rawurlencode($f['id']);
            if(!staff($u)) {
                if($e==='consularCases')unset($d['stageOwners'],$d['ownerHistory'],$d['ownerId'],$d['quoteIds']);
                if($e==='clients')foreach(['research','passport'] as $service)if(!empty($d[$service]))unset($d[$service]['stageOwners'],$d[$service]['ownerHistory'],$d[$service]['ownerId']);
            }
            $data[$e][]=$d;
        }
    }
    $data['team']=staff($u)?query("SELECT id,name,can_review FROM users WHERE role<>'client' AND active=1 ORDER BY name")->fetchAll():[];
    if(staff($u))$data['handoffs']=handoffPayload($u,true)['requests'];
    $data['familyDirectory']=familyDirectoryPayload($u);
    if(staff($u)&&!empty($_SESSION['driveNotice'])){$data['driveNotice']=$_SESSION['driveNotice'];unset($_SESSION['driveNotice']);}
    $data['versions']=$versions; $data['user']=$u; $data['csrf']=$_SESSION['csrf']; return $data;
}
function commitRecords(array $u,array $input): void {
    $ops=$input['operations']??[]; if (!is_array($ops)||count($ops)>100) fail('Operações inválidas.');
    db()->beginTransaction();
    // Ordem fixa de bloqueio serializa mudanças do caso e evita somas financeiras inconsistentes.
    query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $invalidate=[]; $financial=[];
    foreach($ops as $op) {
        $e=choice($op['entity']??'',ENTITIES); $id=ident($op['id']??'');
        $table=entityTable($e);
        if ($e==='messages') fail('Use as ações específicas de mensagens.',403);
        if (!staff($u)) { if (!in_array($e,['applicantData','intakeData'],true)||($op['action']??'')==='delete') fail('Seu perfil não permite alterar este registro.',403); clientAccess($u,$e==='applicantData'?explode('|',$id,2)[0]:$id); }
        if ($e==='payments') admin($u);
        $r=record($e,$id,true); $old=$r?payload($r):null;
        if ((int)($op['version']??0)!==(int)($r['version']??0)) fail('Este registro foi alterado em outra sessão. Recarregue antes de salvar.',409);
        if (($op['action']??'')==='delete') {
            if (!staff($u)) fail('Seu perfil não permite excluir este registro.',403);
            if (in_array($e,['clients','payments','services','suppliers','expenses','shipments','exchangeRates'],true)) admin($u);
            if (!$r) fail('Registro não encontrado.',404);
            if ($e==='clients' && query('SELECT id FROM users WHERE client_id=?',[$id])->fetch()) fail('Remova ou desvincule os usuários deste cliente antes de excluí-lo.');
            if($e==='clients'&&familyMembership($id))fail('Este cliente integra uma família. Preserve seu cadastro e histórico.',409);
            if(featureTable('case_handoffs') && (($e==='clients' && query('SELECT id FROM case_handoffs WHERE client_id=? LIMIT 1',[$id])->fetch()) || ($e==='consularCases' && query("SELECT id FROM case_handoffs WHERE entity='consularCases' AND record_id=? LIMIT 1",[$id])->fetch())))fail('Preserve o histórico de responsáveis deste processo/cliente.',409);
            if ($e==='quotes' && !empty($old['processLink'])) fail('Orçamento vinculado não pode ser excluído.',409);
            if ($e==='consularCases' && query("SELECT id FROM quotes WHERE client_id=? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.processLink.entity'))='consularCases' AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.processLink.id'))=? LIMIT 1",[$r['client_id'],$id])->fetch()) fail('Processo possui orçamento vinculado e não pode ser excluído.',409);
            if ($e==='clients' && query("SELECT id FROM quotes WHERE client_id=? AND JSON_EXTRACT(data,'$.processLink.id') IS NOT NULL LIMIT 1",[$id])->fetch()) fail('Cliente possui orçamento vinculado. Preserve o histórico.',409);
            if ($e==='payments') $financial[$r['client_id']]=true;
            if (in_array($e,['diary','families','reports','intakeData','researchPending','researchFindings'],true)) $invalidate[$r['client_id']]=true;
            if ($e==='documents'&&($old['service']??'')==='pesquisa') $invalidate[$r['client_id']]=true;
            query("DELETE FROM `$table` WHERE id=?",[$id]); audit($u,'delete',$e,$id); continue;
        }
        if (($op['action']??'')!=='save'||!is_array($op['data']??null)) fail('Operação inválida.');
        if ($e==='messages') fail('Use o editor de mensagens.');
        [$d,$cid]=validate($e,$id,$op['data'],$u,$old);
        if ($e!=='clients' && $r && $r['client_id']!==$cid) fail('O cliente de um registro existente não pode ser alterado.');
        if ($r) query("UPDATE `$table` SET data=?,version=version+1 WHERE id=?",[encode($d),$id]);
        elseif ($e==='clients') query('INSERT INTO clients(id,data) VALUES(?,?)',[$id,encode($d)]);
        else query("INSERT INTO `$table` (id,client_id,data) VALUES(?,?,?)",[$id,$cid,encode($d)]);
        if($e==='clients')syncClientFamily($id,$d);
        if ($e==='payments') $financial[$cid]=true;
        if (in_array($e,['diary','families','reports','intakeData','researchPending','researchFindings'],true)) $invalidate[$cid]=true;
        if ($e==='documents'&&$d['service']==='pesquisa') $invalidate[$cid]=true;
        audit($u,$r?'update':'create',$e,$id);
    }
    foreach($financial as $cid=>$_) if (paid($cid)>clientPayload($cid)['value']) fail('Os pagamentos não podem superar o valor contratado.');
    foreach($invalidate as $cid=>$_) invalidateResearch($cid);
    db()->commit();
}
