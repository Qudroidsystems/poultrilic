@extends('layouts.page')
@php $sym = ['valid' => ['✓', 'success'], 'expiring' => ['!', 'warning'], 'expired' => ['✗', 'danger'], 'failed' => ['✗', 'danger'], 'none' => ['·', 'secondary']]; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-grid-line', 'title' => 'Training matrix', 'subtitle' => '✓ trained · ! refresher due within 30 days · ✗ expired or not passed · · not trained. Red column headings: training required.',
        'crumbs' => ['Procedures' => route('sops.index'), 'Training matrix' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    @include('sops._nav')
    <div class="card"><div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0 fs-13 text-center">
            <thead class="table-light"><tr><th class="text-start">Staff</th>@foreach ($m['sops'] as $s)<th title="{{ $s->title }}" class="{{ $s->high_risk ? 'text-danger' : '' }}"><a href="{{ route('sops.show', $s) }}" class="{{ $s->high_risk ? 'text-danger' : '' }}">{{ $s->code }}</a></th>@endforeach</tr></thead>
            @forelse ($m['workers'] as $w)
                <tr><td class="text-start">{{ $w->name }}<div class="fs-11 text-muted">{{ $w->job_title }}</div></td>
                    @foreach ($m['sops'] as $s)@php [$c, $t] = $sym[$m['cells'][$w->id][$s->id]['status']]; @endphp<td class="text-{{ $t }} fw-bold">{{ $c }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ $m['sops']->count() + 1 }}" class="text-muted">No staff yet.</td></tr>
            @endforelse
        </table>
    </div></div>
@endsection
