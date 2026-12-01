<?php

namespace App\Http\Controllers\Membership;

use App\Enums\Services\RequestStatus;
use App\Enums\Services\Service;
use App\Http\Controllers\Controller;
use App\Membership\ServiceRequests;
use App\Models\ServiceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's service requests (phase 4, P4-3): ask, accept or decline the
 * quote, and follow the work.
 */
class ServiceRequestController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if (! ServiceRequests::canRequest($request->user())) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Service requests at member rates are for current members.']);

            return to_route('membership.show');
        }

        return Inertia::render('membership/services', [
            'services' => Service::options(),
            'today' => today()->toDateString(),
            'requests' => ServiceRequest::query()->where('user_id', $request->user()->id)->with('charge.payments')->latest()->get()
                ->map(fn (ServiceRequest $item) => [
                    'id' => $item->id,
                    'reference' => $item->reference(),
                    'service' => $item->service->label(),
                    'details' => $item->details,
                    'needed_by' => $item->needed_by?->format('j M Y'),
                    'sent' => $item->created_at->format('j M Y'),
                    'status' => $item->status->value,
                    'status_label' => $item->status->label(),
                    'quote_amount' => $item->quote_amount,
                    'quote_note' => $item->quote_note,
                    'completion_note' => $item->status === RequestStatus::Completed ? $item->completion_note : null,
                    'decline_reason' => $item->status === RequestStatus::Declined ? $item->decline_reason : null,
                    'to_pay' => $item->status === RequestStatus::Accepted ? $item->charge?->balance() : null,
                    // When each step happened, for the tracker.
                    'quoted' => $item->quoted_at?->format('j M'),
                    'accepted' => $item->accepted_at?->format('j M'),
                    'paid' => $item->charge?->payments->whereNull('voided_at')->max('paid_on')?->format('j M'),
                    'done' => ($item->completed_at ?? $item->closed_at)?->format('j M Y'),
                ]),
            'account_url' => route('membership.account'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service' => ['required', Rule::enum(Service::class)],
            'details' => ['required', 'string', 'min:30', 'max:4000'],
            'needed_by' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], [
            'service.required' => 'Choose a service.',
            'details.required' => 'Say what you need.',
            'details.min' => 'Tell us a little more, so we can price it: at least a couple of sentences.',
            'needed_by.after' => 'Choose a date after today, or leave it empty.',
        ]);

        ServiceRequests::request($request->user(), [
            'service' => $data['service'],
            'details' => $data['details'],
            'needed_by' => $data['needed_by'] ?? null,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent. The Registrar will email you a quote.']);

        return to_route('membership.services.index');
    }

    public function accept(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $this->own($request, $serviceRequest);
        ServiceRequests::accept($serviceRequest);

        if ($serviceRequest->refresh()->status === RequestStatus::InProgress) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Accepted. We have started on it.']);

            return to_route('membership.services.index');
        }

        return to_route('membership.account')->with('payment_notice', [
            'tone' => 'info',
            'message' => "Quote accepted for {$serviceRequest->service->label()} ({$serviceRequest->reference()}). Pay the fee below, online or by bank transfer, and we will start.",
        ]);
    }

    public function withdraw(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $this->own($request, $serviceRequest);
        ServiceRequests::withdraw($serviceRequest);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Withdrawn. Nothing is owed for it.']);

        return to_route('membership.services.index');
    }

    private function own(Request $request, ServiceRequest $serviceRequest): void
    {
        abort_unless($serviceRequest->user_id === $request->user()->id, 404);
    }
}
