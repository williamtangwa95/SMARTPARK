<?php

namespace App\Services;

use App\Models\ParkingReceipt;
use Barryvdh\DomPDF\Facade\Pdf;

class ReceiptService
{
    public function renderPdf(ParkingReceipt $receipt)
    {
        $receipt->load(['business', 'location', 'session.vehicle', 'session.category', 'payment', 'issuer']);

        return Pdf::loadView('receipts.pdf', ['receipt' => $receipt])
            ->setPaper('a5', 'portrait');
    }
}
