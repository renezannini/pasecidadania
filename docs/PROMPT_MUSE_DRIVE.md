# Prompt para o Muse — organização do Drive da PASE

Organize os documentos da PASE na conta **cidadaniaps@gmail.com**, preservando integralmente os originais. Trabalhe no browser/perfil da PASE. O sistema está em https://aranduproducoes.online/PASE/.

## Regra principal

Faça uma migração por **cópia**, nunca por movimentação. Não exclua, envie à lixeira, substitua, renomeie ou altere permissões dos arquivos e pastas de origem. Não habilite acesso público. Não utilize a conta pessoal renezannini@gmail.com como destino. Não envie senhas, tokens, documentos de clientes ou inventários privados ao GitHub.

## Estrutura que o sistema utiliza

```text
Meu Drive de cidadaniaps@gmail.com
└── PASE - Documentos (pasta principal já vinculada ao sistema)
    ├── Famílias
    │   └── Nome da família [ID da família no sistema]
    │       ├── Nome completo da pessoa [ID da pessoa no sistema]
    │       │   └── documentos desta pessoa
    │       ├── Nome completo do filho [ID da pessoa]
    │       ├── Nome completo do neto [ID da pessoa]
    │       └── 00 Documentos da família (somente documentos coletivos)
    ├── Assuntos internos PASE
    │   ├── Administrativo e societário
    │   ├── Financeiro e contabilidade
    │   ├── Contratos e modelos
    │   ├── Equipe e fornecedores
    │   └── Marketing e operação
    └── Outros Assuntos
        └── A classificar
```

As pastas de filhos e netos ficam diretamente dentro da pasta da família, como as demais pessoas. A árvore genealógica registra o parentesco no sistema; não recrie gerações como pastas aninhadas. Não misture pessoas homônimas. Os IDs, além dos nomes, identificam cada cadastro.

## Preparar e conferir os destinos

1. Em **Configurações → Google Drive**, confira a conta e os links das quatro pastas: principal, Famílias, Assuntos internos PASE e Outros Assuntos. Use **Criar estrutura e pastas das famílias** caso ainda estejam pendentes. Se a conexão falhar, registre o erro e interrompa as gravações dependentes; não crie uma segunda raiz por tentativa.
2. Em **Famílias**, abra cada família e use **Abrir pasta da família no Drive**. Quando não houver vínculo, use **Criar pasta no Drive**. Use a pasta vinculada, não outra de nome parecido.
3. Abra cada pessoa na árvore e confira sua pasta. Use **Criar pasta no Drive** se necessário. Pessoas novas recebem pastas automaticamente quando a conexão está disponível; falhas deixam a criação pendente para nova tentativa. Não crie pessoas fictícias ou parentescos só para encaixar documentos.
4. Prefira copiar o acervo para essas pastas criadas pela PASE. Se uma pasta já copiada precisar ser vinculada, use **Vincular pasta existente** no cadastro correto, autorize-a em **Escolher pasta no Google**, confira a hierarquia e salve. O seletor depende da configuração do Google Picker no mesmo projeto OAuth. Um link colado, sozinho, pode não autorizar o aplicativo a acessar a pasta.
5. Não altere os links antigos do Drive nos cadastros individuais dos clientes. O vínculo da família é separado. Não mude a raiz de uma estrutura que já tem famílias vinculadas. Se já existir um destino válido, reutilize-o.

## Copiar o acervo

1. Faça primeiro um inventário paginado e recursivo das pastas acessíveis, incluindo as compartilhadas com a conta da PASE. Registre origem, proprietário, IDs, caminho, tipo, quantidade de arquivos e restrições. Siga a paginação até o fim. Não interprete atalhos como cópias completas.
2. Classifique por família e pessoa usando o cadastro do sistema e evidências dos documentos. Não associe famílias apenas por sobrenome. Dúvidas devem ficar em **Outros Assuntos/A classificar**, identificadas no relatório para decisão humana.
3. Recrie a hierarquia necessária no destino e copie cada arquivo permitido, inclusive os de pastas compartilhadas. Pastas não são copiadas como um único arquivo: percorra todo o conteúdo. Preserve formatos nativos do Google e formatos originais dos demais documentos. Para atalhos, identifique o alvo e copie seu conteúdo apenas quando permitido; registre referências sem acesso, sem excluir o atalho original.
4. Documentos pessoais vão para a pasta da respectiva pessoa; contratos, processos e relatórios coletivos vão para **00 Documentos da família**. Use nomes claros, por exemplo `Certidão de nascimento - Nome - 2026-12-23.pdf`, apenas nas cópias. Não inclua CPF ou outros identificadores sensíveis desnecessários nos nomes.
5. Assuntos da empresa vão para **Assuntos internos PASE**. Materiais sem relação identificada vão para **Outros Assuntos**. Não copie documentos internos para a pasta de uma família nem compartilhe a raiz ou a pasta Famílias com clientes.
6. Antes de repetir um lote, consulte o registro de migração por ID de origem e ID de destino. Não trate nomes iguais como prova de duplicidade; preserve versões distintas e registre conflitos, sem substituir arquivos. Se o proprietário bloquear cópia/download, registre a pendência e peça uma cópia autorizada, sem contornar a restrição.
7. Cada lote deve ter conferência de contagens, tipos, tamanhos e, quando disponível, checksum. Para arquivos nativos do Google, confira abertura e conteúdo básico; não use tamanho como única prova. Verifique que as cópias pertencem à conta de destino e que os links abrem nela.

## Vínculos no sistema e documentos já cadastrados

Os uploads novos feitos na PASE usam a pasta da pessoa dentro da pasta da família. Menor/maior, requerente/não requerente e pagante/não pagante não mudam esse destino. Familiares sem processo também podem receber documentos na árvore, com acesso somente da equipe ou vínculo explícito a um processo da mesma família.

Copiar arquivos diretamente pelo Drive não cria automaticamente registros na lista de documentos da PASE. O link da pasta permite acessar o acervo copiado. Os documentos já cadastrados no sistema continuam vinculados aos IDs originais do Drive; não exclua esses originais, nem edite IDs no banco para apontar às cópias. Uma importação em massa para o índice do sistema será uma etapa separada, se solicitada.

## Entrega

Salve um relatório privado em **Assuntos internos PASE/Administrativo e societário/Migração Drive**, com:

- conta de destino, data e escopo efetivamente percorrido;
- família e ID, pessoa e ID, link da pasta da família e link da pasta individual;
- ID/link/caminho de origem e ID/link/caminho da cópia, tipo, tamanho, checksum quando disponível e status;
- totais copiados, já copiados, inacessíveis, conflitos e itens a classificar;
- validação dos links cadastrados na PASE e confirmação de que nenhum original foi removido ou substituído.

Faça um lote pequeno, valide os destinos e prossiga por família. Em caso de dúvida de titularidade ou permissão, preserve os originais e registre a pendência. Não faça alterações no código, no GitHub ou no banco de dados da PASE durante essa migração.
