<?php

namespace App\Jobs;

use App\Jobs\Concerns\RunsWithoutOverlappingInExact;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\Admin\LogRequestService;
use App\Services\Exact\ExactConnectionAlert;
use App\Services\Exact\ExactOnlineService;
use Exception;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Picqer\Financials\Exact\ApiException;
use Throwable;

class SyncInvoicePaidToExact implements ShouldQueue
{
    use Queueable;
    use RunsWithoutOverlappingInExact;

    public $tries = 5;

    public $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Invoice $invoice,
        public int $wpCustomerId,
        protected $removeOld = false,
        public ?int $logRequestId = null,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(ExactOnlineService $exactOnlineService): void
    {
        $customer = Customer::where('wp_id', $this->wpCustomerId)->first();

        if ($customer === null) {
            return;
        }

        if ($customer->exact_online_guid === null) {
            throw new Exception('Customer exact_online_guid is null');
        }

        try {
            $exactOnlineService->syncInvoicePaid($this->invoice);
        } catch (ApiException $e) {
            if (str_contains($e->getMessage(), 'Error 429')) {
                Log::channel('exact')->warning("SyncInvoicePaidToExact: rate limited by Exact Online for invoice {$this->invoice->invoice_number}, releasing for 60s");
                if ($this->job !== null) {
                    $this->release(60);
                }

                return;
            }
            throw $e;
        }

        try {
            LogRequestService::addResponseById($this->logRequestId, $this->invoice);
        } catch (Throwable $exception) {
            Log::channel('exact')->error($exception->getMessage().PHP_EOL.$exception->getTraceAsString());
        }
    }

    public function failed(Throwable $exception): void
    {
        if (ExactConnectionAlert::isAuthorisationError($exception)) {
            ExactConnectionAlert::send(static::class, $exception);
        }
    }
}
