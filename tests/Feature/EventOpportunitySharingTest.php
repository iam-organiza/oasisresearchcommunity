<?php

namespace Tests\Feature;

use App\Enums\Events\EventStatus;
use App\Enums\Opportunities\OpportunityStatus;
use App\Models\Event;
use App\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventOpportunitySharingTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_upcoming_event_has_share_links_and_event_data_without_the_meeting_link(): void
    {
        $event = $this->event('Data cleaning webinar', '+10 days', ['format' => 'hybrid', 'venue' => 'Unity Hall', 'access' => 'open', 'member_price' => 2000, 'public_price' => 5000]);
        $page = route('events.show', $event->slug);

        $html = $this->get($page)->assertOk()
            ->assertSee('Share this event')
            ->assertSee('https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($page), false)
            ->getContent();

        $data = $this->eventData($html);
        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('Event', $data['@type']);
        $this->assertSame('Data cleaning webinar', $data['name']);
        $this->assertSame($event->starts_at->toIso8601String(), $data['startDate']);
        $this->assertSame('https://schema.org/EventScheduled', $data['eventStatus']);
        $this->assertSame('https://schema.org/MixedEventAttendanceMode', $data['eventAttendanceMode']);
        $this->assertSame('Unity Hall', $data['location'][0]['name']);
        $this->assertSame(['@type' => 'VirtualLocation', 'url' => $page], $data['location'][1]);
        $this->assertSame([2000, 5000], array_column($data['offers'], 'price'));
        $this->assertSame('NGN', $data['offers'][0]['priceCurrency']);
        $this->assertStringNotContainsString('meet.example.test', $html);
    }

    public function test_a_cancelled_event_says_so_and_a_past_event_has_no_share_or_data(): void
    {
        $cancelled = $this->event('Cancelled workshop', '+5 days', [], EventStatus::Cancelled);
        $html = $this->get(route('events.show', $cancelled->slug))->assertOk()->assertDontSee('Share this event')->getContent();
        $this->assertSame('https://schema.org/EventCancelled', $this->eventData($html)['eventStatus']);

        $past = $this->event('Old webinar', '-10 days');
        $this->get(route('events.show', $past->slug))->assertOk()
            ->assertDontSee('Share this event')
            ->assertDontSee('application/ld+json', false);
    }

    public function test_an_open_opportunity_can_be_shared_and_a_closed_one_cannot(): void
    {
        $open = $this->opportunity('Doctoral fellowship', '+20 days');
        $this->get(route('opportunities.show', $open->slug))->assertOk()
            ->assertSee('Share this scholarship')
            ->assertSee('https://wa.me/?text='.rawurlencode('Doctoral fellowship').'%20'.rawurlencode(route('opportunities.show', $open->slug)), false);

        $closed = $this->opportunity('Old grant', '-3 days');
        $this->get(route('opportunities.show', $closed->slug))->assertOk()->assertDontSee('Share this');
    }

    /** @return array<string, mixed> */
    private function eventData(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">\s*(.*?)\s*</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $attributes */
    private function event(string $title, string $when, array $attributes = [], EventStatus $status = EventStatus::Published): Event
    {
        $starts = CarbonImmutable::parse($when)->setTime(14, 0);
        $event = new Event([
            'title' => $title, 'kind' => 'webinar', 'format' => 'online', 'access' => 'members',
            'summary' => 'A test event.', 'starts_at' => $starts, 'ends_at' => $starts->addHours(2),
            'member_price' => 0, 'cpd_hours' => 2, 'online_link' => 'https://meet.example.test/room',
            ...$attributes,
        ]);
        $event->forceFill(['slug' => Event::uniqueSlug($title, $starts), 'status' => $status, 'published_at' => now()])->save();

        return $event;
    }

    private function opportunity(string $title, string $closes): Opportunity
    {
        $item = new Opportunity([
            'title' => $title, 'kind' => 'scholarship', 'organisation' => 'University of Ibadan', 'location' => 'Ibadan',
            'summary' => 'Three years of funding.', 'description' => 'Covers fees and a stipend.',
            'apply_url' => 'https://apply.example.test/fellowship', 'apply_note' => '',
            'closes_on' => CarbonImmutable::parse($closes)->toDateString(),
        ]);
        $item->forceFill(['slug' => Opportunity::uniqueSlug($title), 'status' => OpportunityStatus::Published, 'published_at' => now()])->save();

        return $item;
    }
}
