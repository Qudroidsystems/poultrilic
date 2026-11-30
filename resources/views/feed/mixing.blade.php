@extends('layouts.page')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-flask-line', 'title' => $mix->number . ' · ' . $mix->feedType->name, 'subtitle' => 'Mixed ' . $mix->mixed_on->format('l j M Y') . ($mix->operator_name ? ' by ' . $mix->operator_name : '') . ($mix->formula ? ' · formula ' . $mix->formula->name : ''),
        'crumbs' => ['Feed' => route('feed.index'), $mix->number => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="card">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr><th>Ingredient</th><th class="text-end">kg</th><th class="text-end">Cost</th></tr></thead>
            @foreach ($mix->lines as $l)<tr><td>{{ $l->ingredient->name }}</td><td class="text-end">{{ $n($l->kg) }}</td><td class="text-end">₦{{ number_format($l->cost, 2) }}</td></tr>@endforeach
            <tfoot class="fw-semibold"><tr><td>{{ $n($mix->batch_kg) }} kg = {{ $n($mix->bags) }} bags</td><td class="text-end">{{ $n($mix->lines->sum('kg')) }}</td><td class="text-end">₦{{ number_format($mix->cost_total, 2) }} · ₦{{ number_format($mix->cost_per_bag, 2) }} a bag</td></tr></tfoot>
        </table>
    </div>
    @if ($mix->notes)<p class="text-muted">{{ $mix->notes }}</p>@endif
@endsection
