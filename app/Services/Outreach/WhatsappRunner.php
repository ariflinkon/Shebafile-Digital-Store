<?php

namespace App\Services\Outreach;

use App\Models\SmsDevice;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The built-in WhatsApp server (whatsapp-server/dist/shebafile-wa.mjs) on the website's own hosting.
 *
 * Shared hosting has no service manager and Hostinger turns off PHP's process functions (proc_open, exec…), so PHP
 * never starts or kills the Node process itself. Instead:
 *  - this class (per-minute schedule, shebafile:whatsapp) writes each server's folder in storage/app/whatsapp/<id>:
 *    config.json (address + its own token) and an "enabled" file while the server is switched on;
 *  - a second hPanel cron job runs whatsapp-server/run.sh every minute, which starts Node for each enabled folder
 *    that is not running, and restarts one that stopped answering;
 *  - the Node process stops by itself when "enabled" disappears.
 * The WhatsApp session lives in <folder>/auth, so a restart reconnects without a new scan.
 */
class WhatsappRunner
{
    /** The hPanel cron command that keeps the servers running. */
    public static function cronCommand(): string
    {
        return '/bin/sh '.base_path('whatsapp-server/run.sh');
    }

    public function dir(SmsDevice $device): string
    {
        return storage_path('app/whatsapp/'.$device->id);
    }

    /** Writes the server's config (address + its own token) the first time, or when the token was revoked. */
    public function provision(SmsDevice $device): void
    {
        $dir = $this->dir($device);
        File::ensureDirectoryExists($dir, 0700);
        $file = $dir.'/config.json';
        $config = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if ($device->token_hash && is_array($config) && hash_equals($device->token_hash, SmsDevice::hashToken((string) ($config['token'] ?? '')))) {
            return;
        }
        $token = 'sfsms_'.Str::random(48);
        $device->forceFill(['token_hash' => SmsDevice::hashToken($token), 'pairing_code_hash' => null, 'pairing_expires_at' => null])->save();
        file_put_contents($file, json_encode(['server' => rtrim((string) config('app.url'), '/'), 'token' => $token], JSON_UNESCAPED_SLASHES));
        @chmod($file, 0600);
    }

    /** Seconds since the Node process last wrote its heartbeat file, or null if it never ran. */
    public function heartbeatAge(SmsDevice $device): ?int
    {
        $alive = (int) @file_get_contents($this->dir($device).'/alive');

        return $alive > 0 ? max(0, time() - $alive) : null;
    }

    public function isRunning(SmsDevice $device): bool
    {
        $age = $this->heartbeatAge($device);

        return $age !== null && $age < 180 && is_file($this->dir($device).'/worker.pid');
    }

    public function enable(SmsDevice $device): void
    {
        $this->provision($device);
        @touch($this->dir($device).'/enabled');
    }

    /** The Node process sees the missing "enabled" file within seconds and exits. */
    public function disable(SmsDevice $device): void
    {
        @unlink($this->dir($device).'/enabled');
    }

    /** One round for every built-in WhatsApp server; also tells the admin when the hPanel job or Node.js is missing. */
    public function tick(): array
    {
        $out = [];
        $devices = SmsDevice::where('channel', 'whatsapp')->get();
        // A server deleted in the admin: its process stops and its folder (with the WhatsApp session) goes.
        foreach (glob(storage_path('app/whatsapp/*'), GLOB_ONLYDIR) ?: [] as $dir) {
            if (ctype_digit(basename($dir)) && ! $devices->contains('id', (int) basename($dir))) {
                @unlink($dir.'/enabled');
                if (! is_file($dir.'/worker.pid') || time() - (int) @file_get_contents($dir.'/alive') > 120) {
                    File::deleteDirectory($dir);
                }
            }
        }
        foreach ($devices as $device) {
            if (! $device->runs_here || ! $device->is_active) {
                if (is_dir($this->dir($device))) {
                    $this->disable($device);
                }
                $out[$device->id] = 'off';

                continue;
            }
            $this->enable($device);
            if ($this->isRunning($device)) {
                $out[$device->id] = 'running';

                continue;
            }
            $noNode = (int) @file_get_contents($this->dir($device).'/no-node');
            $waitedLong = $device->created_at?->lt(now()->subMinutes(3)) && ($this->heartbeatAge($device) ?? PHP_INT_MAX) > 300;
            if ($noNode > time() - 300) {
                $device->forceFill(['link_state' => 'no_node', 'link_error' => 'Node.js 20 or newer was not found on this hosting.', 'link_updated_at' => now()])->save();
                $out[$device->id] = 'no_node';
            } elseif ($waitedLong) {
                $device->forceFill(['link_state' => 'no_runner', 'link_error' => 'The WhatsApp cron job is not running.', 'link_updated_at' => now()])->save();
                $out[$device->id] = 'no_runner';
            } else {
                $out[$device->id] = 'starting';
            }
        }

        return $out;
    }
}
