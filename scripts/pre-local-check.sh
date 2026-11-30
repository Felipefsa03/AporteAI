#!/usr/bin/env bash
# Validacao barata antes de rodar localmente. A validacao completa (PHP 8.3 + Postgres 16)
# acontece no CI do GitHub (workflow ci.yml). Rode este script antes de bootstrap-local.sh.
set -euo pipefail
cd "$(dirname "$0")/.."

if ! command -v php >/dev/null 2>&1; then
    echo "ERROR: php nao encontrado. Instale PHP 8.3+ (ex.: https://www.workerman.net/download)." >&2
    exit 1
fi

echo ">> composer validate --strict"
composer validate --strict

echo ">> php -l (todos os arquivos PHP)"
find app bootstrap config database routes tests -type f -name '*.php' -print0 \
    | xargs -0 -n1 php -l >/dev/null

echo ">> OK: sintaxe e manifesto validos."
echo ">> Lembrete: valide tambem no CI (GitHub Actions) antes de rodar localmente:"
echo "   https://github.com/Felipefsa03/AporteAI/actions"
echo "   Workflow: CI (PHP 8.3 / PostgreSQL 16). Dispare via workflow_dispatch se necessario."