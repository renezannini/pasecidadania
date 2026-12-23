<?php
declare(strict_types=1);

function digisacConfig(): array {
    $file=__DIR__.'/digisac.local.php';
    clearstatcache(true,$file);
    $local=is_file($file)?require $file:[];
    return [
        'base'=>rtrim((string)($local['api_base']??config('digisac_api_base')??''),'/'),
        'token'=>(string)($local['token']??config('digisac_token')??''),
    ];
}
function digisacReady(): bool { $c=digisacConfig(); return str_starts_with($c['base'],'https://') && $c['token']!==''; }
function digisacSchema(): void {
    query("CREATE TABLE IF NOT EXISTS digisac_contacts (id VARCHAR(190) PRIMARY KEY, name VARCHAR(190) NOT NULL DEFAULT '', phone VARCHAR(80) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL DEFAULT '', status VARCHAR(100) NOT NULL DEFAULT '', assigned_to VARCHAR(190) NOT NULL DEFAULT '', last_message TEXT NULL, remote_updated_at VARCHAR(80) NOT NULL DEFAULT '', linked_client_id VARCHAR(190) NULL, data LONGTEXT NOT NULL, synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(phone), INDEX(email), INDEX(linked_client_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("CREATE TABLE IF NOT EXISTS digisac_sync (id TINYINT UNSIGNED PRIMARY KEY, status VARCHAR(30) NOT NULL DEFAULT 'never', last_error TEXT NULL, contacts_count INT UNSIGNED NOT NULL DEFAULT 0, source_path VARCHAR(190) NOT NULL DEFAULT '', last_sync_at DATETIME NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("INSERT IGNORE INTO digisac_sync(id) VALUES(1)");
    query("CREATE TABLE IF NOT EXISTS digisac_kanban_boards (id VARCHAR(190) PRIMARY KEY, name VARCHAR(190) NOT NULL DEFAULT '', position INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, data LONGTEXT NOT NULL, synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("CREATE TABLE IF NOT EXISTS digisac_kanban_columns (id VARCHAR(190) PRIMARY KEY, board_id VARCHAR(190) NOT NULL, name VARCHAR(190) NOT NULL DEFAULT '', position INT NOT NULL DEFAULT 0, remote_count INT UNSIGNED NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1, data LONGTEXT NOT NULL, synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(board_id), INDEX(active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("CREATE TABLE IF NOT EXISTS digisac_kanban_cards (id VARCHAR(190) PRIMARY KEY, board_id VARCHAR(190) NOT NULL, column_id VARCHAR(190) NOT NULL, ticket_id VARCHAR(190) NOT NULL DEFAULT '', contact_id VARCHAR(190) NOT NULL DEFAULT '', title VARCHAR(190) NOT NULL DEFAULT '', phone VARCHAR(80) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL DEFAULT '', preview TEXT NULL, department VARCHAR(190) NOT NULL DEFAULT '', assigned_to VARCHAR(190) NOT NULL DEFAULT '', remote_updated_at VARCHAR(80) NOT NULL DEFAULT '', active TINYINT(1) NOT NULL DEFAULT 1, data LONGTEXT NOT NULL, synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, INDEX(board_id), INDEX(column_id), INDEX(contact_id), INDEX(active)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("CREATE TABLE IF NOT EXISTS digisac_kanban_sync (id TINYINT UNSIGNED PRIMARY KEY, status VARCHAR(30) NOT NULL DEFAULT 'never', last_error TEXT NULL, boards_count INT UNSIGNED NOT NULL DEFAULT 0, columns_count INT UNSIGNED NOT NULL DEFAULT 0, cards_count INT UNSIGNED NOT NULL DEFAULT 0, last_sync_at DATETIME NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("INSERT IGNORE INTO digisac_kanban_sync(id) VALUES(1)");
    query("CREATE TABLE IF NOT EXISTS pase_kanban_cards (id VARCHAR(190) PRIMARY KEY, source_card_id VARCHAR(190) NOT NULL, client_id VARCHAR(190) NOT NULL, column_key VARCHAR(40) NOT NULL DEFAULT 'contrato_fechado', title VARCHAR(190) NOT NULL, source_board_name VARCHAR(190) NOT NULL DEFAULT '', source_column_name VARCHAR(190) NOT NULL DEFAULT '', source_snapshot LONGTEXT NOT NULL, created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY(source_card_id), INDEX(client_id), INDEX(column_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function digisacGetPath(array $row, array $paths, mixed $fallback=''): mixed {
    foreach($paths as $path){ $v=$row; foreach(explode('.',$path) as $part){ if(!is_array($v)||!array_key_exists($part,$v)){ $v=null; break; } $v=$v[$part]; } if($v!==null&&$v!=='') return $v; }
    return $fallback;
}
function digisacText(mixed $value, int $max=190): string {
    if(is_array($value)) $value=implode(', ',array_filter(array_map(fn($x)=>is_scalar($x)?(string)$x:'',$value)));
    if(!is_scalar($value)) return '';
    return mb_substr(trim((string)$value),0,$max);
}
function digisacRequest(string $path, array $query=[]): array {
    $cfg=digisacConfig(); if(!digisacReady()) fail('A conexão com o DigiSac ainda não foi configurada.',409);
    if(!preg_match('#^/[a-zA-Z0-9_?=&/.-]+$#',$path)) fail('Rota DigiSac inválida.');
    $url=$cfg['base'].$path.($query?'?'.http_build_query($query):'');
    $headers=['Accept: application/json','Authorization: Bearer '.$cfg['token']];
    $status=0; $body='';
    if(function_exists('curl_init')){
        $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>35,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
        $body=(string)curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $err=curl_error($ch); curl_close($ch); if($body===''&&$err) throw new RuntimeException('Falha de conexão com o DigiSac: '.$err);
    } else {
        $ctx=stream_context_create(['http'=>['method'=>'GET','header'=>implode("\r\n",$headers),'timeout'=>35,'ignore_errors'=>true]]); $body=(string)@file_get_contents($url,false,$ctx);
        foreach($http_response_header??[] as $line) if(preg_match('#^HTTP/\S+\s+(\d+)#',$line,$m)) $status=(int)$m[1];
    }
    if($status<200||$status>=300) throw new RuntimeException('DigiSac respondeu HTTP '.$status.' em '.$path.'.');
    $json=json_decode($body,true,64,JSON_THROW_ON_ERROR); if(!is_array($json)) throw new RuntimeException('Resposta inválida do DigiSac.'); return $json;
}
function digisacRows(array $json): array {
    if(array_is_list($json)) return $json;
    foreach(['data','items','rows','results','contacts'] as $key) if(isset($json[$key])&&is_array($json[$key])) {
        $value=$json[$key]; if(array_is_list($value)) return $value;
        foreach(['data','items','rows','results'] as $nested) if(isset($value[$nested])&&is_array($value[$nested])&&array_is_list($value[$nested])) return $value[$nested];
    }
    return [];
}
function digisacNormalizePhone(string $value): string { $digits=preg_replace('/\D+/','',$value); return $digits; }
function digisacFindClient(string $phone,string $email): ?string {
    $matches=[];
    foreach(query('SELECT id,data FROM clients')->fetchAll() as $row){$c=json_decode($row['data'],true);if(!$c)continue;
        $cp=digisacNormalizePhone((string)($c['phone']??''));$ce=mb_strtolower(trim((string)($c['email']??'')));
        if(($phone!==''&&$phone===$cp)||($email!==''&&$email===$ce))$matches[]=$row['id'];
    }return count($matches)===1?$matches[0]:null;
}
function digisacSync(array $u): array {
    admin($u); digisacSchema(); query("UPDATE digisac_sync SET status='running',last_error=NULL WHERE id=1");
    $source=''; $rows=[]; $errors=[];
    foreach(['/contacts','/contact'] as $candidate){ try { $json=digisacRequest($candidate,digisacKanbanQuery(['include'=>[['model'=>'person'],['model'=>'customFieldValues','include'=>[['model'=>'customField']]]],'perPage'=>100,'page'=>1])); $rows=digisacRows($json); $source=$candidate; break; } catch(Throwable $e){ $errors[]=$e->getMessage(); } }
    if($source===''){ $message=implode(' ',array_slice($errors,0,2)); query("UPDATE digisac_sync SET status='error',last_error=? WHERE id=1",[$message]); throw new RuntimeException($message?:'A API do DigiSac não disponibilizou a lista de contatos para este token.'); }
    $seen=[]; foreach($rows as $row) if(is_array($row)){ $rid=digisacText(digisacGetPath($row,['id','contactId','uuid']),190); if($rid!=='') $seen[$rid]=true; }
    for($page=2;$page<=100&&count($rows)>=($page-1)*100;$page++){
        $next=digisacRows(digisacRequest($source,digisacKanbanQuery(['include'=>[['model'=>'person'],['model'=>'customFieldValues','include'=>[['model'=>'customField']]]],'perPage'=>100,'page'=>$page]))); if(!$next) break; $added=0;
        foreach($next as $row){ if(!is_array($row)) continue; $rid=digisacText(digisacGetPath($row,['id','contactId','uuid']),190); if($rid===''||isset($seen[$rid])) continue; $seen[$rid]=true; $rows[]=$row; $added++; }
        if($added===0||count($next)<100) break;
    }
    $saved=0; foreach($rows as $row){ if(!is_array($row)) continue; $id=digisacText(digisacGetPath($row,['id','contactId','uuid']),190); if($id==='') continue;
        $name=digisacText(digisacGetPath($row,['name','contact.name','person.name','data.name'],'Contato DigiSac'));
        $phone=digisacText(digisacGetPath($row,['phone','number','contact.phone','data.phone','data.number','whatsapp']),80); $email=digisacText(digisacGetPath($row,['email','contact.email','data.email']),190);
        $status=digisacText(digisacGetPath($row,['status','stage','situation','contact.status']),100); $assigned=digisacText(digisacGetPath($row,['assignedTo.name','user.name','owner.name','responsible.name','assignedTo']),190);
        $last=digisacText(digisacGetPath($row,['lastMessage.text','lastMessage.content','message.text','last_message']),2000); $remote=digisacText(digisacGetPath($row,['updatedAt','updated_at','lastMessage.createdAt','createdAt']),80);
        $linked=digisacFindClient(digisacNormalizePhone($phone),mb_strtolower(trim($email))); $data=encode($row);
        query('INSERT INTO digisac_contacts(id,name,phone,email,status,assigned_to,last_message,remote_updated_at,linked_client_id,data) VALUES(?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),phone=VALUES(phone),email=VALUES(email),status=VALUES(status),assigned_to=VALUES(assigned_to),last_message=VALUES(last_message),remote_updated_at=VALUES(remote_updated_at),linked_client_id=COALESCE(linked_client_id,VALUES(linked_client_id)),data=VALUES(data)',[$id,$name,$phone,$email,$status,$assigned,$last,$remote,$linked,$data]); $saved++;
    }
    query("UPDATE digisac_sync SET status='ok',last_error=NULL,contacts_count=(SELECT COUNT(*) FROM digisac_contacts),source_path=?,last_sync_at=NOW() WHERE id=1",[$source]); audit($u,'sync','digisac','contacts');
    return digisacPayload();
}

function digisacKanbanColumns(): array {
    return [
        'contrato_fechado'=>'Contrato fechado',
        'onboarding'=>'Onboarding',
        'documentacao'=>'Documentação',
        'em_atendimento'=>'Em atendimento',
        'concluido'=>'Concluído',
    ];
}
function digisacKanbanQuery(array $query): array { return ['query'=>json_encode($query,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]; }
function digisacKanbanSync(array $u): array {
    admin($u); digisacSchema(); query("UPDATE digisac_kanban_sync SET status='running',last_error=NULL WHERE id=1");
    try {
        @set_time_limit(240);
        $boardJson=digisacRequest('/kanban-boards',digisacKanbanQuery([
            'attributes'=>['id','name','settings','visibleTickets','closedMaxTime','closedMaxTimeUnit','accountId','createdAt','updatedAt'],
            'where'=>(object)[], 'order'=>[['name','ASC']], 'page'=>1, 'perPage'=>100, 'paginate'=>true, 'checkPermissions'=>true,
        ]));
        $boards=digisacRows($boardJson); db()->beginTransaction(); query('UPDATE digisac_kanban_boards SET active=0'); query('UPDATE digisac_kanban_columns SET active=0'); query('UPDATE digisac_kanban_cards SET active=0');
        $boardCount=0; $columnCount=0; $cardCount=0;
        foreach($boards as $boardPos=>$board){ if(!is_array($board)) continue; $boardId=digisacText(digisacGetPath($board,['id']),190); if($boardId==='') continue;
            $boardName=digisacText(digisacGetPath($board,['name'],'Quadro DigiSac')); query('INSERT INTO digisac_kanban_boards(id,name,position,active,data) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),position=VALUES(position),active=1,data=VALUES(data)',[$boardId,$boardName,(int)$boardPos,1,encode($board)]); $boardCount++;
            $columnJson=digisacRequest('/kanban-columns',digisacKanbanQuery(['where'=>['kanbanBoardId'=>$boardId],'include'=>[],'order'=>[['position','ASC']],'paginate'=>false]));
            foreach(digisacRows($columnJson) as $columnPos=>$column){ if(!is_array($column)) continue; $columnId=digisacText(digisacGetPath($column,['id']),190); if($columnId==='') continue;
                $columnName=digisacText(digisacGetPath($column,['name','title'],'Coluna')); $remoteCount=(int)digisacGetPath($column,['cardsCount','ticketsCount','count'],0);
                query('INSERT INTO digisac_kanban_columns(id,board_id,name,position,remote_count,active,data) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE board_id=VALUES(board_id),name=VALUES(name),position=VALUES(position),remote_count=VALUES(remote_count),active=1,data=VALUES(data)',[$columnId,$boardId,$columnName,(int)digisacGetPath($column,['position'],$columnPos),$remoteCount,1,encode($column)]); $columnCount++;
                $seenCards=[]; for($page=1;$page<=1000;$page++){
                    $cardJson=digisacRequest('/kanban-cards',digisacKanbanQuery([
                        'where'=>['columnId'=>$columnId],
                        'include'=>[
                            ['model'=>'column','include'=>['board']],
                            ['model'=>'ticket','required'=>true,'include'=>[
                                ['model'=>'contact','required'=>true,'where'=>(object)[],'include'=>[['model'=>'avatar'],['model'=>'thumbAvatar'],['model'=>'tags'],['model'=>'lastMessage'],['model'=>'service']]],
                                ['model'=>'department'],['model'=>'user'],
                            ]],
                        ],
                        'order'=>[['position','ASC']], 'page'=>$page, 'perPage'=>100, 'paginate'=>true,
                    ]));
                    $cards=digisacRows($cardJson); if(!$cards) break;
                    foreach($cards as $card){ if(!is_array($card)) continue; $cardId=digisacText(digisacGetPath($card,['id']),190); if($cardId==='') continue; if(isset($seenCards[$cardId])) throw new RuntimeException('Paginação repetida no DigiSac. Espelho anterior preservado.'); $seenCards[$cardId]=true;
                        $ticketId=digisacText(digisacGetPath($card,['ticketId','ticket.id']),190); $contactId=digisacText(digisacGetPath($card,['ticket.contact.id','contactId','contact.id']),190);
                        $title=digisacText(digisacGetPath($card,['ticket.contact.name','contact.name','title','name'],'Contato DigiSac')); $phone=digisacText(digisacGetPath($card,['ticket.contact.number','ticket.contact.phone','contact.phone']),80); $email=digisacText(digisacGetPath($card,['ticket.contact.email','contact.email']),190);
                        $preview=digisacText(digisacGetPath($card,['ticket.contact.lastMessage.text','ticket.lastMessage.text','ticket.lastMessage.content','lastMessage.text','description']),2000);
                        $department=digisacText(digisacGetPath($card,['ticket.department.name','department.name']),190); $assigned=digisacText(digisacGetPath($card,['ticket.user.name','user.name']),190); $remote=digisacText(digisacGetPath($card,['updatedAt','ticket.updatedAt','createdAt']),80);
                        query('INSERT INTO digisac_kanban_cards(id,board_id,column_id,ticket_id,contact_id,title,phone,email,preview,department,assigned_to,remote_updated_at,active,data) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE board_id=VALUES(board_id),column_id=VALUES(column_id),ticket_id=VALUES(ticket_id),contact_id=VALUES(contact_id),title=VALUES(title),phone=VALUES(phone),email=VALUES(email),preview=VALUES(preview),department=VALUES(department),assigned_to=VALUES(assigned_to),remote_updated_at=VALUES(remote_updated_at),active=1,data=VALUES(data)',[$cardId,$boardId,$columnId,$ticketId,$contactId,$title,$phone,$email,$preview,$department,$assigned,$remote,1,encode($card)]); $cardCount++;
                    }
                    if(count($cards)<100) break; if($page===1000) throw new RuntimeException('Limite de segurança atingido. Espelho anterior preservado.');
                }
            }
        }
        query("UPDATE digisac_kanban_sync SET status='ok',last_error=NULL,boards_count=?,columns_count=?,cards_count=?,last_sync_at=NOW() WHERE id=1",[$boardCount,$columnCount,$cardCount]); audit($u,'sync','digisac-kanban','all'); db()->commit();
    } catch(Throwable $e) {
        // Se uma leitura remota falhar no meio, mantém o último espelho utilizável.
        if(db()->inTransaction()) db()->rollBack();
        query("UPDATE digisac_kanban_sync SET status='error',last_error=? WHERE id=1",[mb_substr($e->getMessage(),0,2000)]); throw $e;
    }
    return digisacPayload();
}
function digisacKanbanCopy(array $u,array $d): array {
    if(!staff($u)) fail('Acesso reservado à equipe.',403); digisacSchema();
    $source=ident($d['source_card_id']??''); $clientId=ident($d['client_id']??''); $column=txt($d['column_key']??'contrato_fechado',40,true);
    if(!array_key_exists($column,digisacKanbanColumns())) fail('Etapa interna inválida.');
    $card=query('SELECT c.*,b.name board_name,k.name column_name FROM digisac_kanban_cards c JOIN digisac_kanban_boards b ON b.id=c.board_id JOIN digisac_kanban_columns k ON k.id=c.column_id WHERE c.id=? AND c.active=1',[$source])->fetch(); if(!$card) fail('Cartão DigiSac não encontrado.',404);
    $clientRow=query('SELECT data FROM clients WHERE id=?',[$clientId])->fetch(); if(!$clientRow) fail('Cliente não encontrado.',404); $clientData=json_decode($clientRow['data'],true)?:[];
    if((int)($clientData['contract']??0)!==2) fail('Selecione um cliente com contrato ativo.');
    if(query('SELECT id FROM pase_kanban_cards WHERE source_card_id=?',[$source])->fetchColumn()) fail('Este cartão já foi copiado para o quadro PASE.',409);
    $id=uid('pk'); $snapshot=['digisacCardId'=>$source,'ticketId'=>$card['ticket_id'],'contactId'=>$card['contact_id'],'title'=>$card['title'],'phone'=>$card['phone'],'email'=>$card['email'],'preview'=>$card['preview'],'department'=>$card['department'],'assignedTo'=>$card['assigned_to'],'remoteUpdatedAt'=>$card['remote_updated_at']];
    query('INSERT INTO pase_kanban_cards(id,source_card_id,client_id,column_key,title,source_board_name,source_column_name,source_snapshot,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())',[$id,$source,$clientId,$column,$card['title'],$card['board_name'],$card['column_name'],encode($snapshot),(int)$u['id']]); audit($u,'copy','pase-kanban',$id);
    return digisacPayload();
}
function digisacKanbanMove(array $u,array $d): array {
    if(!staff($u)) fail('Acesso reservado à equipe.',403); digisacSchema(); $id=ident($d['id']??''); $column=txt($d['column_key']??'',40,true);
    if(!array_key_exists($column,digisacKanbanColumns())) fail('Etapa interna inválida.'); if(!query('SELECT id FROM pase_kanban_cards WHERE id=?',[$id])->fetchColumn()) fail('Cartão interno não encontrado.',404);
    query('UPDATE pase_kanban_cards SET column_key=? WHERE id=?',[$column,$id]); audit($u,'move','pase-kanban',$id); return digisacPayload();
}
function digisacPayload(): array {
    digisacSchema(); $status=query('SELECT status,last_error,contacts_count,source_path,last_sync_at FROM digisac_sync WHERE id=1')->fetch();
    // Mantém a resposta leve no navegador; o banco preserva todos os contatos sincronizados.
    $rows=query('SELECT id,name,phone,email,status,assigned_to,last_message,remote_updated_at,linked_client_id,synced_at FROM digisac_contacts ORDER BY COALESCE(NULLIF(remote_updated_at,\'\'),synced_at) DESC')->fetchAll();
    $kanbanStatus=query('SELECT status,last_error,boards_count,columns_count,cards_count,last_sync_at FROM digisac_kanban_sync WHERE id=1')->fetch();
    $boards=query('SELECT id,name,position,synced_at FROM digisac_kanban_boards WHERE active=1 ORDER BY position,name')->fetchAll();
    $columns=query('SELECT id,board_id,name,position,remote_count,synced_at FROM digisac_kanban_columns WHERE active=1 ORDER BY board_id,position,name')->fetchAll();
    $cards=query('SELECT c.id,c.board_id,c.column_id,c.ticket_id,c.contact_id,c.title,c.phone,c.email,c.preview,c.department,c.assigned_to,c.remote_updated_at,c.synced_at,c.data,CASE WHEN p.id IS NULL THEN 0 ELSE 1 END copied,dc.linked_client_id FROM digisac_kanban_cards c LEFT JOIN pase_kanban_cards p ON p.source_card_id=c.id LEFT JOIN digisac_contacts dc ON dc.id=c.contact_id WHERE c.active=1 ORDER BY c.board_id,c.column_id,c.synced_at DESC')->fetchAll();
    foreach($cards as &$card){$raw=json_decode($card['data'],true)?:[];unset($card['data']);
        $card['ticket_status']=digisacText(digisacGetPath($raw,['ticket.status','ticket.situation','status']),100);
        if($card['ticket_status']==='' && array_key_exists('isOpen',$raw['ticket']??[]))$card['ticket_status']=$raw['ticket']['isOpen']?'Aberto':'Fechado';
        $card['tags']=array_values(array_filter(array_map(fn($t)=>digisacText(is_array($t)?($t['name']??$t['label']??''):$t),digisacGetPath($raw,['ticket.contact.tags','contact.tags'],[]))));
    }unset($card);
    $internal=[]; foreach(query('SELECT p.*,c.data client_data FROM pase_kanban_cards p JOIN clients c ON c.id=p.client_id ORDER BY p.created_at DESC')->fetchAll() as $row){ $client=json_decode($row['client_data'],true)?:[]; unset($row['client_data'],$row['source_snapshot']); $row['client_name']=$client['name']??'Cliente'; $internal[]=$row; }
    return ['configured'=>digisacReady(),'status'=>$status?:null,'contacts'=>$rows,'kanbanStatus'=>$kanbanStatus?:null,'boards'=>$boards,'columns'=>$columns,'cards'=>$cards,'internalCards'=>$internal,'internalColumns'=>digisacKanbanColumns()];
}
