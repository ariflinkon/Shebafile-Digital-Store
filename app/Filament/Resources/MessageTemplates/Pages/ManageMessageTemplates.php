<?php

namespace App\Filament\Resources\MessageTemplates\Pages;

use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Models\MessageTemplate;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageMessageTemplates extends ManageRecords
{
    protected static string $resource = MessageTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->modalWidth('7xl')];
    }

    /** All / Email / WhatsApp / SMS, each with a live count. */
    public function getTabs(): array
    {
        $counts = MessageTemplate::query()->selectRaw('channel, count(*) as c')->groupBy('channel')->pluck('c', 'channel');
        $tabs = ['all' => Tab::make(__('admin.common.all'))->badge($counts->sum())];
        foreach (['email' => 'heroicon-o-envelope', 'whatsapp' => 'heroicon-o-chat-bubble-left-right', 'sms' => 'heroicon-o-device-phone-mobile'] as $channel => $icon) {
            $tabs[$channel] = Tab::make(__('admin.marketing.channels.'.$channel))->icon($icon)
                ->badge((int) $counts->get($channel, 0))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('channel', $channel));
        }

        return $tabs;
    }
}
