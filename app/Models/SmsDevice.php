<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A sender: an Android phone with a SIM (SMS app) or a WhatsApp server (built in or your own). */
class SmsDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'pairing_code_hash'];

    protected $casts = [
        'charging' => 'boolean',
        'allow_marketing' => 'boolean',
        'is_active' => 'boolean',
        'pairing_expires_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'runs_here' => 'boolean',
        'link_requested_at' => 'datetime',
        'link_updated_at' => 'datetime',
    ];

    public const LINK_STATES = [
        'connected' => 'Linked', 'qr' => 'Waiting for scan', 'code' => 'Waiting for code', 'starting' => 'Connecting',
        'idle' => 'Not linked', 'logged_out' => 'Not linked', 'error' => 'Problem', 'no_node' => 'Needs Node.js', 'no_runner' => 'Needs setup', 'stopped' => 'Stopped',
    ];

    /** WhatsApp link state as the admin sees it; a server that stopped reporting shows as stopped. */
    public function linkState(): ?string
    {
        if ($this->channel !== 'whatsapp') {
            return null;
        }
        if (in_array($this->link_state, ['no_node', 'no_runner', 'error'], true)) {
            return $this->link_state;
        }
        $fresh = $this->link_updated_at?->gt(now()->subMinutes($this->link_state === 'connected' ? 12 : 3));

        return $fresh ? ($this->link_state ?: 'idle') : ($this->link_state ? 'stopped' : 'idle');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SmsMessage::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isPaired(): bool
    {
        return $this->token_hash !== null;
    }

    public function isOnline(): bool
    {
        $window = max(60, (int) setting('sms.poll_seconds', 20) * 4);

        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subSeconds($window));
    }

    /** New one-time pairing code (shown once as text + QR). Pairing again replaces the old phone's token. */
    public function startPairing(): string
    {
        $code = strtoupper(Str::random(4).'-'.Str::random(4));
        $code = strtr($code, ['0' => '8', 'O' => 'P', '1' => '7', 'I' => 'J', 'L' => 'M']);
        $this->forceFill([
            'pairing_code_hash' => self::hashToken(self::normalizeCode($code)),
            'pairing_expires_at' => now()->addMinutes(max(1, (int) setting('sms.pairing_minutes', 15))),
        ])->save();

        return $code;
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public function sentSince(\DateTimeInterface $since): int
    {
        return $this->messages()->where('claimed_at', '>=', $since)->count();
    }
}
