#!/bin/sh
set -eu

: "${API_SMOKE_URL:?Set API_SMOKE_URL to the deployed API base URL}"
: "${API_SMOKE_TOKEN:?Set API_SMOKE_TOKEN to a dedicated admin Sanctum token}"

base_url=${API_SMOKE_URL%/}

for resource in products blog-posts gammes categories; do
    status=$(curl --silent --show-error \
        --output /dev/null \
        --write-out '%{http_code}' \
        --request POST "${base_url}/api/${resource}" \
        --header "Authorization: Bearer ${API_SMOKE_TOKEN}" \
        --header 'Accept: application/json' \
        --header 'Content-Type: application/json' \
        --data '{}')

    if [ "$status" != 422 ]; then
        printf 'Slug API smoke test failed for %s: expected 422, got %s\n' "$resource" "$status" >&2
        exit 1
    fi

    printf 'Slug API smoke test passed for %s (422 validation response)\n' "$resource"
done
