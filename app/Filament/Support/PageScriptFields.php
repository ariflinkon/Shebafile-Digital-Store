<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/** "Pixels & scripts" for one product or landing page (stored in its tracking JSON). */
class PageScriptFields
{
    public static function make(): Section
    {
        return Section::make(__('Pixels & scripts for this page'))->collapsible()->collapsed()->columns(2)
            ->description(__('Only for this page, on top of the site-wide pixels in Settings → Tracking. Useful for a partner\'s or a separate ad account.'))
            ->schema([
                TextInput::make('tracking.fb_pixel_id')->label(__('Extra Meta (Facebook) pixel ID'))->maxLength(30),
                TextInput::make('tracking.tiktok_pixel_id')->label(__('Extra TikTok pixel ID'))->maxLength(40),
                Textarea::make('tracking.head_html')->label(__('Code in <head>'))->rows(4)->columnSpanFull()
                    ->extraInputAttributes(['class' => 'font-mono text-xs'])
                    ->helperText(__('Pasted as is: only use code from a source you trust.')),
                Textarea::make('tracking.body_html')->label(__('Code at the end of <body>'))->rows(4)->columnSpanFull()
                    ->extraInputAttributes(['class' => 'font-mono text-xs']),
            ]);
    }
}
