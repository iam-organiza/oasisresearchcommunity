<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * A member feature opened by someone who cannot use it yet: shown as a
     * locked preview with what they need, never a redirect or a 404.
     *
     * @param  TestResponse<Response>  $response
     */
    protected function assertLocked(TestResponse $response, string $feature, ?string $need = null): void
    {
        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('membership/locked')
            ->where('feature', $feature)
            ->where('auth.access.current', false)
            ->where('auth.access.need', fn ($sentence) => is_string($sentence) && ($need === null || str_contains($sentence, $need)))
            ->where('auth.access.action.url', fn ($url) => is_string($url) && $url !== ''));
    }
}
