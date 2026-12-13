<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Integrations\Payloads;
use App\Services\Reports\SalesReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * The store's REST API (v1) for n8n, Zapier, Make and scripts. Same JSON shapes as the webhooks (Payloads).
 * Lists are paginated (`page`, `per_page` ≤ 100) and accept `updated_since` (ISO 8601) for polling triggers.
 */
class StoreApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        /** @var ApiToken $token */
        $token = $request->attributes->get('api_token');

        return response()->json(['data' => [
            'store' => t(setting('general.site_name')),
            'url' => url('/'),
            'currency' => 'BDT',
            'key' => ['name' => $token->name, 'prefix' => $token->prefix, 'abilities' => $token->abilities],
        ]]);
    }

    public function orders(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(Order::STATUSES)],
            'email' => ['nullable', 'string', 'max:190'],
            'updated_since' => ['nullable', 'date'],
            'paid' => ['nullable', 'boolean'],
        ]);
        $query = Order::query()->with('items.product:id,slug,type')->latest('id')
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')))
            ->when($request->filled('email'), fn (Builder $q) => $q->where('customer_email', $request->string('email')->lower()))
            ->when($request->boolean('paid'), fn (Builder $q) => $q->paid());

        return $this->page($this->since($query, $request), $request, fn (Order $o) => Payloads::order($o));
    }

    public function order(Order $order): JsonResponse
    {
        return response()->json(['data' => Payloads::order($order)]);
    }

    /** Change an order's status and/or add a note (e.g. from an n8n flow). */
    public function updateOrder(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['processing', 'completed', 'on_hold', 'cancelled'])],
            'note' => ['nullable', 'string', 'max:2000'],
            'note_to_customer' => ['nullable', 'boolean'],
        ]);
        $name = $request->attributes->get('api_token')->name;

        if (filled($data['status'] ?? null) && $data['status'] !== $order->status) {
            $old = $order->status;
            $order->status = $data['status'];
            $order->completed_at = $data['status'] === 'completed' ? ($order->completed_at ?? now()) : $order->completed_at;
            $order->cancelled_at = $data['status'] === 'cancelled' ? now() : $order->cancelled_at;
            $order->save();
            $order->addNote("Status {$old} → {$data['status']} (API: {$name})", system: true);
        }
        if (filled($data['note'] ?? null)) {
            $order->addNote($data['note'], customerVisible: (bool) ($data['note_to_customer'] ?? false));
        }

        return response()->json(['data' => Payloads::order($order->refresh())]);
    }

    public function products(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(Product::STATUSES)], 'type' => ['nullable', 'string'], 'updated_since' => ['nullable', 'date']]);
        $query = Product::query()->latest('id')
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')))
            ->when($request->filled('type'), fn (Builder $q) => $q->where('type', $request->string('type')));

        return $this->page($this->since($query, $request), $request, fn (Product $p) => Payloads::product($p));
    }

    public function product(string $product): JsonResponse
    {
        $model = Product::query()->where(ctype_digit($product) ? 'id' : 'slug', $product)->firstOrFail();

        return response()->json(['data' => Payloads::product($model)]);
    }

    public function customers(Request $request): JsonResponse
    {
        $request->validate(['email' => ['nullable', 'string', 'max:190'], 'updated_since' => ['nullable', 'date']]);
        $query = User::query()->customers()->latest('id')
            ->when($request->filled('email'), fn (Builder $q) => $q->where('email', $request->string('email')->lower()));

        return $this->page($this->since($query, $request), $request, fn (User $u) => Payloads::customer($u));
    }

    public function customer(int $id): JsonResponse
    {
        return response()->json(['data' => Payloads::customer(User::query()->customers()->findOrFail($id), withStats: true)]);
    }

    public function coupons(Request $request): JsonResponse
    {
        return $this->page($this->since(Coupon::query()->latest('id'), $request), $request, fn (Coupon $c) => Payloads::coupon($c));
    }

    /** Create a coupon, e.g. a one-off code for a winback flow. */
    public function storeCoupon(Request $request): JsonResponse
    {
        // Codes are stored lower-case (Coupon model): compare in the same form, on any database.
        if (is_string($request->input('code'))) {
            $request->merge(['code' => strtolower(trim($request->input('code')))]);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', Rule::unique('coupons', 'code')],
            'type' => ['required', Rule::in(['percent', 'fixed'])],
            'amount' => ['required', 'numeric', 'min:0.01', Rule::when($request->input('type') === 'percent', ['max:100'])],
            'description' => ['nullable', 'string', 'max:255'],
            'min_subtotal' => ['nullable', 'numeric', 'min:0'],
            'ends_at' => ['nullable', 'date', 'after:now'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['nullable', 'integer', 'min:1'],
            'first_order_only' => ['nullable', 'boolean'],
        ]);
        $coupon = Coupon::create($data + ['is_active' => true]);

        return response()->json(['data' => Payloads::coupon($coupon)], 201);
    }

    public function tickets(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(Ticket::STATUSES)], 'updated_since' => ['nullable', 'date']]);
        $query = Ticket::query()->latest('id')->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')));

        return $this->page($this->since($query, $request), $request, fn (Ticket $t) => Payloads::ticket($t));
    }

    /** Sales summary for a date range (default: last 30 days). */
    public function sales(Request $request): JsonResponse
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $report = SalesReport::between($request->input('from'), $request->input('to'));

        return response()->json(['data' => [
            'from' => $report->from->toDateString(),
            'to' => $report->to->toDateString(),
            'currency' => 'BDT',
            ...$report->summary(),
        ]]);
    }

    protected function since(Builder $query, Request $request): Builder
    {
        return $query->when($request->filled('updated_since'), fn (Builder $q) => $q->where($q->getModel()->getTable().'.updated_at', '>=', $request->date('updated_since')));
    }

    protected function page(Builder $query, Request $request, callable $map): JsonResponse
    {
        /** @var LengthAwarePaginator $page */
        $page = $query->paginate(min(100, max(1, $request->integer('per_page', 25))))->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map($map)->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ]);
    }
}
