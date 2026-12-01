@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-qr-code-line', 'title' => 'Staff cards', 'subtitle' => 'Print, cut out and laminate. A supervisor signed in on a phone scans a card to clock that worker in, and again to clock them out.',
        'crumbs' => ['Labour' => route('labour.index'), 'Staff cards' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="d-flex flex-wrap gap-3">
        @foreach ($workers as $w)
            <div class="border rounded p-3 text-center" style="width:220px;break-inside:avoid">
                <div class="fw-semibold">{{ \App\Support\FarmSettings::text('farm_name') }}</div>
                <div class="qr my-2 d-inline-block" data-url="{{ route('labour.scan', $w->card_token) }}"></div>
                <div class="fw-bold">{{ $w->name }}</div><div class="fs-12 text-muted">{{ $w->job_title }}</div>
            </div>
        @endforeach
    </div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/qrcode-generator/qrcode.js') }}"></script>
<script>document.querySelectorAll('.qr').forEach(function (el) { var q = qrcode(0, 'M'); q.addData(el.dataset.url); q.make(); el.innerHTML = q.createSvgTag(4, 0); });</script>
@endpush
