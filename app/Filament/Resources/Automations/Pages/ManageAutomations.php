<?php

namespace App\Filament\Resources\Automations\Pages;

use App\Filament\Resources\Automations\AutomationResource;
use App\Models\Automation;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageAutomations extends ManageRecords
{
    protected static string $resource = AutomationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    /** All / Email / SMS / WhatsApp, each with a live count. */
    public function getTabs(): array
    {
        $counts = Automation::query()->selectRaw('channel, count(*) as c')->groupBy('channel')->pluck('c', 'channel');
        $tabs = ['all' => Tab::make(__('admin.common.all'))->badge($counts->sum())];
        foreach (['email' => 'heroicon-o-envelope', 'sms' => 'heroicon-o-device-phone-mobile', 'whatsapp' => 'heroicon-o-chat-bubble-left-right'] as $channel => $icon) {
            $tabs[$channel] = Tab::make(__('admin.marketing.channels.'.$channel))->icon($icon)
                ->badge((int) $counts->get($channel, 0))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('channel', $channel));
        }

        return $tabs;
    }
}
