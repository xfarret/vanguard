#!/usr/bin/env bash
#
# ci-local.sh — reproduit en local la CI GitHub de vanguard avant un merge vers main.
#
# Étapes (même ordre que .github/workflows/main-ci.yml) :
#   1. Merge de origin/main dans la branche courante (ce que GitHub teste sur une PR)
#   2. Dépendances (composer install, npm ci)
#   3. Style : Duster + Prettier
#   4. PHPStan                         (bloquant en CI)
#   5. Rector --dry-run
#   6. Build des assets (npm run build)
#   7. Tests Pest + base PostgreSQL de test   (bloquant en CI)
#   8. Santé des dépendances (informatif, comme en CI)
#
# Usage :
#   ./ci-local.sh                 # tout, en corrigeant le style automatiquement
#   ./ci-local.sh --check         # style vérifié sans rien modifier
#   ./ci-local.sh --skip-merge    # ne pas merger origin/main
#   ./ci-local.sh --skip-deps     # ne pas réinstaller composer / npm
#   ./ci-local.sh --allow-dirty   # autoriser des modifications non commitées
#   ./ci-local.sh --help
#
# Le script s'arrête à la première étape bloquante en échec.

set -uo pipefail

# --- Options -----------------------------------------------------------------
CHECK_ONLY=false
SKIP_MERGE=false
SKIP_DEPS=false
ALLOW_DIRTY=false

for arg in "$@"; do
    case "$arg" in
        --check)       CHECK_ONLY=true ;;
        --skip-merge)  SKIP_MERGE=true ;;
        --skip-deps)   SKIP_DEPS=true ;;
        --allow-dirty) ALLOW_DIRTY=true ;;
        -h|--help)     sed -n '2,24p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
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

title()   { echo; echo "${BOLD}${BLUE}▶ $*${RESET}"; }
ok()      { echo "${GREEN}✔ $*${RESET}"; }
warn()    { echo "${YELLOW}⚠ $*${RESET}"; }
fail()    { echo "${RED}✘ $*${RESET}"; }

record()  { SUMMARY+=("$1|$2|$3"); }   # statut|étape|durée

print_summary() {
    local total=$(( $(date +%s) - START_ALL ))
    echo
    echo "${BOLD}──────────── Récapitulatif ────────────${RESET}"
    for line in "${SUMMARY[@]}"; do
        IFS='|' read -r status name dur <<< "$line"
        case "$status" in
            OK)   printf "  ${GREEN}✔${RESET} %-32s %4ss\n" "$name" "$dur" ;;
            WARN) printf "  ${YELLOW}⚠${RESET} %-32s %4ss\n" "$name" "$dur" ;;
            FAIL) printf "  ${RED}✘${RESET} %-32s %4ss\n" "$name" "$dur" ;;
            SKIP) printf "  - %-32s ignoré\n" "$name" ;;
        esac
    done
    echo "  Durée totale : ${total}s"
}

# Lance une étape bloquante : arrête le script si elle échoue.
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

# Lance une étape informative : signale l'échec mais continue.
info_step() {
    local name="$1"; shift
    title "$name (informatif)"
    local t0=$(date +%s)
    if "$@"; then
        record OK "$name" $(( $(date +%s) - t0 ))
        ok "$name"
    else
        record WARN "$name" $(( $(date +%s) - t0 ))
        warn "$name signale des points à regarder (non bloquant, comme en CI)."
    fi
}

# --- Vérifications préalables -----------------------------------------------------
cd "$(dirname "$0")" || exit 1

if [ ! -f artisan ] || [ ! -f composer.json ]; then
    fail "Lance ce script depuis la racine du projet vanguard."
    exit 1
fi

title "Prérequis"
missing=0
for cmd in php composer node npm git; do
    if ! command -v "$cmd" >/dev/null 2>&1; then
        fail "Commande manquante : $cmd"; missing=1
    fi
done
[ "$missing" -eq 1 ] && exit 1

PHP_VERSION=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
if [ "$PHP_VERSION" != "8.4" ]; then
    warn "PHP $PHP_VERSION détecté, la CI utilise PHP 8.4."
fi

missing_ext=()
for ext in bcmath gd intl pcntl pdo_pgsql pgsql redis sockets zip; do
    php -m | grep -qix "$ext" || missing_ext+=("$ext")
