<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SmsDevice;
use App\Models\SmsMessage;
use App\Services\Outreach\SmsGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * API for the SMS Android app (the GeckoX SMS app works with any site that speaks it) and WhatsApp servers. Contract: docs/sms-gateway-api.md.
 * All answers are JSON: {"ok":true,…} or {"ok":false,"error":{"code","message"}}.
 */
class SmsDeviceController extends Controller
{
    public function __construct(protected SmsGateway $sms) {}

    /** POST /api/sms/v1/pair — exchange the one-time code from the admin QR for a device token. */
    public function pair(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => 'required|string|max:20',
            'device_model' => 'nullable|string|max:80',
            'app_version' => 'nullable|string|max:20',
            'phone_number' => 'nullable|string|max:30',
            'operator' => 'nullable|string|max:40',
            'sim_slot' => 'nullable|integer|min:0|max:3',
        ]);
        $device = SmsDevice::where('pairing_code_hash', SmsDevice::hashToken(SmsDevice::normalizeCode($data['code'])))
            ->where('pairing_expires_at', '>', now())->first();
        if (! $device) {
            return $this->error('BAD_CODE', 'This pairing code is wrong or has expired. Create a new one in the admin.', 422);
        }

        $token = 'sfsms_'.Str::random(48);
        $device->forceFill([
            'token_hash' => SmsDevice::hashToken($token),
            'pairing_code_hash' => null,
            'pairing_expires_at' => null,
            'device_model' => $data['device_model'] ?? $device->device_model,
            'app_version' => $data['app_version'] ?? $device->app_version,
            'phone_number' => $data['phone_number'] ?? $device->phone_number,
            'operator' => $data['operator'] ?? $device->operator,
            'sim_slot' => $data['sim_slot'] ?? $device->sim_slot,
            'last_seen_at' => now(),
            'last_ip' => $request->ip(),
        ])->save();

        return response()->json(['ok' => true, 'token' => $token, 'device' => $this->deviceOut($device), 'config' => $this->config($device), 'site' => $this->site()]);
    }

    /** POST /api/sms/v1/heartbeat — phone status; answer carries the current settings. */
    public function heartbeat(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'battery' => 'nullable|integer|min:0|max:100',
            'charging' => 'nullable|boolean',
            'network' => 'nullable|string|max:20',
            'app_version' => 'nullable|string|max:20',
            'operator' => 'nullable|string|max:40',
            'phone_number' => 'nullable|string|max:30',
        ]);
        $device->forceFill(array_filter($data, fn ($v) => $v !== null))->save();

        return response()->json(['ok' => true, 'device' => $this->deviceOut($device), 'config' => $this->config($device), 'site' => $this->site(),
            'queued' => SmsMessage::where('status', 'queued')->where('channel', $device->channel ?: 'sms')->count()]);
    }

    /** POST /api/sms/v1/messages/claim — take the next messages to send. */
    public function claim(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $max = (int) $request->input('max', setting('sms.claim_batch', 5));
        $messages = $this->sms->claim($device, $max);

        return response()->json([
            'ok' => true,
            'messages' => $messages->map(fn (SmsMessage $m) => [
                'id' => $m->uuid, 'channel' => $m->channel, 'to' => '+'.$m->to, 'body' => $m->body, 'parts' => $m->parts, 'purpose' => $m->purpose,
                'expires_at' => $m->expires_at?->timestamp,
            ])->values(),
            'next_poll_seconds' => $messages->isEmpty() ? (int) setting('sms.poll_seconds', 20) : 2,
        ]);
    }

    /** POST /api/sms/v1/messages/report — sent / delivered / failed, in batches. */
    public function report(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'reports' => 'required|array|min:1|max:100',
            'reports.*.id' => 'required|string|max:36',
            'reports.*.status' => 'required|in:sent,delivered,read,failed',
            'reports.*.error' => 'nullable|string|max:250',
            'reports.*.at' => 'nullable|integer',
        ]);
        $accepted = [];
        $unknown = [];
        foreach ($data['reports'] as $r) {
            $at = isset($r['at']) ? Carbon::createFromTimestamp(min((int) $r['at'], time())) : null;
            ($this->sms->report($device, $r['id'], $r['status'], $r['error'] ?? null, $at) ? $accepted[] = $r['id'] : $unknown[] = $r['id']);
        }

        return response()->json(['ok' => true, 'accepted' => $accepted, 'unknown' => $unknown]);
    }

    /**
     * POST /api/sms/v1/whatsapp/link — the WhatsApp server's link state (QR to scan, pairing code, linked number).
     * The answer says whether the admin is waiting to link (want_link), the number to get a pairing code for, and any command.
     */
    public function whatsappLink(Request $request): JsonResponse
    {
        $device = $this->device($request);
        if ($device->channel !== 'whatsapp') {
            return $this->error('NOT_WHATSAPP', 'This device is not a WhatsApp server.', 422);
        }
        $data = $request->validate([
            'state' => 'required|in:idle,starting,qr,code,connected,logged_out,error',
            'qr' => 'nullable|string|max:1000',
            'code' => 'nullable|string|max:16',
            'phone' => 'nullable|string|max:30',
            'name' => 'nullable|string|max:80',
            'error' => 'nullable|string|max:250',
            'app_version' => 'nullable|string|max:20',
        ]);
        $command = $device->link_command;
        $device->forceFill([
            'link_state' => $data['state'],
            'link_qr' => $data['state'] === 'qr' ? ($data['qr'] ?? null) : null,
            'link_code' => $data['state'] === 'code' ? ($data['code'] ?? null) : null,
            'link_error' => $data['state'] === 'error' ? ($data['error'] ?? null) : null,
            'link_command' => null,
            'link_updated_at' => now(),
            'last_seen_at' => now(),
            'last_ip' => $request->ip(),
            'app_version' => $data['app_version'] ?? $device->app_version,
        ] + ($data['state'] === 'connected' && ! empty($data['phone']) ? ['phone_number' => '+'.ltrim($data['phone'], '+')] : [])
          + ($data['state'] === 'connected' ? ['link_requested_at' => null, 'link_phone' => null] : []))->save();

        return response()->json([
            'ok' => true,
            'want_link' => $device->link_requested_at?->gt(now()->subMinutes(3)) ?? false,
            'pair_phone' => $device->link_phone,
            'command' => $command,
        ]);
    }

    /** POST /api/sms/v1/inbox — SMS the phone received (replies, STOP). */
    public function inbox(Request $request): JsonResponse
    {
        $device = $this->device($request);
        $data = $request->validate([
            'messages' => 'required|array|min:1|max:100',
            'messages.*.from' => 'required|string|max:30',
            'messages.*.body' => 'required|string|max:2000',
            'messages.*.received_at' => 'nullable|integer',
        ]);
        $actions = [];
        foreach ($data['messages'] as $m) {
            $row = $this->sms->receive($device, $m['from'], $m['body'], isset($m['received_at']) ? Carbon::createFromTimestamp(min((int) $m['received_at'], time())) : null);
            $actions[] = $row->action;
        }

        return response()->json(['ok' => true, 'stored' => count($actions), 'actions' => $actions]);
    }

    // ------------------------------------------------------------------ helpers

    protected function device(Request $request): SmsDevice
    {
        return $request->attributes->get('sms_device');
    }

    protected function deviceOut(SmsDevice $d): array
    {
        return ['id' => $d->id, 'name' => $d->name, 'channel' => $d->channel, 'per_minute' => $d->per_minute, 'per_day' => $d->per_day, 'allow_marketing' => $d->allow_marketing];
    }

    protected function config(SmsDevice $d): array
    {
        return [
            'enabled' => $this->sms->enabled($d->channel ?: 'sms') && $d->is_active,
            'poll_seconds' => (int) setting('sms.poll_seconds', 20),
            'heartbeat_seconds' => (int) setting('sms.heartbeat_seconds', 300),
            'send_gap_ms' => (int) setting('sms.send_gap_ms', 3000),
            'sent_today' => $d->sentSince(now()->startOfDay()),
        ];
    }

    /** The website's name, so an app connected to several websites can tell them apart. */
    protected function site(): array
    {
        return ['name' => t(setting('general.site_name'), 'en') ?: (string) config('app.name'), 'url' => url('/')];
    }

    protected function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
