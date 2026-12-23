<?php
// Somente CLI: a senha inicial entra pelo stdin, nunca é salva como texto.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';
$pdo=db();
$pdo->exec(file_get_contents(dirname(__DIR__).'/app/schema.sql'));
$entities=['documents','tasks','diary','families','applicantdata','intakedata','leads','messages','payments','templates','reports','services','suppliers','quotes','researchpending','researchfindings','alerts','expenses','shipments','exchangerates'];
foreach ($entities as $e) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS `$e` (id VARCHAR(190) PRIMARY KEY, client_id VARCHAR(190) NULL, data LONGTEXT NOT NULL CHECK(JSON_VALID(data)), version INT UNSIGNED NOT NULL DEFAULT 1, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, FOREIGN KEY(client_id) REFERENCES clients(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
if (!query("SELECT id FROM users WHERE role='superadmin'")->fetch()) {
    $password=trim(stream_get_contents(STDIN));
    if (strlen($password)<12) { fwrite(STDERR,'A senha deve conter ao menos 12 caracteres.'); exit(1); }
    query('INSERT INTO users(username,name,email,password_hash,role,can_review) VALUES(?,?,?,?,?,1)',['superadmin','Superadministrador PASE','',password_hash($password,PASSWORD_DEFAULT),'superadmin']);
}
foreach(require dirname(__DIR__).'/app/default-templates.php' as [$key,$title,$text]) {
    $id='tpl_'.$key; query('INSERT IGNORE INTO templates(id,data) VALUES(?,?)',[$id,encode(['id'=>$id,'title'=>$title,'text'=>$text])]);
}
echo "Estrutura instalada. Superadministrador disponível.\n";
