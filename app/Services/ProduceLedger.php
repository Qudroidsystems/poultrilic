<?php

namespace App\Services;

use App\Models\ProduceLot;
use App\Models\ProduceMovement;
use App\Models\ProduceProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates lots and records every movement in or out, keeping each lot's stock on hand in step. */
class ProduceLedger
{
    public function createLot(ProduceProduct $product, array $attrs, float $quantity, ?int $userId, string $sourceCode = ''): ProduceLot
    {
        $date = \Carbon\Carbon::parse($attrs['produced_on']);
        $base = collect([$product->code, $date->format('ymd'), preg_replace('/[^A-Za-z0-9]/', '', $sourceCode), isset($attrs['grade']) ? preg_replace('/[^A-Za-z0-9]/', '', $attrs['grade']) : null])
            ->filter()->implode('-');
        $code = $base;
        $n = 2;
        while (ProduceLot::where('lot_code', $code)->exists()) {
            $code = $base . '-' . $n++;
        }
        do {
            $token = Str::lower(Str::random(10));
        } while (ProduceLot::where('qr_token', $token)->exists());

        return DB::transaction(function () use ($product, $attrs, $quantity, $userId, $code, $token, $date) {
            $lot = ProduceLot::create($attrs + [
                'lot_code' => $code, 'qr_token' => $token, 'produce_product_id' => $product->id, 'quantity' => $quantity, 'on_hand' => 0,
                'best_before' => $product->shelf_life_days ? $date->copy()->addDays($product->shelf_life_days) : null, 'created_by' => $userId,
            ]);
            $this->move($lot, 'harvested', $quantity, $attrs['produced_on'], ['user_id' => $userId]);
            // Eggs (or other produce) from a flock under a drug withdrawal period are held.
            if (! empty($attrs['flock_id']) && ($w = app(FlockHealth::class)->eggWithdrawal((int) $attrs['flock_id'], $date->toDateString()))) {
                $lot->update(['on_hold' => true, 'hold_reason' => 'Laid during the withdrawal period of ' . $w->productLabel() . ' (' . $w->number . ') – not for sale before '
                    . $w->eggs_ok_from->format('j M') . '. Throw away, or release only on the vet\'s advice.']);
            }

            return $lot->fresh();
        });
    }

    /**
     * Record a movement. Quantity is always given as a positive amount; the type decides the direction
     * (for an adjustment, pass the counted stock and the difference is recorded).
     */
    public function move(ProduceLot $lot, string $type, float $quantity, $date, array $extra = []): ProduceMovement
    {
        abort_unless(isset(ProduceMovement::TYPES[$type]), 422);

        return DB::transaction(function () use ($lot, $type, $quantity, $date, $extra) {
            $lot = ProduceLot::lockForUpdate()->find($lot->id);
            $sign = ProduceMovement::TYPES[$type][1];
            $delta = $type === 'adjusted' ? round($quantity - $lot->on_hand, 3) : $sign * abs($quantity);
            if ($delta < 0 && abs($delta) - $lot->on_hand > 0.0005) {
                throw ValidationException::withMessages(['quantity' => 'Only ' . rtrim(rtrim(number_format($lot->on_hand, 3), '0'), '.') . ' ' . $lot->product->unit . ' left in lot ' . $lot->lot_code . '.']);
            }
            // Stock reserved for orders can only leave through those orders.
            if (in_array($type, ['sold', 'given', 'used'], true) && empty($extra['order_id'])) {
                $free = $lot->available();
                if (abs($quantity) - $free > 0.0005) {
                    throw ValidationException::withMessages(['quantity' => 'Only ' . rtrim(rtrim(number_format($free, 3), '0'), '.') . ' ' . $lot->product->unit . ' of lot ' . $lot->lot_code . ' is free; the rest is reserved for customer orders.']);
                }
            }
            if ($type === 'sold' && $lot->recalled) {
                throw ValidationException::withMessages(['type' => "Lot {$lot->lot_code} has been recalled and cannot be sold."]);
            }
            if (in_array($type, ['sold', 'given'], true) && $lot->on_hold) {
                throw ValidationException::withMessages(['type' => "Lot {$lot->lot_code} is on hold and cannot leave the farm: {$lot->hold_reason}"]);
            }
            $price = $extra['unit_price'] ?? null;
            $movement = $lot->movements()->create([
                'moved_on' => \Carbon\Carbon::parse($date)->toDateString(), 'type' => $type, 'quantity' => $delta,
                'customer_id' => $extra['customer_id'] ?? null, 'order_id' => $extra['order_id'] ?? null, 'unit_price' => $price,
                'amount' => $price !== null ? round(abs($delta) * $price, 2) : null,
                'reference' => $extra['reference'] ?? null, 'reason' => $extra['reason'] ?? null, 'user_id' => $extra['user_id'] ?? null,
            ]);
            $lot->update(['on_hand' => round($lot->on_hand + $delta, 3)]);

            return $movement;
        });
    }
}
