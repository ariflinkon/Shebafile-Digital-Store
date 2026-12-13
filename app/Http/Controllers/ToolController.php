<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Shop\CheckoutController;
use App\Models\Tool;
use App\Payments\PaymentException;
use App\Services\Checkout\PaymentService;
use App\Services\Tools\ToolService;
use App\Support\Storefront;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tools from the database (Admin → Catalog → Tools). Free tools: everything runs in the browser. Paid tools: the
 * summary is free, the details need a one-time unlock or a 1/3/6-month plan, paid through the store's gateway.
 * Any tool can also charge for exports only (PDF / Excel / Word) while staying free to use.
 */
class ToolController extends Controller
{
    public function index(): View
    {
        // Free products (price 0 or lead magnets) shown under the tools.
        $free = Storefront::catalog()->where(fn ($q) => $q->where('type', 'lead_magnet')->orWhere('regular_price', '<=', 0))
            ->orderByDesc('sales_count')->limit(12)->get();

        return view('tools.index', ['tools' => ToolService::cards(), 'free' => $free]);
    }

    public function show(Request $request, Tool $tool, ToolService $tools): View
    {
        abort_unless($tool->is_active && ($tool->source !== 'builtin' || view()->exists('tools.builtin.'.$tool->slug)), 404);
        $user = $request->user('web');
        $gate = $tool->requires_login && ! $user;
        if ($gate) {
            redirect()->setIntendedUrl($request->fullUrl()); // back to this tool after signing in
        }

        return view('tools.show', [
            'tool' => $tool->load(['plans' => fn ($q) => $q->where('is_active', true)]),
            'gate' => $gate,
            'access' => $tools->access($tool, $user),
            'tax' => config('shebafile.tax'),
            'unlockLabel' => $tools->unlockLabel($tool),
            'exportLabel' => $tools->exportLabel($tool),
            'exportUnlocked' => $tools->exportUnlocked($tool, $user),
        ]);
    }

    public function buy(Request $request, Tool $tool, ToolService $tools, PaymentService $payments): Response
    {
        $data = $request->validate(['option' => ['required', 'string', 'max:20', 'regex:/^(unlock|export|plan:\d+)$/']]);
        $order = $tools->order($tool, $request->user('web'), $data['option'], $request);

        try {
            $payment = $payments->start($order);
        } catch (PaymentException $e) {
            return redirect()->to(CheckoutController::receivedUrl($order))->withErrors(['payment' => $e->getMessage()]);
        }

        return redirect()->away($payment->redirect_url);
    }
}
