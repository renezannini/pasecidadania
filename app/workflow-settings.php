<?php
declare(strict_types=1);
function postalAddress(array $u,array $d): array {
    if(!staff($u)) fail('Acesso reservado à equipe.',403);
    $zip=preg_replace('/\D/','',txt($d['zip']??'',20));
    if(strlen($zip)!==8) fail('Informe um CEP com oito dígitos.');
    $ch=curl_init('https://viacep.com.br/ws/'.$zip.'/json/');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false]);
    $body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if($status!==200||!$body)fail('Consulta de CEP indisponível. Preencha manualmente.',503);
    $address=json_decode($body,true);if(!is_array($address)||!empty($address['erro']))fail('CEP não encontrado.');
    return array_intersect_key($address,array_flip(['cep','logradouro','bairro','localidade','uf']));
}
function workflowPayload(): array {
    query("CREATE TABLE IF NOT EXISTS workflow_settings (id TINYINT PRIMARY KEY, data LONGTEXT NOT NULL, version INT NOT NULL DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $row=query('SELECT data,version FROM workflow_settings WHERE id=1')->fetch();
    return ['version'=>(int)($row['version']??0),'settings'=>array_replace(['quietDays'=>15,'reviewDays'=>30,'overdueGraceDays'=>0,'authorities'=>[]],$row?json_decode($row['data'],true):[])];
}
function saveWorkflow(array $u,array $d): array {
    admin($u); workflowPayload();
    $settings=['quietDays'=>(int)number($d['quietDays']??15,1,365),'reviewDays'=>(int)number($d['reviewDays']??30,1,365),'overdueGraceDays'=>(int)number($d['overdueGraceDays']??0,0,60),'authorities'=>[]];
    if (!is_array($d['authorities']??null)||count($d['authorities'])>500) fail('Lista de órgãos inválida.');
    foreach($d['authorities'] as $a) {
        keys($a,['id','name','country','service','states']);
        $settings['authorities'][]=['id'=>ident($a['id']??''),'name'=>txt($a['name']??'',190,true),'country'=>txt($a['country']??'',100),'service'=>txt($a['service']??'',100),'states'=>txt($a['states']??'',300)];
    }
    db()->beginTransaction();
    $row=query('SELECT version FROM workflow_settings WHERE id=1 FOR UPDATE')->fetch();
    if ((int)($row['version']??0)!==(int)($d['version']??0)) fail('Configuração alterada em outra sessão. Reabra a tela.',409);
    if($row) query('UPDATE workflow_settings SET data=?,version=version+1 WHERE id=1',[encode($settings)]);
    else query('INSERT INTO workflow_settings(id,data) VALUES(1,?)',[encode($settings)]);
    audit($u,'update','settings','workflow'); db()->commit(); return workflowPayload();
}
function digisacLink(array $u,array $d): array {
    if(!staff($u)) fail('Acesso reservado à equipe.',403);
    digisacSchema(); $cid=ident($d['client_id']??''); $contact=ident($d['contact_id']??'');
    if(!query('SELECT id FROM digisac_contacts WHERE id=?',[$contact])->fetchColumn() && !query('SELECT id FROM digisac_kanban_cards WHERE contact_id=?',[$contact])->fetchColumn()) fail('Contato não encontrado.',404);
    db()->beginTransaction(); query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $row=record('clients',$cid,true); if(!$row) fail('Cliente não encontrado.',404); $c=payload($row);
    if(!empty($c['digisacId'])&&$c['digisacId']!==$contact) fail('Cliente já vinculado a outro contato. Revise antes de substituir.',409);
    if(query("SELECT id FROM clients WHERE id<>? AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.digisacId'))=?",[$cid,$contact])->fetchColumn()) fail('Contato já vinculado a outro cliente.',409);
    $c['digisacId']=$contact; $c['leadSource']='DigiSac';
    query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($c),$cid]);
    query('UPDATE digisac_contacts SET linked_client_id=? WHERE id=?',[$cid,$contact]);
    audit($u,'link','digisac',$contact); db()->commit(); return digisacPayload();
}
