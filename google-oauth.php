<?php
require __DIR__.'/app/bootstrap.php'; require __DIR__.'/app/google-drive.php';
try { $u=user(); admin($u); googleFinishOAuth((string)($_GET['code']??''),(string)($_GET['state']??'')); audit($u,'connect','settings','google-drive'); header('Location: index.php#google-drive'); }
catch(Throwable $e){ http_response_code(400); echo '<meta charset="utf-8"><p>Não foi possível conectar o Drive: '.htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8').'</p>'; }
