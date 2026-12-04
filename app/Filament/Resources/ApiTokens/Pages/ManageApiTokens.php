<?php

namespace App\Filament\Resources\ApiTokens\Pages;

use App\Filament\Resources\ApiTokens\ApiTokenResource;
use App\Models\ApiToken;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class ManageApiTokens extends ManageRecords
{
    protected static string $resource = ApiTokenResource::class;

    public ?string $plainToken = null;

    public function getSubheading(): ?string
    {
        return __('Base URL: :url · send the key as "Authorization: Bearer <key>".', ['url' => url('/api/v1')]);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New API key'))
                ->using(function (array $data): Model {
                    [$token, $plain] = ApiToken::issue($data['name'], $data['abilities'] ?? [], auth('admin')->user(), $data['expires_at'] ?? null);
                    $this->plainToken = $plain;

                    return $token;
                })
                ->successNotification(null)
                ->after(fn () => $this->mountAction('showToken')),
        ];
    }

    public function showTokenAction(): Action
    {
        return Action::make('showToken')
            ->modalHeading(__('Copy your API key now'))
            ->modalDescription(__('It is shown only once. Store it in n8n / Zapier as a Bearer token.'))
            ->modalContent(fn () => new HtmlString(
                '<code style="display:block;padding:.75rem;word-break:break-all;font-size:.9rem;background:rgba(127,127,127,.12);border-radius:.375rem;user-select:all">'.e((string) $this->plainToken).'</code>'
            ))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Done'))
            ->after(fn () => $this->plainToken = null)
            ->action(fn () => Notification::make()->title(__('Saved'))->send());
    }
}
