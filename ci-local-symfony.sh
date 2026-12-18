#!/usr/bin/env bash
#
# ci-local-symfony.sh — reproduit en local la CI GitHub de la branche symfony
# (.github/workflows/symfony-ci.yml) avant de pousser.
#
# Étapes, dans le même ordre que la CI (toutes bloquantes, comme en CI) :
#    1. composer install
#    2. composer audit
#    3. Lint : conteneur, YAML, Twig
#    4. Style de code (PHP CS Fixer, PSR-12 + strict_types)
#    5. Préchauffage du cache dev (nécessaire à PHPStan)
#    6. PHPStan
#    7. Rector (dry-run)
#    8. Deptrac (isolation des modules)
#    9. Services Docker (PostgreSQL, Redis), arrêtés à la fin s'ils ne tournaient pas avant
#   10. Base de test (création + migrations, base vanguard_test)
#   11. Compilation Tailwind
#   12. Tests PHPUnit
#
# Usage :
#   ./ci-local-symfony.sh               # vérifie tout, sans rien modifier (comme la CI)
#   ./ci-local-symfony.sh --fix         # corrige le style avec PHP CS Fixer avant de vérifier
#   ./ci-local-symfony.sh --skip-deps   # ne pas relancer composer install
#   ./ci-local-symfony.sh --no-docker   # ne pas démarrer les services (ils tournent déjà ailleurs)
#   ./ci-local-symfony.sh --allow-dirty # autoriser des modifications non commitées
#   ./ci-local-symfony.sh --help
#
# Le script s'arrête à la première étape en échec.

set -uo pipefail

# --- Options -----------------------------------------------------------------
FIX=false
SKIP_DEPS=false
NO_DOCKER=false
ALLOW_DIRTY=false

for arg in "$@"; do
    case "$arg" in
        --fix)         FIX=true ;;
        --skip-deps)   SKIP_DEPS=true ;;
        --no-docker)   NO_DOCKER=true ;;
        --allow-dirty) ALLOW_DIRTY=true ;;
        -h|--help)     sed -n '2,29p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) echo "Option inconnue : $arg (voir --help)"; exit 2 ;;
    esac
done

# --- Affichage -----------------------------------------------------------------
if [ -t 1 ]; then
    BOLD=$'\e[1m'; RED=$'\e[31m'; GREEN=$'\e[32m'; YELLOW=$'\e[33m'; BLUE=$'\e[34m'; RESET=$'\e[0m'
else
    BOLD=''; RED=''; GREEN=''; YELLOW=''; BLUE=''; RESET=''
fi

SUMMARY=()
START_ALL=$(date +%s)

title() { echo; echo "${BOLD}${BLUE}▶ $*${RESET}"; }
ok()    { echo "${GREEN}✔ $*${RESET}"; }
warn()  { echo "${YELLOW}⚠ $*${RESET}"; }
fail()  { echo "${RED}✘ $*${RESET}"; }

record() { SUMMARY+=("$1|$2|$3"); }   # statut|étape|durée

print_summary() {
    local total=$(( $(date +%s) - START_ALL ))
    echo
    echo "${BOLD}──────────── Récapitulatif ────────────${RESET}"
    for line in "${SUMMARY[@]}"; do
        IFS='|' read -r status name dur <<< "$line"
        case "$status" in
            OK)   printf "  ${GREEN}✔${RESET} %-36s %4ss\n" "$name" "$dur" ;;
            FAIL) printf "  ${RED}✘${RESET} %-36s %4ss\n" "$name" "$dur" ;;
            SKIP) printf "  - %-36s ignoré\n" "$name" ;;
        esac
    done
    echo "  Durée totale : ${total}s"
}

# Lance une étape : arrête le script si elle échoue.
step() {
    local name="$1"; shift
    title "$name"
    local t0=$(date +%s)
    if "$@"; then
        record OK "$name" $(( $(date +%s) - t0 ))
        ok "$name"
    else
        record FAIL "$name" $(( $(date +%s) - t0 ))
        fail "$name a échoué."
        print_summary
        echo
        fail "CI locale en échec : corrige l'étape « $name » puis relance."
        exit 1
    fi
}

