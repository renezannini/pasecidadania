#!/bin/bash
set -euo pipefail
umask 077
repo=$(cd "$(dirname "$0")/.." && pwd)
cd "$repo"
command -v flock >/dev/null || { echo 'flock não disponível.' >&2; exit 1; }
exec 9>"$HOME/.pase-deploy.lock"
flock -n 9 || exit 0
[[ "$(git branch --show-current)" == main ]] || { echo 'Selecione a branch main.' >&2; exit 1; }
[[ -z "$(git status --porcelain)" ]] || { echo 'O clone contém alterações locais.' >&2; exit 1; }
export GIT_TERMINAL_PROMPT=0
git pull --ff-only origin main
commit=$(git rev-parse HEAD)
marker="$HOME/.pase-deployed-commit"
[[ -f "$marker" && "$(cat "$marker")" == "$commit" ]] && exit 0
/bin/bash deploy/cpanel-deploy.sh /home/battlejoxe75/public_html/PASE
printf '%s\n' "$commit" > "$marker"
