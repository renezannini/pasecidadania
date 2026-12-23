<?php
require __DIR__.'/app/bootstrap.php';
require __DIR__.'/app/google-drive.php';
try {
    $u=user(); $id=ident($_GET['id']??'');
    $f=query('SELECT * FROM files WHERE id=?',[$id])->fetch(); if (!$f) fail('Arquivo não encontrado.',404);
    if ($f['client_id']) clientAccess($u,$f['client_id']); elseif (!staff($u)) fail('Arquivo não autorizado.',403);
    $linked=query("SELECT id FROM documents WHERE JSON_UNQUOTE(JSON_EXTRACT(data,'$.fileId'))=? UNION ALL SELECT id FROM messages WHERE JSON_SEARCH(data,'one',?,NULL,'$.files[*].id') IS NOT NULL UNION ALL SELECT id FROM company_documents WHERE file_id=? LIMIT 1",[$id,$id,$id])->fetch();
    if (!$linked) fail('Arquivo não está vinculado a um registro.',404);
    header('Content-Type: '.$f['mime']); header("Content-Disposition: attachment; filename=\"arquivo.\"; filename*=UTF-8''".rawurlencode($f['original_name'])); session_write_close();
    if (!empty($f['drive_id'])) { $token=googleAccessToken(); $ch=curl_init('https://www.googleapis.com/drive/v3/files/'.rawurlencode($f['drive_id']).'?alt=media&supportsAllDrives=true'); curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>300,CURLOPT_WRITEFUNCTION=>function($ch,$data){echo $data;return strlen($data);}]); curl_exec($ch); if((int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE)>=400) fail('Arquivo indisponível no Drive.',404); curl_close($ch); exit; }
    $path=__DIR__.'/storage/uploads/'.$f['storage_name']; if (!is_file($path)) fail('Arquivo indisponível.',404); header('Content-Length: '.$f['size']); readfile($path);
} catch(AppError $e) { http_response_code($e->getCode()?:404); echo htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8'); }
catch(Throwable $e) { http_response_code(500); echo 'Arquivo indisponível.'; }
