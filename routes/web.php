<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\NewsletterController;
use App\Http\Controllers\Account\OnlinePaymentController;
use App\Http\Controllers\Account\ReceiptController;
use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\ApplicationReviewController;
use App\Http\Controllers\Admin\ChapterController;
use App\Http\Controllers\Admin\CommentController;
use App\Http\Controllers\Admin\CommunityReportController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\EventRegistrationController as AdminEventRegistrationController;
use App\Http\Controllers\Admin\Exam\PrepMaterialController;
use App\Http\Controllers\Admin\Exam\QuestionController;
use App\Http\Controllers\Admin\FeaturedMemberController;
use App\Http\Controllers\Admin\FeeController;
use App\Http\Controllers\Admin\InductionPackController;
use App\Http\Controllers\Admin\MemberPostController as AdminMemberPostController;
use App\Http\Controllers\Admin\MemberRegisterController;
use App\Http\Controllers\Admin\OpportunityController as AdminOpportunityController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\RegistrarController;
use App\Http\Controllers\Admin\ServiceRequestController as AdminServiceRequestController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\UpgradeRequestController as AdminUpgradeRequestController;
use App\Http\Controllers\Admin\Website\HistoryController as WebsiteHistoryController;
use App\Http\Controllers\Admin\Website\SectionController as WebsiteSectionController;
use App\Http\Controllers\Membership\ApplicationController;
use App\Http\Controllers\Membership\ApplicationDocumentController;
use App\Http\Controllers\Membership\CertificateController;
use App\Http\Controllers\Membership\CommunityController;
use App\Http\Controllers\Membership\CpdController;
use App\Http\Controllers\Membership\DirectoryController;
use App\Http\Controllers\Membership\EventController as MyEventsController;
use App\Http\Controllers\Membership\ExamController;
use App\Http\Controllers\Membership\InductionController;
use App\Http\Controllers\Membership\MemberPostController;
use App\Http\Controllers\Membership\MembershipController;
use App\Http\Controllers\Membership\OpportunitySuggestionController;
use App\Http\Controllers\Membership\RefereeController;
use App\Http\Controllers\Membership\ResearchProfileController;
use App\Http\Controllers\Membership\ResearchProfileCvController;
use App\Http\Controllers\Membership\ServiceRequestController;
use App\Http\Controllers\Membership\StudyMaterialsController;
use App\Http\Controllers\Membership\UpgradeRequestController;
use App\Http\Controllers\Site\ChapterController as SiteChapterController;
use App\Http\Controllers\Site\EventCertificateController;
use App\Http\Controllers\Site\EventController as SiteEventController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\KnowledgeBaseController;
use App\Http\Controllers\Site\LegalPageController;
use App\Http\Controllers\Site\OpportunityController as SiteOpportunityController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\VerifyMemberController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', HomeController::class)->name('home');
Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');

