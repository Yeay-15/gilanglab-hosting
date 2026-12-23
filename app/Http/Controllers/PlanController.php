<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        $plans = Plan::where('is_active', true)->orderBy('ram_limit_mb')->get();

        return view('plans.index', compact('plans'));
    }
}
