<?php

use App\Models\DailyEntry;
use App\Models\DiaryEntry;
use App\Models\Flock;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\Worker;
use App\Services\DiaryRecorder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function mobileuser(array $perms): User
{
    foreach ($perms as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u = User::factory()->create(['phone_number' => '0803 123 4567']);
    $u->givePermissionTo($perms);

    return $u;
}

it('serves app wording, my day, alerts and weather to the phone', function () {
    $r = $this->getJson('/api/v1/app/strings?lang=yo')->assertOk()->assertJsonPath('meta.checked', false);
    expect($r->json('data')['nav.today'])->toBe('Òní');
    $u = mobileuser(['View diary', 'View health']);
    Sanctum::actingAs($u);
    $this->getJson('/api/v1/my-day')->assertOk()->assertJsonStructure(['data' => ['date', 'alerts', 'work', 'vaccinations', 'services', 'advice']]);
    $this->getJson('/api/v1/alerts')->assertOk();
    $this->getJson('/api/v1/weather')->assertOk()->assertJsonStructure(['data' => ['days', 'advice', 'spray_windows']]);
});

it('records work from the phone with a photo and voice note, once even if sent twice, and late entries from offline', function () {
    Storage::fake('public');
    $u = mobileuser(['View diary', 'Create diary entry']);
    Sanctum::actingAs($u);
    $this->getJson('/api/v1/diary/options')->assertOk()->assertJsonStructure(['data' => ['activity_types', 'seasons', 'flocks', 'lands', 'workers']]);
    $body = ['entry_date' => DiaryRecorder::today(), 'activity_type' => 'cleaning', 'title' => 'Washed drinkers', 'client_id' => 'abc-1',
        'workers' => [['name' => 'Tunde', 'hours' => 2]], 'photos' => [UploadedFile::fake()->image('a.jpg')], 'voice_note' => UploadedFile::fake()->create('n.m4a', 40, 'audio/mp4'),
        'transcript' => 'All drinkers washed', 'transcript_language' => 'en'];
    $this->post('/api/v1/diary', $body, ['Accept' => 'application/json'])->assertCreated();
    $this->post('/api/v1/diary', $body, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('message', 'Already received.');
    $e = DiaryEntry::first();
    expect(DiaryEntry::count())->toBe(1)->and($e->photos)->toHaveCount(1)->and($e->voiceNotes->first()->transcript)->toBe('All drinkers washed')->and($e->voiceNotes->first()->transcript_checked)->toBeFalse();

    $yesterday = Carbon::parse(DiaryRecorder::today())->subDay()->toDateString();
    $this->postJson('/api/v1/diary', ['entry_date' => $yesterday, 'activity_type' => 'cleaning', 'title' => 'x'])->assertStatus(422)->assertJsonPath('errors.late_reason.0', 'Say why this is recorded late.');
    $this->postJson('/api/v1/diary', ['entry_date' => $yesterday, 'activity_type' => 'cleaning', 'title' => 'x', 'recorded_offline' => true, 'client_id' => 'abc-2'])->assertCreated();
});

it('scans staff cards and records water from the phone', function () {
    $u = mobileuser(['Record attendance', 'Record water']);
    Sanctum::actingAs($u);
    $w = Worker::create(['name' => 'Bola', 'pay_type' => 'daily']);
    $this->postJson('/api/v1/attendance/scan', ['code' => url('/labour/scan/' . $w->card_token)])->assertOk()->assertJsonPath('data.worker', 'Bola');
    $this->postJson('/api/v1/attendance/scan', ['code' => 'nonsense'])->assertNotFound();
    $f = Flock::create(['name' => 'Pen A', 'initial_bird_count' => 500, 'current_bird_count' => 500, 'status' => 'active', 'date_of_arrival' => DiaryRecorder::today(), 'age_in_weeks' => 20]);
    $this->postJson('/api/v1/water/uses', ['used_on' => DiaryRecorder::today(), 'purpose' => 'poultry_drinking', 'method' => 'meter', 'litres' => 120, 'flock_id' => $f->id])->assertCreated();
});

it('takes daily flock records by SMS from registered phones', function () {
    config(['services.sms.webhook_token' => 'secret']);
    $u = mobileuser(['Create daily-entry', 'Update daily-entry']);
    $f = Flock::create(['name' => 'Pen A', 'sms_code' => 'A', 'initial_bird_count' => 500, 'current_bird_count' => 500, 'status' => 'active', 'date_of_arrival' => Carbon::parse(DiaryRecorder::today())->subDays(30)->toDateString(), 'age_in_weeks' => 20]);
    $this->postJson('/api/v1/sms/inbound?token=wrong', ['from' => '+2348031234567', 'text' => 'A D2 F3'])->assertForbidden();
    $this->postJson('/api/v1/sms/inbound?token=secret', ['from' => '+2348031234567', 'text' => 'a d2 f3.5 e420 b4'])->assertOk()->assertJsonPath('data.reply', fn ($r) => str_contains($r, 'Recorded Pen A') && str_contains($r, 'Birds now 498'));
    $d = DailyEntry::first();
    expect($d->daily_mortality)->toBe(2)->and((float) $d->daily_feeds)->toBe(3.5)->and($d->eggs_produced)->toBe(420)->and($d->broken_egg)->toBe(4);
    $this->postJson('/api/v1/sms/inbound?token=secret', ['sender' => '2348031234567', 'message' => 'A D2 Q9'])->assertJsonPath('data.reply', fn ($r) => str_contains($r, 'Did not understand "Q9"'));
    $this->postJson('/api/v1/sms/inbound?token=secret', ['from' => '08099999999', 'text' => 'A D1 F2'])->assertJsonPath('data.reply', fn ($r) => str_contains($r, 'not registered'));
    expect(SmsMessage::where('direction', 'in')->count())->toBe(3)->and(SmsMessage::where('direction', 'out')->count())->toBe(3);
});
