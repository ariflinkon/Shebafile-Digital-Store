<?php

namespace App\Filament\Resources\SmsInbox\Pages;

use App\Filament\Resources\SmsInbox\SmsInboxResource;
use Filament\Resources\Pages\ListRecords;

class ListSmsInbox extends ListRecords
{
    protected static string $resource = SmsInboxResource::class;
}
