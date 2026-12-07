<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Geo\CountryData;
use App\Services\OneId\OneIdProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PhoneCompletionController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user && (!empty($user->phone) || $user->isAdmin())) {
            return redirect()->intended('/dashboard');
        }

        $detectedCountry = CountryData::detectVisitorCountry($request, 'BD');
        $defaultDialCode = CountryData::getDialCode($detectedCountry, '+880');
        $cloudflareDetected = Setting::getBool('cloudflare_geoip_enabled', true)
            && !empty($request->header('CF-IPCountry'))
            && CountryData::has((string) $request->header('CF-IPCountry'));

        return view('auth.complete-phone', [
            'user'               => $user,
            'countries'          => CountryData::all(),
            'defaultCountry'     => $detectedCountry,
            'defaultDialCode'    => $defaultDialCode,
            'cloudflareDetected' => $cloudflareDetected,
        ]);
    }

    public function store(Request $request, OneIdProvisioningService $oneIdProvisioning): RedirectResponse
    {
        $validated = $request->validate([
            'country'            => ['required', 'string', 'max:5'],
            'phone_country_code' => ['required', 'string', 'max:10'],
            'phone'              => ['required', 'string', 'min:6', 'max:25', 'regex:/^[0-9\-\s\(\)]+$/'],
        ], [
            'phone.required' => __('Please enter your mobile phone number to continue.'),
            'phone.regex'    => __('Please enter a valid numeric phone number.'),
        ]);

        $user = $request->user();
        $cleanPhone = preg_replace('/[^\d]/', '', $validated['phone']);

        $user->update([
            'country'            => strtoupper($validated['country']),
            'phone_country_code' => $validated['phone_country_code'],
            'phone'              => $cleanPhone,
        ]);

        if (Setting::getValue('auth_strategy', 'local_only') === 'hybrid' && $user->oneid_sub) {
            $oneIdProvisioning->updateProfile($user);
        }

        return redirect()->intended('/dashboard')->with('success', __('Mobile phone number linked successfully!'));
    }
}
