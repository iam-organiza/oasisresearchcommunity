<?php

namespace Tests\Feature\Membership;

use App\Enums\Account\ChargeKind;
use App\Enums\Membership\Grade;
use App\Enums\UserRole;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\UpgradeRequest;
use App\Models\User;
use App\Notifications\Account\UpgradeOffered;
use App\Notifications\Membership\UpgradeRequestDeclined;
use App\Notifications\Membership\UpgradeRequestWaiting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Members asking to move up a grade (phase 2, P2-4).
 */
class UpgradeRequestTest extends TestCase
{
    use RefreshDatabase;

    private int $numbers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function member(Grade $grade = Grade::Graduate, array $overrides = []): Membership
    {
        return Membership::query()->create($overrides + [
            'user_id' => User::factory()->create(['first_name' => 'Ada', 'last_name' => 'Obi'])->id,
            'grade' => $grade, 'joined_on' => now()->subMonths(18)->toDateString(),
            'number' => sprintf('OASIS/GRD/2026/%04d', ++$this->numbers), 'activated_at' => now(),
        ]);
    }

    private function registrar(): User
    {
        $user = User::factory()->create(['first_name' => 'Reg']);
        $user->forceFill(['role' => UserRole::Registrar])->save();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function ask(string $grade = 'member', array $files = []): array
    {
        return ['grade' => $grade, 'reason' => 'I finished my MSc in 2026 and have published two papers since joining as a Graduate.', 'files' => $files];
    }

    public function test_a_member_sees_the_grades_above_theirs_with_todays_price(): void
    {
        $member = $this->member();

        $this->actingAs($member->user)->get(route('membership.upgrade'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('membership/upgrade')
                ->where('grade', 'Graduate Member')
                ->where('years_on_grade', 1)
                ->where('blocked', null)
                ->has('grades', 2)
                ->where('grades.0.value', 'member')
                ->where('grades.1.value', 'fellow')
                // One to two years on the grade: the new induction fee less 20%.
                ->where('grades.0.price.amount', 120000)
                // Fellow's criteria come grouped; Member's as one untitled group.
                ->where('grades.1.checklist.0.heading', 'One of these')
                ->where('grades.1.checklist.1.heading', 'And')
                ->where('grades.0.checklist.0.heading', null)
                ->where('ladder', fn ($ladder) => collect($ladder)->pluck('value')->all() === ['student', 'graduate', 'member', 'fellow'])
                ->where('grade_key', 'graduate')
                ->where('record', ['publications' => 0, 'cpd_hours' => 0, 'cpd_hours_this_year' => 0])
                ->where('fee_rules', fn ($rules) => collect($rules)->where('current', true)->pluck('label')->all() === ['One year']));
    }

    public function test_asking_sends_it_to_the_registrar_with_the_files(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $this->actingAs($member->user);

        $this->post(route('membership.upgrade.store'), $this->ask(files: [
            UploadedFile::fake()->create('msc-certificate.pdf', 200, 'application/pdf'),
            UploadedFile::fake()->image('letter.jpg'),
        ]))->assertSessionHasNoErrors();

        $request = UpgradeRequest::query()->sole();
        $this->assertSame(Grade::Member, $request->requested_grade);
        $this->assertSame(Grade::Graduate, $request->current_grade);
        $this->assertCount(2, $request->documents);
        Storage::disk('local')->assertExists($request->documents[0]->path);
        Notification::assertSentTo($registrar, UpgradeRequestWaiting::class);

        // One at a time.
        $this->post(route('membership.upgrade.store'), $this->ask('fellow'))
            ->assertSessionHasErrors(['grade' => 'Your request is waiting for the Registrar.']);
        $this->get(route('membership.upgrade'))->assertInertia(fn (Assert $page) => $page
            ->where('blocked', 'Your request is waiting for the Registrar.')
            ->where('requests.0.status', 'pending')
            // What moving up would cost if approved today.
            ->where('requests.0.fee', 120000)
            ->has('requests.0.documents', 2));
    }

    public function test_bad_requests_are_refused(): void
    {
        $this->actingAs($this->member(Grade::Member)->user);

        $this->post(route('membership.upgrade.store'), $this->ask('graduate'))->assertSessionHasErrors(['grade' => 'Choose a grade above your current one.']);
        $this->post(route('membership.upgrade.store'), ['grade' => 'fellow', 'reason' => 'Please.'])->assertSessionHasErrors('reason');
        $this->post(route('membership.upgrade.store'), $this->ask('fellow', [UploadedFile::fake()->create('notes.docx', 10)]))->assertSessionHasErrors('files.0');
        $this->assertSame(0, UpgradeRequest::query()->count());
    }

    public function test_who_cannot_ask(): void
    {
        $fellow = $this->member(Grade::Fellow);
        $this->actingAs($fellow->user)->get(route('membership.upgrade'))->assertInertia(fn (Assert $page) => $page->where('blocked', 'You are already a Fellow, the highest grade.'));

        $lapsed = $this->member(overrides: ['lapsed_at' => now()]);
        $this->actingAs($lapsed->user)->post(route('membership.upgrade.store'), $this->ask())
            ->assertSessionHasErrors(['grade' => 'You can ask to move up while you are a current member.']);

        $this->assertLocked($this->actingAs(User::factory()->create())->get(route('membership.upgrade')), 'upgrade', 'Apply to join');
    }

    public function test_approving_offers_the_upgrade_at_the_usual_price(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask());
        $request = UpgradeRequest::query()->sole();

        $this->actingAs($registrar)->get(route('admin.upgrade-requests.show', $request))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/upgrade-requests/show')
                ->where('request.requested', 'member')
                ->where('request.days', 0)
                ->where('request.skips', false)
                ->where('request.joined', $member->joined_on->format('j F Y'))
                // The criteria of the grade asked for, to judge against.
                ->where('request.criteria.0.lines', Grade::Member->criteria())
                ->where('earlier', [])
                ->has('options', 2));

        $this->post(route('admin.upgrade-requests.decide', $request), ['decision' => 'approve', 'grade' => 'member', 'note' => 'Well done on the MSc.'])
            ->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame(Grade::Member, $request->approved_grade);
        $charge = Charge::query()->findOrFail($request->charge_id);
        $this->assertSame(ChargeKind::Upgrade, $charge->kind);
        $this->assertSame(120000, $charge->amount);
        Notification::assertSentTo($member->user, UpgradeOffered::class, fn (UpgradeOffered $mail) => $mail->requested);

        // A second decision does nothing.
        $this->post(route('admin.upgrade-requests.decide', $request), ['decision' => 'decline', 'note' => 'No.'])
            ->assertSessionHasErrors(['decision' => 'This request has already been dealt with.']);

        // While the upgrade is unpaid they cannot ask again. (Adding a charge re-reads the induction fee,
        // which this test leaves out, so the active date goes back first.)
        // Reload first: restoring the same second would not count as a change and would not be saved.
        $member->refresh()->forceFill(['activated_at' => now()])->save();
        $this->actingAs($member->user)->get(route('membership.upgrade'))
            ->assertInertia(fn (Assert $page) => $page->where('blocked', 'An upgrade is already waiting to be paid on your fees and payments page.'));
    }

