# Documentos por pessoa da árvore

Em Pesquisa → Árvore genealógica, clique na pessoa. A janela mostra os documentos já enviados e o campo **Adicionar documento**. Selecione um arquivo e clique em **Salvar pessoa**. É possível enviar outros documentos reabrindo a mesma pessoa.

Destino: **pasta do Google Drive cadastrada no requerente → nome da pessoa → arquivo**. A pasta com o mesmo nome é reutilizada quando acessível. O envio não usa a pasta geral da empresa como alternativa. Informe o nome real antes de enviar e cadastre a pasta do requerente no cliente.

A conta Google conectada nas configurações da PASE precisa conseguir acessar e adicionar arquivos nessa pasta. Ter acesso ao link no navegador não garante que a aplicação tenha autorização: o OAuth atual usa `drive.file`, que limita o acesso a arquivos/pastas autorizados para a aplicação. Se a pasta não estiver autorizada, o envio informa o problema; as permissões OAuth não foram ampliadas por esta atualização.

Documentos aparecem na janela da pessoa e na central de documentos, aguardando conferência. O vínculo usa a posição na árvore, portanto corrigir o nome mantém os anexos associados. Se o nome mudar, novos envios usam uma pasta com o novo nome; documentos anteriores não são movidos automaticamente. Remover a informação de uma pessoa não exclui seus documentos.

PDF, JPG, JPEG, PNG, WEBP, TXT, CSV, DOCX e XLSX; um arquivo por envio, até 100 MB, sujeito aos limites de upload configurados no PHP/cPanel. Apenas a equipe pode enviar por esta janela. O servidor valida conteúdo, autorização e versões do cliente e da árvore antes do envio. Adicionar evidência invalida a revisão genealógica anterior, seguindo o fluxo já existente.

Sem migração SQL. Testes HTTP foram executados somente na homologação local com arquivos sintéticos e Drive simulado: destino, permissões, versões concorrentes, repetição, conferência e falhas de acesso/formato. Interface verificada no navegador local. Upload real ao Drive em produção ainda precisa ser validado com uma pasta autorizada.

Referências: https://developers.google.com/workspace/drive/api/guides/folder e https://developers.google.com/workspace/drive/api/guides/api-specific-auth
