<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ob_start();require __DIR__.'/export-schema.php';$sql=ob_get_clean();
echo str_replace('CREATE TABLE `','CREATE TABLE IF NOT EXISTS `',$sql);
$u=query("SELECT username,name,email,password_hash,role,can_review FROM users WHERE username='superadmin' AND role='superadmin'")->fetch();
if(!$u){fwrite(STDERR,"Superadministrador inicial não encontrado.\n");exit(1);}
$cols=implode(',',array_keys($u));$values=implode(',',array_map(fn($v)=>db()->quote((string)$v),array_values($u)));
echo "INSERT IGNORE INTO users ($cols) VALUES ($values);\n";
foreach(query('SELECT id,data FROM templates')->fetchAll() as $t)echo 'INSERT IGNORE INTO templates(id,data) VALUES('.db()->quote($t['id']).','.db()->quote($t['data']).");\n";
