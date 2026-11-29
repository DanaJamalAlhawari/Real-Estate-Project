<?php

namespace App\Http\Controllers;

use App\Models\RealEstateUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $users = RealEstateUser::with(['agentProfile', 'tenantProfile'])
            ->whereIn('role', ['tenant', 'agent'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $query->where('email', 'like', '%'.$request->q.'%');
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')->paginate(config('app.pagination_per_page'))->withQueryString();

        return view('admin.users', ['users' => $users]);
    }

    public function show(Request $request, RealEstateUser $user)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        abort_unless(in_array($user->role, ['tenant', 'agent'], true), 404);

        $user->load(['agentProfile', 'tenantProfile']);

        return view('admin.user-show', ['user' => $user]);
    }

    public function identity(Request $request, RealEstateUser $user)
    {
        abort_unless($request->user()?->role === 'admin' && $user->role === 'agent', 403);
        $path = $user->agentProfile?->id_document_url;
        abort_unless($path && str_starts_with($path, 'verifications/identity/') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verify(Request $request, RealEstateUser $user)
    {
        abort_unless($request->user()?->role === 'admin' && $user->role === 'agent', 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);
        DB::transaction(function () use ($user, $data) {
            $profile = $user->agentProfile()->lockForUpdate()->firstOrFail();
            abort_unless($profile->verification_status === 'pending', 422);
            $path = $profile->id_document_url;
            abort_unless($path && str_starts_with($path, 'verifications/identity/') && Storage::disk('local')->exists($path), 422);
            $profile->forceFill(['verification_status' => $data['decision'] === 'approve' ? 'verified' : 'rejected'])->save();
        });

        return back()->with('success', __('Account verification updated.'));
    }
}
