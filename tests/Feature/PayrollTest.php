<?php

use App\Models\Attendance;
use App\Models\CropSeason;
use App\Models\Expense;
use App\Models\PayRun;
use App\Models\TaskRate;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkTicket;
use App\Services\DiaryRecorder;
use App\Services\Payroll;
use App\Support\ChartOfAccounts;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function payuser(): User
{
    $u = User::factory()->create();
    foreach (['View labour', 'Record attendance', 'Approve work', 'Run payroll', 'Manage pay rates', 'View SOPs', 'Manage staff list'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u->givePermissionTo(['View labour', 'Record attendance', 'Approve work', 'Run payroll', 'Manage pay rates', 'View SOPs', 'Manage staff list']);

    return $u;
}

it('pays salary, daily and task workers with advances and deductions, and charges labour to the right enterprise', function () {
    ChartOfAccounts::seed();
    $u = payuser();
    $m = Carbon::parse(DiaryRecorder::today())->subMonthNoOverflow()->startOfMonth();   // last month, a whole month
    $from = $m->toDateString();
    $to = $m->copy()->endOfMonth()->toDateString();

    $bola = Worker::create(['name' => 'Bola', 'pay_type' => 'monthly', 'monthly_salary' => 80000, 'enterprise' => 'poultry', 'paye_monthly' => 1500, 'pension_pct' => 8, 'pay_method' => 'transfer']);
    $musa = Worker::create(['name' => 'Musa', 'pay_type' => 'daily', 'daily_rate' => 3000, 'enterprise' => 'general']);
    $ade = Worker::create(['name' => 'Ade', 'pay_type' => 'piece', 'enterprise' => 'crops']);
    expect($bola->card_token)->toHaveLength(24);

    // Musa: 10 days present + 2 half days = 11 days
    for ($i = 0; $i < 12; $i++) {
        Attendance::create(['worker_id' => $musa->id, 'day' => $m->copy()->addDays($i)->toDateString(), 'status' => $i < 10 ? 'present' : 'half']);
    }
    // Ade: weeding from the diary, 6 h at ₦500/h on a crop season, and one rejected ticket
    $season = CropSeason::create(['name' => 'Tomato trial', 'crop_id' => \App\Models\Crop::create(['name' => 'Tomato', 'slug' => 'tomato'])->id, 'sowing_date' => $from]);
    TaskRate::create(['name' => 'Weeding', 'activity_type' => 'weeding', 'unit' => 'hour', 'rate' => 500]);
    app(\App\Services\DiaryRecorder::class)->save(['entry_date' => $m->copy()->addDays(3)->toDateString(), 'activity_type' => 'weeding', 'title' => 'Weeding block 1', 'crop_season_id' => $season->id,
        'area_value' => 500, 'area_unit' => 'm2', 'workers' => [['name' => 'Ade', 'hours' => 6]], 'late_reason' => 'test'], null, $u);
    $this->actingAs($u)->post(route('labour.tickets.make'), ['from' => $from, 'to' => $to])->assertSessionHasNoErrors();
    $t = WorkTicket::first();
    expect($t->amount)->toEqual(3000.0)->and($t->enterprise)->toBe('crops')->and($t->crop_season_id)->toBe($season->id);
    $this->actingAs($u)->post(route('labour.tickets.make'), ['from' => $from, 'to' => $to]);
    expect(WorkTicket::count())->toBe(1);   // not made twice
    $this->actingAs($u)->post(route('labour.tickets.decide'), ['ids' => [$t->id], 'decision' => 'approved']);

    // Advance of ₦10,000 to Musa (charged to labour when given)
    $this->actingAs($u)->post(route('labour.advances.store'), ['worker_id' => $musa->id, 'given_on' => $m->copy()->addDays(5)->toDateString(), 'amount' => 10000, 'method' => 'cash'])->assertSessionHasNoErrors();

    $this->actingAs($u)->post(route('labour.runs.store'), ['period_from' => $from, 'period_to' => $to])->assertRedirect();
    $run = PayRun::first();
    $lines = $run->lines()->get()->keyBy(fn ($l) => $l->worker->name);
    expect($lines['Bola']->salary)->toEqual(80000.0)->and($lines['Bola']->pension)->toEqual(6400.0)->and($lines['Bola']->net)->toEqual(80000 - 1500 - 6400.0)
        ->and($lines['Musa']->days_worked)->toEqual(11.0)->and($lines['Musa']->gross)->toEqual(33000.0)->and($lines['Musa']->net)->toEqual(23000.0)
        ->and($lines['Ade']->ticket_pay)->toEqual(3000.0);
    $this->actingAs($u)->post(route('labour.runs.store'), ['period_from' => $from, 'period_to' => $to])->assertSessionHasErrors('period_from');

    // Bonus on a draft, then approve
    $this->actingAs($u)->put(route('labour.line.update', $lines['Ade']), ['bonus' => 500, 'method' => 'cash']);
    expect($lines['Ade']->fresh()->net)->toEqual(3500.0);
    $this->actingAs($u)->post(route('labour.run.approve', $run))->assertSessionHasNoErrors();
    expect($t->fresh()->pay_run_id)->toBe($run->id)->and(\App\Models\WorkerAdvance::first()->deducted)->toEqual(10000.0);

    // Cash needs a signature; transfers need a reference
    $paid = Carbon::parse(DiaryRecorder::today())->toDateString();
    $this->actingAs($u)->post(route('labour.line.pay', $lines['Ade']), ['method' => 'cash', 'paid_on' => $paid])->assertSessionHasErrors('signed');
    $this->actingAs($u)->post(route('labour.line.pay', $lines['Bola']), ['method' => 'transfer', 'paid_on' => $paid])->assertSessionHasErrors('reference');
    $this->actingAs($u)->post(route('labour.line.pay', $lines['Ade']), ['method' => 'cash', 'paid_on' => $paid, 'signed' => 1])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('labour.line.pay', $lines['Bola']), ['method' => 'transfer', 'paid_on' => $paid, 'reference' => 'TRF123'])->assertSessionHasNoErrors();
    $this->actingAs($u)->post(route('labour.line.pay', $lines['Musa']), ['method' => 'cash', 'paid_on' => $paid, 'signed' => 1]);
    expect($run->fresh()->status)->toBe('paid');

    // Ade's wages are a crop cost on the season (ticket part) — bonus goes to his own enterprise (crops)
    expect(Expense::where('category', 'labor')->where('crop_season_id', $season->id)->sum('amount'))->toEqual(3000)
        ->and(Expense::where('category', 'labor')->where('description', 'like', '%Bola%')->value('enterprise'))->toBe('poultry');

    $this->actingAs($u)->post(route('labour.run.remit', $run), ['paid_on' => $paid, 'method' => 'transfer'])->assertSessionHasNoErrors();
    // Labour cost = gross pay of everyone: 80,000 + 33,000 + 3,500
    expect(round(Expense::where('category', 'labor')->sum('amount')))->toEqual(116500.0);

    $this->actingAs($u)->get(route('labour.run', $run))->assertOk()->assertSee('Bola');
    $this->actingAs($u)->get(route('labour.payslip', $lines['Bola']))->assertOk()->assertSee('Net pay');
    $this->actingAs($u)->get(route('labour.run.sheet', $run))->assertOk();
    $this->actingAs($u)->get(route('labour.index', ['from' => $from, 'to' => $paid]))->assertOk()->assertSee('Tomato trial');
});

it('takes attendance by roll call and by card scan', function () {
    $u = payuser();
    $w = Worker::create(['name' => 'Tunde', 'pay_type' => 'daily', 'daily_rate' => 3000]);
    $today = DiaryRecorder::today();
    $this->actingAs($u)->post(route('labour.attendance.save'), ['date' => $today, 'rows' => [$w->id => ['status' => 'sick']]])->assertSessionHasNoErrors();
    expect(Attendance::first()->status)->toBe('sick');
    Attendance::query()->delete();
    $this->actingAs($u)->get(route('labour.scan', $w->card_token))->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'clocked in'));
    $this->actingAs($u)->get(route('labour.scan', $w->card_token))->assertSessionHas('success', fn ($m) => str_contains($m, 'clocked out'));
    expect(Attendance::first()->clock_out)->not->toBeNull();
    $this->actingAs($u)->get(route('labour.attendance'))->assertOk()->assertSee('Tunde');
    $this->actingAs($u)->get(route('labour.cards'))->assertOk();
});