Route::get('knowledge-base', [KnowledgeBaseController::class, 'hub'])->name('knowledge-base');
Route::get('events', [SiteEventController::class, 'index'])->name('events.index');
// Before events/{slug}, which would otherwise take "certificates" as an event.
Route::get('events/certificates', [EventCertificateController::class, 'form'])->middleware('throttle:60,1')->name('events.certificates.form');
Route::get('events/{slug}', [SiteEventController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('events.show');
Route::get('events/{slug}/calendar.ics', [SiteEventController::class, 'calendar'])->where('slug', '[a-z0-9-]+')->name('events.calendar');
// The opportunities board (phase 4, P4-1).
Route::get('opportunities', [SiteOpportunityController::class, 'index'])->name('opportunities.index');
Route::get('opportunities/{slug}', [SiteOpportunityController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('opportunities.show');
Route::get('opportunities/{slug}/deadline.ics', [SiteOpportunityController::class, 'calendar'])->where('slug', '[a-z0-9-]+')->name('opportunities.calendar');
Route::get('opportunities/{slug}/sign-in', [SiteOpportunityController::class, 'signIn'])->where('slug', '[a-z0-9-]+')->middleware(['auth', 'verified'])->name('opportunities.sign-in');
// Chapter pages (phase 3, P3-4).
Route::get('chapters', [SiteChapterController::class, 'index'])->name('chapters.index');
Route::get('chapters/{slug}', [SiteChapterController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('chapters.show');
// The public check for an attendance certificate, from its QR code (phase 3, P3-3).
Route::get('events/certificates/{code}', [EventCertificateController::class, 'check'])->where('code', '[A-Za-z0-9]{10}')->middleware('throttle:60,1')->name('events.certificates.check');
// Registering needs an account (phase 3, P3-2); the GET carries signed-out visitors through sign-in.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('events/{slug}/register', [SiteEventController::class, 'startRegistration'])->where('slug', '[a-z0-9-]+')->name('events.register.start');
    Route::post('events/{slug}/register', [SiteEventController::class, 'register'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('events.register');
});
Route::get('posts', [KnowledgeBaseController::class, 'index'])->name('posts.index');
Route::get('knowledge-base/{slug}', [KnowledgeBaseController::class, 'show'])->name('posts.show');
Route::post('knowledge-base/{slug}/comments', [KnowledgeBaseController::class, 'storeComment'])
    ->middleware('throttle:comments')
    ->name('posts.comments.store');
// Their text is edited on Website → Legal pages; the partials are the built-in text.
Route::get('terms-conditions', [LegalPageController::class, 'terms'])->name('terms');
Route::get('privacy-policy', [LegalPageController::class, 'privacy'])->name('privacy');

// Verify a member: the certificate's QR opens /verify/{code}; typing a number needs the surname too.
Route::get('verify', [VerifyMemberController::class, 'form'])->name('verify');
Route::post('verify', [VerifyMemberController::class, 'lookup'])->middleware('throttle:10,1')->name('verify.lookup');
Route::get('verify/{code}', [VerifyMemberController::class, 'show'])->where('code', '[a-z0-9]{20,40}')->middleware('throttle:60,1')->name('verify.show');

// Addresses used by the first site.
Route::get('post', [KnowledgeBaseController::class, 'legacy']);
Route::permanentRedirect('blog', '/knowledge-base');
Route::permanentRedirect('welcome', '/');
Route::permanentRedirect('signin', '/login');
Route::permanentRedirect('signup', '/register');

// Where people land after logging in, as on the first site: staff go to
// their tools, members back to the site. The site is not a React page, so
// members are sent there as a full page visit; a plain redirect would make
// the React pages (log in, confirm password) show it in a pop-up.
// Each staff role lands on the first area in its sidebar: admins and the
// registrar on the membership overview, editors on the posts.
Route::get('admin', fn (Request $request) => match (true) {
    // Not confirmed yet: straight to "Check your email", whoever they are.
    ! $request->user()->hasVerifiedEmail() => to_route('verification.notice'),
    $request->user()->role->canManageMembers() => to_route('admin.registrar'),
    $request->user()->role->canManageContent() => to_route('admin.posts.index'),
    // Straight after verifying their email, members choose: apply for membership or carry on reading.
    $request->has('verified') => to_route('membership.show'),
    default => Inertia::location(route('home')),
})
    ->middleware('auth')
    ->name('admin');

Route::middleware(['auth', 'verified', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    // The public site's content. Each section checks who may change it (contact details: admins only).
    Route::get('website/history', [WebsiteHistoryController::class, 'index'])->middleware('can:manage-content')->name('website.history');
    Route::post('website/history/{revision}/restore', [WebsiteHistoryController::class, 'restore'])->name('website.history.restore');
    Route::post('website/{section}/restore-original', [WebsiteHistoryController::class, 'restoreOriginal'])->name('website.restore-original');
    Route::get('website/{page}', [WebsiteSectionController::class, 'edit'])->name('website.edit');
    Route::put('website/{section}', [WebsiteSectionController::class, 'update'])->name('website.update');

    Route::middleware('can:manage-content')->group(function () {
        Route::resource('posts', PostController::class)->except('show');
        Route::post('uploads/image', [PostController::class, 'uploadImage'])->name('uploads.image');
        Route::post('categories', [PostController::class, 'storeCategory'])->name('categories.store');

        Route::resource('featured-members', FeaturedMemberController::class)->except('show');
        Route::patch('featured-members/{featured_member}/move', [FeaturedMemberController::class, 'move'])->name('featured-members.move');
        Route::patch('featured-members/{featured_member}/visibility', [FeaturedMemberController::class, 'visibility'])->name('featured-members.visibility');

        Route::resource('opportunities', AdminOpportunityController::class)->except('show');
        Route::post('opportunities/{opportunity}/publish', [AdminOpportunityController::class, 'publish'])->name('opportunities.publish');
        Route::post('opportunities/{opportunity}/unpublish', [AdminOpportunityController::class, 'unpublish'])->name('opportunities.unpublish');
        Route::post('opportunities/{opportunity}/decline', [AdminOpportunityController::class, 'decline'])->name('opportunities.decline');

        Route::get('member-posts', [AdminMemberPostController::class, 'index'])->name('member-posts.index');
        Route::get('member-posts/{memberPost}', [AdminMemberPostController::class, 'show'])->name('member-posts.show');
        Route::post('member-posts/{memberPost}/publish', [AdminMemberPostController::class, 'publish'])->name('member-posts.publish');
        Route::post('member-posts/{memberPost}/decision', [AdminMemberPostController::class, 'decide'])->name('member-posts.decide');
        // Reported posts and comments from the members' community feed.
        Route::get('community-reports', [CommunityReportController::class, 'index'])->name('community-reports.index');
        Route::post('community-reports/hide', [CommunityReportController::class, 'hide'])->name('community-reports.hide');
        Route::post('community-reports/keep', [CommunityReportController::class, 'keep'])->name('community-reports.keep');
        Route::post('community-reports/restore', [CommunityReportController::class, 'restore'])->name('community-reports.restore');

        Route::get('comments', [CommentController::class, 'index'])->name('comments.index');
        Route::patch('comments/{comment}', [CommentController::class, 'update'])->name('comments.update');
        Route::delete('comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    });

    Route::middleware('can:manage-members')->group(function () {
        Route::get('registrar', RegistrarController::class)->name('registrar');

        Route::get('applications', [ApplicationReviewController::class, 'index'])->name('applications.index');
        Route::get('applications/{application}', [ApplicationReviewController::class, 'show'])->name('applications.show');
        Route::post('applications/{application}/decision', [ApplicationReviewController::class, 'decide'])->name('applications.decide');
        Route::post('applications/{application}/exemption', [ApplicationReviewController::class, 'exemption'])->name('applications.exemption');
        Route::patch('applications/{application}/fee-waiver', [ApplicationReviewController::class, 'feeWaiver'])->name('applications.fee-waiver');

        Route::get('members', [MemberRegisterController::class, 'index'])->name('members.index');
        Route::get('members/create', [MemberRegisterController::class, 'create'])->name('members.create');
        Route::get('members/lookup', [MemberRegisterController::class, 'lookup'])->name('members.lookup');
        Route::post('members', [MemberRegisterController::class, 'store'])->name('members.store');

        Route::get('accounts/{user}', [AdminAccountController::class, 'show'])->name('accounts.show');
        Route::post('accounts/{user}/charges', [AdminAccountController::class, 'storeCharge'])->name('accounts.charges.store');
        Route::post('accounts/{user}/upgrade', [AdminAccountController::class, 'upgrade'])->name('accounts.upgrade');
        Route::post('charges/{charge}/waiver', [AdminAccountController::class, 'waive'])->name('charges.waiver');
        Route::delete('charges/{charge}/waiver', [AdminAccountController::class, 'removeWaiver'])->name('charges.waiver.destroy');
        Route::post('charges/{charge}/cancel', [AdminAccountController::class, 'cancel'])->name('charges.cancel');
        Route::post('charges/{charge}/payments', [AdminAccountController::class, 'storePayment'])->name('charges.payments.store');
        Route::post('payments/{payment}/void', [AdminAccountController::class, 'voidPayment'])->name('payments.void');

        Route::get('chapters', [ChapterController::class, 'index'])->name('chapters.index');
        Route::post('chapters/{state}/coordinator', [ChapterController::class, 'coordinator'])->name('chapters.coordinator');

        Route::resource('events', AdminEventController::class)->except('show');
        Route::post('events/{event}/publish', [AdminEventController::class, 'publish'])->name('events.publish');
        Route::post('events/{event}/cancel', [AdminEventController::class, 'cancel'])->name('events.cancel');
        Route::get('events/{event}/registrations', [AdminEventRegistrationController::class, 'index'])->name('events.registrations');
        Route::get('events/{event}/registrations.csv', [AdminEventRegistrationController::class, 'export'])->name('events.registrations.export');
        Route::get('events/{event}/sign-in-sheet', [AdminEventRegistrationController::class, 'sheet'])->name('events.registrations.sheet');
        Route::post('events/{event}/registrations/{registration}/attendance', [AdminEventRegistrationController::class, 'attendance'])->name('events.attendance');
        Route::post('events/{event}/attendance', [AdminEventRegistrationController::class, 'attendEveryone'])->name('events.attendance.everyone');

        Route::get('service-requests', [AdminServiceRequestController::class, 'index'])->name('service-requests.index');
        Route::get('service-requests/{serviceRequest}', [AdminServiceRequestController::class, 'show'])->name('service-requests.show');
        Route::post('service-requests/{serviceRequest}/quote', [AdminServiceRequestController::class, 'quote'])->name('service-requests.quote');
        Route::post('service-requests/{serviceRequest}/decline', [AdminServiceRequestController::class, 'decline'])->name('service-requests.decline');
        Route::post('service-requests/{serviceRequest}/complete', [AdminServiceRequestController::class, 'complete'])->name('service-requests.complete');
        Route::get('upgrade-requests', [AdminUpgradeRequestController::class, 'index'])->name('upgrade-requests.index');
        Route::get('upgrade-requests/{upgradeRequest}', [AdminUpgradeRequestController::class, 'show'])->name('upgrade-requests.show');
        Route::post('upgrade-requests/{upgradeRequest}/decision', [AdminUpgradeRequestController::class, 'decide'])->name('upgrade-requests.decide');

        Route::get('induction-packs', [InductionPackController::class, 'index'])->name('packs.index');
        Route::patch('induction-packs/{membership}', [InductionPackController::class, 'update'])->name('packs.update');

        Route::prefix('exam')->name('exam.')->group(function () {
            Route::get('questions/template', [QuestionController::class, 'template'])->name('questions.template');
            Route::post('questions/import', [QuestionController::class, 'import'])->name('questions.import');
            Route::patch('questions/{question}/retire', [QuestionController::class, 'retire'])->name('questions.retire');
            Route::resource('questions', QuestionController::class)->except(['show', 'destroy']);

            Route::get('materials', [PrepMaterialController::class, 'index'])->name('materials.index');
            Route::post('materials', [PrepMaterialController::class, 'store'])->name('materials.store');
            Route::get('materials/{material}', [PrepMaterialController::class, 'show'])->name('materials.show');
            Route::patch('materials/{material}', [PrepMaterialController::class, 'update'])->name('materials.update');
            Route::delete('materials/{material}', [PrepMaterialController::class, 'destroy'])->name('materials.destroy');
        });

        Route::get('fees', [FeeController::class, 'index'])->name('fees.index');
        Route::put('fees', [FeeController::class, 'update'])->name('fees.update');
    });

    Route::middleware('can:manage-staff')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('staff/lookup', [StaffController::class, 'lookup'])->name('staff.lookup');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::patch('staff/{user}', [StaffController::class, 'update'])->name('staff.update');
    });
});

// Signed links in emails, no account needed: a referee's answer, and stopping the monthly update.
Route::middleware('signed')->group(function () {
    Route::get('monthly-emails/{user}', [NewsletterController::class, 'show'])->name('newsletter.unsubscribe');
    Route::post('monthly-emails/{user}', [NewsletterController::class, 'update'])->middleware('throttle:10,1')->name('newsletter.update');
    Route::get('referee/{application}', [RefereeController::class, 'show'])->name('referee.show');
    Route::post('referee/{application}', [RefereeController::class, 'answer'])->middleware('throttle:10,1')->name('referee.answer');
});

// A member's own membership: their application now, their grade and number once approved.
Route::middleware(['auth', 'verified'])->prefix('membership')->name('membership.')->group(function () {
    Route::get('/', [MembershipController::class, 'show'])->name('show');
    // Print-ready pages (Blade, opened with plain links): the certificate and the member card.
    Route::get('certificate', [CertificateController::class, 'certificate'])->name('certificate');
    Route::get('card', [CertificateController::class, 'card'])->name('card');
    Route::get('profile', [ResearchProfileController::class, 'edit'])->name('profile');
    Route::put('profile', [ResearchProfileController::class, 'update'])->middleware('throttle:30,1')->name('profile.update');
    Route::get('profile/cv', [ResearchProfileCvController::class, 'show'])->name('profile.cv');
    Route::post('profile/cv', [ResearchProfileCvController::class, 'store'])->middleware('throttle:10,1')->name('profile.cv.store');
    Route::post('profile/cv/from-application', [ResearchProfileCvController::class, 'copyFromApplication'])->middleware('throttle:10,1')->name('profile.cv.copy');
    Route::delete('profile/cv', [ResearchProfileCvController::class, 'destroy'])->name('profile.cv.destroy');
    Route::get('upgrade', [UpgradeRequestController::class, 'show'])->name('upgrade');
    Route::post('upgrade', [UpgradeRequestController::class, 'store'])->middleware('throttle:10,1')->name('upgrade.store');
    Route::delete('upgrade/{upgradeRequest}', [UpgradeRequestController::class, 'destroy'])->name('upgrade.destroy');
    Route::get('upgrade/documents/{document}', [UpgradeRequestController::class, 'document'])->name('upgrade.documents.show');
    Route::post('apply', [ApplicationController::class, 'start'])->name('apply.start');
    Route::post('apply/submit', [ApplicationController::class, 'submit'])->name('apply.submit');
    Route::post('accept', [ApplicationController::class, 'accept'])->name('accept');
    Route::post('appeal', [ApplicationController::class, 'appeal'])->name('appeal');
    Route::get('apply/{step}', [ApplicationController::class, 'edit'])->name('apply.edit');
    Route::put('apply/{step}', [ApplicationController::class, 'update'])->name('apply.update');

    Route::post('documents', [ApplicationDocumentController::class, 'store'])->name('documents.store');
    Route::delete('documents/{document}', [ApplicationDocumentController::class, 'destroy'])->name('documents.destroy');
    Route::get('documents/{document}', [ApplicationDocumentController::class, 'show'])->name('documents.show');

    Route::put('induction', [InductionController::class, 'update'])->name('induction');

    Route::get('events', [MyEventsController::class, 'index'])->name('events');
    Route::delete('events/{registration}', [MyEventsController::class, 'withdraw'])->name('events.withdraw');
    Route::get('events/{registration}/certificate', [MyEventsController::class, 'certificate'])->name('events.certificate');

    Route::get('services', [ServiceRequestController::class, 'index'])->name('services.index');
    Route::post('services', [ServiceRequestController::class, 'store'])->middleware('throttle:10,1')->name('services.store');
    Route::post('services/{serviceRequest}/accept', [ServiceRequestController::class, 'accept'])->middleware('throttle:10,1')->name('services.accept');
    Route::post('services/{serviceRequest}/withdraw', [ServiceRequestController::class, 'withdraw'])->name('services.withdraw');

    Route::get('posts', [MemberPostController::class, 'index'])->name('posts.index');
    Route::get('posts/create', [MemberPostController::class, 'create'])->name('posts.create');
    Route::post('posts', [MemberPostController::class, 'store'])->middleware('throttle:30,1')->name('posts.store');
    Route::post('posts/images', [MemberPostController::class, 'image'])->middleware('throttle:20,1')->name('posts.image');
    Route::get('posts/{post}/edit', [MemberPostController::class, 'edit'])->name('posts.edit');
    Route::put('posts/{post}', [MemberPostController::class, 'update'])->middleware('throttle:30,1')->name('posts.update');
    Route::post('posts/{post}/take-back', [MemberPostController::class, 'takeBack'])->name('posts.take-back');
    Route::delete('posts/{post}', [MemberPostController::class, 'destroy'])->name('posts.destroy');

    // The members' community feed (unparked 2026-12-09).
    Route::get('community', [CommunityController::class, 'index'])->name('community');
    Route::post('community/posts', [CommunityController::class, 'store'])->middleware('throttle:10,60')->name('community.posts.store');
    Route::delete('community/posts/{post}', [CommunityController::class, 'destroy'])->name('community.posts.destroy');
    Route::post('community/posts/{post}/like', [CommunityController::class, 'like'])->middleware('throttle:60,1')->name('community.posts.like');
    Route::post('community/posts/{post}/comments', [CommunityController::class, 'comment'])->middleware('throttle:30,60')->name('community.posts.comment');
    Route::delete('community/comments/{comment}', [CommunityController::class, 'destroyComment'])->name('community.comments.destroy');
    Route::post('community/reports', [CommunityController::class, 'report'])->middleware('throttle:10,60')->name('community.reports.store');

    Route::get('opportunities/suggest', [OpportunitySuggestionController::class, 'show'])->name('opportunities.suggest');
    Route::post('opportunities/suggest', [OpportunitySuggestionController::class, 'store'])->middleware('throttle:10,1')->name('opportunities.suggest.store');

    Route::get('cpd', [CpdController::class, 'index'])->name('cpd');
    Route::get('cpd/statement', [CpdController::class, 'statement'])->name('cpd.statement');
    Route::post('cpd', [CpdController::class, 'store'])->middleware('throttle:30,1')->name('cpd.store');
    Route::put('cpd/{entry}', [CpdController::class, 'update'])->middleware('throttle:30,1')->name('cpd.update');
    Route::delete('cpd/{entry}', [CpdController::class, 'destroy'])->name('cpd.destroy');

    Route::get('study-materials', [StudyMaterialsController::class, 'index'])->name('study-materials');

    Route::get('exam', [ExamController::class, 'show'])->name('exam');
    Route::post('exam/start', [ExamController::class, 'start'])->name('exam.start');
    Route::post('exam/pay-again', [ExamController::class, 'payAgain'])->name('exam.pay-again');
    Route::get('exam/materials/{material}', [ExamController::class, 'material'])->name('exam.material');
    Route::get('exam/attempts/{attempt}', [ExamController::class, 'sit'])->name('exam.sit');
    Route::post('exam/attempts/{attempt}/answers', [ExamController::class, 'answer'])->middleware('throttle:240,1')->name('exam.answer');
    Route::post('exam/attempts/{attempt}/away', [ExamController::class, 'away'])->middleware('throttle:120,1')->name('exam.away');
    Route::post('exam/attempts/{attempt}/finish', [ExamController::class, 'finish'])->name('exam.finish');
});

// The member directory (phase 2): current members use it; anyone else signed in sees it locked, with what they need.
Route::middleware(['auth', 'verified', 'current.member'])->prefix('members')->name('members.')->group(function () {
    Route::get('/', [DirectoryController::class, 'index'])->name('index');
    Route::get('{ref}', [DirectoryController::class, 'show'])->where('ref', '[A-Za-z0-9-]{8,64}')->name('show');
    Route::get('{ref}/cv', [DirectoryController::class, 'cv'])->where('ref', '[A-Za-z0-9-]{8,64}')->middleware('throttle:30,1')->name('cv');
});

// Fees and payments sit beside My membership rather than under it, so the
// sidebar marks only one of them as the current page.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('payments', [AccountController::class, 'show'])->name('membership.account');
    Route::post('payments/charges/{charge}', [OnlinePaymentController::class, 'start'])->middleware('throttle:10,1')->name('membership.payments.start');
    Route::get('payments/return', [OnlinePaymentController::class, 'return'])->name('membership.payments.return');
    Route::post('payments/plan', [AccountController::class, 'plan'])->middleware('throttle:10,1')->name('membership.payments.plan');
    Route::get('receipts/{payment}', [ReceiptController::class, 'show'])->name('receipts.show');
});

require __DIR__.'/settings.php';

// Unknown addresses still load the visitor's session, so the not-found page
// shows the right button for someone who is signed in.
Route::fallback(fn () => abort(404));
