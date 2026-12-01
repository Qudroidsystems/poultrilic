<?php

use App\Models\ComplianceDocument;
use App\Models\Expense;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Risk;
use App\Models\User;
use App\Services\AlertCenter;
use App\Services\DiaryRecorder;
use App\Support\ChartOfAccounts;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function riskuser(array $perms = ['View risk and insurance', 'Manage risk and insurance', 'View document vault']): User
{
    foreach (['View risk and insurance', 'Manage risk and insurance', 'View document vault'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    $u = User::factory()->create();
    $u->givePermissionTo($perms);

    return $u;
}

it('keeps policies, claims (paid claims post as income), risks with a heat map, and alerts for renewals', function () {
    ChartOfAccounts::seed();
    $u = riskuser();
    $t = Carbon::parse(DiaryRecorder::today());
    $this->actingAs($u)->post(route('risk.policies.store'), ['insurer' => 'Leadway', 'cover' => 'livestock', 'policy_number' => 'LW-1', 'starts_on' => $t->copy()->subMonths(11)->toDateString(),
        'ends_on' => $t->copy()->addDays(20)->toDateString(), 'sum_insured' => 12000000, 'premium' => 180000, 'premium_paid_on' => $t->copy()->subMonths(11)->toDateString()])->assertSessionHasNoErrors();
    $p = InsurancePolicy::first();
    expect(Expense::where('category', 'insurance')->value('amount'))->toEqual(180000)->and(Expense::where('category', 'insurance')->value('enterprise'))->toBe('poultry');

    $this->actingAs($u)->post(route('risk.claims.store'), ['insurance_policy_id' => $p->id, 'incident_on' => $t->toDateString(), 'description' => 'Flood in house 2', 'amount_claimed' => 400000, 'status' => 'draft'])->assertRedirect();
    $c = InsuranceClaim::first();
    expect($c->number)->toStartWith('CLM-');
    $this->actingAs($u)->put(route('risk.claims.update', $c), ['insurance_policy_id' => $p->id, 'incident_on' => $t->toDateString(), 'description' => 'Flood in house 2', 'amount_claimed' => 400000, 'status' => 'paid'])->assertSessionHasErrors('amount_paid');
    $this->actingAs($u)->put(route('risk.claims.update', $c), ['insurance_policy_id' => $p->id, 'incident_on' => $t->toDateString(), 'description' => 'Flood in house 2', 'amount_claimed' => 400000,
        'status' => 'paid', 'amount_paid' => 350000, 'paid_on' => $t->toDateString()])->assertSessionHasNoErrors();
    $je = JournalEntry::where('source_key', 'claim:' . $c->id)->first();
    expect($je->lines()->where('ledger_account_id', LedgerAccount::key('other_income')->id)->value('credit'))->toEqual(350000);
    $this->actingAs($u)->get(route('risk.evidence', $c))->assertOk()->assertSee('Flood in house 2');

    $this->actingAs($u)->post(route('risk.starter'));
    $this->actingAs($u)->post(route('risk.store'), ['title' => 'Bridge washes out', 'category' => 'weather', 'likelihood' => 4, 'impact' => 5]);
    $r = Risk::where('title', 'Bridge washes out')->first();
    expect($r->score())->toBe(20)->and($r->band())->toBe('high');
    $titles = app(AlertCenter::class)->all(true)->pluck('title')->all();
    expect($titles)->toContain('Insurance ends soon: ' . $p->label())->toContain('High risk with no actions: Bridge washes out');
    $this->actingAs($u)->get(route('risk.index'))->assertOk()->assertSee('Risk map');
});

it('keeps restricted documents out of sight of people without vault access', function () {
    Storage::fake('local');
    $boss = riskuser();
    $staff = riskuser(['View risk and insurance', 'Manage risk and insurance']);
    $this->actingAs($boss)->post(route('risk.documents.store'), ['name' => 'Certificate of occupancy', 'kind' => 'land', 'restricted' => 1, 'file' => UploadedFile::fake()->create('c.pdf', 50, 'application/pdf')]);
    $this->actingAs($boss)->post(route('risk.documents.store'), ['name' => 'Poultry permit', 'kind' => 'permit', 'expires_on' => Carbon::parse(DiaryRecorder::today())->addDays(10)->toDateString()]);
    $secret = ComplianceDocument::where('restricted', true)->first();
    $this->actingAs($staff)->get(route('risk.documents'))->assertOk()->assertSee('Poultry permit')->assertDontSee('Certificate of occupancy');
    $this->actingAs($staff)->get(route('risk.documents.file', $secret))->assertForbidden();
    $this->actingAs($boss)->get(route('risk.documents.file', $secret))->assertOk();
    expect(app(AlertCenter::class)->forUser($staff)->pluck('title')->all())->toContain('Expires soon: Poultry permit');
});
