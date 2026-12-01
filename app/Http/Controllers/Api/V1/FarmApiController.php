<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AppString;
use App\Models\CropSeason;
use App\Models\DiaryEntry;
use App\Models\Flock;
use App\Models\LandUnit;
use App\Models\WaterSource;
use App\Models\WaterUse;
use App\Models\Worker;
use App\Services\AlertCenter;
use App\Services\DiaryRecorder;
use App\Services\EquipmentBook;
use App\Services\FlockHealth;
use App\Services\DiaryPlanner;
use App\Services\Payroll;
use App\Services\SmsEntry;
use App\Services\WaterBook;
use App\Services\WeatherBook;
use App\Support\AppStrings;
use App\Support\Area;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Mobile app: my day, alerts, weather, diary (with photos and voice notes), attendance scans, water, app wording, SMS inbound. */
class FarmApiController extends ApiController
{
    /** Public: app wording in a language (farm-edited, falls back to English). */
    public function strings(Request $request)
    {
        $lang = in_array($request->query('lang'), ['en', 'yo', 'pcm'], true) ? $request->query('lang') : 'en';
        $rows = AppString::all()->keyBy('key');
        $out = [];
        foreach (AppStrings::DEFAULTS as $key => $def) {
            $r = $rows[$key] ?? null;
            $out[$key] = ($lang !== 'en' ? ($r?->{$lang} ?: $def[$lang] ?? null) : null) ?: ($r?->en ?: $def['en']);
        }

        return $this->ok($out, null, ['lang' => $lang, 'checked' => $lang === 'en' ? true : AppString::whereNotNull($lang . '_checked_by')->exists()]);
    }

    /** Everything for today on one screen. */
    public function myDay(Request $request)
    {
        $u = $request->user();
        $today = DiaryRecorder::today();
        $t = Carbon::parse($today);
        $work = [];
        if ($u->can('View diary')) {
            foreach (app(DiaryPlanner::class)->forDay($today) as $plan) {
                foreach ($plan['items'] as $it) {
                    if (! $it['complete']) {
                        $work[] = ['season_id' => $plan['season']->id, 'season' => $plan['season']->name, 'activity' => $it['activity']->name, 'activity_type' => $it['activity']->activity_type ?? null,
                            'template_id' => $it['activity']->id, 'done' => $it['done'], 'required' => $it['required']];
                    }
                }
            }
        }
        $vacc = $u->can('View health') ? app(FlockHealth::class)->dueAcrossFlocks()->filter(fn ($r) => $r['due']->lte($t->copy()->addDays(3)))
            ->map(fn ($r) => ['flock_id' => $r['flock']->id, 'flock' => $r['flock']->display_name, 'vaccine' => $r['item']->vaccine ?? '', 'due' => $r['due']->toDateString(), 'status' => $r['status']])->values() : [];
        $service = $u->can('View equipment') ? app(EquipmentBook::class)->due()->where('status', '!=', 'ok')->map(fn ($r) => ['equipment' => $r['equipment']->label(), 'task' => $r['schedule']->task, 'status' => $r['status']])->values() : [];
        $weather = app(WeatherBook::class);
        $fc = $weather->forecast()->first();

        return $this->ok([
            'date' => $today, 'greeting_name' => \Illuminate\Support\Str::before((string) $u->name, ' '),
            'alerts' => $this->alertList($u)->take(10)->values(), 'work' => $work, 'vaccinations' => $vacc, 'services' => $service,
            'weather' => $fc ? ['t_max' => $fc->t_max, 't_min' => $fc->t_min, 'rain_mm' => $fc->rain_mm, 'rain_chance' => $fc->rain_chance, 'wind_kmh' => $fc->wind_kmh] : null,
            'advice' => collect($weather->advice())->filter(fn ($a) => $a['day']->lte($t->copy()->addDay()))->map(fn ($a) => ['level' => $a['level'], 'title' => $a['title'], 'message' => $a['message'], 'day' => $a['day']->toDateString()])->values(),
        ]);
    }

    private function alertList($u)
    {
        return app(AlertCenter::class)->forUser($u)->map(fn ($a) => ['key' => $a['key'], 'module' => $a['module'], 'level' => $a['level'], 'title' => $a['title'], 'message' => $a['message'], 'url' => $a['url']]);
    }

    public function alerts(Request $request)
    {
        return $this->ok($this->alertList($request->user())->values());
    }

    public function dismissAlert(Request $request)
    {
        $d = $request->validate(['key' => 'required|string|max:191', 'days' => 'nullable|integer|min:1|max:30']);
        app(AlertCenter::class)->dismiss($request->user(), $d['key'], $d['days'] ?? null);

        return $this->ok(null, $d['days'] ?? null ? 'Snoozed.' : 'Dismissed.');
    }

