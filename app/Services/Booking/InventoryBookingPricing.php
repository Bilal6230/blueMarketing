<?php

namespace App\Services\Booking;

use App\Models\Plot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Current inventory defaults for NEW sale terms; accepted proposal snapshots
 * and historical booking amendments deliberately do not use this resolver.
 */
final class InventoryBookingPricing
{
    public static function plotRate(Plot $plot): ?string
    {
        $amount = (string) ($plot->getAttributes()['amount'] ?? '');
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $amount) || bccomp($amount, '0', 2) <= 0) {
            return null;
        }
        return bcadd($amount, '0', 2);
    }

    public static function defaultRate(Plot $plot, ?array $projectRates): ?string
    {
        return self::plotRate($plot)
            ?? ProjectBookingRates::resolve($projectRates, (int) $plot->type, (string) $plot->unit);
    }

    public static function facingNames(iterable $plots, bool $lock = false): array
    {
        $ids = [];
        foreach ($plots as $plot) {
            if ((int) $plot->facing_id > 0) {
                $ids[] = (int) $plot->facing_id;
            }
        }
        if (!$ids) {
            return [];
        }

        // Resolve the existing facing master, not an installation-specific ID.
        // An inactive master still describes plots already assigned to it.
        $query = DB::table('facings')->whereIn('id', array_unique($ids));
        if ($lock) {
            $query->lockForUpdate();
        }
        return $query->get(['id', 'name'])
            ->mapWithKeys(fn ($facing) => [(int) $facing->id => trim($facing->name)])->all();
    }

    public static function facingChargeName(Plot $plot, ?array $names = null): ?string
    {
        $name = ($names ?? self::facingNames([$plot]))[(int) $plot->facing_id] ?? '';
        return $name === '' || strtolower($name) === 'nothing' ? null : $name;
    }

    public static function resolve(Plot $plot, array $input, ?string $defaultRate, ?array $chargeRates, $actor): array
    {
        $data = Validator::make($input, [
            'plot_rate' => 'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'park_facing' => 'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'carner_price' => 'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
        ])->validate();

        $rate = bcadd((string) $data['plot_rate'], '0', 2);
        $authorized = $actor && $actor->can('update booking price');
        if ($defaultRate !== null && bccomp($rate, $defaultRate, 2) !== 0) {
            abort_unless($authorized, 403, 'You are not authorized to override the plot rate.');
        }

        // The caller already holds the selected inventory row lock.
        // Client charge flags are intentionally never authoritative.
        // Legacy is_park and park_facing represent the single front-facing charge.
        $facingName = self::facingChargeName($plot, self::facingNames([$plot], true));
        $park = $facingName !== null;
        $corner = (bool) $plot->is_corner;
        $calculator = new BookingPriceCalculator();
        try {
            $base = $calculator->calculate((string) $plot->size, $rate, false, '0', false, '0', '0')->baseAmount;
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['plot_rate' => $e->getMessage()]);
        }

        $charge = function (bool $eligible, string $field, string $key) use ($data, $chargeRates, $calculator, $base, $authorized): string {
            $value = $data[$field] ?? null;
            if (!$eligible) {
                if ($value !== null && bccomp((string) $value, '0', 2) !== 0) {
                    throw ValidationException::withMessages([$field => 'This charge does not apply to the selected plot.']);
                }
                return '0.00';
            }
            $default = $chargeRates === null ? '0.00'
                : $calculator->roundMoneyHalfUp(bcdiv(bcmul($base, (string) $chargeRates[$key], 6), '100', 4));
            $amount = $value === null ? $default : bcadd((string) $value, '0', 2);
            if (bccomp($amount, $default, 2) !== 0) {
                abort_unless($authorized, 403, 'You are not authorized to override property charges.');
            }
            return $amount;
        };

        $source = $defaultRate !== null && bccomp($rate, $defaultRate, 2) === 0
            ? (self::plotRate($plot) !== null ? 'plot_current' : 'project_default')
            : 'manual';

        return [
            'plot_rate' => $rate,
            'is_park' => $park,
            'facing_name' => $facingName,
            'is_corner' => $corner,
            'park_facing' => $charge($park, 'park_facing', 'facing'),
            'carner_price' => $charge($corner, 'carner_price', 'corner'),
            'rate_source' => $source,
        ];
    }
}
