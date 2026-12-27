# Shared by vs-dry, vs-live and vs-cleanup. Sourced, never run on its own.

set -uo pipefail

# The release this script belongs to, also when it is started through a link in ~/bin.
APP_DIR="$(cd "$(dirname "$(readlink -f "${BASH_SOURCE[0]}")")/.." && pwd)"
cd "$APP_DIR" || exit 1

if [ "$(id -u)" -eq 0 ]; then
    echo "Do not run this as root: the files it writes could not be replaced by the site. Use the deploy user." >&2
    exit 1
fi

DEFAULT_VENDORS=(SJ FS BS BR)
RESULTS=()
FAILED=0

# The vendors named on the command line in upper case, or all four.
set_vendors() {
    VENDORS=()

    local name
    for name in "$@"; do
        name="${name^^}"

        case " ${DEFAULT_VENDORS[*]} " in
            *" $name "*) VENDORS+=("$name") ;;
            *)
                echo "Unknown vendor '$name'. Use one or more of: ${DEFAULT_VENDORS[*]}." >&2
                exit 1
                ;;
        esac
    done

    if [ "${#VENDORS[@]}" -eq 0 ]; then
        VENDORS=("${DEFAULT_VENDORS[@]}")
    fi
}

# Runs one artisan command and remembers how it ended. A failure never stops the commands after it.
step() {
    echo
    echo "=== php artisan $* ($(date '+%H:%M:%S'))"

    if php artisan "$@"; then
        RESULTS+=("ok       $*")
    else
        RESULTS+=("PROBLEM  $*")
        FAILED=1
        return 1
    fi
}

skip() {
    RESULTS+=("skipped  $1 ($2)")
}

# Runs the main function of the script, shows its output and keeps a copy in storage/logs, then exits with its result.
run_logged() {
    local name="$1" log
    log="$APP_DIR/storage/logs/$name-$(date '+%Y%m%d-%H%M%S').log"

    {
        main

        echo
        echo "=== Summary of $name"
        printf '%s\n' "${RESULTS[@]}"
        echo "Full output: $log"
        exit "$FAILED"
    } 2>&1 | tee "$log"

    exit "${PIPESTATUS[0]}"
}
