<?php
namespace App\Support\Crm;

use App\Services\Finance\FinancialAmountColumns;

use App\Models\Booking;
use App\Services\Booking\BookingRecoveryReport;

/** Read-only confirmation evidence. No customer dispatch or financial writes. */
final class PaymentConfirmation
{
    public function forBooking(Booking $booking,array $purchase): array
    {
        if ($booking->lifecycle_status!=='approved' || !$purchase['active'] || $purchase['paid']===null)
            return ['state'=>'Review required','rows'=>[]];
        try {
            $receipts=app(BookingRecoveryReport::class)->receipts($booking);
            return self::project($receipts->map(fn($receipt)=>[
                'id'=>(int)$receipt->id,'reference'=>(string)$receipt->reference,
                'date'=>(string)$receipt->date,'amount'=>(string)FinancialAmountColumns::credit($receipt,true),
            ])->all(),$purchase['sale'],$purchase['paid']);
        } catch (\DomainException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e) {
            return ['state'=>'Review required','rows'=>[]];
        }
    }

    public static function project(array $receipts,string $sale,string $verifiedPaid): array
    {
        $ids=[];$sum='0.00';$rows=[];
        foreach($receipts as $receipt){
            if(isset($ids[$receipt['id']]) || bccomp($receipt['amount'],'0',2)<=0)
                return ['state'=>'Review required','rows'=>[]];
            $ids[$receipt['id']]=true;
            $sum=bcadd($sum,$receipt['amount'],2);
            $rows[]=array_replace($receipt,['amount'=>bcadd($receipt['amount'],'0',2),
                'current_balance'=>bcsub($sale,$verifiedPaid,2),'delivery'=>'HOLD']);
        }
        if(bccomp($sum,$verifiedPaid,2)!==0)return ['state'=>'Review required','rows'=>[]];
        return ['state'=>'Verified receipts — customer delivery HOLD','rows'=>$rows];
    }
}
