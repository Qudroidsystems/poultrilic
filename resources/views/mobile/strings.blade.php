@extends('layouts.page')
@section('page')
    @include('partials.page-header', ['icon' => 'ri-translate-2', 'title' => 'App wording', 'subtitle' => 'What the mobile app says, in English, Yoruba and Pidgin. The Yoruba and Pidgin are first drafts: have a native speaker check and correct them, then write their name below.',
        'crumbs' => ['Settings' => route('settings.index'), 'App wording' => null]])
    @if (! $checked['yo'] || ! $checked['pcm'])<div class="alert alert-warning fs-13">{{ ! $checked['yo'] ? 'Yoruba' : '' }}{{ ! $checked['yo'] && ! $checked['pcm'] ? ' and ' : '' }}{{ ! $checked['pcm'] ? 'Pidgin' : '' }} not yet checked by a native speaker. The app shows a note on unchecked languages.</div>@endif
    <form method="POST" action="{{ route('mobile.strings.save') }}" class="card">@csrf
        <div class="table-responsive"><table class="table table-sm align-middle mb-0 fs-13">
            <thead class="table-light"><tr><th style="width:16%">Where</th><th>English</th><th>Yoruba</th><th>Pidgin</th></tr></thead>
            @foreach ($rows as $r)
                <tr><td class="fs-11 text-muted">{{ $r['key'] }}</td>
                    <td><input name="s[{{ $r['key'] }}][en]" value="{{ $r['en'] }}" class="form-control form-control-sm" required></td>
                    <td><input name="s[{{ $r['key'] }}][yo]" value="{{ $r['yo'] }}" class="form-control form-control-sm"></td>
                    <td><input name="s[{{ $r['key'] }}][pcm]" value="{{ $r['pcm'] }}" class="form-control form-control-sm"></td></tr>
            @endforeach
        </table></div>
        <div class="card-footer row g-2">
            <div class="col-md-4"><input name="yo_checked_by" value="{{ $checked['yo'] }}" class="form-control form-control-sm" placeholder="Yoruba checked by (name)"></div>
            <div class="col-md-4"><input name="pcm_checked_by" value="{{ $checked['pcm'] }}" class="form-control form-control-sm" placeholder="Pidgin checked by (name)"></div>
            <div class="col-md-4"><button class="btn btn-sm btn-primary">Save</button></div>
        </div>
    </form>
@endsection
