#!/bin/sh
# Puts the newest version live. Run on the server, from the project folder:
#     sh docker/deploy.sh
#
# The order matters: if the build or a migration fails, the script stops there, and what
# is running carries on untouched.
set -e

compose="docker compose -f docker-compose.prod.yml"

if [ ! -f .env.local ]; then
    echo "The file .env.local is missing. It holds this server's four secrets: API_KEY, APP_SECRET, MYSQL_PASSWORD and DATABASE_URL." >&2
    exit 1
fi

git pull --ff-only
# --pull also fetches the newest base image, which is how PHP's security fixes arrive.
$compose build --pull
$compose run --rm migrate
$compose up -d --remove-orphans
docker image prune -f > /dev/null

echo "Waiting for the app to report healthy..."
for attempt in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24; do
    status=$(docker inspect --format '{{.State.Health.Status}}' "$($compose ps -q app)")
    if [ "$status" = "healthy" ]; then
        echo "Deployed."
        exit 0
    fi
    sleep 5
done

echo "The app did not report healthy. Check: $compose logs --tail=50 app" >&2
exit 1
