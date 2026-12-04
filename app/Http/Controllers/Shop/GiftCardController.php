<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Services\GiftCards\GiftCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GiftCardController extends Controller
{
    /** Account → Gift cards: bought by the customer or sent to them. */
    public function index(Request $request, GiftCardService $giftCards): View
    {
        abort_unless(feature('gift_cards'), 404);

        return view('account.gift-cards', ['cards' => $giftCards->forUser($request->user('web'))]);
    }

    /** E-mail a card the customer bought to someone, with a message. */
    public function send(Request $request, GiftCard $card, GiftCardService $giftCards): RedirectResponse
    {
        abort_unless(feature('gift_cards') && $card->purchaser_id === $request->user('web')->id, 404);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:191'],
            'name' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $giftCards->send($card, $data['email'], $data['name'] ?? null, $data['message'] ?? null, $request->user('web')->name);

        return back()->with('status', __('affiliates.gift.sent', ['email' => $data['email']]));
    }

    /** Balance check (code typed on the gift card page or at checkout). */
    public function balance(Request $request): JsonResponse
    {
        abort_unless(feature('gift_cards'), 404);
        $card = GiftCard::findByCode((string) $request->query('code'));
        $problem = $card ? $card->problem() : 'invalid';

        return response()->json([
            'valid' => $problem === null,
            'message' => $problem ? __('checkout.gift_card.'.$problem) : null,
            'balance' => $problem ? 0 : (float) $card->balance,
            'balance_formatted' => $problem ? null : money($card->balance),
            'expires_at' => $card?->expires_at?->toDateString(),
        ]);
    }
}
