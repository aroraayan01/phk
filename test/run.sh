#!/bin/sh
# Starts a throwaway shop with an empty database, runs the tests, stops it.   PHP=/c/php84/php.exe sh test/run.sh
cd "$(dirname "$0")/.." || exit 1
PHP=${PHP:-php}; DATA=$(mktemp -d); command -v cygpath >/dev/null && DATA=$(cygpath -m "$DATA"); export PHK_DATA="$DATA"
PASS=$("$PHP" bin/create-admin.php test@example.com Test | sed -n 's/^Password: //p' | tr -d '\r')
"$PHP" -d upload_max_filesize=16M -d post_max_size=64M -S 127.0.0.1:8182 -t site 2> "$DATA/php.log" & SRV=$!
sleep 2; node test/shop.mjs http://127.0.0.1:8182 test@example.com "$PASS"; CODE=$?
"$PHP" test/photos.php || CODE=1
"$PHP" test/visits.php || CODE=1
kill $SRV; grep -iE "warning|fatal|deprecated|notice" "$DATA/php.log" && CODE=1
exit $CODE
