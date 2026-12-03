<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\Validator;

final class ProjectBookingRates
{
    public static function rules(): array
    {
        return [
            'booking_sale_rates'=>'sometimes|array:1,2',
            'booking_sale_rates.*'=>'array:unit,rate',
            'booking_sale_rates.*.unit'=>'nullable|required_with:booking_sale_rates.*.rate|in:1,2,3',
            'booking_sale_rates.*.rate'=>'nullable|required_with:booking_sale_rates.*.unit|numeric|gt:0|decimal:0,2|max:99999999.99',
        ];
    }

    public static function resolve(?array $rates,int $type,string $unit): ?string
    {
        $row=$rates[$type]??null;
        if(!is_array($row)||!isset($row['unit'],$row['rate'])||(string)$row['unit']!==$unit)return null;
        $rate=(string)$row['rate'];
        if(!preg_match('/^\d+(?:\.\d{1,2})?$/',$rate)||bccomp($rate,'0',2)<=0||bccomp($rate,'99999999.99',2)>0)return null;
        return bcadd($rate,'0',2);
    }

    public static function clean(array $rates): array
    {
        $validated=Validator::make(['booking_sale_rates'=>$rates],self::rules())->validate();
        return array_filter($validated['booking_sale_rates'],fn($row)=>isset($row['rate'],$row['unit']));
    }
}
