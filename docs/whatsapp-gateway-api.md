# ShebaFile WhatsApp gateway: API for your own WhatsApp server

**সংক্ষেপে (বাংলা):** ওয়েবসাইট WhatsApp মেসেজ (প্রোমো ক্যাম্পেইন, অসম্পূর্ণ অর্ডারের রিমাইন্ডার, পেমেন্ট ও লাইসেন্স রিনিউ নোটিশ) একটা কিউতে রাখে। আপনার নিজের WhatsApp সার্ভার SMS অ্যাপের মতোই একবার জোড়া লাগে, তারপর কয়েক সেকেন্ড পরপর কিউ থেকে মেসেজ নেয়, আপনার নম্বর থেকে পাঠায় আর জানায় পাঠানো হলো, ডেলিভার হলো নাকি ব্যর্থ হলো। কেউ STOP লিখলে সেটা সার্ভারে পাঠান, তখন ওই নম্বরে আর প্রোমো যাবে না (SMS ও WhatsApp দুটোতেই)। সার্ভার কিছুক্ষণ বন্ধ থাকলেও মেসেজ হারায় না, কিউতে অপেক্ষা করে।

The WhatsApp server uses **exactly the same API as the SMS app**: read [sms-gateway-api.md](sms-gateway-api.md) for every request and answer. This page lists only what is different.

## Built-in WhatsApp server (recommended)

The website ships its own WhatsApp server (`whatsapp-server/`, one bundled file `dist/shebafile-wa.mjs`, built with `npm run build`). It runs on the website's own hosting:

1. **Settings → SMS & WhatsApp**: switch on **Send WhatsApp from my number**.
2. **Marketing → SMS & WhatsApp senders → Add WhatsApp number**, keep **Run it on this website's hosting** on, save.
3. Press **Link WhatsApp**. Scan the QR with WhatsApp on your phone (**Linked devices → Link a device**), or press **Link with phone number instead** and type the 8-character code in WhatsApp.

How it keeps running on shared hosting (Hostinger turns off PHP's process functions, so PHP never starts Node itself):

- The per-minute schedule (`php artisan schedule:run`, hPanel cron) runs `shebafile:whatsapp`, which prepares `storage/app/whatsapp/<id>/` (config with the server's own token, and an `enabled` file while the server is on) and shows problems in the admin.
- A second hPanel cron job, every minute, runs `/bin/sh /home/<user>/domains/shebafile.com/shebafile/whatsapp-server/run.sh`. It starts Node.js for each enabled server that is not running, and restarts one that has not written its heartbeat for 3 minutes. On Hostinger it uses `/opt/alt/alt-nodejs22/root/usr/bin/node`.
- Switching the server off in the admin removes `enabled`; the Node process notices and stops within seconds.
- The WhatsApp session is saved in `storage/app/whatsapp/<id>/auth` (private: never copy it anywhere), so a restart reconnects without a new scan. Log: `storage/app/whatsapp/<id>/worker.log`.
- It uses Baileys 7 and asks for the current WhatsApp Web version on every start, because WhatsApp closes old versions with error 405 before showing a QR. If WhatsApp still refuses, the Link window shows the reason, and the server waits longer between tries (15 seconds up to 10 minutes).
- To check from SSH that the hosting can get a QR (nothing is linked or sent): `/opt/alt/alt-nodejs22/root/usr/bin/node whatsapp-server/dist/shebafile-wa.mjs --probe`.
- A server deleted in the admin stops, and its folder is removed.

A server you run yourself elsewhere uses the API below instead (switch **Run it on this website's hosting** off, then **Pair**).

### `POST /whatsapp/link` (built-in server)

Reports the link state and gets the admin's wishes: `{ "state": "idle|starting|qr|code|connected|logged_out|error", "qr": "…", "code": "…", "phone": "8801…" }` → `{ "ok": true, "want_link": true, "pair_phone": null, "command": null }`. `want_link` is true while the admin's **Link WhatsApp** window is open; `command` is `logout` (admin pressed **Unlink WhatsApp**) or `restart`.

## Setup in the admin (your own server)

1. **Settings → SMS & WhatsApp**: switch on **Send WhatsApp from my number**. Set the default limits for a new WhatsApp server (3 per minute, 100 per day to start).
2. **Marketing → SMS & WhatsApp senders → Add WhatsApp number**: give it a name, switch off **Run it on this website's hosting**, save, then press **Pair**. It shows a code (no QR): enter it in your server. This code is not scanned with WhatsApp. WhatsApp's own Linked devices QR is the one your server shows, to link your number to the server.
3. Sent and waiting messages are in **Marketing → SMS & WhatsApp outbox** (WhatsApp tab), which also has **Send a message**.
4. Your server calls `POST /api/sms/v1/pair` with the code once and keeps the `sfsms_…` token.

## Differences from the SMS app

| | SMS app | WhatsApp server |
|---|---|---|
| Messages it gets from `POST /messages/claim` | only `"channel": "sms"` | only `"channel": "whatsapp"` |
| `config.enabled` | Settings → Send SMS | Settings → Send WhatsApp messages |
| Body length | up to 1,530 characters | up to 4,000 characters (plain text, `\n` for new lines; links are sent as written) |
| `parts` | SMS parts | always ignore |
| `phone_number` in `/pair` and `/heartbeat` | SIM number | the WhatsApp number you send from (shown in the admin) |
| `operator`, `sim_slot`, `battery`, `charging` | phone status | leave out, or send what makes sense for your server |

Each claimed message now carries `"channel"`:

```json
{ "id": "6f0c…", "channel": "whatsapp", "to": "+8801711000000", "body": "…", "parts": 1, "purpose": "marketing", "expires_at": 1764600000 }
```

`to` is in international format with `+`. For WhatsApp libraries that want a JID, use the digits + `@s.whatsapp.net`.

## Reports

- `sent`: WhatsApp accepted the message (one grey tick).
- `delivered`: it reached the phone (two grey ticks).
- `read`: the person opened it (two blue ticks). Shown as "Seen" in **Marketing → SMS & WhatsApp outbox**, and counted as "opened" for a campaign. People who switched read receipts off never send it.
- `failed` with an `error` such as `not on WhatsApp`: the site tries again up to the admin's limit, then gives up. For a number that is not on WhatsApp, report `failed` with `error: "NOT_ON_WHATSAPP"` so the message is not retried pointlessly.

## Replies and STOP

Send incoming WhatsApp messages to `POST /inbox` exactly like SMS (`from`, `body`, `received_at`). The opt-out words in **Settings → SMS & WhatsApp** (STOP, বন্ধ, …) remove the number from all marketing, on SMS and WhatsApp alike; the opt-in words add it back.

## Keeping your number safe

WhatsApp blocks numbers that send many messages to people who do not have the number saved or who report it. The site helps by:

- keeping per-minute and per-day limits for each server (start at 3 per minute, 100 per day, raise slowly);
- sending no marketing during the marketing quiet hours (Settings → Marketing) (the Outbox shows when a waiting message goes out; "Send now" sends one at once);
- never sending marketing to anyone who replied STOP.

On your server, also wait a random 5 to 20 seconds between messages and type the message as a person would (many libraries have a "typing" presence call).
