<?php
declare(strict_types=1);
ini_set('display_errors', '0');
$configFile = __DIR__ . '/config.local.php';
if (!is_file($configFile)) { http_response_code(503); exit('Configure app/config.local.php antes de acessar.'); }
$config = require $configFile;
date_default_timezone_set($config['timezone']);
function config(string $key): mixed { global $config; return $config[$key] ?? null; }
function db(): PDO {
    static $pdo;
    if (!$pdo) $pdo = new PDO('mysql:host='.config('db_host').';port='.config('db_port').';dbname='.config('db_name').';charset=utf8mb4', config('db_user'), config('db_password'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $pdo;
}
function query(string $sql, array $params = []): PDOStatement { $s = db()->prepare($sql); $s->execute($params); return $s; }
function fail(string $message, int $status = 422): never { throw new AppError($message, $status); }
class AppError extends RuntimeException {}
function jsonOut(array $data, int $code = 200): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function jsonBody(): array { if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0)>2097152) fail('Solicitação muito grande.',413); $d = json_decode(file_get_contents('php://input'),true,64,JSON_THROW_ON_ERROR); if (!is_array($d)) fail('Dados inválidos.'); return $d; }
function encode(mixed $data): string { return json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
function ident(mixed $id): string { if (!is_string($id) || !preg_match("/^[\p{L}\p{N}_| .@'-]{1,190}$/u",$id)) fail('Identificador inválido.'); return $id; }
function uid(string $prefix = 'r'): string { return $prefix.bin2hex(random_bytes(12)); }
function https(): bool { return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'; }
function startSession(): void {
    if (PHP_SAPI==='cli') return;
    if (config('production') && !https()) { http_response_code(403); exit('Utilize HTTPS para acessar esta aplicação.'); }
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://apis.google.com https://www.gstatic.com; style-src 'self' 'unsafe-inline' https://www.gstatic.com; img-src 'self' data: blob:; font-src 'self'; connect-src 'self' https://www.googleapis.com https://content.googleapis.com https://apis.google.com; frame-src https://docs.google.com https://accounts.google.com https://apis.google.com; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
    ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1');
    $sessionDir=dirname(__DIR__).'/storage/sessions';
    if (!is_dir($sessionDir) && !mkdir($sessionDir,0700,true)) { http_response_code(503); exit('Não foi possível preparar as sessões.'); }
    session_save_path($sessionDir); ini_set('session.gc_maxlifetime',(string)config('session_timeout'));
    session_name('PASESESSID'); session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'])),'/').'/', 'secure'=>https(),'httponly'=>true,'samesite'=>'Lax']);
    session_start();
    if (isset($_SESSION['last']) && time()-$_SESSION['last']>config('session_timeout')) $_SESSION=[];
    $_SESSION['last']=time(); $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf(): void { $token=$_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? ''; if (!is_string($token) || !hash_equals($_SESSION['csrf'],$token)) fail('Sessão de formulário expirada. Recarregue a página.',403); }
function user(bool $required = true): ?array {
    $u = isset($_SESSION['uid']) ? query('SELECT id,username,name,email,role,client_id,active,can_review,session_version FROM users WHERE id=?',[$_SESSION['uid']])->fetch() : false;
    if (!$u || !$u['active'] || (int)$u['session_version']!==(int)($_SESSION['sv'] ?? -1)) { if ($required) fail('Entre novamente para continuar.',401); return null; }
    $u['id']=(int)$u['id']; $u['can_review']=(bool)$u['can_review']; return $u;
}
function staff(array $u): bool { return $u['role']!=='client'; }
function admin(array $u): void { if (!in_array($u['role'],['superadmin','admin'],true)) fail('Apenas administradores podem realizar esta ação.',403); }
function clientAccess(array $u, string $id): void { if (!staff($u) && $u['client_id']!==$id) fail('Acesso não autorizado a este caso.',403); }
function audit(array $u, string $action, string $entity, string $id): void { query('INSERT INTO audit_log (user_id,action,entity,record_id) VALUES (?,?,?,?)',[$u['id'],$action,$entity,$id]); }
startSession();
