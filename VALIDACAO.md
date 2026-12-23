# Validação realizada em 05/10/2026

- PHP 8.2.12 e MariaDB 10.4.32 do XAMPP existente.
- Sintaxe validada em todos os arquivos PHP e nos dois arquivos JavaScript da aplicação.
- 39 verificações HTTP aprovadas em banco exclusivo `pase_gestao_test`: autenticação/CSRF, versões concorrentes, perfis, CRUDs, formulários, upload/download, formatos rejeitados, revisão com dois usuários, invalidação da entrega, pagamentos, mensagens internas, autoria, aceite, avaliação, sessões revogadas e auditoria.
- Apache bloqueou os acessos diretos a `app/config.local.php`, `storage/` e `scripts/install.php` com 403.
- Todas as áreas administrativas abriram no navegador sem erros de JavaScript. Cadastros de cliente e tarefa foram salvos pela interface e permaneceram após recarregar.
- Portal com usuário cliente real de testes: apenas o próprio caso, sem troca de perfil nem seleção de clientes. Todas as áreas do cliente abriram com largura de 390 px sem rolagem horizontal.
- Conferência visual em desktop (1440 × 1000) e móvel (390 × 844). Cores, tipografia, ícones, cartões, árvore, passos e componentes reutilizam o mockup original.
- `instalacao.sql` foi importado num banco temporário exclusivo. Estrutura, hash do superadministrador e seis modelos de mensagens conferidos; nenhum cliente foi exportado.
- A instalação principal `pase_gestao` contém somente o superadministrador inicial e modelos de mensagens, sem registros de teste.

Publicação em uma conta cPanel real depende das credenciais e configurações dessa hospedagem e não foi realizada. Assinatura digital externa, cobrança online, WhatsApp e reserva consular não fazem parte das funcionalidades conectadas; o sistema registra aceite, pagamentos, conversas e agendamentos obtidos pela equipe.
