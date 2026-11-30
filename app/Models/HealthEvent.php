<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFarm;
use Illuminate\Database\Eloquent\Model;

/** A vaccination, treatment, deworming, supplement, vet visit or disease case for a flock. */
class HealthEvent extends Model
{
    use BelongsToFarm;

    public const KINDS = [
        'vaccination' => ['Vaccination', 'ri-syringe-line', 'primary'],
        'treatment' => ['Treatment (drug)', 'ri-capsule-line', 'warning'],
        'deworming' => ['Deworming', 'ri-bug-line', 'info'],
        'supplement' => ['Vitamins / supplement', 'ri-flask-line', 'success'],
        'vet_visit' => ['Vet visit', 'ri-stethoscope-line', 'secondary'],
        'disease' => ['Disease case / outbreak', 'ri-virus-line', 'danger'],
    ];

    /** Kinds that use a product. */
    public const WITH_PRODUCT = ['vaccination', 'treatment', 'deworming', 'supplement'];

    protected $fillable = ['farm_id', 'number', 'flock_id', 'event_date', 'kind', 'vaccination_programme_item_id', 'due_date', 'store_item_id', 'product_name',
        'quantity', 'unit', 'route', 'birds', 'course_days', 'reason', 'signs', 'vet_name', 'batch_no', 'egg_withdrawal_days', 'meat_withdrawal_days',
        'eggs_ok_from', 'meat_ok_from', 'deaths', 'operator_name', 'expense_id', 'diary_entry_id', 'notes', 'created_by'];

    protected $casts = ['event_date' => 'date', 'due_date' => 'date', 'eggs_ok_from' => 'date', 'meat_ok_from' => 'date', 'quantity' => 'float',
        'birds' => 'integer', 'course_days' => 'integer', 'egg_withdrawal_days' => 'integer', 'meat_withdrawal_days' => 'integer', 'deaths' => 'integer'];

    public function flock()
    {
        return $this->belongsTo(Flock::class);
    }

    public function item()
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    public function programmeItem()
    {
        return $this->belongsTo(VaccinationProgrammeItem::class, 'vaccination_programme_item_id');
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class);
    }

    public function diaryEntry()
    {
        return $this->belongsTo(DiaryEntry::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? ucfirst($this->kind);
    }

    public function icon(): string
    {
        return self::KINDS[$this->kind][1] ?? 'ri-heart-pulse-line';
    }

    public function badge(): string
    {
        return self::KINDS[$this->kind][2] ?? 'secondary';
    }

    public function productLabel(): string
    {
        return $this->item?->name ?? $this->product_name ?? '';
    }

    public function eggsWithheld($on = null): bool
    {
        $d = \Carbon\Carbon::parse($on ?? \App\Services\DiaryRecorder::today())->toDateString();

        return $this->eggs_ok_from && $this->event_date->toDateString() <= $d && $d < $this->eggs_ok_from->toDateString();
    }

    public function meatWithheld($on = null): bool
    {
        $d = \Carbon\Carbon::parse($on ?? \App\Services\DiaryRecorder::today())->toDateString();

        return $this->meat_ok_from && $this->event_date->toDateString() <= $d && $d < $this->meat_ok_from->toDateString();
    }
}