done
if [ "${#missing_ext[@]}" -gt 0 ]; then
    warn "Extensions PHP absentes (présentes en CI) : ${missing_ext[*]}"
fi
ok "PHP $PHP_VERSION, Node $(node -v)"

if [ "$ALLOW_DIRTY" = false ] && [ -n "$(git status --porcelain)" ]; then
    fail "Tu as des modifications non commitées."
    echo "   Commit-les ou mets-les de côté (git stash), ou relance avec --allow-dirty."
    exit 1
fi

BRANCH=$(git rev-parse --abbrev-ref HEAD)
ok "Branche courante : $BRANCH"

# --- 1. Merge de main --------------------------------------------------------------
merge_main() {
    git fetch origin main || return 1
    if git merge-base --is-ancestor origin/main HEAD; then
        echo "origin/main est déjà intégrée dans $BRANCH."
        return 0
    fi
    if ! git merge --no-edit origin/main; then
        echo
        echo "Conflit de merge : règle-le (git status), commit, puis relance."
        echo "Pour annuler le merge : git merge --abort"
        return 1
    fi
}

if [ "$SKIP_MERGE" = true ]; then
    record SKIP "Merge de origin/main" 0
else
    step "Merge de origin/main" merge_main
fi

# --- 2. Dépendances -------------------------------------------------------------------
if [ "$SKIP_DEPS" = true ]; then
    record SKIP "Dépendances" 0
else
    step "Dépendances" bash -c 'composer install --no-interaction && npm ci'
fi

# --- 3. Style -----------------------------------------------------------------------------
style_fix() {
    vendor/bin/duster fix || return 1
    npm run format || return 1
    if [ -n "$(git status --porcelain)" ] && [ "$ALLOW_DIRTY" = false ]; then
        echo
        git status --short
        echo
        echo "Duster/Prettier ont modifié des fichiers (la CI l'aurait fait et commité à ta place)."
        echo "Vérifie avec « git diff », puis :"
        echo "   git add -A && git commit -m \"style: duster + prettier\""
        echo "et relance le script."
        return 1
    fi
}

style_check() {
    local rc=0
    vendor/bin/duster lint || rc=1
    npx prettier --check resources/ || rc=1
    if [ "$rc" -ne 0 ]; then
        echo
        echo "Style à corriger : relance sans --check pour corriger automatiquement."
    fi
    return "$rc"
}

if [ "$CHECK_ONLY" = true ]; then
    step "Style (Duster + Prettier)" style_check
else
    step "Style (Duster + Prettier)" style_fix
fi

# --- 4. PHPStan ------------------------------------------------------------------------------
step "PHPStan" vendor/bin/phpstan analyse --no-progress

# --- 5. Rector -------------------------------------------------------------------------------
rector_check() {
    if ! vendor/bin/rector --dry-run --ansi; then
        echo
        echo "Rector propose des changements. Pour les appliquer :"
        echo "   vendor/bin/rector && vendor/bin/phpstan analyse"
        echo "puis commit et relance le script."
        return 1
    fi
}
step "Rector (dry-run)" rector_check

# --- 6. Build -----------------------------------------------------------------------------------
step "Build des assets" npm run build

# --- 7. Tests -----------------------------------------------------------------------------------
start_test_db() {
    if ! command -v docker >/dev/null 2>&1; then
        echo "Docker absent : je suppose que ta base de test tourne déjà (voir .env.testing)."
        return 0
    fi
    docker compose -f compose.testing.yaml up -d --wait
}
step "Base PostgreSQL de test" start_test_db

step "Nettoyage des caches Laravel" bash -c \
    'php artisan config:clear && php artisan cache:clear && php artisan view:clear'

step "Tests Pest" ./vendor/bin/pest

# --- 8. Santé des dépendances (informatif, comme en CI) ------------------------------------------
info_step "composer validate" composer validate --no-check-publish
info_step "composer audit"    composer audit
info_step "npm audit"         npm audit --omit=dev

title "Paquets obsolètes (pour info)"
composer outdated --direct || true
npm outdated || true

# --- Fin -----------------------------------------------------------------------------------------
print_summary
echo
ok "${BOLD}CI locale OK : tu peux pousser et ouvrir la PR vers main.${RESET}"
echo "   git push && gh pr create --base main --head $BRANCH --fill && gh pr checks --watch"
