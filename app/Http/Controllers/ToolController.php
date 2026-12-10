<?php

namespace App\Http\Controllers;

use App\Support\Storefront;
use Illuminate\Contracts\View\View;

/** Free tools: land converter, income tax, age and taka-in-words. All maths runs in the browser (public/store/tools.js). */
class ToolController extends Controller
{
    public const TOOLS = ['land-converter', 'income-tax', 'age-calculator', 'taka-in-words'];

    public function index(): View
    {
        // Free products (price 0 or lead magnets) shown under the tools.
        $free = Storefront::catalog()->where(fn ($q) => $q->where('type', 'lead_magnet')->orWhere('regular_price', '<=', 0))
            ->orderByDesc('sales_count')->limit(12)->get();

        return view('tools.index', ['free' => $free]);
    }

    public function show(string $tool): View
    {
        abort_unless(in_array($tool, self::TOOLS, true), 404);

        return view('tools.show', ['tool' => $tool, 'tax' => config('shebafile.tax')]);
    }
}
