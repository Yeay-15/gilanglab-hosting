<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        $plans = Plan::withCount('subscriptions')->orderBy('ram_limit_mb')->get();

        return view('admin.plans.index', compact('plans'));
    }

    public function create(): View
    {
        $plan = new Plan([
            'cpu_limit' => 0.5,
            'ram_limit_mb' => 256,
            'disk_quota_mb' => 2048,
            'max_projects' => 1,
            'allow_webhook' => true,
            'is_active' => true,
        ]);

        return view('admin.plans.form', compact('plan'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Plan::create($data);

        return redirect()->route('admin.plans.index')->with('status', 'Plan '.$data['name'].' ditambahkan.');
    }

    public function edit(Plan $plan): View
    {
        return view('admin.plans.form', compact('plan'));
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);

        $plan->update($data);

        return redirect()->route('admin.plans.index')->with('status', 'Plan '.$plan->name.' diperbarui.');
    }

    public function toggleActive(Plan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('status', 'Plan '.$plan->name.' diperbarui.');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->subscriptions()->exists()) {
            return back()->with('error', 'Plan '.$plan->name.' tidak bisa dihapus karena sudah dipakai langganan. Nonaktifkan saja.');
        }

        $name = $plan->name;
        $plan->delete();

        return redirect()->route('admin.plans.index')->with('status', 'Plan '.$name.' dihapus.');
    }

    /**
     * @return array<string,mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'name' => ['required', 'string', 'max:100'],
            'price_monthly_idr' => ['required', 'integer', 'min:0', 'max:100000000'],
            'ram_limit_mb' => ['required', 'integer', 'min:64', 'max:65536'],
            'cpu_limit' => ['required', 'numeric', 'min:0.1', 'max:64'],
            'disk_quota_mb' => ['required', 'integer', 'min:128', 'max:1048576'],
            'max_projects' => ['required', 'integer', 'min:1', 'max:255'],
            'allow_custom_domain' => ['nullable', 'boolean'],
            'max_custom_domains' => ['nullable', 'integer', 'min:0', 'max:255'],
            'allow_webhook' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['allow_custom_domain'] = $request->boolean('allow_custom_domain');
        $data['allow_webhook'] = $request->boolean('allow_webhook');
        $data['is_active'] = $request->boolean('is_active');
        $data['max_custom_domains'] = $data['allow_custom_domain']
            ? max(1, (int) ($data['max_custom_domains'] ?? 1))
            : 0;

        return $data;
    }
}
