<?php

namespace App\Console\Commands;

use App\Jobs\SyncCustomerToExact;
use App\Jobs\SyncInvoiceToExact;
use App\Models\Invoice;
use App\Services\Exact\ExactConnectionAlert;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Throwable;

class SyncInvoicesToExact extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'castimize:sync-invoices-to-exact';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command to sync invoices to Exact';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->exactConnectionWorks()) {
            return self::FAILURE;
        }

        $invoices = Invoice::with(['customer', 'lines'])
//            ->where('id', 22)
//            ->whereHas('exactSalesEntries', operator: '=', count: 1)
//            ->whereHas('exactSalesEntries', function ($query) {
//                $query->where('created_at', '<', '2025-01-07 08:28:21');
//            })
            ->doesntHave('exactSalesEntries')
            ->orderBy('invoice_number')
            ->get();

        $count = $invoices->count();
        $progressBar = $this->output->createProgressBar($count);
        $this->info("Syncing $count invoices to Exact");
        $progressBar->start();

        foreach ($invoices as $invoice) {
            Bus::chain([
                new SyncCustomerToExact($invoice->customer->wp_id),
                new SyncInvoiceToExact($invoice, $invoice->customer->wp_id, true),
            ])
                ->onQueue('exact')
                ->dispatch();

            sleep(8);

            $progressBar->advance();
        }

        $progressBar->finish();

        return self::SUCCESS;
    }

    /**
     * Do not queue any invoice while the connection with Exact Online is broken, because every job would fail.
     */
    private function exactConnectionWorks(): bool
    {
        try {
            app()->make('Exact\Connection');
        } catch (Throwable $exception) {
            ExactConnectionAlert::send('castimize:sync-invoices-to-exact', $exception);
            $this->error('Exact Online connection failed, no invoices queued: '.$exception->getMessage());

            return false;
        }

        return true;
    }
}
