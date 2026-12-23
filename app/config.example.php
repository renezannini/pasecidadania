<?php
// Copie para config.local.php e use o usuário MySQL exclusivo criado no cPanel.
return [
    'db_host' => '127.0.0.1', 'db_port' => 3306,
    'db_name' => 'SEU_BANCO', 'db_user' => 'SEU_USUARIO', 'db_password' => 'SUA_SENHA_FORTE',
    'production' => true, 'timezone' => 'America/Sao_Paulo',
    'session_timeout' => 3600, 'max_upload' => 104857600,
    // Preferencialmente use app/digisac.local.php para manter o token fora dos pacotes de atualização.
    'digisac_api_base' => '', 'digisac_token' => '',
];
