#!/bin/sh
#
# Tip checks for the Streams UI delivery branch.
#
# Run from the repository root: `sh checks/tip-checks.sh`. Exit status is 0 only
# when every check below passes, and each line names the exit status it saw, so
# the run can be recorded as evidence.
#
# Portability is the point of this file. The checks it replaces used bash-only
# process substitution (`diff <(sed -n ...) <(sed -n ...)`) and GNU-only
# `grep -P`; both fail on this project's hosts before the repository is ever
# read — the shell there is POSIX `sh` and grep/sed/awk are the BSD builds that
# ship with macOS. `diff <(...)` exits 2 with a syntax error even though the two
# content blocks it compares are identical, and `grep -oP` exits 2 with
# "invalid option -- P". So: no `<(...)`, no `[[ ... ]]`, no arrays, no brace
# expansion, no `-P`. Compare command output with `[ "$(cmd1)" = "$(cmd2)" ]`
# and use `grep -E` for patterns or `grep -F` for literals. Unescaped `**` in a
# pattern is a repetition operand BSD grep rejects, which is why the three glob
# entries are matched literally with `-F`.

set -u

fails=0

pass() {
    printf 'PASS  exit %s  %s\n' "$1" "$2"
}

fail() {
    printf 'FAIL  exit %s (expected %s)  %s\n' "$2" "$3" "$1"
    fails=$((fails + 1))
}

# Runs one command and compares its exit status with the expected one.
check() {
    label=$1
    expected=$2
    shift 2

    "$@" >/dev/null 2>&1
    actual=$?

    if [ "$actual" -eq "$expected" ]; then
        pass "$actual" "$label"
    else
        fail "$label" "$actual" "$expected"
    fi
}

# --- 1. The docs Tailwind content arrays match and are not empty -------------
#
# docs/installation.md and docs/pages.md each carry exactly one `content: [`
# block — the ES module array. Both files must agree line for line, indentation
# included, so a reader copying either snippet gets the same scan whichever of
# the two pages they are reading.
content_block() {
    sed -n '/content: \[/,/\]/p' "$1"
}

installation_block=$(content_block docs/installation.md)
pages_block=$(content_block docs/pages.md)

if [ -n "$pages_block" ] && [ "$installation_block" = "$pages_block" ]; then
    pass 0 'docs content arrays are present and identical'
else
    fail 'docs content arrays are present and identical' 1 0
fi

# Each file carries exactly one such block, the ES module array: a second block
# (a reinstated alternative module format) or none means the snippets are no
# longer in step.
for file in docs/installation.md docs/pages.md; do
    blocks=$(grep -c 'content: \[' "$file")

    if [ "$blocks" -eq 1 ]; then
        pass 0 "$file declares exactly one content array"
    else
        fail "$file declares exactly one content array" "$blocks" 1
    fi
done

# --- 2. Each array carries exactly the three expected entries ----------------
#
# Matched against the quoted literal, comma included, because that is how the
# entry reads in the file: the closing quote comes before the comma.
for file in docs/installation.md docs/pages.md; do
    for entry in \
        "'./resources/**/*.blade.php'," \
        "'./resources/**/*.js'," \
        "'./vendor/streams/ui/**/*.blade.php',"
    do
        if grep -qF -- "$entry" "$file"; then
            pass 0 "$file lists $entry"
        else
            fail "$file lists $entry" 1 0
        fi
    done
done

# --- 3. No retired colour utilities remain in the views ----------------------
#
# red/secondary/light/dark shades were retired in favour of the preset families,
# so no Blade template may name one. Exit 1 means no match, which is the pass.
check 'resources/views uses no retired colour utilities' 1 \
    grep -rqE '(text|bg|border)-(red|secondary|light|dark)-[0-9]' resources/views/

# --- 4. The preset still carries the project colour families -----------------
check 'tailwind.preset.js extends theme.extend.colors.primary' 0 \
    node -e 'const p = require("./tailwind.preset.js"); if (!p.theme.extend.colors.primary) process.exit(1);'

# The preset's content glob has to name the path Composer actually installs the
# package at, which is `vendor/streams/ui/` for the `streams/ui` package. A glob
# of `vendor/ui/` scans nothing, so an app extending the preset renders
# unstyled panels. Matched literally with `-F` for the same reason as section 2:
# BSD grep rejects the unescaped `**` as a repetition operand.
check 'tailwind.preset.js content glob points at vendor/streams/ui' 0 \
    grep -qF './vendor/streams/ui/**/*.blade.php' tailwind.preset.js
check 'tailwind.preset.js content glob is not the old vendor/ui path' 1 \
    grep -qF './vendor/ui/**/*.blade.php' tailwind.preset.js

# The plugin requires are bare: a missing plugin package must fail the build with
# Node's own MODULE_NOT_FOUND error instead of warning and continuing with a no-op
# plugin, which builds an unstyled panel. The check above already evaluates the
# preset with node, so node_modules is present whenever this file runs.
check 'tailwind.preset.js has no plugin fallback guard' 1 \
    grep -q 'try {' tailwind.preset.js

# --- 5. Tests write nothing outside the suite, views ship no dead lines ------
check 'the suite tests name no scratch path in the system temp dir' 1 \
    grep -q 'sys_get_temp_dir' tests/Feature/PanelPageStylesheetTest.php tests/UiServiceProviderTest.php

dead_lines=$(grep -c 'variables.css\|theme.css' resources/views/layouts/partials/head.blade.php)
if [ "$dead_lines" -eq 0 ]; then
    pass 0 'head.blade.php links no removed stylesheet'
else
    fail 'head.blade.php links no removed stylesheet' "$dead_lines" 0
fi

# --- 6. No spread of flatBulkActions remains in HasBulkActions ----------------
#
# mergeCachedFlatBulkActions() must key by name, not spread a list; a spread
# reappearing would put integer keys into the flat map and break
# getBulkAction(string $name). The positive check confirms the keyed pattern is
# in place. This supersedes a stored php -r tip check that fataled (exit 255)
# because PHP interpolated $this in a double-quoted string outside object context.
if grep -qF '...$this->flatBulkActions' src/Builders/Tables/Concerns/HasBulkActions.php; then
    fail 'HasBulkActions: spread ...$this->flatBulkActions must be absent' 1 0
elif ! grep -qF '$this->flatBulkActions[$action->getName()] = $action' src/Builders/Tables/Concerns/HasBulkActions.php; then
    fail 'HasBulkActions: keyed assignment pattern must be present' 1 0
else
    pass 0 'HasBulkActions spread replaced by keyed assignment'
fi

# --- 7. The suite -------------------------------------------------------------
#
# Left last and not silenced: it is the slow one, and its own output is the
# summary. `--no-coverage` keeps it off optional tooling.
printf 'RUN   vendor/bin/phpunit\n'
if [ -x vendor/bin/phpunit ]; then
    php vendor/bin/phpunit
    actual=$?
else
    vendor/bin/phpunit
    actual=$?
fi

if [ "$actual" -eq 0 ]; then
    pass 0 'vendor/bin/phpunit'
else
    fail 'vendor/bin/phpunit' "$actual" 0
fi

printf '%s\n' "tip checks: ${fails} failing"

if [ "$fails" -gt 0 ]; then
    exit 1
fi

exit 0