# --- Vérifications préalables -----------------------------------------------------
cd "$(dirname "$0")" || exit 1

if [ ! -f bin/console ] || [ ! -f symfony.lock ]; then
    fail "Lance ce script depuis la racine du projet, sur la branche symfony."
    exit 1
fi

title "Prérequis"
missing=0
for cmd in php composer git; do
    if ! command -v "$cmd" >/dev/null 2>&1; then
        fail "Commande manquante : $cmd"; missing=1
    fi
done
[ "$missing" -eq 1 ] && exit 1

PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
[ "$PHP_VERSION" != "8.4" ] && warn "PHP $PHP_VERSION détecté, la CI utilise PHP 8.4."

missing_ext=()
for ext in intl pdo_pgsql redis sodium zip; do
    php -m | grep -qix "$ext" || missing_ext+=("$ext")
done
[ "${#missing_ext[@]}" -gt 0 ] && warn "Extensions PHP absentes (présentes en CI) : ${missing_ext[*]}"
ok "PHP $PHP_VERSION"

# Les ports des conteneurs sont choisis par Docker (compose.override.yaml) : la CLI
# Symfony les transmet à PHP (DATABASE_URL, REDIS_URL…). Sans elle, .env pointe sur
# 127.0.0.1:5432 et 127.0.0.1:6379, qui doivent alors être joignables.
if command -v symfony >/dev/null 2>&1; then
    CONSOLE=(symfony console)
    PHP=(symfony php)
    ok "CLI Symfony détectée : les adresses des conteneurs Docker seront utilisées."
else
    CONSOLE=(php bin/console)
    PHP=(php)
    warn "CLI Symfony absente : PostgreSQL et Redis doivent répondre sur 127.0.0.1:5432 et :6379 (.env / .env.local)."
fi

BRANCH=$(git rev-parse --abbrev-ref HEAD)
if [ "$BRANCH" != "symfony" ]; then
    warn "Branche courante : $BRANCH (la CI ne se déclenche que sur les push vers symfony)."
else
    ok "Branche courante : symfony"
fi

if [ "$ALLOW_DIRTY" = false ] && [ -n "$(git status --porcelain)" ]; then
    fail "Tu as des modifications non commitées : la CI testerait un autre code que le tien."
    echo "   Commit-les, mets-les de côté (git stash), ou relance avec --allow-dirty."
    exit 1
fi

# Information seulement : la CI teste la branche telle qu'elle sera sur GitHub après ton push.
if git fetch --quiet origin symfony 2>/dev/null; then
    BEHIND=$(git rev-list --count HEAD..origin/symfony 2>/dev/null || echo 0)
    if [ "$BEHIND" -gt 0 ]; then
        warn "origin/symfony a $BEHIND commit(s) que tu n'as pas : pense à « git pull --rebase » avant de pousser."
    fi
fi

# --- 1. Dépendances ------------------------------------------------------------------
if [ "$SKIP_DEPS" = true ]; then
    record SKIP "composer install" 0
else
    step "composer install" composer install --no-interaction --no-progress --prefer-dist
fi

# --- 2. Audit ------------------------------------------------------------------------
# Bloquant dans symfony-ci.yml (contrairement à la CI Laravel).
step "composer audit" composer audit

# --- 3. Lint -------------------------------------------------------------------------
lint_all() {
    "${CONSOLE[@]}" lint:container || return 1
    "${CONSOLE[@]}" lint:yaml config --parse-tags || return 1
    "${CONSOLE[@]}" lint:twig templates || return 1
}
step "Lint (conteneur, YAML, Twig)" lint_all

# --- 4. Style ------------------------------------------------------------------------
style_fix() {
    vendor/bin/php-cs-fixer fix --show-progress=none || return 1
    if [ -n "$(git status --porcelain)" ] && [ "$ALLOW_DIRTY" = false ]; then
        echo
        git status --short
        echo
        echo "PHP CS Fixer a corrigé des fichiers. Vérifie avec « git diff », puis :"
        echo "   git add -A && git commit -m \"style: php-cs-fixer\""
        echo "et relance le script."
        return 1
    fi
}

