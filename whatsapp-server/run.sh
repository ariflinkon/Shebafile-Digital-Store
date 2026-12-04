#!/bin/sh
# Keeps the built-in WhatsApp server(s) running. An hPanel cron job runs this every minute:
#   /bin/sh /home/<user>/domains/shebafile.com/shebafile/whatsapp-server/run.sh
# The website (php artisan shebafile:whatsapp) prepares storage/app/whatsapp/<id>/ with config.json and an "enabled"
# file; this script starts Node for each enabled folder that is not running, or restarts one that stopped answering.
# PHP on shared hosting may not start processes, so this is plain shell.

APP=$(cd "$(dirname "$0")/.." && pwd)
SCRIPT="$APP/whatsapp-server/dist/shebafile-wa.mjs"

NODE=""
for n in "$SHEBAFILE_NODE" /opt/alt/alt-nodejs22/root/usr/bin/node /opt/alt/alt-nodejs24/root/usr/bin/node \
         /opt/alt/alt-nodejs20/root/usr/bin/node "$APP/storage/app/node/bin/node" "$(command -v node 2>/dev/null)"; do
    if [ -n "$n" ] && [ -x "$n" ]; then NODE="$n"; break; fi
done

now=$(date +%s)
for d in "$APP"/storage/app/whatsapp/*/; do
    d=${d%/}
    [ -f "$d/config.json" ] && [ -f "$d/enabled" ] || continue
    if [ -z "$NODE" ]; then
        echo "$now" > "$d/no-node"
        continue
    fi
    rm -f "$d/no-node"
    pid=$(cat "$d/worker.pid" 2>/dev/null)
    alive=$(cat "$d/alive" 2>/dev/null)
    alive=${alive:-0}
    if [ -n "$pid" ] && kill -0 "$pid" 2>/dev/null; then
        [ $((now - alive)) -lt 180 ] && continue
        # Running but silent for 3 minutes: stop it and start again.
        kill "$pid" 2>/dev/null; sleep 3; kill -9 "$pid" 2>/dev/null
    fi
    log="$d/worker.log"
    if [ -f "$log" ] && [ "$(wc -c < "$log")" -gt 2000000 ]; then mv -f "$log" "$log.1"; fi
    # hPanel runs cron jobs as "flock /tmp/cron_lock_<id> …": the lock's file handle must not go to Node, or the
    # long-running worker keeps the lock and every later run of this script is skipped (no new or restarted servers).
    if command -v setsid >/dev/null 2>&1; then
        setsid nohup "$NODE" --max-old-space-size=200 "$SCRIPT" "$d" >> "$log" 2>&1 < /dev/null 3>&- 4>&- 5>&- 6>&- 7>&- 8>&- 9>&- &
    else
        nohup "$NODE" --max-old-space-size=200 "$SCRIPT" "$d" >> "$log" 2>&1 < /dev/null 3>&- 4>&- 5>&- 6>&- 7>&- 8>&- 9>&- &
    fi
    echo "started WhatsApp server in $d"
done
exit 0
