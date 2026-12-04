# ShebaFile SMS gateway: API for the Android app

This is the same API as the GeckoX site, so **the GeckoX Android app pairs with ShebaFile too** (it supports several websites). The pairing QR keeps the type `geckox-sms` for that reason.

**সংক্ষেপে (বাংলা):** ওয়েবসাইট SMS কিউতে রাখে। আপনার Android অ্যাপ (সিমসহ ফোনে) কয়েক সেকেন্ড পরপর সার্ভার থেকে SMS নেয়, অপারেটরের মাধ্যমে পাঠায়, তারপর জানায় পাঠানো হয়েছে, ডেলিভার হয়েছে নাকি ব্যর্থ হয়েছে। কেউ STOP লিখে উত্তর দিলে অ্যাপ সেটা সার্ভারে পাঠায়, তখন ওই নম্বরে আর মার্কেটিং SMS যায় না। ফোন যোগ করতে অ্যাডমিনে **Marketing → SMS & WhatsApp senders → Add SMS phone → Pair**-এ যান। সেখানে একটা QR কোড আসে, অ্যাপ দিয়ে সেটা স্ক্যান করলেই ফোন যুক্ত হয়ে যায়।

Base URL: `https://shebafile.com/api/sms/v1` (the `server` value in the pairing QR + `/api/sms/v1`).
All requests and answers are JSON (`Content-Type: application/json`, `Accept: application/json`). HTTPS only.

Answers:

```json
{ "ok": true, ... }
{ "ok": false, "error": { "code": "UNAUTHORIZED", "message": "..." } }
```

Validation problems come back as HTTP 422 `{ "message": "...", "errors": { "field": ["..."] } }`.
HTTP 429 means you are calling too often (limit: 120 requests per minute per phone, 10 per minute for `/pair`).

---

## 1. Pairing

In the admin, **Marketing → SMS & WhatsApp senders → Add SMS phone → Pair** shows a QR code and the same code as text (e.g. `K7QM-2XPA`, valid 15 minutes, single use).

QR content:

```json
{ "type": "geckox-sms", "v": 1, "server": "https://shebafile.com", "code": "K7QM-2XPA" }
```

### `POST /pair`

```json
{ "code": "K7QM-2XPA", "device_model": "Samsung A15", "app_version": "1.0.0",
  "phone_number": "01711000000", "operator": "Grameenphone", "sim_slot": 0 }
```

Only `code` is required. The code is not case-sensitive and the dash is optional.

```json
{ "ok": true,
  "token": "sfsms_9f2…",
  "device": { "id": 3, "name": "Office GP", "per_minute": 6, "per_day": 200, "allow_marketing": true },
  "config": { "enabled": true, "poll_seconds": 20, "heartbeat_seconds": 300, "send_gap_ms": 3000, "sent_today": 0 } }
```

Store `token` in encrypted storage (Android Keystore / EncryptedSharedPreferences). It is shown once; the server keeps only a hash.
Send it on every other call as `Authorization: Bearer sfsms_…`.
`401 UNAUTHORIZED` = token revoked (admin pressed **Unpair** or paired another phone in its place) → go back to the pairing screen.
`403 DISABLED` = the phone is switched off in the admin → keep sending heartbeats, do not claim.

---

## 2. Heartbeat

### `POST /heartbeat` (every `config.heartbeat_seconds`, and when the app starts)

```json
{ "battery": 64, "charging": true, "network": "4G", "app_version": "1.0.0", "operator": "Grameenphone", "phone_number": "01711000000" }
```

All fields optional. Answer: `{ "ok": true, "device": {…}, "config": {…}, "queued": 12 }`.
Always apply the latest `config` (the admin can change limits at any time). If `config.enabled` is false, do not send.

---

## 3. Sending loop

```
loop:
  r = POST /messages/claim {"max": 5}
  for m in r.messages (in the given order):
      if m.expires_at and now > m.expires_at: report failed "expired"; continue
      send m.body to m.to with SmsManager (multipart if m.parts > 1), using the paired SIM slot
      on the "sent" PendingIntent → report sent (or failed with the result code)
      on the "delivered" PendingIntent → report delivered
      wait config.send_gap_ms
  sleep r.next_poll_seconds
```

