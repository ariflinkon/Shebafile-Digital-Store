<?php

namespace App\Http\Controllers\Engagement;

use App\Http\Controllers\Controller;
use App\Models\Popup;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Counts popup views, button clicks and e-mail sign-ups for the admin (after the response; bots and staff skipped). */
class PopupController extends Controller
{
    public function track(int $popup, string $event): Response
    {
        if (! visitor()->isBot && ! auth('admin')->check()) {
            $column = ['view' => 'views', 'click' => 'clicks', 'signup' => 'signups'][$event];
            \Illuminate\Support\defer(fn () => DB::table('popups')->where('id', $popup)->increment($column));
        }

        return response()->noContent();
    }
}