    public function weather()
    {
        $w = app(WeatherBook::class);

        return $this->ok(['days' => $w->forecast()->map(fn ($d) => $d->only(['t_max', 't_min', 'rain_mm', 'rain_chance', 'wind_kmh', 'humidity']) + ['day' => $d->day->toDateString()])->values(),
            'advice' => collect($w->advice())->map(fn ($a) => ['level' => $a['level'], 'title' => $a['title'], 'message' => $a['message'], 'day' => $a['day']->toDateString()])->values(),
            'spray_windows' => collect($w->sprayWindows())->map(fn ($x) => ['from' => $x['from']->format('Y-m-d H:i'), 'to' => $x['to']->format('Y-m-d H:i')])->values()]);
    }

    /** What the diary form needs. */
    public function diaryOptions()
    {
        $this->authorizeTo('Create diary entry');

        return $this->ok([
            'activity_types' => collect(DiaryEntry::TYPES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l, 'needs_area' => in_array($k, DiaryEntry::AREA_TYPES ?? [], true)])->values(),
            'area_units' => collect(Area::UNITS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
            'seasons' => CropSeason::with('plots')->where('closed', false)->orderBy('name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name,
                'plots' => $s->plots->map(fn ($p) => ['id' => $p->id, 'label' => $p->label])->values()]),
            'flocks' => Flock::where('status', 'active')->orderBy('name')->get()->map(fn ($f) => ['id' => $f->id, 'name' => $f->display_name]),
            'lands' => LandUnit::orderBy('name')->get(['id', 'name', 'area_m2']),
            'workers' => Worker::where('active', true)->orderBy('name')->pluck('name'),
        ]);
    }

    public function diary(Request $request)
    {
        $this->authorizeTo('View diary');
        $date = $request->query('date', DiaryRecorder::today());

        return $this->ok(DiaryEntry::with('workers', 'season', 'flock', 'land')->whereDate('entry_date', $date)->orderBy('start_time')->orderBy('id')->get()->map(fn ($e) => [
            'id' => $e->id, 'date' => $e->entry_date->toDateString(), 'activity_type' => $e->activity_type, 'activity' => DiaryEntry::TYPES[$e->activity_type] ?? $e->activity_type,
            'title' => $e->title, 'where' => $e->season?->name ?? $e->flock?->display_name ?? $e->land?->name, 'area' => $e->area_m2 ? Area::summary($e->area_m2) : null,
            'workers' => $e->workers->pluck('name'), 'notes' => $e->notes, 'flags' => $e->review_flags ?? []]));
    }

    /** Record work from the phone: photos and a voice note may be attached; offline entries sent late get a late reason. */
    public function storeDiary(Request $request, DiaryRecorder $recorder)
    {
        $this->authorizeTo('Create diary entry');
        $data = $request->validate([
            'entry_date' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'start_time' => 'nullable|date_format:H:i', 'end_time' => 'nullable|date_format:H:i',
            'activity_type' => ['required', Rule::in(array_keys(DiaryEntry::TYPES))], 'title' => 'required|string|max:255',
            'crop_season_id' => ['nullable', Rule::exists('crop_seasons', 'id')], 'plot_ids' => 'nullable|array', 'plot_ids.*' => ['integer', Rule::exists('crop_plots', 'id')],
            'crop_activity_template_id' => ['nullable', Rule::exists('crop_activity_templates', 'id')], 'land_unit_id' => ['nullable', Rule::exists('land_units', 'id')],
            'flock_id' => ['nullable', Rule::exists('flocks', 'id')], 'area_value' => 'nullable|numeric|min:0', 'area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))],
            'quantity' => 'nullable|numeric|min:0', 'quantity_unit' => 'nullable|string|max:30', 'water_litres' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:3000',
            'workers' => 'nullable|array', 'workers.*.name' => 'nullable|string|max:120', 'workers.*.hours' => 'nullable|numeric|min:0|max:24', 'workers.*.units' => 'nullable|numeric|min:0',
            'photos' => 'nullable|array|max:6', 'photos.*' => 'image|max:8192', 'voice_note' => 'nullable|file|max:15360|mimes:m4a,aac,mp3,mp4,ogg,oga,wav,webm,3gp,amr',
            'voice_seconds' => 'nullable|integer|min:0|max:3600', 'transcript' => 'nullable|string|max:5000', 'transcript_language' => 'nullable|in:en,yo,pcm',
            'late_reason' => 'nullable|string|max:255', 'recorded_offline' => 'nullable|boolean', 'client_id' => 'nullable|string|max:64',
        ]);
        // The same offline entry sent twice is only kept once
        if (! empty($data['client_id']) && ($dup = DiaryEntry::where('notes', 'like', '%[app:' . $data['client_id'] . ']%')->first())) {
            return $this->ok(['id' => $dup->id], 'Already received.');
        }
        if ($data['entry_date'] < DiaryRecorder::today() && blank($data['late_reason'] ?? null)) {
            $data['late_reason'] = ! empty($data['recorded_offline']) ? 'Recorded on the phone without network; sent when back online' : null;
            if (! $data['late_reason']) {
                return $this->fail('This work is being recorded after the day it was done. Say why.', 422, 'late_reason', ['late_reason' => ['Say why this is recorded late.']]);
            }
        }
        if (! empty($data['client_id'])) {
            $data['notes'] = trim(($data['notes'] ?? '') . ' [app:' . $data['client_id'] . ']');
        }
        $data['workers'] = array_values(array_filter($data['workers'] ?? [], fn ($w) => filled($w['name'] ?? null)));
        $entry = $recorder->save(collect($data)->except(['photos', 'voice_note', 'voice_seconds', 'transcript', 'transcript_language', 'recorded_offline', 'client_id'])->all(),
            null, $request->user(), null, $request->file('photos', []));
        if ($request->hasFile('voice_note')) {
            $entry->voiceNotes()->create(['path' => $request->file('voice_note')->store('diary-voice', 'public'), 'seconds' => $data['voice_seconds'] ?? null,
                'transcript' => $data['transcript'] ?? null, 'language' => $data['transcript_language'] ?? null]);
        }

        return $this->ok(['id' => $entry->id, 'flags' => $entry->review_flags ?? []], 'Work recorded.', [], 201);
    }

    public function scan(Request $request, Payroll $payroll)
    {
        $this->authorizeTo('Record attendance');
        $d = $request->validate(['code' => 'required|string|max:300']);
        $token = \Illuminate\Support\Str::afterLast(rtrim($d['code'], '/'), '/');
        $w = Worker::where('card_token', $token)->where('active', true)->first();
        if (! $w) {
            return $this->fail('This card is not recognised.', 404, 'unknown_card');
        }

        return $this->ok(['worker' => $w->name], $payroll->scan($w, $request->user()));
    }

    public function waterOptions()
    {
        $this->authorizeTo('Record water');

        return $this->ok(['purposes' => collect(WaterUse::PURPOSES)->map(fn ($l, $k) => ['key' => $k, 'label' => $l, 'needs_area' => in_array($k, WaterUse::AREA_PURPOSES, true), 'needs_flock' => $k === 'poultry_drinking'])->values(),
            'sources' => WaterSource::where('active', true)->orderBy('name')->get(['id', 'name', 'pump_flow_lph']),
            'flocks' => Flock::where('status', 'active')->orderBy('name')->get()->map(fn ($f) => ['id' => $f->id, 'name' => $f->display_name]),
            'seasons' => CropSeason::where('closed', false)->orderBy('name')->get(['id', 'name']), 'lands' => LandUnit::orderBy('name')->get(['id', 'name'])]);
    }

    public function storeWater(Request $request, WaterBook $book)
    {
        $this->authorizeTo('Record water');
        $d = $request->validate(['used_on' => 'required|date|before_or_equal:' . DiaryRecorder::today(), 'purpose' => ['required', Rule::in(array_keys(WaterUse::PURPOSES))],
            'method' => ['required', Rule::in(['meter', 'pump_minutes', 'containers', 'tank', 'estimate'])], 'litres' => 'nullable|numeric|min:0', 'pump_minutes' => 'nullable|numeric|min:0',
            'containers' => 'nullable|numeric|min:0', 'container_litres' => 'nullable|numeric|min:0', 'water_source_id' => 'nullable|exists:water_sources,id', 'flock_id' => 'nullable|exists:flocks,id',
            'crop_season_id' => 'nullable|exists:crop_seasons,id', 'land_unit_id' => 'nullable|exists:land_units,id', 'area_value' => 'nullable|numeric|min:0',
            'area_unit' => ['nullable', Rule::in(array_keys(Area::UNITS))], 'notes' => 'nullable|string|max:500']);
        $use = $book->recordUse($d, $request->user());

        return $this->ok(['id' => $use->id, 'litres' => $use->litres], number_format($use->litres) . ' litres recorded.', [], 201);
    }

    /** SMS provider webhook (no login; protected by the shared token in the URL). Accepts Africa's Talking (from/text) and Termii (sender/message). */
    public function smsInbound(Request $request, SmsEntry $sms)
    {
        $expected = config('services.sms.webhook_token');
        abort_unless($expected && hash_equals($expected, (string) $request->query('token')), 403);
        $from = $request->input('from', $request->input('sender', $request->input('phone')));
        $text = $request->input('text', $request->input('message', $request->input('body')));
        if (! $from || $text === null) {
            return $this->fail('Missing sender or text.', 422);
        }
        $reply = $sms->receive((string) $from, (string) $text, $request->input('id', $request->input('message_id')));

        return $this->ok(['reply' => $reply]);
    }
}
