<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Services\RequestStatus;
use App\Http\Controllers\Controller;
use App\Membership\ServiceRequests;
use App\Models\ServiceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function index(Request $request): Response
    {
        $show = array_key_exists((string) $request->query('show'), self::TABS) ? (string) $request->query('show') : 'to_quote';

        $items = ServiceRequest::query()
            ->whereIn('status', array_map(fn (RequestStatus $status) => $status->value, self::TABS[$show]))
            ->with('user.membership')
            ->orderBy('created_at', $show === 'closed' ? 'desc' : 'asc')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ServiceRequest $item) => [
                'id' => $item->id,
                'reference' => $item->reference(),
                'service' => $item->service->label(),
                'member' => $item->user->name,
                'number' => $item->user->membership?->number,
                'sent' => $item->created_at->format('j M Y'),
                'needed_by' => $item->needed_by?->format('j M Y'),
                'status_label' => $item->status->label(),
                'quote' => $item->quote_amount,
                'url' => route('admin.service-requests.show', $item),
            ]);

        return Inertia::render('admin/service-requests/index', [
            'items' => $items,
            'show' => $show,
            'counts' => collect(self::TABS)->map(fn (array $statuses) => ServiceRequest::query()
                ->whereIn('status', array_map(fn (RequestStatus $status) => $status->value, $statuses))->count()),
        ]);
    }

    public function show(ServiceRequest $serviceRequest): Response
    {
        $serviceRequest->load(['user.membership.state', 'charge.payments']);
        $membership = $serviceRequest->user->membership;

        return Inertia::render('admin/service-requests/show', [
            'item' => [
                'id' => $serviceRequest->id,
                'reference' => $serviceRequest->reference(),
                'service' => $serviceRequest->service->label(),
                'details' => $serviceRequest->details,
                'needed_by' => $serviceRequest->needed_by?->format('j M Y'),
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
                'member' => [
                    'name' => $serviceRequest->user->name,
                    'email' => $serviceRequest->user->email,
                    'grade' => $membership?->grade->label(),
                    'number' => $membership?->number,
                    'chapter' => $membership?->state?->name,
                    'account_url' => route('admin.accounts.show', $serviceRequest->user_id),
                ],
            ],
        ]);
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
