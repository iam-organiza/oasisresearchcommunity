<?php

namespace App\Console\Commands;

use App\Enums\Events\EventStatus;
use App\Enums\Events\RegistrationStatus;
use App\Membership\MembershipMail;
use App\Models\EventRegistration;
use App\Notifications\Events\EventReminder;
use Illuminate\Console\Command;

/**
 * The day-before reminder (phase 3, P3-2): everyone with a confirmed place
 * at a published event that starts tomorrow, Lagos time, once each.
 */
class SendEventReminders extends Command
{
    protected $signature = 'events:remind';

    protected $description = 'Remind people with a confirmed place about events starting tomorrow';

    public function handle(): int
    {
        $tomorrow = now()->addDay();

        $registrations = EventRegistration::query()
            ->where('status', RegistrationStatus::Confirmed->value)
            ->whereNull('reminded_at')
            ->whereHas('event', fn ($query) => $query
                ->where('status', EventStatus::Published->value)
                ->whereBetween('starts_at', [$tomorrow->startOfDay(), $tomorrow->endOfDay()]))
            ->with(['event', 'user'])
            ->get();

        foreach ($registrations as $registration) {
            MembershipMail::send($registration->user, new EventReminder($registration));
            $registration->forceFill(['reminded_at' => now()])->save();
        }

        $this->line("Reminded {$registrations->count()}.");

        return self::SUCCESS;
    }
}
