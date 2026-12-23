# PASE — Gestão e portal do cliente

Código da PASE Cidadania Europeia: DigiSac, pesquisa genealógica, processos, orçamentos, parcelamento e contas a receber.

PHP 8.1+, PDO MySQL, MariaDB/MySQL e Apache. Sem compilação de frontend. Extensões: pdo_mysql, mbstring, fileinfo e cURL.

Consulte [CPANEL-GITHUB.md](CPANEL-GITHUB.md) para conectar o GitHub ao cPanel e ativar atualizações automáticas. A implantação preserva configurações privadas e armazenamento, sem executar migrações nem alterar o banco.

Para uma instalação nova, copie app/config.example.php para app/config.local.php e preencha as credenciais exclusivamente no ambiente de destino. Scripts CLI e migrações em scripts/ exigem revisão administrativa antes de executar. Não reinstale o banco sobre uma aplicação em uso.

Credenciais, dados de clientes, backups, documentos e sessões não fazem parte do repositório.

O novo [cadastro de famílias e árvore completa](FAMILIAS.md) exige migração antes de ativar a versão em produção.
