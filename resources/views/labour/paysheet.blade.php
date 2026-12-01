@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-printer-line', 'title' => 'Pay sheet · ' . $run->number, 'subtitle' => $run->period_from->format('j M') . ' – ' . $run->period_to->format('j M Y') . ' · each person signs or thumbprints when paid in cash',
        'crumbs' => ['Pay runs' => route('labour.runs'), $run->number => route('labour.run', $run), 'Pay sheet' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="card"><table class="table table-bordered align-middle mb-0">
        <thead class="table-light"><tr><th>#</th><th>Name</th><th class="text-end">Net pay</th><th>Paid by</th><th style="width:30%">Signature / thumbprint</th></tr></thead>
        @foreach ($run->lines as $i => $l)<tr style="height:3.2rem"><td>{{ $i + 1 }}</td><td>{{ $l->worker->name }}</td><td class="text-end">₦{{ number_format($l->net) }}</td><td>{{ \App\Models\Worker::PAY_METHODS[$l->method] }}</td><td></td></tr>@endforeach
        <tfoot><tr class="fw-bold"><td></td><td>Total</td><td class="text-end">₦{{ number_format($run->lines->sum('net')) }}</td><td colspan="2"></td></tr></tfoot>
    </table></div>
    <div class="d-flex justify-content-between mt-4"><span>Prepared by: ____________________</span><span>Approved by: ____________________</span></div>
@endsection
