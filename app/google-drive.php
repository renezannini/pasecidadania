<?php
declare(strict_types=1);
require_once __DIR__.'/drive-organization.php';

function secretKey(): string { return hash('sha256', (string)config('db_password').'|PASE-GOOGLE-DRIVE', true); }
function sealSecret(string $value): string {
    if ($value==='') return '';
    $iv=random_bytes(12); $tag=''; $cipher=openssl_encrypt($value,'aes-256-gcm',secretKey(),OPENSSL_RAW_DATA,$iv,$tag);
    if ($cipher===false) fail('Não foi possível proteger a credencial.',500);
    return base64_encode($iv.$tag.$cipher);
}
function openSecret(?string $value): string {
    if (!$value) return '';
    $raw=base64_decode($value,true); if ($raw===false||strlen($raw)<29) return '';
    $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',secretKey(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
    return is_string($plain)?$plain:'';
}
function ensureDriveSchema(): void {
    static $done=false; if($done)return;
    query("CREATE TABLE IF NOT EXISTS system_settings (id TINYINT UNSIGNED PRIMARY KEY, company_data LONGTEXT NOT NULL, drive_email VARCHAR(190) NOT NULL DEFAULT '', google_client_id VARCHAR(300) NOT NULL DEFAULT '', google_client_secret TEXT NULL, google_refresh_token TEXT NULL, drive_folder_id VARCHAR(190) NULL, drive_folder_name VARCHAR(190) NOT NULL DEFAULT 'PASE - Documentos', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    query("CREATE TABLE IF NOT EXISTS company_documents (id CHAR(25) PRIMARY KEY, file_id CHAR(25) NOT NULL, title VARCHAR(190) NOT NULL, category VARCHAR(100) NOT NULL DEFAULT 'Empresa', notes VARCHAR(1000) NOT NULL DEFAULT '', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(file_id) REFERENCES files(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $cols=query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='files'")->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('drive_id',$cols,true))query("ALTER TABLE files ADD drive_id VARCHAR(190) NULL AFTER storage_name");
    if(!in_array('drive_status',$cols,true))query("ALTER TABLE files ADD drive_status VARCHAR(20) NOT NULL DEFAULT 'local' AFTER drive_id");
    $done=true;
}
function driveRow(): array {
    ensureDriveSchema();
    $row=query('SELECT * FROM system_settings WHERE id=1')->fetch();
    if (!$row) { query("INSERT INTO system_settings(id,company_data,drive_email,drive_folder_name) VALUES(1,'{}','cidadaniaps@gmail.com','PASE - Documentos')"); $row=query('SELECT * FROM system_settings WHERE id=1')->fetch(); }
    return $row;
}
function settingsPayload(): array {
    $r=driveRow(); $company=json_decode($r['company_data']?:'{}',true)?:[]; unset($company['_drive']);
    $pending=(int)query("SELECT COUNT(*) FROM files WHERE drive_id IS NULL AND storage_name<>''")->fetchColumn();
    return ['company'=>$company,'drive'=>['email'=>$r['drive_email'],'clientId'=>$r['google_client_id'],'hasSecret'=>(bool)$r['google_client_secret'],'connected'=>(bool)$r['google_refresh_token'],'folderId'=>$r['drive_folder_id'],'folderName'=>$r['drive_folder_name'],'pending'=>$pending,'organization'=>driveOrganizationPayload()], 'companyDocuments'=>query('SELECT d.id,d.file_id,d.title,d.category,d.notes,d.created_at,f.original_name,f.size FROM company_documents d JOIN files f ON f.id=d.file_id ORDER BY d.created_at DESC')->fetchAll()];
}
function saveCompanySettings(array $u,array $d): void {
    admin($u); $out=[];
    foreach(['legalName'=>190,'tradeName'=>190,'document'=>40,'email'=>190,'phone'=>40,'address'=>500,'notes'=>3000] as $k=>$max) $out[$k]=txt($d[$k]??'',$max);
    driveCompanyUpdate(function(array $company)use($out):array{return array_replace($company,$out);}); audit($u,'update','settings','company');
}
function saveDriveCredentials(array $u,array $d): void {
    admin($u); $email=txt($d['email']??'',190,true); if (!filter_var($email,FILTER_VALIDATE_EMAIL)) fail('Informe um e-mail válido.');
    $client=txt($d['clientId']??'',300,true); $secret=$d['clientSecret']??''; if (!is_string($secret)||strlen($secret)>500) fail('Credencial inválida.');
    $row=driveRow(); $sealed=$secret!==''?sealSecret($secret):$row['google_client_secret'];
    $changed=$client!==$row['google_client_id']||$email!==$row['drive_email']||($secret!==''&&$secret!==openSecret($row['google_client_secret']));
    query('UPDATE system_settings SET drive_email=?,google_client_id=?,google_client_secret=?,google_refresh_token=? WHERE id=1',[$email,$client,$sealed,$changed?null:$row['google_refresh_token']]); audit($u,'update','settings','google-drive');
}
function googleHttp(string $url,array $options=[]): array {
    $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>120,CURLOPT_HEADER=>false]+$options);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $error=curl_error($ch); curl_close($ch);
    if ($body===false||$status<200||$status>=300) fail('O Google Drive não respondeu corretamente'.($error?': '.$error:'.'),502);
    $decoded=json_decode($body,true); return is_array($decoded)?$decoded:[];
}
function googleAccessToken(): string {
    $r=driveRow(); $refresh=openSecret($r['google_refresh_token']); $secret=openSecret($r['google_client_secret']);
    if (!$r['google_client_id']||!$secret||!$refresh) fail('Conecte a conta do Google Drive em Configurações.',409);
    $data=googleHttp('https://oauth2.googleapis.com/token',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['client_id'=>$r['google_client_id'],'client_secret'=>$secret,'refresh_token'=>$refresh,'grant_type'=>'refresh_token']),CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded']]);
    if (empty($data['access_token'])) fail('A conexão com o Google Drive expirou. Conecte novamente.',409); return $data['access_token'];
}
function googleRedirectUri(): string { return 'https://aranduproducoes.online/PASE/google-oauth.php'; }
function googleAuthUrl(): string {
    $r=driveRow(); if (!$r['google_client_id']||!$r['google_client_secret']) fail('Salve o ID e a chave secreta do OAuth primeiro.');
    $_SESSION['google_oauth_state']=bin2hex(random_bytes(24));
    return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>$r['google_client_id'],'redirect_uri'=>googleRedirectUri(),'response_type'=>'code','scope'=>'https://www.googleapis.com/auth/drive.file','access_type'=>'offline','prompt'=>'consent','state'=>$_SESSION['google_oauth_state'],'login_hint'=>$r['drive_email']]);
}
function googleFinishOAuth(string $code,string $state): void {
    if (!$state||!hash_equals($_SESSION['google_oauth_state']??'',$state)) fail('A autorização do Google expirou.',403);
    unset($_SESSION['google_oauth_state']); $r=driveRow(); $secret=openSecret($r['google_client_secret']);
    $data=googleHttp('https://oauth2.googleapis.com/token',[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['code'=>$code,'client_id'=>$r['google_client_id'],'client_secret'=>$secret,'redirect_uri'=>googleRedirectUri(),'grant_type'=>'authorization_code']),CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded']]);
    if (empty($data['refresh_token'])) fail('O Google não forneceu acesso permanente. Tente conectar novamente.');
    query('UPDATE system_settings SET google_refresh_token=? WHERE id=1',[sealSecret($data['refresh_token'])]); ensureDriveRoot($data['access_token']);
}
function driveApi(string $method,string $url,string $token,?string $body=null,array $headers=[]): array {
    $opts=[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>array_merge(['Authorization: Bearer '.$token],$headers)]; if ($body!==null) $opts[CURLOPT_POSTFIELDS]=$body; return googleHttp($url,$opts);
}
function createDriveFolder(string $name,?string $parent,string $token): string {
    $meta=['name'=>$name,'mimeType'=>'application/vnd.google-apps.folder']; if ($parent) $meta['parents']=[$parent];
    $r=driveApi('POST','https://www.googleapis.com/drive/v3/files?fields=id&supportsAllDrives=true',$token,encode($meta),['Content-Type: application/json']);
    if (empty($r['id'])) fail('Não foi possível criar a pasta no Drive.',502); return (string)$r['id'];
}
function ensureDriveFolder(string $name,?string $parent,string $token): string {
    $safe=str_replace(["\\","'"],["\\\\","\\'"],$name); $q="name = '".$safe."' and mimeType = 'application/vnd.google-apps.folder' and trashed = false";
    if($parent)$q.=" and '".str_replace("'","\\'",$parent)."' in parents";
    $found=driveApi('GET','https://www.googleapis.com/drive/v3/files?'.http_build_query(['q'=>$q,'spaces'=>'drive','fields'=>'files(id)','pageSize'=>1,'supportsAllDrives'=>'true','includeItemsFromAllDrives'=>'true']),$token);
    return (string)($found['files'][0]['id']??createDriveFolder($name,$parent,$token));
}
function ensureDriveRoot(?string $token=null): string {
    $r=driveRow(); if ($r['drive_folder_id']) return $r['drive_folder_id']; $token??=googleAccessToken();
    $id=createDriveFolder($r['drive_folder_name']?:'PASE - Documentos',null,$token); if (!$id) fail('Não foi possível criar a pasta principal no Drive.',502);
    query('UPDATE system_settings SET drive_folder_id=? WHERE id=1',[$id]); return $id;
}
function treeDriveParent(string $url): string {
    $url=clientDriveUrl($url); $parts=parse_url($url); $id='';
    if (($parts['host']??'')!=='drive.google.com') fail('Cadastre o link de uma pasta do Google Drive no requerente.');
    if (preg_match('~^/drive/(?:u/\d+/)?folders/([A-Za-z0-9_-]+)(?:/)?$~',$parts['path']??'',$m)) $id=$m[1];
    elseif (in_array($parts['path']??'',['/open','/folderview'],true)) { parse_str($parts['query']??'',$q); $id=is_string($q['id']??null)?$q['id']:''; }
    if (!preg_match('/^[A-Za-z0-9_-]{10,190}$/',$id)) fail('Cadastre o link de uma pasta do Google Drive no requerente.');
    return $id;
}
function treeDriveFolder(string $clientId,string $person,string $token): string {
    $parent=treeDriveParent((string)(clientPayload($clientId)['driveUrl']??''));
    try { $meta=driveApi('GET','https://www.googleapis.com/drive/v3/files/'.rawurlencode($parent).'?fields=id,mimeType,trashed,capabilities(canAddChildren)&supportsAllDrives=true',$token); }
    catch (AppError $e) { fail('A conta conectada na PASE não conseguiu acessar a pasta do requerente. Verifique o link e a autorização dessa pasta no Google Drive.',409); }
    if (($meta['mimeType']??'')!=='application/vnd.google-apps.folder'||($meta['trashed']??false)||!($meta['capabilities']['canAddChildren']??false)) fail('A pasta do requerente não permite o envio de documentos pela conta conectada.',409);
    return ensureDriveFolder($person,$parent,$token);
}
function uploadPathToDrive(string $path,string $name,string $mime,?string $clientId=null,string $area='Clientes',?string $treePerson=null,?string $memberId=null): string {
    $token=googleAccessToken();
    $folder=driveUploadDestination($clientId,$area,$treePerson,$memberId,$token);
    $meta=['name'=>$name,'parents'=>[$folder]]; $ch=curl_init('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id&supportsAllDrives=true');
    $post=['metadata'=>new CURLStringFile(encode($meta),'metadata.json','application/json; charset=UTF-8'),'file'=>new CURLFile($path,$mime,$name)];
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$post,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>300,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token]]);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch); $data=json_decode((string)$body,true);
    if ($status<200||$status>=300||empty($data['id'])) fail('Não foi possível enviar o arquivo ao Google Drive.',502); return $data['id'];
}
function migrateDriveFiles(array $u,int $limit=3): int {
    admin($u); $rows=query("SELECT * FROM files WHERE drive_id IS NULL AND storage_name<>'' ORDER BY created_at LIMIT ".max(1,min(5,$limit)))->fetchAll(); $done=0;
    foreach($rows as $f){$path=dirname(__DIR__).'/storage/uploads/'.$f['storage_name']; if(!is_file($path))continue; $doc=query("SELECT data FROM documents WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.fileId'))=? LIMIT 1",[$f['id']])->fetch();$d=$doc?payload($doc):[];$id=uploadPathToDrive($path,$f['original_name'],$f['mime'],$f['client_id'],'Empresa',$d['person']??null,$d['familyMemberId']??null); query("UPDATE files SET drive_id=?,drive_status='ready' WHERE id=?",[$id,$f['id']]); $done++;}
    if($done)audit($u,'migrate','files',(string)$done); return $done;
}
