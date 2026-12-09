<?php

namespace App\Filament\Resources\ProductQuestions\Pages;

use App\Filament\Resources\ProductQuestions\ProductQuestionResource;
use Filament\Resources\Pages\ManageRecords;

class ManageProductQuestions extends ManageRecords
{
    protected static string $resource = ProductQuestionResource::class;
}
