<?php

namespace App\Http\Controllers;

use App\Models\Commission;
use App\Models\CommissionRate;
use App\Models\Property;
use App\Models\RealEstateUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminCommissionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'owner' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = trim($filters['q'] ?? '');
        $owners = RealEstateUser::where('role', 'agent')->with('agentProfile')->withCount('properties');
        foreach (preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $owners->where(function ($owner) use ($term) {
                $owner->where('email', 'like', '%'.$term.'%')
                    ->orWhereHas('agentProfile', function ($profile) use ($term) {
                        $profile->where('first_name', 'like', '%'.$term.'%')
                            ->orWhere('last_name', 'like', '%'.$term.'%')
                            ->orWhere('agency_name', 'like', '%'.$term.'%');
                    });
            });
        }
        $selectedOwner = isset($filters['owner'])
            ? RealEstateUser::where('role', 'agent')->with('agentProfile')->findOrFail($filters['owner'])
            : null;

        return view('admin.commissions', [
            'owners' => $owners->orderBy('email')->orderBy('id')->paginate(config('app.pagination_per_page'), ['*'], 'owners_page')->withQueryString(),
            'selectedOwner' => $selectedOwner,
            'search' => $query,
            'categoryRates' => $selectedOwner ? DB::table('category_commission_rates')->pluck('percentage', 'category') : collect(),
            'properties' => $selectedOwner?->properties()->orderByDesc('id')->paginate(config('app.pagination_per_page'), ['*'], 'properties_page')->withQueryString(),
            'commissions' => Commission::with(['agent', 'payment'])
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(config('app.pagination_per_page'), ['*'], 'commissions_page')->withQueryString(),
        ]);
    }

    public function updateProperty(Request $request, Property $property)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $data = $request->validate(['percentage' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2']]);
        $property->forceFill(['approved_commission_rate' => $data['percentage']])->save();

        return back()->with('success', __('Property commission rate updated.'));
    }

    public function updateCategory(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(config('commissions.category_rates')))],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);
        DB::table('category_commission_rates')->updateOrInsert(
            ['category' => $data['category']],
            ['percentage' => $data['percentage'], 'updated_at' => now(), 'created_at' => now()]
        );

        return back()->with('success', __('Category commission rate updated.'));
    }

    public function storeRate(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $data = $request->validate([
            'agent_id' => ['required', 'exists:real_estate_users,id'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        abort_unless(RealEstateUser::whereKey($data['agent_id'])->where('role', 'agent')->exists(), 422);

        DB::transaction(function () use ($data, $request) {
            if ($request->boolean('active')) {
                CommissionRate::where('agent_id', $data['agent_id'])
                    ->where('active', true)->update(['active' => false]);
            }
            CommissionRate::create([
                'agent_id' => $data['agent_id'],
                'percentage' => $data['percentage'],
                'active' => $request->boolean('active'),
            ]);
        });

        return back()->with('success', __('Commission rate saved.'));
    }

    public function updateRate(Request $request, CommissionRate $rate)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $data = $request->validate([
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($rate, $data, $request) {
            if ($request->boolean('active')) {
                CommissionRate::where('agent_id', $rate->agent_id)
                    ->where('active', true)->update(['active' => false]);
            }

            $rate->update([
                'percentage' => $data['percentage'],
                'active' => $request->boolean('active'),
            ]);
        });

        return back()->with('success', __('Commission rate updated.'));
    }

    public function destroyRate(Request $request, CommissionRate $rate)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        $rate->delete();

        return back()->with('success', __('Commission rate deleted.'));
    }
}
