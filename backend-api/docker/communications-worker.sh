#!/bin/sh
set -eu

case "${COMMUNICATIONS_EMAIL_ENABLED:-false}" in
    true|1)
        exec php artisan queue:work database --queue=communications --timeout=90 --tries=3 --memory=128 --max-time=3600
        ;;
    *)
        exec sleep infinity
        ;;
esac
