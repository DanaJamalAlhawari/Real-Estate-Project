<?php

namespace App\Http\Controllers;

use App\Models\RealEstateUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'role' => ['required', 'in:tenant,agent'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:real_estate_users,email'],
            'phone' => [
                'required',
                'regex:/^\+[1-9][0-9]{7,14}$/',
                'unique:tenant_profiles,phone',
                'unique:agent_profiles,phone',
            ],
            'owner_type' => ['exclude_unless:role,agent', 'nullable', 'in:individual,agency'],
            'agency_name' => ['exclude_unless:role,agent', 'exclude_unless:owner_type,agency', 'nullable', 'string', 'max:255'],

            'id_document' => [
                'exclude_unless:role,agent',
                'required',
                'image',
                'mimes:jpg,jpeg,png',
                'max:5120',
            ],

            'password' => ['required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ]);

        $idDocumentPath = null;

        try {
            if ($data['role'] === 'agent') {
                $idDocumentPath = $request->file('id_document')
                    ->store('verifications/identity', 'local');

                abort_if(
                    $idDocumentPath === false,
                    500,
                    __('Could not store the national ID photo.')
                );
            }

            $user = DB::transaction(function () use ($data, $idDocumentPath) {
                $user = RealEstateUser::create([
                    'email' => $data['email'],
                    'password' => $data['password'],
                    'role' => $data['role'],
                ]);

                $profileData = [
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'phone' => $data['phone'],
                ];

                if ($data['role'] === 'agent') {
                    $profileData['agency_name'] = $data['agency_name'] ?? null;
                    $profileData['id_document_url'] = $idDocumentPath;

                    $profile = $user->agentProfile()->create($profileData);

                    $profile->forceFill([
                        'verification_status' => 'pending',
                    ])->save();
                } else {
                    $user->tenantProfile()->create($profileData);
                }

                return $user;
            });
        } catch (\Throwable $exception) {
            if ($idDocumentPath) {
                Storage::disk('local')->delete($idDocumentPath);
            }

            throw $exception;
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectByRole($user);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => __('Email or password are wrong')])
                ->onlyInput('email');
        }

        $user = $request->user();
        $request->session()->regenerate();

        return $this->redirectByRole($user);
    }

    public function logout(Request $request)
    {
        $locale = $request->session()->get('locale');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($locale !== null) {
            $request->session()->put('locale', $locale);
        }

        return redirect()->route('auth.login');
    }

    private function redirectByRole(RealEstateUser $user)
    {
        if ($user->role === 'tenant') {
            return redirect()->route('seeker.search');
        }

        if ($user->role === 'agent') {
            return redirect()->route('owner.dashboard');
        }

        if ($user->role === 'admin') {
            return redirect()->route('admin.dashboard');
        }

        abort(403);
    }
}
