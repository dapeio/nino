#!/bin/sh
# Nino
# run.sh	Runs suites side by side: every suite is a process of its own with a sandbox of
#			its own (see harness.php), so as many run at once as the machine has processors.
#			What a suite prints is kept and shown whole, under a line "=== <suite>", in the
#			order the suites were named - never mixed with the lines of another one.
#			A red suite ends no run: every suite runs, the red ones are named on stderr at
#			the end, and only then does the run end with 1. Under GitHub Actions each red
#			suite is an error of its file as well.
#			A suite of JavaScript (*.js) runs with node; where node is not on the path those
#			suites are left out with one sentence on stderr, and the status does not depend
#			on them.
#			A signal - INT, TERM, HUP - ends the suites that run, shows what they said so
#			far and ends the run with 130, 143 or 129.
#
# Usage: tests/run.sh					every suite of the checkout: tests/*-smoke.php,
#											features/*/tests/*-smoke.php, tests/*-js-smoke.js and
#											features/*/tests/*-js-smoke.js
#        tests/run.sh <suite>...			these suites, from the directory of the caller
#        NINO_TEST_JOBS=1 tests/run.sh		one suite at a time; any number, the processors
#											of the machine where none is named

if [ "$#" -eq 0 ]; then
	cd "$(dirname "$0")/.." || exit 2
	set -- tests/*-smoke.php features/*/tests/*-smoke.php tests/*-js-smoke.js features/*/tests/*-js-smoke.js
fi

jobs=${NINO_TEST_JOBS:-$(getconf _NPROCESSORS_ONLN 2>/dev/null || echo 1)}

case "$jobs" in
	''|*[!0-9]*|0) echo "NINO_TEST_JOBS is \"$jobs\": it names how many suites run at once, a number from 1" >&2; exit 2 ;;
esac

logs=$(mktemp -d "${TMPDIR:-/tmp}/nino-run.XXXXXX") || exit 2

started=0
shown=0
running=""
red=""
redCount=0

# Whether the suite of a number has ended: its process is gone
ended() {
	eval "pid=\$pid_$1"
	! kill -0 "$pid" 2>/dev/null
}

# What the suite of a number said, under its name, and whether it was red
show() {
	name=$(cat "$logs/$1.name")
	eval "pid=\$pid_$1"
	status=0
	wait "$pid" 2>/dev/null || status=$?
	echo "=== $name"
	cat "$logs/$1.out"
	if [ "$status" -ne 0 ]; then
		red="$red
  $name"
		redCount=$((redCount + 1))
		[ "${GITHUB_ACTIONS:-}" = true ] && echo "::error file=$name::$name failed"
	fi
	return 0
}

# The suites that have ended are shown, in the order they were named, up to the first that still runs
flush() {
	while [ "$shown" -lt "$started" ] && ended $((shown + 1)); do
		show $((shown + 1))
		shown=$((shown + 1))
	done
}

# How many of the suites that were started still run
count() {
	alive=""
	counted=0
	for pid in $running; do
		if kill -0 "$pid" 2>/dev/null; then
			alive="$alive $pid"
			counted=$((counted + 1))
		fi
	done
	running=$alive
}

finish() {
	rm -rf "$logs"
}

# A signal ends the suites that run and shows what was said until then
stop() {
	trap '' INT TERM HUP
	for pid in $running; do
		kill "$pid" 2>/dev/null
	done
	while [ "$shown" -lt "$started" ]; do
		show $((shown + 1))
		shown=$((shown + 1))
	done
	exit "$1"
}

trap finish EXIT
trap 'stop 130' INT
trap 'stop 143' TERM
trap 'stop 129' HUP

node=yes
command -v node > /dev/null 2>&1 || node=no
skipped=0

for suite in "$@"; do
	[ -e "$suite" ] || continue

	case "$suite" in
		*.js)
			if [ "$node" = no ]; then
				skipped=$((skipped + 1))
				continue
			fi
			runner=node ;;
		*) runner=php ;;
	esac

	# A place is free once fewer suites run than may run at once
	count
	while [ "$counted" -ge "$jobs" ]; do
		sleep 0.1
		flush
		count
	done

	started=$((started + 1))
	echo "$suite" > "$logs/$started.name"
	"$runner" "$suite" > "$logs/$started.out" 2>&1 &
	eval "pid_$started=$!"
	running="$running $!"
done

while [ "$shown" -lt "$started" ]; do
	show $((shown + 1))
	shown=$((shown + 1))
done

case "$skipped" in
	0) ;;
	1) echo "node is not on the path: 1 JavaScript suite was left out" >&2 ;;
	*) echo "node is not on the path: $skipped JavaScript suites were left out" >&2 ;;
esac

case "$redCount" in
	0) exit 0 ;;
	1) echo "1 suite of $started was red:$red" >&2 ;;
	*) echo "$redCount suites of $started were red:$red" >&2 ;;
esac
exit 1
