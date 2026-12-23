<?php
declare(strict_types=1);

function clientDriveUrl(string $url): string {
    $url=trim($url);if($url==='')return '';$parts=parse_url($url);
    if(!filter_var($url,FILTER_VALIDATE_URL)||!$parts||($parts['scheme']??'')!=='https'||!in_array(strtolower($parts['host']??''),['drive.google.com','docs.google.com'],true)||isset($parts['user'])||isset($parts['pass'])||(isset($parts['port'])&&$parts['port']!==443))fail('Use um link HTTPS do Google Drive ou Google Docs.');
    return $url;
}
/** Somente dados reconhecidos; campos técnicos/tokens do conector não saem na resposta. */
function mapDigiClient(array $raw,array $fallback=[]): array {
    $fields=[];$normalize=fn($key)=>preg_replace('/[^a-z0-9]/','',strtolower(iconv('UTF-8','ASCII//TRANSLIT',(string)$key)));
    $walk=function(array $values,string $prefix='',int $depth=0) use (&$walk,&$fields,$normalize) {
        if($depth>5)return;
        foreach($values as $key=>$value) {
            if(is_scalar($value)&&!is_bool($value)){$fields[$normalize($prefix.$key)]=(string)$value;$relative=preg_replace('/^(?:(?:data|profile|person))+/','',$prefix);$alias=$normalize($relative.$key);if(!isset($fields[$alias]))$fields[$alias]=(string)$value;}
            elseif(is_array($value)) {
                $label=$value['label']??$value['name']??$value['field']['name']??$value['customField']['name']??null;
                if(is_string($label)&&isset($value['value'])&&is_scalar($value['value']))$fields[$normalize($label)]=(string)$value['value'];
                $walk($value,$prefix.$key,$depth+1);
            }
        }
    };$walk($raw);
    $get=function(array $aliases,string $default='') use (&$fields,$normalize):string {foreach($aliases as $alias){$v=trim($fields[$normalize($alias)]??'');if($v!=='')return mb_substr($v,0,300);}return $default;};
    $date=function(string $value):string {if(preg_match('/^(\d{4}-\d{2}-\d{2})/',$value,$m))$value=$m[1];elseif(preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/',$value,$m))$value=$m[3].'-'.$m[2].'-'.$m[1];try{return day($value);}catch(AppError){return '';}};
    $email=$get(['email','e-mail','data.email'],$fallback['email']??'');if(!filter_var($email,FILTER_VALIDATE_EMAIL))$email='';
    $drive=$get(['driveUrl','pasta do google drive','googleDrive','linkDrive']);try{$drive=clientDriveUrl($drive);}catch(AppError){$drive='';}
    return ['name'=>mb_substr($get(['nome completo','fullName','person.name','internalName','name','nome'],$fallback['name']??$fallback['title']??''),0,100),'email'=>$email,'phone'=>mb_substr($get(['phone','telefone','celular','whatsapp','data.number','number'],$fallback['phone']??''),0,40),'driveUrl'=>$drive,
        'profile'=>['cpf'=>$get(['cpf','cpf / documento','document','documentNumber']),'birthDate'=>$date($get(['birthDate','birthday','data de nascimento','nascimento'])),'civilStatus'=>$get(['civilStatus','estado civil']),'preferredContact'=>$get(['preferredContact','contato preferido']),'eyeColor'=>$get(['eyeColor','cor dos olhos']),'height'=>$get(['height','altura']),
        'address'=>['zip'=>$get(['address.zip','zip','zipCode','postalCode','cep']),'street'=>$get(['address.street','street','logradouro','rua']),'number'=>$get(['address.number','numero endereco','numero residencial']),'complement'=>$get(['address.complement','complement','complemento']),'district'=>$get(['address.district','district','bairro']),'city'=>$get(['address.city','city','cidade']),'state'=>$get(['address.state','estado','uf']),'country'=>$get(['address.country','país','country'])],
        'spouse'=>['name'=>$get(['spouse.name','nome conjuge','nome do cônjuge']),'birthDate'=>$date($get(['spouse.birthDate','nascimento conjuge','data de nascimento do cônjuge'])),'birthPlace'=>$get(['spouse.birthPlace','local nascimento conjuge','local de nascimento do cônjuge'])]]];
}
function digisacClientDraft(array $u,array $d): array {
    if(!staff($u))fail('Acesso reservado à equipe.',403);$id=ident($d['id']??'');$kind=choice($d['kind']??'card',['card','contact']);
    $contactId=$id;$raw=[];$fallback=[];
    if($kind==='card'){$card=query('SELECT * FROM digisac_kanban_cards WHERE id=?',[$id])->fetch();if(!$card)fail('Cartão não encontrado.',404);$contactId=$card['contact_id'];$data=json_decode($card['data'],true)?:[];$raw=digisacGetPath($data,['ticket.contact','contact'],[]);$fallback=$card;}
    $contact=query('SELECT * FROM digisac_contacts WHERE id=?',[$contactId])->fetch();
    if(!$contact && !$raw)fail('Dados do contato não encontrados no espelho importado.',404);
    $raw=array_replace_recursive($contact?json_decode($contact['data'],true)?:[]:[],is_array($raw)?$raw:[]);$fallback=array_replace($contact?:[],$fallback);
    $source='Espelho importado do DigiSac';$warning='';
    if(digisacReady()) {
        try {
            $remote=digisacRows(digisacRequest('/contacts',digisacKanbanQuery(['where'=>['id'=>$contactId],'include'=>[['model'=>'person'],['model'=>'customFieldValues','include'=>[['model'=>'customField']]]],'perPage'=>1])));
            $details=$remote[0]??null;
            if(!is_array($details)||(string)($details['id']??'')!==$contactId)throw new RuntimeException('Contato não retornado.');
            // O cadastro da PASE nunca é mesclado ou gravado durante esta consulta.
            $raw=array_replace($raw,$details);$source='Consulta atual ao DigiSac, incluindo campos personalizados';
        } catch(Throwable $e) {$warning='Não foi possível consultar os campos atuais no DigiSac. Exibindo somente o espelho importado; os dados da PASE foram preservados.';}
    }
    $draft=mapDigiClient($raw,$fallback);$draft['id']=$contactId;$draft['contact_id']=$contactId;
    $draft['linkedClientId']=query("SELECT id FROM clients WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.digisacId'))=? LIMIT 1",[$contactId])->fetchColumn()?:null;
    if(!$draft['linkedClientId'])$draft['linkedClientId']=digisacFindClient(digisacNormalizePhone($draft['phone']),mb_strtolower($draft['email']));
    $draft['sourceUpdatedAt']=$fallback['remote_updated_at']??'';
    return ['draft'=>$draft,'source'=>$source.'; revise os campos antes de salvar.','warning'=>$warning];
}

/** Lista fechada: complementação nunca altera serviços, valores, responsáveis ou vínculos. */
function digiClientFields(): array {
    return ['name'=>100,'email'=>190,'phone'=>40,'driveUrl'=>500,
        'profile.cpf'=>190,'profile.birthDate'=>10,'profile.preferredContact'=>190,'profile.eyeColor'=>190,'profile.height'=>20,'profile.civilStatus'=>190,
        'profile.address.zip'=>20,'profile.address.street'=>300,'profile.address.number'=>40,'profile.address.complement'=>200,'profile.address.district'=>150,'profile.address.city'=>150,'profile.address.state'=>100,'profile.address.country'=>150,
        'profile.spouse.name'=>190,'profile.spouse.birthDate'=>10,'profile.spouse.birthPlace'=>300];
}
function digiFieldValue(array $data,string $path): mixed {
    $value=$data;foreach(explode('.',$path) as $key){if(!is_array($value)||!array_key_exists($key,$value))return null;$value=$value[$key];}return $value;
}
function mergeMissingDigiFields(array $current,array $fields): array {
    keys($fields,array_keys(digiClientFields()));
    foreach($fields as $path=>$value){
        $old=digiFieldValue($current,$path);
        if($old!==null&&(!is_string($old)||trim($old)!==''))continue;
        $value=txt($value,digiClientFields()[$path]);if($value==='')continue;
        if($path==='email'&&!filter_var($value,FILTER_VALIDATE_EMAIL))fail('E-mail inválido.');
        if(str_ends_with($path,'birthDate'))$value=day($value);
        if($path==='driveUrl')$value=clientDriveUrl($value);
        if($path==='profile.preferredContact')choice($value,['WhatsApp','Telefone','E-mail']);
        if($path==='profile.civilStatus')choice($value,['Solteiro(a)','Casado(a)','Divorciado(a)','Viúvo(a)','União estável']);
        $parts=explode('.',$path);$ref=&$current;
        foreach($parts as $i=>$key){
            if($i===count($parts)-1){$ref[$key]=$value;break;}
            if(isset($ref[$key])&&!is_array($ref[$key]))continue 2;
            $ref[$key]??=[];$ref=&$ref[$key];
        }unset($ref);
    }return $current;
}
function fillMissingDigiClient(array $u,array $d): void {
    if(!staff($u))fail('Ação reservada à equipe.',403);
    $id=ident($d['client']??'');$version=(int)number($d['version']??-1,1,PHP_INT_MAX);
    $fields=$d['fields']??null;if(!is_array($fields)||count($fields)>30)fail('Campos inválidos.');
    db()->beginTransaction();query('SELECT id FROM clients ORDER BY id FOR UPDATE')->fetchAll();
    $row=record('clients',$id,true);if(!$row)fail('Cliente não encontrado.',404);
    if((int)$row['version']!==$version)fail('O cadastro foi atualizado em outra sessão. Reabra a conferência.',409);
    $old=payload($row);$next=mergeMissingDigiFields($old,$fields);
    if($next!==$old){query('UPDATE clients SET data=?,version=version+1 WHERE id=?',[encode($next),$id]);audit($u,'fill-missing-digisac','clients',$id);}
    db()->commit();
}
