<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Services\Affiliates\AffiliateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Customer side of the affiliate program: apply, links, earnings, payout details, payout request. */
class AffiliateController extends Controller
{
    protected function affiliate(Request $request): ?Affiliate
    {
        return Affiliate::query()->where('user_id', $request->user('web')->id)->first();
    }

    public function dashboard(Request $request, AffiliateService $affiliates): View
    {
        abort_unless(AffiliateService::enabled(), 404);
        $affiliate = $this->affiliate($request);
        $program = [
            'rate' => (float) setting('affiliates.commission_rate', 10),
            'cookie_days' => (int) setting('affiliates.cookie_days', 30),
            'min_payout' => (float) setting('affiliates.min_payout', 500),
            'terms_url' => setting('affiliates.terms_url'),
        ];

        if (! $affiliate?->isActive()) {
            return view('affiliate.join', ['affiliate' => $affiliate, 'program' => $program, 'methods' => $this->methods()]);
        }

        return view('affiliate.dashboard', [
            'affiliate' => $affiliate,
            'program' => $program,
            'stats' => $affiliates->stats($affiliate),
            'commissions' => $affiliate->commissions()->with('order:id,number,created_at')->latest('id')->paginate(15),
            'payouts' => $affiliate->payouts()->latest('id')->limit(10)->get(),
            'coupons' => $affiliate->coupons()->where('is_active', true)->get(['id', 'code', 'type', 'amount']),
            'methods' => $this->methods(),
            'canRequestPayout' => $affiliates->stats($affiliate)['balance'] >= $program['min_payout']
                && ! $affiliate->payouts()->where('status', 'requested')->exists(),
        ]);
    }

    public function apply(Request $request, AffiliateService $affiliates): RedirectResponse
    {
        abort_unless(AffiliateService::enabled(), 404);
        $data = $request->validate([
            'website' => ['nullable', 'string', 'max:255'],
            'promotion_plan' => ['required', 'string', 'min:10', 'max:2000'],
            ...$this->payoutRules(required: false),
            'terms' => [setting('affiliates.terms_url') ? 'accepted' : 'nullable'],
        ]);
        $affiliate = $affiliates->apply($request->user('web'), $data);

        return redirect()->route('affiliate.dashboard')->with('status', __($affiliate->isActive() ? 'affiliates.applied_active' : 'affiliates.applied'));
    }

    public function payoutDetails(Request $request): RedirectResponse
    {
        $affiliate = $this->affiliate($request);
        abort_unless($affiliate, 404);
        $data = $request->validate($this->payoutRules(required: true));
        $affiliate->update([
            'payout_method' => $data['payout_method'],
            'payout_details' => ['account' => $data['payout_account'], 'name' => $data['payout_name'] ?? null],
        ]);

        return back()->with('status', __('affiliates.saved'));
    }

    public function requestPayout(Request $request, AffiliateService $affiliates): RedirectResponse
    {
        $affiliate = $this->affiliate($request);
        abort_unless($affiliate?->isActive(), 404);
        $affiliates->requestPayout($affiliate);

        return back()->with('status', __('affiliates.payout_requested'));
    }

    protected function payoutRules(bool $required): array
    {
        return [
            'payout_method' => [$required ? 'required' : 'nullable', Rule::in(Affiliate::PAYOUT_METHODS)],
            'payout_account' => [$required ? 'required' : 'nullable', 'string', 'max:255'], // wallet number or bank details
            'payout_name' => ['nullable', 'string', 'max:120'],
        ];
    }

    protected function methods(): array
    {
        return collect(Affiliate::PAYOUT_METHODS)->mapWithKeys(fn ($m) => [$m => __('affiliates.methods.'.$m)])->all();
    }
}
