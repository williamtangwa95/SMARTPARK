<?php

namespace App\Http\Controllers;

use App\Models\ParkingReceipt;
use App\Services\ReceiptService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ReceiptController extends Controller
{
    public function __construct(
        private readonly ReceiptService $receiptService
    ) {}

    public function downloadPdf(Request $request, ParkingReceipt $receipt): Response
    {
        abort_unless(
            $request->user()->can('view receipts') && $request->user()->canAccessLocation($receipt->location_id),
            403
        );

        return $this->receiptService->renderPdf($receipt)
            ->download("receipt-{$receipt->receipt_number}.pdf");
    }
}