    public function test_declining_needs_a_reason_which_the_member_sees(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask('fellow'));
        $request = UpgradeRequest::query()->sole();

        $this->actingAs($registrar)->post(route('admin.upgrade-requests.decide', $request), ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->post(route('admin.upgrade-requests.decide', $request), ['decision' => 'decline', 'note' => 'Fellow needs evidence of leading research. Try Member first.'])
            ->assertSessionHasNoErrors();

        $this->assertSame('declined', $request->refresh()->status);
        Notification::assertSentTo($member->user, UpgradeRequestDeclined::class);
        $this->assertSame(0, Charge::query()->where('kind', ChargeKind::Upgrade->value)->count());

        $this->actingAs($member->user)->get(route('membership.upgrade'))->assertInertia(fn (Assert $page) => $page
            ->where('blocked', null)
            ->where('requests.0.status', 'declined')
            ->where('requests.0.note', 'Fellow needs evidence of leading research. Try Member first.'));
    }

    public function test_withdrawing_deletes_the_files(): void
    {
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask(files: [UploadedFile::fake()->create('cert.pdf', 50, 'application/pdf')]));
        $request = UpgradeRequest::query()->sole();
        $path = $request->documents[0]->path;

        $this->delete(route('membership.upgrade.destroy', $request))->assertSessionHasNoErrors();

