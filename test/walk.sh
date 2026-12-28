#!/bin/sh
# Walks five fresh throwaway shops, at the same time, as every kind of person.   PHP=/c/php84/php.exe sh test/walk.sh
cd "$(dirname "$0")/.." || exit 1
export PHP=${PHP:-php}
walk() {   # file, port
  DATA=$(mktemp -d); command -v cygpath >/dev/null && DATA=$(cygpath -m "$DATA"); export PHK_DATA="$DATA"
  PASS=$("$PHP" bin/create-admin.php test@example.com Test | sed -n 's/^Password: //p' | tr -d '\r')
  PHP_CLI_SERVER_WORKERS=4 "$PHP" -d upload_max_filesize=16M -d post_max_size=64M -S 127.0.0.1:$2 -t site 2> "$DATA/php.log" & SRV=$!
  sleep 2; node "test/$1" http://127.0.0.1:$2 test@example.com "$PASS"; CODE=$?
  kill $SRV; grep -iE "warning|fatal|deprecated|notice" "$DATA/php.log" | grep -v "Input variables exceeded" && CODE=1
  return $CODE
}
walk walk.mjs 8183 & A=$!
walk after.mjs 8184 & B=$!
walk more.mjs 8185 & C=$!
walk gift.mjs 8186 & D=$!
PHK_CF=http://127.0.0.1:8199 walk pay.mjs 8188 & E=$!
wait $A; X=$?; wait $B; Y=$?; wait $C; Z=$?; wait $D; W=$?; wait $E; V=$?
exit $((X | Y | Z | W | V))
