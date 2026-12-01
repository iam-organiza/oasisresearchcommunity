<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Services\RequestStatus;
use App\Http\Controllers\Controller;
use App\Membership\ServiceRequests;
use App\Models\ServiceRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Registrar's service requests (phase 4, P4-3): quote, follow payment,
 * mark done, or decline.
 */
class ServiceRequestController extends Controller
{
    /** @var array<string, list<RequestStatus>> */
    private const TABS = [
        'to_quote' => [RequestStatus::Sent],
        'quoted' => [RequestStatus::Quoted],
        'to_pay' => [RequestStatus::Accepted],
        'in_progress' => [RequestStatus::InProgress],
        'closed' => [RequestStatus::Completed, RequestStatus::Declined, RequestStatus::Withdrawn],
    ];

    /** Requests waiting longer than this are marked, as in the other staff queues. */
    public const STALE_DAYS = 7;

    /** A needed-by date this close is marked. */
    public const DUE_SOON_DAYS = 7;

    public function index(Request $request): Response
    {
        $show = array_key_exists((string) $request->query('show'), self::TABS) ? (string) $request->query('show') : 'to_quote';
        $search = Str::limit(trim((string) $request->query('search', '')), 100, '');
        // "SR-0009", "sr9" or "9" finds request 9.
        $id = preg_match('/^(?:sr-?)?0*(\d+)$/i', $search, $match) === 1 ? (int) $match[1] : null;

        $items = ServiceRequest::query()
            ->whereIn('status', array_map(fn (RequestStatus $status) => $status->value, self::TABS[$show]))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->when($id !== null, fn (Builder $byId) => $byId->orWhereKey($id))
                ->orWhereHas('user', fn (Builder $user) => $user
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhereHas('membership', fn (Builder $membership) => $membership->where('number', 'like', "%{$search}%")))))
            ->with(['user.membership', 'charge.payments'])
            ->orderBy($show === 'closed' ? 'closed_at' : 'created_at', $show === 'closed' ? 'desc' : 'asc')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ServiceRequest $item) => $this->row($item));

        return Inertia::render('admin/service-requests/index', [
            'items' => $items,
            'show' => $show,
            'search' => $search,
            'stale_after' => self::STALE_DAYS,
            'due_soon' => self::DUE_SOON_DAYS,
            'counts' => collect(self::TABS)->map(fn (array $statuses) => ServiceRequest::query()
                ->whereIn('status', array_map(fn (RequestStatus $status) => $status->value, $statuses))->count()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ServiceRequest $item): array
    {
        $paidOn = $item->charge?->payments->whereNull('voided_at')->max('paid_on');
        // How long it has sat at its current step.
        $since = match ($item->status) {
            RequestStatus::Sent => $item->created_at,
            RequestStatus::Quoted => $item->quoted_at,
            RequestStatus::Accepted => $item->accepted_at,
            RequestStatus::InProgress => $paidOn ?? $item->accepted_at,
            default => null,
        };

        return [
            'id' => $item->id,
            'reference' => $item->reference(),
            'service' => $item->service->label(),
            'summary' => Str::limit(Str::squish($item->details), 110),
            'member' => $item->user->name,
            'grade' => $item->user->membership?->grade->label(),
            'number' => $item->user->membership?->number,
            'sent' => $item->created_at->format('j M Y'),
            'needed_by' => $item->needed_by?->format('j M Y'),
            'due_in' => $item->needed_by && $item->status->isOpen() ? (int) today()->diffInDays($item->needed_by, false) : null,
            'status' => $item->status->value,
            'status_label' => $item->status->label(),
            'quote' => $item->quote_amount,
            'balance' => $item->status === RequestStatus::Accepted ? $item->charge?->balance() : null,
            'paid_on' => $paidOn?->format('j M Y'),
            'days' => $since ? self::daysSince($since) : null,
            'closed' => ($item->completed_at ?? $item->closed_at)?->format('j M Y'),
            'note' => match ($item->status) {
                RequestStatus::Completed => $item->completion_note,
                RequestStatus::Declined => $item->decline_reason,
                default => null,
            },
            'url' => route('admin.service-requests.show', $item),
        ];
    }

    private static function daysSince(CarbonInterface $moment): int
    {
        return (int) $moment->copy()->startOfDay()->diffInDays(now()->startOfDay(), absolute: true);
    }

    public function show(ServiceRequest $serviceRequest): Response
    {
        $serviceRequest->load(['user.membership.state', 'charge.payments']);
        $membership = $serviceRequest->user->membership;
        $row = $this->row($serviceRequest);

        return Inertia::render('admin/service-requests/show', [
            'item' => [
                'id' => $serviceRequest->id,
                'reference' => $serviceRequest->reference(),
                'service' => $serviceRequest->service->label(),
                'details' => $serviceRequest->details,
                'needed_by' => $serviceRequest->needed_by?->format('j M Y'),
                'due_in' => $row['due_in'],
                'days' => $row['days'],
                'sent' => $serviceRequest->created_at->format('j M Y, g:i a'),
                'status' => $serviceRequest->status->value,
                'status_label' => $serviceRequest->status->label(),
                'quote_amount' => $serviceRequest->quote_amount,
                'quote_note' => $serviceRequest->quote_note,
                'quoted_on' => $serviceRequest->quoted_at?->format('j M Y'),
                'paid' => $serviceRequest->charge?->paidAmount(),
                'balance' => $serviceRequest->charge?->balance(),
                'completion_note' => $serviceRequest->completion_note,
                'decline_reason' => $serviceRequest->decline_reason,
                'timeline' => $this->timeline($serviceRequest),
                'member' => [
                    'name' => $serviceRequest->user->name,
                    'email' => $serviceRequest->user->email,
                    'grade' => $membership?->grade->label(),
                    'number' => $membership?->number,
                    'chapter' => $membership?->state?->name,
                    'account_url' => route('admin.accounts.show', $serviceRequest->user_id),
                ],
            ],
            'stale_after' => self::STALE_DAYS,
            'due_soon' => self::DUE_SOON_DAYS,
            // The member's other requests, newest first.
            'others' => ServiceRequest::query()->where('user_id', $serviceRequest->user_id)->whereKeyNot($serviceRequest->id)
                ->latest()->limit(5)->get()
                ->map(fn (ServiceRequest $other) => [
                    'id' => $other->id,
                    'reference' => $other->reference(),
                    'service' => $other->service->label(),
                    'status' => $other->status->value,
                    'status_label' => $other->status->label(),
                    'quote' => $other->quote_amount,
                    'sent' => $other->created_at->format('j M Y'),
                    'url' => route('admin.service-requests.show', $other),
                ]),
            // Recent prices for the same service, to keep quotes consistent.
            'recent_quotes' => ServiceRequest::query()->where('service', $serviceRequest->service->value)
                ->whereKeyNot($serviceRequest->id)->whereNotNull('quote_amount')
                ->latest('quoted_at')->limit(5)->get()
                ->map(fn (ServiceRequest $other) => [
                    'id' => $other->id,
                    'reference' => $other->reference(),
                    'summary' => Str::limit(Str::squish($other->details), 70),
                    'quote' => $other->quote_amount,
                    'quoted_on' => $other->quoted_at?->format('j M Y'),
                    'status_label' => $other->status->label(),
                    'url' => route('admin.service-requests.show', $other),
                ]),
        ]);
    }

    /**
     * What has happened so far, oldest first, then the steps still to come.
     *
     * @return list<array{label: string, date: string|null, detail: string|null, done: bool}>
     */
    private function timeline(ServiceRequest $item): array
    {
        $events = [['label' => 'Sent by the member', 'date' => $item->created_at->format('j M Y, g:i a'), 'detail' => null, 'done' => true]];

        if ($item->quoted_at) {
            $events[] = ['label' => 'Quoted '.Number::currency((int) $item->quote_amount, 'NGN', 'en_NG', 0), 'date' => $item->quoted_at->format('j M Y, g:i a'), 'detail' => $item->quote_note, 'done' => true];
        }
        if ($item->accepted_at) {
            $events[] = ['label' => 'Quote accepted', 'date' => $item->accepted_at->format('j M Y, g:i a'), 'detail' => null, 'done' => true];
        }
        foreach ($item->charge?->payments->whereNull('voided_at') ?? [] as $payment) {
            $events[] = ['label' => 'Paid '.Number::currency($payment->amount, 'NGN', 'en_NG', 0), 'date' => $payment->paid_on->format('j M Y'), 'detail' => $payment->method->label(), 'done' => true];
        }

        $closing = match ($item->status) {
            RequestStatus::Completed => ['label' => 'Completed', 'detail' => $item->completion_note],
            RequestStatus::Declined => ['label' => 'Declined', 'detail' => $item->decline_reason],
            RequestStatus::Withdrawn => ['label' => 'Withdrawn by the member', 'detail' => null],
            default => null,
        };
        if ($closing) {
            return [...$events, [...$closing, 'date' => $item->closed_at?->format('j M Y, g:i a'), 'done' => true]];
        }

        // The steps still to come.
        $next = match ($item->status) {
            RequestStatus::Sent => ['Quote', 'Payment', 'Done'],
            RequestStatus::Quoted => ['Member answers the quote', 'Payment', 'Done'],
            RequestStatus::Accepted => ['Payment', 'Done'],
            default => ['Done'],
        };

        return [...$events, ...array_map(fn (string $label) => ['label' => $label, 'date' => null, 'detail' => null, 'done' => false], $next)];
    }

    public function quote(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate([
            'quote_amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'quote_note' => ['required', 'string', 'max:3000'],
        ], [
            'quote_amount.required' => 'Give the price in naira, at the member rate.',
            'quote_note.required' => 'Say what the price covers and how long it takes. We email this to the member.',
        ]);

        ServiceRequests::quote($serviceRequest, (int) $data['quote_amount'], $data['quote_note'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quote sent. We emailed the member.']);

        return to_route('admin.service-requests.show', $serviceRequest);
    }

    public function decline(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $reason = $request->validate(
            ['decline_reason' => ['required', 'string', 'max:1000']],
            ['decline_reason.required' => 'Say why. We email this to the member.'],
        )['decline_reason'];

        ServiceRequests::decline($serviceRequest, $reason, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Declined. We emailed the member your reason.']);

        return to_route('admin.service-requests.show', $serviceRequest);
    }

    public function complete(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $note = $request->validate(
            ['completion_note' => ['required', 'string', 'max:3000']],
            ['completion_note.required' => 'Say what was delivered and where to find it. We email this to the member.'],
        )['completion_note'];

        ServiceRequests::complete($serviceRequest, $note);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marked completed. We emailed the member.']);

        return to_route('admin.service-requests.show', $serviceRequest);
    }
}
