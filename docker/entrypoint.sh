#!/bin/sh
set -e

case "$1" in
  serve)
    exec php artisan serve --host=0.0.0.0 --port=8000
    ;;
  worker)
    exec php artisan notifications:consume
    ;;
  migrate)
    exec php artisan migrate --force
    ;;
  test)
    exec php artisan test --testsuite=Integration
    ;;
  *)
    exec "$@"
    ;;
esac
