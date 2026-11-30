<?php

namespace App\Http\Controllers;

use App\Models\ProduceLot;
use App\Support\FarmSettings;

/** Public page a buyer reaches by scanning a crate or tray label. Shows only what a buyer needs; never costs or staff. */
class TraceController extends Controller
{
    public function show(string $token)
    {
        $lot = ProduceLot::with(['product', 'plot.variety', 'season.crop', 'flock'])->where('qr_token', $token)->firstOrFail();

        return view('produce.trace', ['lot' => $lot, 'farm' => FarmSettings::text('farm_name')]);
    }
}
