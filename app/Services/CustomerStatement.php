<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Sale;
use App\Models\SalePayment;
use Carbon\Carbon;

/** A customer's account: every invoice (egg sales and produce orders) and payment, with a running balance and ageing. */
class CustomerStatement
{
    public const BUCKETS = ['current' => 'Not yet due', 'd30' => '1–30 days overdue', 'd60' => '31–60 days', 'd90' => '61–90 days', 'over' => 'Over 90 days'];

    /**
     * @return array{opening: float, rows: \Illuminate\Support\Collection, closing: float, invoiced: float, paid: float, ageing: array, open: \Illuminate\Support\Collection}
     */
    public function build(Customer $customer, $from, $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        $all = $this->entries($customer);

        $opening = round($all->filter(fn ($e) => $e['date']->lt($from))->sum(fn ($e) => $e['debit'] - $e['credit']), 2);
        $bal = $opening;
        $rows = $all->filter(fn ($e) => $e['date']->gte($from) && $e['date']->lte($to))->values()
            ->map(function ($e) use (&$bal) {
                $bal = round($bal + $e['debit'] - $e['credit'], 2);

                return $e + ['balance' => $bal];
            });

        [$ageing, $open] = $this->ageing($customer, $to);

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $bal, 'invoiced' => round($rows->sum('debit'), 2),
            'paid' => round($rows->sum('credit'), 2), 'ageing' => $ageing, 'open' => $open];
    }

    private function entries(Customer $customer)
    {
        $rows = collect();
        foreach (Sale::where('customer_id', $customer->id)->get() as $s) {
            $rows->push(['date' => $s->sale_date->copy(), 'kind' => 'invoice', 'ref' => $s->invoice_number, 'detail' => 'Eggs · ' . $s->quantity_label,
                'debit' => (float) $s->total, 'credit' => 0.0, 'url' => route('sales.show', $s), 'sort' => 0]);
        }
        foreach (SalePayment::with('sale')->whereHas('sale', fn ($q) => $q->where('customer_id', $customer->id))->get() as $p) {
            $rows->push(['date' => $p->paid_on->copy(), 'kind' => 'payment', 'ref' => $p->receipt_number, 'detail' => 'Payment for ' . $p->sale->invoice_number . ' · ' . $p->method_label . ($p->reference ? ' · ' . $p->reference : ''),
                'debit' => 0.0, 'credit' => (float) $p->amount, 'url' => route('sales.show', $p->sale), 'sort' => 1]);
        }
        foreach (Order::with('lines.product')->where('customer_id', $customer->id)->whereNotNull('invoice_number')->get() as $o) {
            $rows->push(['date' => $o->invoiced_on->copy(), 'kind' => 'invoice', 'ref' => $o->invoice_number,
                'detail' => $o->order_number . ' · ' . $o->lines->map(fn ($l) => $l->product->name)->unique()->implode(', '),
                'debit' => $o->total, 'credit' => 0.0, 'url' => route('orders.show', $o), 'sort' => 0]);
        }
        foreach (OrderPayment::with('order')->whereHas('order', fn ($q) => $q->where('customer_id', $customer->id))->get() as $p) {
            $rows->push(['date' => $p->paid_on->copy(), 'kind' => 'payment', 'ref' => $p->receipt_number, 'detail' => 'Payment for ' . $p->order->invoice_number . ' · ' . $p->method_label . ($p->reference ? ' · ' . $p->reference : ''),
                'debit' => 0.0, 'credit' => $p->amount, 'url' => route('orders.show', $p->order), 'sort' => 1]);
        }

        return $rows->sortBy(fn ($r) => $r['date']->format('Ymd') . $r['sort'] . $r['ref'])->values();
    }

    /** Unpaid invoices by how late they are, as at a date. */
    private function ageing(Customer $customer, Carbon $asAt): array
    {
        $open = collect();
        foreach (Sale::where('customer_id', $customer->id)->withSum('payments', 'amount')->get() as $s) {
            $open->push(['ref' => $s->invoice_number, 'date' => $s->sale_date, 'due' => $s->sale_date->copy()->addDays($customer->payment_terms_days),
                'balance' => round((float) $s->total - (float) $s->payments_sum_amount, 2), 'url' => route('sales.show', $s)]);
        }
        foreach (Order::where('customer_id', $customer->id)->whereNotNull('invoice_number')->withSum('payments', 'amount')->get() as $o) {
            $open->push(['ref' => $o->invoice_number, 'date' => $o->invoiced_on, 'due' => $o->payment_due_on ?? $o->invoiced_on,
                'balance' => round($o->total - (float) $o->payments_sum_amount, 2), 'url' => route('orders.show', $o)]);
        }
        $credit = round(-$open->filter(fn ($i) => $i['balance'] < 0)->sum('balance'), 2);
        $open = $open->filter(fn ($i) => $i['balance'] > 0.004)->map(function ($i) use ($asAt) {
            $late = $i['due']->lt($asAt) ? (int) $i['due']->diffInDays($asAt) : 0;
            $bucket = $late <= 0 ? 'current' : ($late <= 30 ? 'd30' : ($late <= 60 ? 'd60' : ($late <= 90 ? 'd90' : 'over')));

            return $i + ['days_late' => $late, 'bucket' => $bucket];
        })->sortBy('due')->values();

        $ageing = collect(self::BUCKETS)->map(fn ($label, $key) => round($open->where('bucket', $key)->sum('balance'), 2))->all();
        $ageing['credit'] = $credit;

        return [$ageing, $open];
    }
}
