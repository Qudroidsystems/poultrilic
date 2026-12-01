@extends('layouts.page')
@php use App\Models\BiosecurityRecord as BR; @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-list-check-2', 'title' => 'Biosecurity records', 'subtitle' => 'Every station refresh, cleaning, pest control, disposal, perimeter check and incident.',
        'crumbs' => ['Biosecurity' => route('biosecurity.index'), 'Records' => null], 'actions' => '<button onclick="window.print()" class="btn btn-sm btn-light"><i class="ri-printer-line"></i> Print</button>'])
    <div class="mb-2 d-flex flex-wrap gap-1">
        <a href="{{ route('biosecurity.records') }}" class="btn btn-sm {{ $kind ? 'btn-light' : 'btn-primary' }}">All</a>
        @foreach (BR::KINDS as $k => $l)<a href="{{ route('biosecurity.records', ['kind' => $k]) }}" class="btn btn-sm {{ $kind === $k ? 'btn-primary' : 'btn-light' }}">{{ $l }}</a>@endforeach
    </div>
    <div class="card">@include('biosecurity._records-table')<div class="card-footer">{{ $records->links() }}</div></div>
@endsection
