#!/bin/bash
set -euo pipefail
umask 077
repo=$(cd "$(dirname "$0")/.." && pwd)
target=${1:?Informe o diretório da aplicação}
cd "$repo"
target=$(cd "$target" && pwd)
[[ "$target" == /home/battlejoxe75/public_html/PASE ]] || { echo 'Destino inesperado.' >&2; exit 1; }
[[ -f "$target/app/config.local.php" ]] || { echo 'Configuração de produção ausente.' >&2; exit 1; }
[[ -z "$(git status --porcelain)" ]] || { echo 'O clone contém alterações locais.' >&2; exit 1; }
if git ls-tree -r --name-only HEAD | grep -Eq '(^storage/|\.local\.php$|(^|/)\.env($|\.)|\.(key|pem)$)'; then
  echo 'Publicação bloqueada: arquivo privado versionado.' >&2; exit 1
fi
# Só arquivos versionados desta lista; nenhum banco, sessão ou upload é copiado.
paths=(.htaccess index.php api.php file.php google-oauth.php app assets forms)
backup="$HOME/backups/pase-code/$(date +%Y%m%d-%H%M%S)-$$"
mkdir -p "$backup"
git ls-tree -r --name-only HEAD -- "${paths[@]}" > "$backup/files.txt"
while IFS= read -r file; do
  if [[ -f "$target/$file" ]]; then
    mkdir -p "$backup/$(dirname "$file")"
    cp -p "$target/$file" "$backup/$file"
  fi
done < "$backup/files.txt"
umask 022
git archive HEAD -- "${paths[@]}" | tar -x --no-same-owner --no-same-permissions -C "$target"
umask 077
# Mantém as permissões normais do código, sem tocar no armazenamento privado.
while IFS= read -r file; do chmod 644 "$target/$file"; done < "$backup/files.txt"
git rev-parse HEAD > "$backup/commit.txt"
echo "Código publicado. Backup: $backup"
