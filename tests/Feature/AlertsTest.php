<?php

use App\Models\Equipment;
use App\Models\LossEvent;
use App\Models\StoreItem;
use App\Models\User;
use App\Services\AlertCenter;
use App\Services\DiaryRecorder;
use App\Services\EquipmentBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('gathers alerts from the modules, shows each person only what they may see, and lets them dismiss or snooze', function () {
    foreach (['View equipment', 'View losses', 'View store'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $manager = User::factory()->create();
    $manager->givePermissionTo(['View equipment', 'View losses', 'View store']);
    $keeper = User::factory()->create();
    $keeper->givePermissionTo(['View store']);

    $g = app(EquipmentBook::class)->save(['name' => 'Generator', 'category' => 'generator', 'enterprise' => 'poultry', 'meter' => 'none', 'status' => 'broken', 'capitalised' => false, 'funding' => 'opening']);
    StoreItem::create(['name' => 'Disinfectant', 'category' => 'drugs', 'unit' => 'L', 'enterprise' => 'poultry', 'reorder_level' => 5]);
    LossEvent::create(['number' => 'LOSS-2026-0001', 'found_on' => DiaryRecorder::today(), 'kind' => 'theft', 'item_type' => 'cash', 'quantity' => 5000, 'unit' => '₦', 'unit_value' => 1, 'value' => 5000]);

    $center = app(AlertCenter::class);
    $mine = $center->forUser($manager);
    expect($mine->pluck('key')->all())->toContain('equip:broken:' . $g->id, 'store:low:' . StoreItem::first()->id, 'loss:' . LossEvent::first()->id)
        ->and($mine->first()['level'])->toBe('danger');
    expect($center->forUser($keeper)->pluck('module')->unique()->values()->all())->toBe(['store']);

    $this->actingAs($manager)->get(route('alerts.count'))->assertJson(['danger' => 1]);
    $this->actingAs($manager)->post(route('alerts.dismiss'), ['key' => 'equip:broken:' . $g->id]);
    $this->actingAs($manager)->post(route('alerts.dismiss'), ['key' => 'loss:' . LossEvent::first()->id, 'days' => 1]);
    expect($center->forUser($manager)->pluck('key')->all())->toBe(['store:low:' . StoreItem::first()->id])
        ->and($center->forUser($keeper)->count())->toBe(1);
    $this->actingAs($manager)->get(route('alerts.index', ['hidden' => 1]))->assertOk()->assertSee('Generator')->assertSee('snoozed until');
    $this->actingAs($manager)->post(route('alerts.restore'), ['key' => 'equip:broken:' . $g->id]);
    expect($center->forUser($manager)->count())->toBe(2);

    // A repair clears the alert (the cache is dropped after any saved form)
    $this->actingAs($manager)->post(route('alerts.digest'), ['alert_digest' => 'danger']);
    $g->update(['status' => 'in_use']);
    expect($center->all(true)->pluck('key')->all())->not->toContain('equip:broken:' . $g->id);
});

it('emails the daily digest to people who asked for it', function () {
    Mail::fake();
    Permission::findOrCreate('View equipment', 'web');
    $u = User::factory()->create(['alert_digest' => 'all']);
    $u->givePermissionTo('View equipment');
    User::factory()->create(['alert_digest' => 'off']);
    Equipment::create(['name' => 'Pump', 'category' => 'pump', 'status' => 'broken', 'capitalised' => false, 'funding' => 'opening']);
    $this->artisan('alerts:digest')->expectsOutput('1 digest(s) sent.')->assertSuccessful();
});
