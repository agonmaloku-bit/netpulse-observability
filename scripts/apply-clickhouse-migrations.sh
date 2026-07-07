#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
MIGRATIONS_DIR="${MIGRATIONS_DIR:-${PROJECT_ROOT}/database/migrations}"

if [[ -f "${PROJECT_ROOT}/.env" ]]; then
	set -a
	# shellcheck disable=SC1091
	. "${PROJECT_ROOT}/.env"
	set +a
fi

CLICKHOUSE_HOST="${CLICKHOUSE_HOST:-localhost}"
CLICKHOUSE_PORT="${CLICKHOUSE_PORT:-9000}"
CLICKHOUSE_USER="${CLICKHOUSE_USER:-default}"
CLICKHOUSE_PASSWORD="${CLICKHOUSE_PASSWORD:-}"
CLICKHOUSE_CONTAINER="${CLICKHOUSE_CONTAINER:-netpulse-clickhouse}"

if [[ ! -d "${MIGRATIONS_DIR}" ]]; then
	echo "Migrations directory does not exist: ${MIGRATIONS_DIR}" >&2
	exit 1
fi

run_clickhouse_client() {
	local migration_file="$1"

	if command -v clickhouse-client >/dev/null 2>&1; then
		if [[ -n "${CLICKHOUSE_PASSWORD}" ]]; then
			clickhouse-client \
				--host "${CLICKHOUSE_HOST}" \
				--port "${CLICKHOUSE_PORT}" \
				--user "${CLICKHOUSE_USER}" \
				--password "${CLICKHOUSE_PASSWORD}" \
				--multiquery \
				< "${migration_file}"
		else
			clickhouse-client \
				--host "${CLICKHOUSE_HOST}" \
				--port "${CLICKHOUSE_PORT}" \
				--user "${CLICKHOUSE_USER}" \
				--multiquery \
				< "${migration_file}"
		fi
		return
	fi

	if ! command -v docker >/dev/null 2>&1; then
		echo "Neither clickhouse-client nor docker is available." >&2
		exit 1
	fi

	if [[ -n "${CLICKHOUSE_PASSWORD}" ]]; then
		docker exec -i "${CLICKHOUSE_CONTAINER}" \
			clickhouse-client \
			--user "${CLICKHOUSE_USER}" \
			--password "${CLICKHOUSE_PASSWORD}" \
			--multiquery \
			< "${migration_file}"
	else
		docker exec -i "${CLICKHOUSE_CONTAINER}" \
			clickhouse-client \
			--user "${CLICKHOUSE_USER}" \
			--multiquery \
			< "${migration_file}"
	fi
}

mapfile -t migrations < <(find "${MIGRATIONS_DIR}" -maxdepth 1 -type f -name '*.sql' | sort)

if [[ "${#migrations[@]}" -eq 0 ]]; then
	echo "No migration files found in ${MIGRATIONS_DIR}"
	exit 0
fi

for migration in "${migrations[@]}"; do
	echo "Applying $(basename "${migration}")"
	run_clickhouse_client "${migration}"
done

echo "Applied ${#migrations[@]} ClickHouse migration files."
