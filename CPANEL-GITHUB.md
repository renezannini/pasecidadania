# GitHub → cPanel → PASE

Repositório: https://github.com/renezannini/pasecidadania — branch `main`.
Inclui a correção da ordem das abas de Pesquisa.

## Criar o clone no cPanel

Em **Arquivos → Controle de Versão do Git → Criar**, ative **Clonar um repositório**:

- URL: `https://github.com/renezannini/pasecidadania.git`
- Caminho: `/home/battlejoxe75/repositories/pasecidadania`
- Nome: `pasecidadania`

Mantenha o clone fora de `public_html`. O repositório atualmente é público; HTTPS não exige token. Se mudar para privado, configure acesso SSH conforme a documentação do cPanel.

## Primeira publicação

Faça backup do banco e documentos pelo fluxo habitual. O script também salva os arquivos de código que substituir em `/home/battlejoxe75/backups/pase-code/`.

Em **Gerenciar → Pull or Deploy**, confira a branch `main`, clique em **Update from Remote** e depois **Deploy HEAD Commit**. O `.cpanel.yml` aponta para `/home/battlejoxe75/public_html/PASE`.

Atualize a PASE com **Ctrl+F5**. Confira Pesquisa e DigiSac.

## Atualização automática

Depois da primeira validação, em **Avançado → Trabalhos Cron**, crie um trabalho a cada cinco minutos:

```cron
*/5 * * * * /bin/bash /home/battlejoxe75/repositories/pasecidadania/deploy/cpanel-update.sh >> /home/battlejoxe75/pase-deploy.log 2>&1
```

Na interface: minuto `*/5`, demais campos `*`. No campo **Comando**, cole somente a partir de `/bin/bash`.

O script consulta `main`, aceita apenas atualizações fast-forward, impede execuções simultâneas e publica commits ainda não implantados por ele. Falhas ficam no log e serão tentadas novamente no próximo intervalo. A primeira execução publica mesmo se o botão do painel já tiver sido usado. Não edite o clone no servidor: envie commits pelo GitHub ou pela cópia local.

O cron chama o mesmo script de cópia do `.cpanel.yml`. Essas cópias diretas não aparecem no histórico de tarefas do painel; confira o log e o `commit.txt` do backup.

## Preservação

Só são copiados os arquivos versionados de `app`, `assets`, `forms` e os cinco arquivos principais. Nenhum arquivo do destino é apagado, nenhum SQL é executado. Configurações `.local.php`, chaves, sessões e documentos permanecem no servidor. Scripts de instalação e migração são versionados, mas não publicados nem executados automaticamente.

Migrações futuras precisam de aplicação separada com backup. Remoção de arquivos antigos também exige revisão, pois a implantação não os apaga. Para pausar publicações, desative o cron. Para voltar uma versão, reverta o commit e envie o novo commit, preservando o histórico.

## Desenvolvimento local

A fonte de desenvolvimento é `CPANEL_ATUAL`:

```sh
git status
git add assets/operations.js index.php
git commit -m "Descreva a correção"
git push origin main
```

Com o cron ativo, commits em `main` entram em produção em até cinco minutos, mais o tempo de execução.

## Referências oficiais

- https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment/
- https://docs.cpanel.net/knowledge-base/web-services/guide-to-git-set-up-deployment-cron-jobs/
