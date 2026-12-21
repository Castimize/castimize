<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Mail\ExactConnectionFailed;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class SyncInvoicesToExactCommandTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function it_queues_nothing_and_alerts_when_the_exact_connection_is_broken(): void
    {
        Cache::flush();
        Bus::fake();
        Mail::fake();
        config(['exactonline.alert_email' => 'alerts@example.com']);
        $this->app->bind('Exact\Connection', function (): never {
            throw new RuntimeException('Client error: `POST https://start.exactonline.nl/api/oauth2/token` resulted in a `400`');
        });

        $this->artisan('castimize:sync-invoices-to-exact')->assertFailed();

        Bus::assertNothingDispatched();
        Mail::assertSent(ExactConnectionFailed::class, 1);
    }

    #[Test]
    public function it_continues_when_the_exact_connection_works(): void
    {
        Bus::fake();
        $this->app->bind('Exact\Connection', fn () => null);

        $this->artisan('castimize:sync-invoices-to-exact')->assertSuccessful();
    }
}
