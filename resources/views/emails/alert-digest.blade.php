<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:auto;color:#1f2937">
    <h2 style="margin:0 0 4px">{{ $farm }}: what needs attention</h2>
    <p style="color:#6b7280;margin:0 0 16px">{{ $date }} · {{ $alerts->count() }} alert{{ $alerts->count() === 1 ? '' : 's' }}</p>
    @foreach ($alerts->groupBy('module') as $module => $items)
        <h3 style="font-size:15px;margin:16px 0 6px">{{ \App\Services\AlertCenter::MODULES[$module] ?? $module }}</h3>
        @foreach ($items as $a)
            <div style="border-left:4px solid {{ ['danger' => '#dc2626', 'warning' => '#d97706', 'info' => '#2563eb'][$a['level']] }};padding:6px 10px;margin:0 0 6px;background:#f9fafb">
                <strong>@if ($a['url'])<a href="{{ $a['url'] }}" style="color:#111827">{{ $a['title'] }}</a>@else{{ $a['title'] }}@endif</strong><br><span style="color:#4b5563;font-size:13px">{{ $a['message'] }}</span>
            </div>
        @endforeach
    @endforeach
    <p style="color:#9ca3af;font-size:12px;margin-top:20px">Change or stop this email on the Alerts page in Poultrilic.</p>
</div>
