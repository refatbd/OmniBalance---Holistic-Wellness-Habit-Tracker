<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OneId\OneIdProvisioningService;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    /**
     * Fields, in load order, of the data we hand back on account export.
     */
    protected array $exportRelations = [
        'items', 'logs', 'waterLogs', 'weightLogs',
        'prayerLogs', 'exerciseLogs', 'dailyMetrics', 'activities', 'foods', 'mealLogs', 'goal',
    ];

    /**
     * Show the user profile settings page.
     */
    public function index()
    {
        $user = Auth::user();
        return view('user.profile', compact('user'));
    }

    /**
     * Update the user's profile information.
     */
    public function update(Request $request, OneIdProvisioningService $oneIdProvisioning)
    {
        $user = Auth::user();

        $emailChanged = strtolower((string) $request->input('email', '')) !== strtolower((string) $user->email);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'timezone' => ['required', 'string', 'timezone'],
            'language' => ['required', 'in:en,bn'],
            'water_reminder_interval' => ['nullable', 'integer', 'in:30,60,120'],
            'current_password' => $emailChanged
                ? ['required', 'current_password']
                : ['nullable', 'required_with:new_password', 'current_password'],
            'new_password' => ['nullable', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ]);

        // Update basic info
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->timezone = $validated['timezone'];
        $user->language = $validated['language'];
        
        // Update reminder interval preference
        $user->water_reminder_interval = $validated['water_reminder_interval'] ?? $user->water_reminder_interval; 
        
        // Save the bedtime notification preference (if it's missing from the request, it means unchecked/false)
        $user->receive_bedtime_notifications = $request->has('receive_bedtime_notifications');

        // Update language in session to reflect change immediately
        session()->put('locale', $validated['language']);

        $passwordChanged = $request->filled('new_password');
        if ($passwordChanged) {
            $user->password = Hash::make($validated['new_password']);
        }

        $user->save();

        if ($passwordChanged) {
            // Revoke all other sessions, rotate remember_token, and purge prior PWA resume tokens
            $user->revokeAllPersistence($request->session()->getId());
            if (Schema::hasTable('pwa_resume_tokens') && ! $user->isAdmin()) {
                $request->session()->flash('pwa_resume_token', PwaSessionController::issueFor($user));
            }
            $request->session()->regenerate();
            SecurityAuditLogger::record('user.password_changed', 'success', $user->id, 'user', $user->id, [], $request);
        } elseif ($emailChanged) {
            SecurityAuditLogger::record('user.email_changed', 'success', $user->id, 'user', $user->id, [], $request);
        }

        if (!$user->isAdmin() && $user->oneid_sub) {
            $oneIdProvisioning->updateProfile($user);
            if ($request->filled('new_password')) {
                $oneIdProvisioning->updatePassword($user, $validated['new_password']);
            }
        }

        return back()->with('success', 'Profile updated successfully!');
    }

    /**
     * Send a test push notification to the user.
     */
    public function testNotification(Request $request)
    {
        $user = Auth::user();
        
        // Check if user has an active push subscription
        if ($user->pushSubscriptions()->count() > 0) {
            $user->notify(new \App\Notifications\DailyReminder());
            return response()->json(['success' => true, 'message' => 'Test notification sent! Check your device.']);
        }
        
        return response()->json(['success' => false, 'message' => 'No push subscription found. Please make sure you have allowed notifications for this site.']);
    }

    /**
     * Download every piece of data we hold for this user as a single JSON file.
     */
    public function exportData()
    {
        $user = Auth::user()->load($this->exportRelations);

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'account'     => [
                'name'     => $user->name,
                'email'    => $user->email,
                'timezone' => $user->timezone,
                'language' => $user->language,
                'joined'   => optional($user->created_at)->toIso8601String(),
            ],
            'goal'          => $user->goal,
            'items'         => $user->items,
            'consumption'   => $user->logs,
            'water'         => $user->waterLogs,
            'weight'        => $user->weightLogs,
            'prayers'       => $user->prayerLogs,
            'exercise'      => $user->exerciseLogs,
            'daily_metrics' => $user->dailyMetrics,
            'activities'    => $user->activities,
            'user_foods'    => $user->foods,
            'meal_logs'     => $user->mealLogs,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $fileName = 'omnibalance_export_' . date('Y-m-d') . '.json';

        return response($json, 200, [
            'Content-Type'        => 'application/json',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    /**
     * Permanently delete the authenticated user's own account and all their data.
     * Child rows are removed via the onDelete('cascade') foreign keys.
     */
    public function destroy(Request $request)
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = Auth::user();

        // Safety: never let the last remaining admin delete themselves into lockout.
        if ($user->isAdmin() && User::where('role', 'admin')->count() <= 1) {
            return back()->withErrors(['password' => 'You are the only administrator and cannot delete your account.']);
        }

        // Polymorphic push subscriptions have no FK cascade — remove them explicitly.
        $user->pushSubscriptions()->delete();

        Auth::logout();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Your account and all associated data have been permanently deleted.');
    }
}