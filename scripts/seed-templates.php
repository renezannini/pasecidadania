<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
foreach(require dirname(__DIR__).'/app/default-templates.php' as [$key,$title,$text]) {
    $id='tpl_'.$key;query('INSERT IGNORE INTO templates(id,data) VALUES(?,?)',[$id,encode(['id'=>$id,'title'=>$title,'text'=>$text])]);
}
echo "Modelos padrão disponíveis.\n";
