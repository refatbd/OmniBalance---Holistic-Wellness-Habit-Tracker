<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OneId\OneIdProvisioningService;
use App\Support\SecurityAuditLogger;
use Database\Seeders\DefaultActivitySeeder;
use Database\Seeders\DefaultFoodSeeder;
use Database\Seeders\DefaultItemSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        $users = User::where('role', 'user')->orderBy('created_at', 'desc')->paginate(20);
        return view('admin.users.index', compact('users'));
    }

    public function store(Request $request, OneIdProvisioningService $oneIdProvisioning)
    {
        $validated = $request->validate([
            'name'               => ['required', 'string', 'max:255'],
            'email'              => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone_country_code' => ['nullable', 'string', 'max:10'],
            'phone'              => ['nullable', 'string', 'max:30'],
            'country'            => ['nullable', 'string', 'max:5'],
            'password'           => ['required', 'string', 'min:8'],
        ]);

        $user = new User([
            'name'               => $validated['name'],
            'email'              => $validated['email'],
            'phone_country_code' => $validated['phone_country_code'] ?? '+880',
            'phone'              => $validated['phone'] ?? null,
            'country'            => strtoupper($validated['country'] ?? 'BD'),
            'password'           => Hash::make($validated['password']),
            'language'           => 'bn',
            'timezone'           => 'Asia/Dhaka',
        ]);
        $user->forceFill([
            'role'              => 'user',
            'email_verified_at' => now(),
        ])->save();

        foreach (DefaultItemSeeder::getDefaultItems() as $item) {
            $user->items()->create(array_merge($item, ['stock' => 50]));
        }
        foreach (DefaultActivitySeeder::getDefaultActivities() as $activity) {
            $user->activities()->create($activity);
        }
        foreach (DefaultFoodSeeder::getDefaultFoods() as $food) {
            $user->foods()->create($food);
        }

        $oneIdProvisioning->syncLocalUserToOneId($user, $validated['password']);
        SecurityAuditLogger::record('admin.user.created', 'success', Auth::id(), 'user', $user->id);

        return redirect()->route('users.index')->with('success', 'User created and synced.');
    }

    public function update(Request $request, User $user, OneIdProvisioningService $oneIdProvisioning)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Cannot edit an admin from user management.');
        }

        $validated = $request->validate([
            'name'               => ['required', 'string', 'max:255'],
            'email'              => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone_country_code' => ['nullable', 'string', 'max:10'],
            'phone'              => ['nullable', 'string', 'max:30'],
            'country'            => ['nullable', 'string', 'max:5'],
            'password'           => ['nullable', 'string', 'min:8'],
        ]);

        $updateData = [
            'name'               => $validated['name'],
            'email'              => $validated['email'],
            'phone_country_code' => $validated['phone_country_code'] ?? $user->phone_country_code,
            'phone'              => $validated['phone'] ?? $user->phone,
            'country'            => strtoupper($validated['country'] ?? ($user->country ?: 'BD')),
        ];

        $plainPassword = null;
        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
            $plainPassword = $validated['password'];
        }

        $user->update($updateData);
        if ($plainPassword !== null) {
            $user->revokeAllPersistence();
        }
        $oneIdProvisioning->syncLocalUserToOneId($user, $plainPassword);

        return redirect()->route('users.index')->with('success', 'User updated and synced.');
    }

    public function toggleSuspend(User $user, OneIdProvisioningService $oneIdProvisioning)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Cannot suspend an admin.');
        }

        $user->forceFill(['is_suspended' => ! $user->is_suspended])->save();

        if ($user->is_suspended) {
            \Illuminate\Support\Facades\Cache::forever("omnibalance.user_revoked.{$user->id}", true);
            $user->revokeAllPersistence(null, true);
            $oneIdProvisioning->suspend($user);
        } else {
            \Illuminate\Support\Facades\Cache::forget("omnibalance.user_revoked.{$user->id}");
            $oneIdProvisioning->unsuspend($user);
        }

        $status = $user->is_suspended ? 'suspended' : 'activated';

        Log::info("Admin user {$status}", [
            'admin_id'       => Auth::id(),
            'target_user_id' => $user->id,
        ]);
        SecurityAuditLogger::record("admin.user.{$status}", 'success', Auth::id(), 'user', $user->id);

        return back()->with('success', "User successfully {$status}.");
    }

    public function toggleVerified(User $user)
    {
        if ($user->hasVerifiedEmail()) {
            $user->forceFill(['email_verified_at' => null])->save();
            $status = 'unverified';
        } else {
            $user->markEmailAsVerified();
            $status = 'verified';
        }

        Log::info("Admin set user email {$status}", [
            'admin_id'       => Auth::id(),
            'target_user_id' => $user->id,
        ]);
        SecurityAuditLogger::record("admin.user.email_{$status}", 'success', Auth::id(), 'user', $user->id);

        return back()->with('success', "User email marked as {$status}.");
    }

    public function destroy(User $user, OneIdProvisioningService $oneIdProvisioning)
    {
        if ($user->isAdmin()) {
            return back()->with('error', 'Cannot delete an admin.');
        }

        Log::warning('Admin deleted user account', [
            'admin_id'       => Auth::id(),
            'target_user_id' => $user->id,
            'target_email'   => $user->email,
        ]);

        $oneIdProvisioning->delete($user);
        $user->delete();

        return back()->with('success', 'User deleted successfully.');
    }
}
