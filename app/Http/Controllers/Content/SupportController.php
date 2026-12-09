<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\Security\Captcha;
use App\Services\Support\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Contact support: new ticket form, the conversation, replies, the customer's ticket list. */
class SupportController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('web');

        return view('account.tickets', [
            'tickets' => Ticket::query()->where(fn ($q) => $q->where('user_id', $user->id)
                ->when($user->hasVerifiedEmail(), fn ($q) => $q->orWhere('email', mb_strtolower($user->email))))
                ->latest('last_reply_at')->paginate(15),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user('web');

        return view('support.create', [
            'categories' => collect(Ticket::CATEGORIES)->mapWithKeys(fn ($c) => [$c => __('content.support.categories.'.$c)])->all(),
            'orders' => $user ? Order::query()->where('user_id', $user->id)->latest()->limit(20)->get(['id', 'number', 'total', 'created_at']) : collect(),
            'prefill' => $request->only(['category', 'order', 'product']),
            'allowGuests' => (bool) setting('support.allow_guests', true),
        ]);
    }

    public function store(Request $request, TicketService $tickets): RedirectResponse
    {
        $user = $request->user('web');
        abort_if(! $user && ! setting('support.allow_guests', true), 403);
        $data = $request->validate([
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:120'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:191'],
            'subject' => ['required', 'string', 'min:4', 'max:190'],
            'category' => ['required', Rule::in(Ticket::CATEGORIES)],
            'order_number' => ['nullable', 'string', 'max:40'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'message' => ['required', 'string', 'min:10', 'max:10000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => TicketService::ATTACHMENT_RULES,
            'website' => ['prohibited'], // honeypot
        ]);
        Captcha::verify($request, 'support');
        $ticket = $tickets->open($data, $user, $request->file('attachments', []));

        return redirect()->to($user ? route('support.show', $ticket) : $ticket->privateUrl())
            ->with('status', __('content.support.created', ['number' => $ticket->number]));
    }

    public function show(Request $request, Ticket $ticket): View
    {
        $this->authorizeTicket($request, $ticket);

        return view('support.show', [
            'ticket' => $ticket->load('order:id,number', 'product:id,name,slug'),
            'messages' => $ticket->publicMessages()->with('user:id,name')->get(),
            'token' => $request->query('token'),
        ]);
    }

    public function reply(Request $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);
        $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:10000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => TicketService::ATTACHMENT_RULES,
        ]);
        $tickets->customerReply($ticket, $request->input('message'), $request->user('web'), $request->file('attachments', []));

        return back()->with('status', __('content.support.reply_sent'));
    }

    public function attachment(Request $request, Ticket $ticket, TicketMessage $message, int $index): StreamedResponse
    {
        $this->authorizeTicket($request, $ticket);
        abort_unless($message->ticket_id === $ticket->id && $message->author !== 'note', 404);
        $file = TicketService::attachmentPath($message, $index);
        abort_unless($file, 404);

        return Storage::disk(TicketService::DISK)->download($file['path'], $file['name']);
    }

    protected function authorizeTicket(Request $request, Ticket $ticket): void
    {
        $token = $request->query('token', $request->input('token'));
        abort_unless($ticket->canBeSeenBy($request->user('web'), is_string($token) ? $token : null), 404);
    }
}
