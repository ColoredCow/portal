<?php

namespace Modules\Invoice\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Contracts\CurrencyServiceContract;
use Modules\Invoice\Entities\Invoice;
use Modules\Invoice\Entities\InvoicesAnalyticsEncryptedData;

class InvoiceObserver
{
    /**
     * Handle the Invoice "created" event.
     *
     * @param  \Modules\Invoice\Entities\Invoice $invoice
     * @return void
     */
    public function created(Invoice $invoice)
    {
        $rate = $this->getRateInINR(strtoupper($invoice->client->country->currency));
        if ($rate) {
            $invoice->sent_conversion_rate = $rate;
        }

        $invoice->save();

        InvoicesAnalyticsEncryptedData::create([
            'invoice_id' => $invoice->id,
            'amount' => $this->encryptValue($invoice->amount),
            'gst' => $this->encryptValue($invoice->gst),
            'amount_paid' => $this->encryptValue($invoice->amount_paid),
            'bank_charges' => $this->encryptValue($invoice->bank_charges),
            'conversion_rate' => $this->encryptValue($invoice->conversion_rate),
            'conversion_rate_diff' => $this->encryptValue($invoice->conversion_rate_diff),
            'tds' => $this->encryptValue($invoice->tds),
            'sent_conversion_rate' => $this->encryptValue($invoice->sent_conversion_rate),
        ]);
    }

    /**
     * Handle the Invoice "updated" event.
     *
     * @param  \Modules\Invoice\Entities\Invoice $invoice
     * @return void
     */
    public function updated(Invoice $invoice)
    {
        $invoiceAnalyticsEntity = InvoicesAnalyticsEncryptedData::where('invoice_id', $invoice->id)->first();

        if (! $invoiceAnalyticsEntity) {
            return;
        }

        $invoiceAnalyticsEntity->update([
            'amount' => $this->encryptValue($invoice->amount),
            'gst' => $this->encryptValue($invoice->gst),
            'amount_paid' => $this->encryptValue($invoice->amount_paid),
            'bank_charges' => $this->encryptValue($invoice->bank_charges),
            'conversion_rate' => $this->encryptValue($invoice->conversion_rate),
            'conversion_rate_diff' => $this->encryptValue($invoice->conversion_rate_diff),
            'tds' => $this->encryptValue($invoice->tds),
            'sent_conversion_rate' => $this->encryptValue($invoice->sent_conversion_rate),
        ]);
    }

    /**
     * Handle the Invoice "deleted" event.
     *
     * @param  \Modules\Invoice\Entities\Invoice $invoice
     * @return void
     */
    public function deleted(Invoice $invoice)
    {
        $invoiceAnalyticsEntity = InvoicesAnalyticsEncryptedData::where('invoice_id', $invoice->id)->first();

        if (! $invoiceAnalyticsEntity) {
            return;
        }

        $invoiceAnalyticsEntity->delete();
    }

    /**
     * Handle the Invoice "restored" event.
     *
     * @param  \Modules\Invoice\Entities\Invoice $invoice
     * @return void
     */
    public function restored(Invoice $invoice)
    {
        //
    }

    /**
     * Handle the Invoice "force deleted" event.
     *
     * @param  \Modules\Invoice\Entities\Invoice $invoice
     * @return void
     */
    public function forceDeleted(Invoice $invoice)
    {
        //
    }

    protected function encryptValue($value)
    {
        // The cast makes null encrypt as an empty text. A null binding would store null.
        $result = DB::select(
            'SELECT TO_BASE64(AES_ENCRYPT(?, ?)) AS encrypted_value',
            [(string) $value, config('database.connections.mysql.encryption_key')]
        );

        return $result[0]->encrypted_value;
    }

    /**
     * Rupees for one unit of the currency, or null when it needs no rate or none is known.
     */
    private function getRateInINR(string $currency): ?float
    {
        $initial = config('invoice.currency_initials');
        if (! in_array($currency, $initial)) {
            return null;
        }

        $rates = app(CurrencyServiceContract::class)->getAllCurrentRatesInINR();
        $rupeesPerDollar = $rates['USDINR'] ?? null;
        if ($currency == $initial['usd']) {
            return $rupeesPerDollar;
        }

        $unitsPerDollar = $rates[$currency == $initial['eur'] ? 'USDEUR' : 'USDCHF'] ?? null;

        return $rupeesPerDollar && $unitsPerDollar ? round($rupeesPerDollar / $unitsPerDollar, 2) : null;
    }
}
