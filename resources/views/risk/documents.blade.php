@extends('layouts.page')
@php use App\Models\ComplianceDocument as CD; $can = auth()->user()->can('Manage risk and insurance'); $t = \Carbon\Carbon::parse($today); @endphp
@section('page')
    @include('partials.page-header', ['icon' => 'ri-folder-shield-2-line', 'title' => 'Permits and documents', 'subtitle' => 'Permits, licences, certificates, registrations, contracts and land papers, with expiry reminders.' . ($vault ? ' Restricted documents are shown because you can open the vault.' : ''),
        'crumbs' => ['Risk' => route('risk.index'), 'Documents' => null]])
    @include('risk._nav')
    <div class="row g-3">
        <div class="col-xl-8"><div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0 fs-13">
            <thead class="table-light"><tr><th>Document</th><th>Issued by</th><th>Number</th><th>Expires</th><th></th></tr></thead>
            @forelse ($docs as $d)
                <tr><td>{{ $d->name }}{{ $d->restricted ? ' 🔒' : '' }}<div class="fs-11 text-muted">{{ CD::KINDS[$d->kind] }}</div></td><td>{{ $d->issuer }}</td><td>{{ $d->number }}</td>
                    <td class="{{ $d->expires_on && $d->expires_on->lt($t) ? 'text-danger fw-semibold' : ($d->expires_on && $d->expires_on->lte($t->copy()->addDays(45)) ? 'text-warning fw-semibold' : '') }}">{{ $d->expires_on?->format('j M Y') ?? '—' }}</td>
                    <td class="text-nowrap">@if ($d->file_path)<a href="{{ route('risk.documents.file', $d) }}"><i class="ri-file-download-line"></i></a>@endif @if ($can)<a href="#dc{{ $d->id }}" data-bs-toggle="collapse"><i class="ri-edit-line"></i></a>@endif</td></tr>
                @if ($can)<tr class="collapse" id="dc{{ $d->id }}"><td colspan="5"><form method="POST" action="{{ route('risk.documents.update', $d) }}" enctype="multipart/form-data" class="row g-1">@csrf @method('PUT') @include('risk._doc-fields', ['d' => $d])<div class="col-12"><button class="btn btn-sm btn-primary">Save</button></div></form></td></tr>@endif
            @empty
                <tr><td colspan="5" class="text-muted text-center">No documents yet.</td></tr>
            @endforelse
        </table></div></div></div>
        @if ($can)<div class="col-xl-4"><div class="card"><div class="card-header"><h5 class="card-title mb-0">Add a document</h5></div>
            <form method="POST" action="{{ route('risk.documents.store') }}" enctype="multipart/form-data" class="card-body row g-2">@csrf @include('risk._doc-fields', ['d' => null])<div class="col-12"><button class="btn btn-sm btn-success">Save</button></div></form></div></div>@endif
    </div>
@endsection
