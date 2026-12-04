<x-filament-panels::page>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px">
        <x-filament::section compact>
            <div class="text-sm text-gray-500">{{ __('Cron (scheduler)') }}</div>
            @if ($cron === null)
                <div style="font-weight:600;color:#b91c1c">{{ __('Never ran: add the cron job (DEPLOY.md)') }}</div>
            @elseif ($cron > 5)
                <div style="font-weight:600;color:#b91c1c">{{ __('Stopped :time', ['time' => $lastRun->diffForHumans()]) }}</div>
            @else
                <div style="font-weight:600;color:#15803d">{{ __('Running, last :time', ['time' => $lastRun->diffForHumans()]) }}</div>
            @endif
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500">{{ __('Waiting in queue') }}</div>
            <div style="font-weight:600">{{ number_format($pending) }}
                @if ($oldestJob && now()->timestamp - $oldestJob > 600)<span style="color:#b45309"> · {{ __('oldest :min min', ['min' => intdiv(now()->timestamp - $oldestJob, 60)]) }}</span>@endif
            </div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500">{{ __('Failed jobs') }}</div>
            <div style="font-weight:600;{{ $failedCount ? 'color:#b91c1c' : '' }}">{{ number_format($failedCount) }}</div>
        </x-filament::section>
        <x-filament::section compact>
            <div class="text-sm text-gray-500">{{ __('Latest backup') }}</div>
            <div style="font-weight:600">{{ $backups ? \Carbon\Carbon::createFromTimestamp($backups[0]['time'])->timezone(config('app.timezone'))->diffForHumans() : __('none yet') }}</div>
        </x-filament::section>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px">
        <x-filament::section :heading="__('Backups')" :description="__('Database only, kept 7 days. Uploaded files are covered by Hostinger\'s own backups.')">
            <table style="width:100%;font-size:14px">
                @forelse ($backups as $b)
                    <tr style="border-bottom:1px solid rgb(0 0 0 / .06)">
                        <td style="padding:5px 0">{{ $b['name'] }}</td>
                        <td style="text-align:end;white-space:nowrap">{{ number_format($b['size'] / 1048576, 2) }} MB</td>
                        <td style="text-align:end;white-space:nowrap">
                            <x-filament::link tag="button" wire:click="downloadBackup('{{ $b['name'] }}')">{{ __('Download') }}</x-filament::link> ·
                            <x-filament::link tag="button" color="danger" wire:click="deleteBackup('{{ $b['name'] }}')" wire:confirm="{{ __('Delete this backup?') }}">{{ __('Delete') }}</x-filament::link>
                        </td>
                    </tr>
                @empty
                    <tr><td class="text-gray-500">{{ __('No backups yet.') }}</td></tr>
                @endforelse
            </table>
        </x-filament::section>
        <x-filament::section :heading="__('Server')">
            <table style="width:100%;font-size:14px">
                @foreach ($info as $label => $value)
                    <tr style="border-bottom:1px solid rgb(0 0 0 / .06)"><td style="padding:4px 0" class="text-gray-500">{{ $label }}</td><td style="text-align:end">{{ $value }}</td></tr>
                @endforeach
            </table>
        </x-filament::section>
    </div>

    @if ($failed->isNotEmpty())
        <x-filament::section :heading="__('Failed jobs')" collapsible>
            @foreach ($failed as $job)
                <div style="padding:6px 0;border-bottom:1px solid rgb(0 0 0 / .06);font-size:13px">
                    <strong>{{ json_decode($job->payload)->displayName ?? '?' }}</strong> · {{ $job->failed_at }}
                    <div class="text-gray-500" style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit(strtok($job->exception, "\n"), 300) }}</div>
                </div>
            @endforeach
        </x-filament::section>
    @endif

    <x-filament::section :heading="__('Recent errors')" collapsible :collapsed="empty($log)">
        @forelse ($log as $line)
            <div style="font-family:ui-monospace,monospace;font-size:12px;padding:3px 0;border-bottom:1px solid rgb(0 0 0 / .06);white-space:pre-wrap">{{ $line }}</div>
        @empty
            <p class="text-gray-500 text-sm">{{ __('No errors logged.') }}</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
