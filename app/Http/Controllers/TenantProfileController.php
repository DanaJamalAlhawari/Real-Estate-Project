<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TenantProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        [$view, $updateRoute, $profile] = match ($user->role) {
            'agent' => ['owner.account', 'owner.account.update', $user->agentProfile],
            'tenant' => ['seeker.profile', 'seeker.profile.update', $user->tenantProfile],
            'admin' => ['admin.account', 'admin.account.update', null],
        };

        return view($view, compact('user', 'profile', 'updateRoute'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $rules = [
            'email' => ['required', 'email', 'max:255', Rule::unique('real_estate_users')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', Password::min(8)],
            'current_password' => ['required_with:password', 'nullable', 'current_password'],
        ];

        if ($user->role !== 'admin') {
            $isAgent = $user->role === 'agent';
            $profile = $isAgent ? $user->agentProfile : $user->tenantProfile;
            $phoneRule = Rule::unique($isAgent ? 'agent_profiles' : 'tenant_profiles', 'phone');
            if ($profile) {
                $phoneRule->ignore($profile->id);
            }

            $rules += [
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
                'phone' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/', $phoneRule,
                    Rule::unique($isAgent ? 'tenant_profiles' : 'agent_profiles', 'phone')],
            ];
            $rules += $isAgent
                ? ['agency_name' => ['nullable', 'string', 'max:255'], 'id_document' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120']]
                : ['emergency_contact' => ['nullable', 'string', 'max:30'], 'student_id' => ['nullable', 'string', 'max:255']];
        }

        $data = $request->validate($rules);
        $documentPath = $request->hasFile('id_document') && $user->role === 'agent'
            ? $request->file('id_document')->store('verifications/identity', 'local') : null;
        if ($request->hasFile('id_document') && $user->role === 'agent' && ! $documentPath) {
            abort(500, __('Could not store the national ID photo.'));
        }
        try {
            DB::transaction(function () use ($data, $user, $documentPath) {
                $user->email = $data['email'];
                if (! empty($data['password'])) {
                    $user->password = $data['password'];
                }
                $user->save();

                if ($user->role === 'agent') {
                    $profile = $user->agentProfile()->updateOrCreate([], [
                        'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'phone' => $data['phone'],
                        'agency_name' => $data['agency_name'] ?? null,
                    ]);
                    if ($documentPath) {
                        $profile->forceFill(['id_document_url' => $documentPath, 'verification_status' => 'pending', 'admin_notes' => null])->save();
                    }
                } elseif ($user->role === 'tenant') {
                    $user->tenantProfile()->updateOrCreate([], [
                        'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'phone' => $data['phone'],
                        'emergency_contact' => $data['emergency_contact'] ?? null, 'student_id' => $data['student_id'] ?? null,
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            if ($documentPath) {
                Storage::disk('local')->delete($documentPath);
            }
            throw $exception;
        }

        return back()->with('success', __('Profile updated successfully.'));
    }
}
