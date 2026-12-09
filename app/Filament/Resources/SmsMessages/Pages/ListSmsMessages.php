<?php

namespace App\Filament\Resources\SmsMessages\Pages;

use App\Filament\Resources\SmsMessages\SmsMessageResource;
use App\Filament\Resources\SmsMessages\Widgets\OutreachStats;
use App\Models\SmsMessage;
use App\Services\Outreach\SmsGateway;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListSmsMessages extends ListRecords
{
    protected static string $resource = SmsMessageResource::class;

    protected function getHeaderWidgets(): array
    {
        return [OutreachStats::class];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('All')),
            'sms' => Tab::make('SMS')->icon('heroicon-o-device-phone-mobile')->modifyQueryUsing(fn (Builder $query) => $query->where('channel', 'sms')),
            'whatsapp' => Tab::make('WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->modifyQueryUsing(fn (Builder $query) => $query->where('channel', 'whatsapp')),
            'waiting' => Tab::make(__('Waiting'))->badge(fn () => SmsMessage::query()->whereIn('status', ['queued', 'sending'])->count() ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['queued', 'sending'])),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('compose')->label(__('Send a message'))->icon('heroicon-o-paper-airplane')
                ->visible(fn () => SmsMessageResource::canManage())
                ->schema([
                    ToggleButtons::make('channel')->label(__('Channel'))->inline()->required()->default('whatsapp')->options(SmsGateway::CHANNELS),
                    TextInput::make('to')->label(__('Phone number'))->required()->tel()->placeholder('01711-000000')
                        ->rule(fn () => fn ($attribute, $value, $fail) => SmsGateway::normalize($value) ? null : $fail(__('Not a valid phone number.'))),
                    Textarea::make('body')->label(__('Message'))->required()->rows(4)->maxLength(1530),
                ])
                ->action(function (array $data) {
                    // A message the admin types is a service message: no STOP footer, not held by quiet hours.
                    $m = app(SmsGateway::class)->queue($data['to'], $data['body'], 'transactional', ['channel' => $data['channel'], 'now' => true, 'force' => true]);
                    $m ? Notification::make()->title(__('Queued: your sender picks it up within a minute.'))->success()->send()
                        : Notification::make()->title(__('Not queued: check the number.'))->danger()->send();
                }),
        ];
    }
}
