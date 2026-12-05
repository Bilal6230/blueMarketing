<?php

namespace App\Services\Booking;

use App\Services\Finance\OriginalCustomerWorkflow;

final class ResaleAmounts
{
    public static function split(string $previous, string $current, string $partyProfit): array
    {
        $previous = OriginalCustomerWorkflow::money($previous);
        $current = OriginalCustomerWorkflow::money($current);
        $partyProfit = OriginalCustomerWorkflow::money($partyProfit);
        if (bccomp($previous, '0', 2) <= 0 || bccomp($current, '0', 2) <= 0) {
            throw new \DomainException('Resale requires positive sale amounts.');
        }
        $difference = bcsub($current, $previous, 2);
        if (bccomp($difference, '0', 2) <= 0) {
            return ['difference'=>'0.00','party_profit'=>'0.00','resale_profit'=>'0.00'];
        }
        $party = bccomp($partyProfit, $difference, 2) > 0 ? $difference : $partyProfit;
        return ['difference'=>$difference,'party_profit'=>$party,'resale_profit'=>bcsub($difference,$party,2)];
    }
}
