# Famílias, pessoas e árvore completa

## Uso

1. Abra **Famílias → Cadastrar família**. O grupo é obrigatório inclusive para processos individuais.
2. Clique em **Adicionar pessoa**. Informe nome, nascimento ou maior/menor de idade, participação como requerente ou familiar e, para requerentes, pagante/não pagante.
3. Para filhos, abra a pessoa e clique em **Adicionar filho(a)**. Para netos, abra o filho ou filha e repita. Genitores e cônjuges podem ser selecionados entre as pessoas da mesma família.
4. Clique em um nó para abrir cadastro, parentescos e documentos. **Ver este ramo**, zoom e arraste ajudam a navegar. Não existe limite fixo de quatro gerações.
5. Um membro pode existir sem serviço contratado. **Vincular a cadastro / serviços** abre o cadastro completo pré-preenchido, mantendo a mesma pessoa na família.

No cadastro completo do cliente também constam família, maior/menor, requerente/familiar e pagante/não pagante. O nascimento determina automaticamente a classificação de idade quando informado. A regra da aplicação é maior a partir de 18 anos. Pagante indica participação nos custos; não baixa parcelas nem muda valores financeiros.

## Legenda

- Verde: maior, requerente pagante.
- Azul: maior, requerente não pagante.
- Laranja: menor, requerente pagante.
- Roxo: menor, requerente não pagante.
- Cinza: familiar não requerente.
- Amarelo: informações antigas a revisar.

Os cartões também exibem os rótulos por escrito. Relações circulares e parentescos entre famílias diferentes são recusados pelo servidor. Para reunir grupos da mesma família, um administrador pode usar **Reunir outra família**, preservando pessoas, parentescos e documentos. Pessoas homônimas não são fundidas automaticamente.

## Migração e publicação

Esta atualização exige duas tabelas novas e a importação dos vínculos anteriores. Faça backup do banco, do código e dos documentos antes. Não importe um dump sobre a produção.

A versão está na branch `feature/familias-arvore`. O cron de publicação existente acompanha `main`; mantenha a atualização fora de `main` até concluir a migração.

No clone Git do cPanel, obtenha a branch e execute o importador indicando o diretório da aplicação configurada:

```sh
cd /home/battlejoxe75/repositories/pasecidadania
git fetch origin
git show origin/feature/familias-arvore:scripts/migrate-family-directory.php
```

Para executar os arquivos da branch sem mudar a branch `main` usada pelo cron, prepare um diretório privado separado:

```sh
git clone --branch feature/familias-arvore --single-branch https://github.com/renezannini/pasecidadania.git /home/battlejoxe75/pase-familias-migracao
php /home/battlejoxe75/pase-familias-migracao/scripts/migrate-family-directory.php /home/battlejoxe75/public_html/PASE
```

O usuário MySQL precisa de permissão para criar as duas tabelas. O script cria somente a estrutura adicional e os registros de família/pessoa; lê a configuração privada da aplicação de destino, sem copiá-la para o clone. Depois confira a mensagem **Clientes sem família: 0**. Execuções posteriores não duplicam pessoas ou famílias já importadas.

Após essa conferência, mescle a atualização em `main` e publique normalmente pelo Git do cPanel ou pelo cron. Valide o novo fluxo na PASE e atualize com Ctrl+F5. Faça a troca em uma janela sem cadastros simultâneos: o código anterior ainda não mantém o diretório novo de famílias.

Se usar o ZIP incremental, pause cadastros, faça o backup, extraia em `public_html/PASE`, execute pelo Terminal `php /home/battlejoxe75/public_html/PASE/scripts/migrate-family-directory.php` e valide antes de liberar o uso. A aplicação informa a ausência da migração enquanto ela não estiver concluída.

## Preservação e revisão dos cadastros antigos

O importador preserva as tabelas originais de clientes, documentos, arquivos e árvores. Cada cliente sem vínculo recebe inicialmente sua própria família. Vínculos familiares explícitos de `adultLinks` são reunidos; sobrenomes iguais nunca bastam para juntar pessoas. Dependentes são importados com vínculo a confirmar, sem presumir que sejam filhos biológicos. As posições anteriores da árvore e os anexos por posição continuam associados por referência legada. Posições “Não informado” ficam ocultas até marcar **Mostrar posições antigas não identificadas**.

Idade desconhecida e participação/pagamento sem informação ficam a revisar. Não são inferidos a partir de valores pagos. É possível renomear grupos e reunir os grupos relacionados após conferência. Não há exclusão de pessoa/família neste fluxo; nomes iguais não são deduplicados automaticamente.

Adicionar evidências ou alterar pessoas/parentescos invalida revisões genealógicas dos casos da família, seguindo a necessidade de nova conferência. O histórico original e os documentos não são apagados. A consulta do portal continua restrita ao próprio caso; o diretório completo de famílias é reservado à equipe.

## Verificação local

Homologação isolada em loopback, banco separado e Drive simulado. Testes cobrem família obrigatória, classificação, filhos/netos, ciclos, autorização, concorrência, reunião, documentos e preservação financeira. O teste de migração compara integralmente as tabelas originais e executa a migração duas vezes para verificar idempotência. A interface foi exercitada criando família, ascendência de três gerações e vínculo ao cadastro completo. Nenhum teste gravou na produção ou enviou documentos reais ao Drive.
