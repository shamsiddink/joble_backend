#!/usr/bin/env bash
# Замер задержек основных эндпоинтов.
#   ./scripts/bench.sh
#   BASE=http://127.0.0.1:8000 N=20 CONCURRENCY=4 ./scripts/bench.sh
set -u

BASE="${BASE:-http://localhost:8080}"
N="${N:-10}"
CONCURRENCY="${CONCURRENCY:-1}"

paths=(
  "/api/v1/offers?per_page=20"
  "/api/v1/offers?per_page=20&page=500"
  "/api/v1/offers?per_page=20&paginate=cursor"
  "/api/v1/offers?q=python&per_page=20"
  "/api/v1/offers?bank=nbu&work_mode=remote&per_page=20"
  "/api/v1/offers/facets"
  "/api/v1/offers/map?bbox=69.1,41.2,69.4,41.4&limit=600&fields=minimal"
  "/api/v1/banks"
  "/api/v1/companies"
)

printf '%-8s %-8s %-8s %s\n' "сред" "мин" "макс" "эндпоинт"

for path in "${paths[@]}"; do
  times=$(seq "$N" | xargs -P "$CONCURRENCY" -I{} curl -s -o /dev/null -w '%{time_total}\n' -H 'Accept: application/json' "${BASE}${path}")
  echo "$times" | awk -v p="$path" '{ t = $1 * 1000; sum += t; if (min == "" || t < min) min = t; if (t > max) max = t; n++ } END { printf "%-8.0f %-8.0f %-8.0f %s\n", sum / n, min, max, p }'
done