### `POST /messages/claim`

```json
{ "max": 5 }
```

```json
{ "ok": true,
  "messages": [
    { "id": "9b1c…-uuid", "to": "+8801711000001", "body": "Eid offer: 20% off…", "parts": 2, "purpose": "marketing", "expires_at": 1796000000 }
  ],
  "next_poll_seconds": 2 }
```

- `purpose`: `marketing` (promotions) or `transactional` (service notices such as a renewal reminder, only if the admin switches them on). Service notices go first. Marketing is not handed out during the marketing quiet hours (Settings → Marketing), or to a phone with marketing switched off, unless the admin pressed "Send now" on it in the Outbox (Marketing → SMS & WhatsApp outbox).
- The gateway is never used for sign-up or sign-in codes (no OTP).
- The server applies the phone's per-minute and per-day limits, so `messages` can be empty even when the queue is not. Poll again after `next_poll_seconds` (2 when there was work, otherwise `poll_seconds`).
- A claimed message belongs to this phone. If it is not reported within the admin's timeout (default 10 minutes) it goes back to the queue for any phone, so report even failures.

### `POST /messages/report` (batch, up to 100)

```json
{ "reports": [
    { "id": "9b1c…", "status": "sent", "at": 1795990001 },
    { "id": "9b1c…", "status": "delivered", "at": 1795990009 },
    { "id": "77aa…", "status": "failed", "error": "RESULT_ERROR_NO_SERVICE" }
] }
```

`status`: `sent` | `delivered` | `read` (WhatsApp only, blue ticks) | `failed`. `at` (Unix seconds) is optional. Answer: `{ "ok": true, "accepted": ["9b1c…"], "unknown": [] }`.
A failed message is tried again later (2, 4, 8 … minutes, up to "Tries per message" in Settings → SMS & WhatsApp), possibly by another phone.
Keep unsent reports in a local queue and retry them when the network is back; reporting the same id twice is harmless.

---

## 4. Incoming SMS

### `POST /inbox` (batch, up to 100)

Forward SMS the phone receives (at least those that answer our messages):

```json
{ "messages": [ { "from": "+8801711000009", "body": "STOP", "received_at": 1795990100 } ] }
```

Answer: `{ "ok": true, "stored": 1, "actions": ["unsubscribed"] }`.
`STOP`, `UNSUBSCRIBE` or `বন্ধ` opts the number out of marketing SMS; `START` / `চালু` opts it in again (words are set in Settings → SMS & WhatsApp).

---

## 5. App checklist

- Permissions: `SEND_SMS`, `RECEIVE_SMS`, `READ_PHONE_STATE` (SIM slot), `POST_NOTIFICATIONS`, foreground service (`dataSync` / `specialUse`), ignore battery optimisation.
- Run the loop in a foreground service with a persistent notification; restart it on boot (`RECEIVE_BOOT_COMPLETED`).
- Dual SIM: use `SubscriptionManager` + `SmsManager.getSmsManagerForSubscriptionId()` for the chosen slot.
- Long messages: `divideMessage()` + `sendMultipartTextMessage()`; Bangla text uses 70/67 characters per part.
- Never log the token or message bodies to shared storage.
- Show on screen: paired server, today's count vs. limit, last error, queue size from the heartbeat.

## 6. Server side (for reference)

- Tables: `sms_devices`, `sms_messages`, `sms_inbox`, `sms_optouts`.
- Code: `App\Services\Outreach\SmsGateway` (queue, claim, report, receive, maintain), `App\Http\Controllers\Api\SmsDeviceController`.
- Marketing (campaigns, abandoned cart and other automations) queues through `App\Marketing\Channels\GatewayChannel`; code can call `app(SmsGateway::class)->queue($phone, $text, 'marketing', ['channel' => 'sms'])`.
- Cron (every minute) runs `shebafile:sms-maintain`: re-queues unreported claims and expires old messages.
