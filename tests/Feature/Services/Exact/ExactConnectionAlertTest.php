<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Exact;

use App\Jobs\DeleteInvoiceFromExact;
use App\Jobs\SyncCustomerToExact;
use App\Jobs\SyncExchangeRateToExact;
use App\Jobs\SyncInvoicePaidToExact;
use App\Jobs\SyncInvoiceToExact;
use App\Mail\ExactConnectionFailed;
use App\Models\CurrencyHistoryRate;
use App\Models\Invoice;
use App\Services\Exact\ExactConnectionAlert;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class ExactConnectionAlertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();
        config(['exactonline.alert_email' => 'alerts@example.com']);
    }

    #[Test]
    public function it_recognises_authorisation_errors(): void
    {
        $this->assertTrue(ExactConnectionAlert::isAuthorisationError(new RuntimeException('Client error: `POST https://start.exactonline.nl/api/oauth2/token` resulted in a `400`')));
        $this->assertTrue(ExactConnectionAlert::isAuthorisationError(new RuntimeException('Old refresh token used.')));
        $this->assertFalse(ExactConnectionAlert::isAuthorisationError(new RuntimeException('Customer not found')));
    }

    #[Test]
    public function it_mails_the_configured_address(): void
    {
        $this->assertTrue(ExactConnectionAlert::send('test', new RuntimeException('refresh token expired')));

        Mail::assertSent(ExactConnectionFailed::class, fn (ExactConnectionFailed $mail): bool => $mail->hasTo('alerts@example.com') && $mail->error === 'refresh token expired');
    }

    #[Test]
    public function it_sends_only_one_alert_within_the_throttle_window(): void
    {
        $this->assertTrue(ExactConnectionAlert::send('first', new RuntimeException('refresh token expired')));
        $this->assertFalse(ExactConnectionAlert::send('second', new RuntimeException('refresh token expired')));

        Mail::assertSent(ExactConnectionFailed::class, 1);
    }

    #[Test]
    public function it_does_not_mail_without_a_configured_address(): void
    {
        config(['exactonline.alert_email' => null]);

        $this->assertTrue(ExactConnectionAlert::send('test', new RuntimeException('refresh token expired')));

        Mail::assertNothingSent();
    }

    #[Test]
    public function a_failed_invoice_job_alerts_only_for_authorisation_errors(): void
    {
        $job = new SyncInvoiceToExact(new Invoice, 1);

        $job->failed(new RuntimeException('Customer not found'));
        Mail::assertNothingSent();

        $job->failed(new RuntimeException('Old refresh token used.'));
        Mail::assertSent(ExactConnectionFailed::class, 1);
    }

    #[Test]
    public function every_exact_job_runs_without_overlapping(): void
    {
        $jobs = [
            new SyncInvoiceToExact(new Invoice, 1),
            new SyncInvoicePaidToExact(new Invoice, 1),
            new SyncCustomerToExact(1),
            new DeleteInvoiceFromExact('1280'),
            new SyncExchangeRateToExact(new CurrencyHistoryRate),
        ];

        foreach ($jobs as $job) {
            $middleware = $job->middleware();

            $this->assertInstanceOf(WithoutOverlapping::class, $middleware[0], $job::class);
            $this->assertSame('exact-online', $middleware[0]->key, $job::class);
        }
    }
}