style_check() {
    if ! vendor/bin/php-cs-fixer fix --dry-run --diff --show-progress=none; then
        echo
        echo "Style non conforme. Corrige avec « vendor/bin/php-cs-fixer fix »"
        echo "ou relance le script avec --fix."
        return 1
    fi
}

if [ "$FIX" = true ]; then
    step "Style (PHP CS Fixer, correction)" style_fix
fi
step "Style (PHP CS Fixer)" style_check

# --- 5 et 6. PHPStan -----------------------------------------------------------------
step "Cache dev pour PHPStan" "${CONSOLE[@]}" cache:warmup --env=dev
step "PHPStan" vendor/bin/phpstan analyse --no-progress --memory-limit=1G

# --- 7. Rector -----------------------------------------------------------------------
rector_check() {
    if ! vendor/bin/rector process --dry-run; then
        echo
        echo "Rector propose des changements (la CI échouerait). Pour les appliquer :"
        echo "   vendor/bin/rector process"
        echo "puis relis, relance PHPStan et les tests, commit et relance le script."
        return 1
    fi
}
step "Rector (dry-run)" rector_check

# --- 8. Deptrac ----------------------------------------------------------------------
step "Deptrac" vendor/bin/deptrac analyse --no-progress

# --- 9. Services ---------------------------------------------------------------------
start_services() {
    if ! command -v docker >/dev/null 2>&1; then
        echo "Docker absent : relance avec --no-docker si PostgreSQL et Redis tournent déjà."
        return 1
    fi
    local running
    running=$(docker compose ps --status running --services 2>/dev/null)
    for service in database redis; do
        grep -qx "$service" <<< "$running" || STARTED_SERVICES+=("$service")
    done
    # Arrêt en sortie, même en cas d'échec : tant que ces conteneurs tournent, la CLI
    # Symfony donne leur DATABASE_URL à l'application, à la place de celle de .env.local.
    trap stop_services EXIT
    docker compose up -d --wait database redis
}

# Arrête seulement les conteneurs que le script a démarrés. Les volumes sont gardés.
stop_services() {
    [ "${#STARTED_SERVICES[@]}" -eq 0 ] && return
    echo
    echo "Arrêt des conteneurs démarrés par le script : ${STARTED_SERVICES[*]}"
    docker compose stop "${STARTED_SERVICES[@]}" >/dev/null 2>&1
}

STARTED_SERVICES=()

if [ "$NO_DOCKER" = true ]; then
    record SKIP "Services Docker" 0
else
    step "Services Docker (PostgreSQL, Redis)" start_services
fi

# --- 10. Base de test ----------------------------------------------------------------
# En env test, Doctrine ajoute « _test » au nom de la base (config/packages/doctrine.yaml) :
# la base de développement n'est jamais touchée.
prepare_test_db() {
    "${CONSOLE[@]}" doctrine:database:create --env=test --if-not-exists || return 1
    "${CONSOLE[@]}" doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration || return 1
}
step "Base de test" prepare_test_db

# --- 11. Tailwind --------------------------------------------------------------------
step "Compilation Tailwind" "${CONSOLE[@]}" tailwind:build

# --- 12. Tests -----------------------------------------------------------------------
# Comme en CI, PHPUnit ne reçoit de l'environnement que DATABASE_URL et REDIS_URL.
# « symfony php » y mettrait aussi les variables de .env et .env.local : un test qui en
# efface une passerait en local et casserait la CI.
run_phpunit() {
    if command -v symfony >/dev/null 2>&1; then
        eval "$(symfony var:export --multiline | grep -E '^export (DATABASE_URL|REDIS_URL)=')"
    fi
    php bin/phpunit
}
step "Tests PHPUnit" run_phpunit

# --- Fin -----------------------------------------------------------------------------
print_summary
echo
ok "${BOLD}CI locale OK : tu peux pousser la branche.${RESET}"
echo "   git push && gh run watch"