        $this->assertSame('withdrawn', $request->refresh()->status);
        Storage::disk('local')->assertMissing($path);

        // Someone else's request is not theirs to withdraw.
        $other = $this->member();
        $this->actingAs($other->user)->post(route('membership.upgrade.store'), $this->ask());
        $this->actingAs($member->user)->delete(route('membership.upgrade.destroy', UpgradeRequest::query()->latest('id')->first()))->assertNotFound();
    }

    public function test_files_are_for_their_member_and_membership_staff_only(): void
    {
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask(files: [UploadedFile::fake()->create('cert.pdf', 50, 'application/pdf')]));
        $document = UpgradeRequest::query()->sole()->documents[0];

        $this->get(route('membership.upgrade.documents.show', $document))->assertOk()->assertDownload('cert.pdf');
        $this->actingAs($this->registrar())->get(route('membership.upgrade.documents.show', $document))->assertOk();
        $this->actingAs($this->member()->user)->get(route('membership.upgrade.documents.show', $document))->assertNotFound();
    }

    public function test_only_membership_staff_see_the_queue_and_the_waiting_count(): void
    {
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask());

        $this->get(route('admin.upgrade-requests.index'))->assertForbidden();
        $this->actingAs($this->registrar())->get(route('admin.upgrade-requests.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('counts.waiting', 1)
                ->where('requests.data.0.name', 'Ada Obi')
                ->where('requests.data.0.number', $member->number)
                ->where('requests.data.0.skips', false)
                ->where('requests.data.0.files', 0)
                ->where('requests.data.0.publications', 0)
                ->where('requests.data.0.cpd_hours', 0)
                ->where('requests.data.0.days', 0)
                ->where('pendingUpgrades', 1));
    }

    public function test_the_queue_searches_and_marks_grade_skips_and_who_decided(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask('fellow'));
        $this->travel(9)->days();

        $this->actingAs($registrar);
        $this->get(route('admin.upgrade-requests.index', ['search' => 'obi']))->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 1)
            ->where('requests.data.0.skips', true)
            ->where('requests.data.0.days', 9)
            ->where('stale_after', 7));
        $this->get(route('admin.upgrade-requests.index', ['search' => substr((string) $member->number, -4)]))->assertInertia(fn (Assert $page) => $page->has('requests.data', 1));
        $this->get(route('admin.upgrade-requests.index', ['search' => 'nobody']))->assertInertia(fn (Assert $page) => $page->has('requests.data', 0)->where('search', 'nobody'));

        $request = UpgradeRequest::query()->sole();
        $this->post(route('admin.upgrade-requests.decide', $request), ['decision' => 'decline', 'note' => 'Fellow needs evidence of leading research.'])->assertSessionHasNoErrors();
        $this->get(route('admin.upgrade-requests.index', ['show' => 'done']))->assertInertia(fn (Assert $page) => $page
            ->where('requests.data.0.status', 'declined')
            ->where('requests.data.0.decider', $registrar->name)
            ->where('requests.data.0.fee', null));

        // A second request lists the first as an earlier one, with the reason.
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask());
        $second = UpgradeRequest::query()->latest('id')->first();
        $this->actingAs($registrar)->get(route('admin.upgrade-requests.show', $second))->assertInertia(fn (Assert $page) => $page
            ->has('earlier', 1)
            ->where('earlier.0.status', 'declined')
            ->where('earlier.0.note', 'Fellow needs evidence of leading research.'));
    }

    public function test_evidence_of_declined_requests_is_deleted_after_six_months(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.upgrade.store'), $this->ask(files: [UploadedFile::fake()->create('cert.pdf', 50, 'application/pdf')]));
        $request = UpgradeRequest::query()->sole();
        $path = $request->documents[0]->path;
        $this->actingAs($registrar)->post(route('admin.upgrade-requests.decide', $request), ['decision' => 'decline', 'note' => 'Not yet.']);

        Artisan::call('membership:prune-documents');
        Storage::disk('local')->assertExists($path);

        Date::setTestNow(now()->addMonths(6)->addDay());
        Artisan::call('membership:prune-documents');
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, $request->documents()->count());
    }
}
