<?php

namespace App\Services;

use App\Models\CropPlotCount;
use App\Models\CropSeason;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ProduceLot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Imports the farm's "Tomato Trial Harvest and Profit Tracker" workbook into a crop season, by sheet and column name:
 *  Dashboard   B3 crate net kg; row 5 variety names; row 7 established plants per variety
 *  Weekly_Log  week, date, variety, block, planted, living, flowering, assessed, disease, pest, irrigation minutes, fertigation, notes
 *  Harvest_Log date, week, variety, block, grade, harvested kg, sold kg, price/kg, …, reject kg, …, buyer, notes, sale ref
 *  Costs       date, variety (or Shared), category, description, quantity, unit, unit cost, total
 * Rows graded "Reject" count their harvested kg as reject (the tracker's dashboard missed these); the Reject kg
 * column is added for other grades. Shared costs stay shared and are split by the season's method.
 */
class CropTrackerImporter
{
    public const CATEGORY_MAP = [
        'seeds' => 'seeds', 'seed' => 'seeds', 'nursery' => 'nursery', 'fertiliser' => 'fertiliser', 'fertilizer' => 'fertiliser',
        'fungicide' => 'fungicide', 'insecticide' => 'insecticide', 'labour' => 'labor', 'labor' => 'labor', 'irrigation' => 'irrigation',
        'staking' => 'staking', 'harvesting' => 'harvesting', 'packaging' => 'packaging', 'transport' => 'transport', 'equipment' => 'equipment',
    ];

    public function __construct(private HarvestRecorder $harvests, private ProduceLedger $ledger)
    {
    }

    /** Read and check the workbook; nothing is saved. */
    public function parse(string $path, CropSeason $season): array
    {
        $season->loadMissing('plots.variety', 'crop.varieties');
        $book = IOFactory::load($path);
        $errors = [];
        $sheet = fn ($name) => $book->getSheetByName($name);
        $out = ['crate_kg' => null, 'established' => [], 'weekly' => [], 'harvest' => [], 'costs' => [], 'errors' => &$errors];

        if ($d = $sheet('Dashboard')) {
            $crate = $d->getCell('B3')->getCalculatedValue();
            $out['crate_kg'] = is_numeric($crate) && $crate > 0 ? (float) $crate : null;
            foreach (['B', 'C', 'D', 'E', 'F'] as $col) {
                $name = trim((string) $d->getCell($col . '5')->getValue());
                $est = $d->getCell($col . '7')->getCalculatedValue();
                if ($name !== '' && is_numeric($est) && $est > 0) {
                    $v = $this->variety($season, $name);
                    $v ? $out['established'][$v->id] = (int) $est : $errors[] = "Dashboard: variety \"{$name}\" is not in this season.";
                }
            }
        }

        if ($w = $sheet('Weekly_Log')) {
            foreach ($this->rows($w, 13) as $n => $r) {
                if ($this->blank([$r[1], $r[2], $r[5]])) {
                    continue;
                }
                $plot = $this->plot($season, $r[2], $r[3]);
                $date = $this->date($r[1]);
                if (! $plot || ! $date) {
                    $errors[] = "Weekly_Log row {$n}: " . (! $date ? 'no valid date' : "no plot for {$r[2]} {$r[3]}") . '.';
                    continue;
                }
                $out['weekly'][] = ['row' => $n, 'plot_id' => $plot->id, 'counted_on' => $date, 'week_no' => $this->int($r[0]),
                    'living' => $this->int($r[5]), 'flowering' => $this->int($r[6]), 'assessed' => $this->int($r[7]), 'diseased' => $this->int($r[8]),
                    'pest_affected' => $this->int($r[9]), 'irrigation_minutes' => $this->num($r[10]), 'fertigation' => $this->str($r[11]), 'notes' => $this->str($r[12])];
            }
        }

        $grades = $season->crop->gradeList();
        if ($h = $sheet('Harvest_Log')) {
            foreach ($this->rows($h, 14) as $n => $r) {
                if ($this->blank([$r[0], $r[2], $r[5], $r[9]])) {
                    continue;
                }
                $plot = $this->plot($season, $r[2], $r[3]);
                $date = $this->date($r[0]);
                $grade = collect($grades)->first(fn ($g) => strcasecmp($g, trim((string) $r[4])) === 0);
                $kg = (float) $this->num($r[5]);
                $reject = (float) $this->num($r[9]);
                if (! $plot || ! $date || (! $grade && $kg > 0)) {
                    $errors[] = "Harvest_Log row {$n}: " . (! $date ? 'no valid date' : (! $plot ? "no plot for {$r[2]} {$r[3]}" : "unknown grade \"{$r[4]}\"")) . '.';
                    continue;
                }
                $g = [];
                if ($grade && HarvestRecorder::isReject($grade)) {
                    $g[$grade] = max($kg, $reject);
                } else {
                    if ($grade && $kg > 0) {
                        $g[$grade] = $kg;
                    }
                    $rejectGrade = collect($grades)->first(fn ($x) => HarvestRecorder::isReject($x));
                    if ($reject > 0 && $rejectGrade) {
                        $g[$rejectGrade] = $reject;
                    }
                }
                $out['harvest'][] = ['row' => $n, 'plot_id' => $plot->id, 'date' => $date, 'grades' => $g, 'sold_kg' => (float) $this->num($r[6]),
                    'price' => $this->num($r[7]), 'grade' => $grade, 'buyer' => $this->str($r[11]), 'notes' => $this->str($r[12]), 'reference' => $this->str($r[13])];
            }
        }

        if ($c = $sheet('Costs')) {
            foreach ($this->rows($c, 8) as $n => $r) {
                $qty = $this->num($r[4]);
                $unitCost = $this->num($r[6]);
                $total = is_numeric($r[7]) && $r[7] > 0 ? (float) $r[7] : ($qty !== null && $unitCost !== null ? $qty * $unitCost : null);
                if ($this->blank([$r[0], $r[2], $r[3]]) && ! $total) {
                    continue;
                }
                $date = $this->date($r[0]);
                $vname = trim((string) $r[1]);
                $variety = $vname === '' || strcasecmp($vname, 'Shared') === 0 ? null : $this->variety($season, $vname);
                if (! $date || ! $total || ($vname !== '' && strcasecmp($vname, 'Shared') !== 0 && ! $variety)) {
                    $errors[] = "Costs row {$n}: " . (! $date ? 'no valid date' : (! $total ? 'no amount' : "variety \"{$vname}\" is not in this season")) . '.';
                    continue;
                }
                $out['costs'][] = ['row' => $n, 'date' => $date, 'variety_id' => $variety?->id,
                    'category' => self::CATEGORY_MAP[strtolower(trim((string) $r[2]))] ?? 'other', 'description' => $this->str($r[3]),
                    'quantity' => $qty, 'unit' => $this->str($r[5]), 'unit_cost' => $unitCost, 'amount' => round($total, 2)];
            }
        }

        $out['summary'] = ['weekly' => count($out['weekly']), 'harvest_rows' => count($out['harvest']),
            'harvest_kg' => round(collect($out['harvest'])->sum(fn ($r) => array_sum($r['grades'])), 3),
            'sold_kg' => round(collect($out['harvest'])->sum('sold_kg'), 3),
            'costs' => count($out['costs']), 'cost_total' => round(collect($out['costs'])->sum('amount'), 2),
            'shared_costs' => round(collect($out['costs'])->whereNull('variety_id')->sum('amount'), 2),
            'established' => array_sum($out['established']), 'crate_kg' => $out['crate_kg'], 'errors' => count($errors)];
        unset($out['errors']);
        $out['errors'] = $errors;

        return $out;
    }

    /** Save a parsed workbook into the season. */
    public function apply(array $parsed, CropSeason $season, ?User $user): array
    {
        return DB::transaction(function () use ($parsed, $season, $user) {
            $season->load('plots');
            if ($parsed['crate_kg']) {
                $season->update(['crate_kg' => $parsed['crate_kg']]);
            }
            foreach ($parsed['established'] as $vid => $total) {
                $plots = $season->plots->where('crop_variety_id', (int) $vid)->values();
                $planted = max(1, $plots->sum('planted_stands'));
                $left = $total;
                foreach ($plots as $i => $p) {
                    $n = $i === $plots->count() - 1 ? $left : (int) round($total * $p->planted_stands / $planted);
                    $p->update(['established_stands' => max(0, $n)]);
                    $left -= $n;
                }
            }
            foreach ($parsed['weekly'] as $w) {
                CropPlotCount::create(collect($w)->except('row')->all() + ['crop_season_id' => $season->id, 'crop_plot_id' => $w['plot_id'], 'user_id' => $user?->id]);
            }

            $saleErrors = [];
            foreach (collect($parsed['harvest'])->groupBy('date') as $date => $rows) {
                $byPlot = [];
                foreach ($rows as $r) {
                    foreach ($r['grades'] as $g => $kg) {
                        $byPlot[$r['plot_id']][$g] = ($byPlot[$r['plot_id']][$g] ?? 0) + $kg;
                    }
                }
                $session = array_map(fn ($pid) => ['plot_id' => $pid, 'grades' => $byPlot[$pid]], array_keys(array_filter($byPlot, fn ($g) => array_sum($g) > 0)));
                $this->harvests->record($season, $date, $session, [], 'Imported from the tracker workbook', $user, null,
                    $date < DiaryRecorder::today() ? 'Imported from the Excel tracker' : null, 'Imported from the Excel tracker');

                foreach ($rows as $r) {
                    if ($r['sold_kg'] <= 0) {
                        continue;
                    }
                    $lot = ProduceLot::where('crop_season_id', $season->id)->where('crop_plot_id', $r['plot_id'])->whereDate('produced_on', $date)
                        ->when($r['grade'], fn ($q) => $q->where('grade', $r['grade']))->where('on_hand', '>', 0)->orderByDesc('on_hand')->first();
                    if (! $lot || $lot->on_hand + 0.0005 < $r['sold_kg']) {
                        $saleErrors[] = "Harvest_Log row {$r['row']}: sold {$r['sold_kg']} kg is more than was harvested in that lot; sale not imported.";
                        continue;
                    }
                    $buyer = $r['buyer'] ? Customer::firstOrCreate(['name' => $r['buyer']]) : null;
                    $this->ledger->move($lot, 'sold', $r['sold_kg'], $date, ['unit_price' => $r['price'], 'customer_id' => $buyer?->id,
                        'reference' => $r['reference'], 'reason' => 'Imported from the tracker', 'user_id' => $user?->id]);
                }
            }

            foreach ($parsed['costs'] as $c) {
                Expense::create(['enterprise' => 'crops', 'crop_season_id' => $season->id, 'crop_variety_id' => $c['variety_id'], 'expense_date' => $c['date'],
                    'category' => $c['category'], 'description' => $c['description'], 'quantity' => $c['quantity'], 'unit' => $c['unit'],
                    'unit_cost' => $c['unit_cost'], 'amount' => $c['amount'], 'created_by' => $user?->id]);
            }

            return $saleErrors;
        });
    }

    private function rows($ws, int $cols): \Generator
    {
        $max = $ws->getHighestDataRow();
        for ($row = 4; $row <= $max; $row++) {
            $vals = [];
            for ($c = 1; $c <= $cols; $c++) {
                $cell = $ws->getCell([$c, $row]);
                $v = $cell->getValue();
                if (is_string($v) && str_starts_with($v, '=')) {
                    try {
                        $v = $cell->getCalculatedValue();
                    } catch (\Throwable $e) {
                        $v = null;
                    }
                }
                $vals[] = $v;
            }
            yield $row => $vals;
        }
    }

    private function variety(CropSeason $season, string $name)
    {
        $norm = fn ($s) => strtolower(preg_replace('/\s+/', '', $s));

        return $season->crop->varieties->first(fn ($v) => $norm($v->name) === $norm($name) || ($v->code && $norm($v->code) === $norm($name)));
    }

    private function plot(CropSeason $season, $variety, $block)
    {
        $v = $variety ? $this->variety($season, (string) $variety) : null;
        $b = (int) preg_replace('/\D/', '', (string) $block);

        return $v && $b ? $season->plots->first(fn ($p) => $p->crop_variety_id === $v->id && $p->block_no === $b) : null;
    }

    private function date($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            return is_numeric($v) ? Carbon::instance(ExcelDate::excelToDateTimeObject($v))->toDateString() : Carbon::parse($v)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function num($v): ?float
    {
        return is_numeric($v) ? (float) $v : null;
    }

    private function int($v): ?int
    {
        return is_numeric($v) ? (int) round($v) : null;
    }

    private function str($v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, 1000);
    }

    private function blank(array $vals): bool
    {
        return collect($vals)->every(fn ($v) => $v === null || $v === '' || $v === 0 || $v === 0.0);
    }
}
