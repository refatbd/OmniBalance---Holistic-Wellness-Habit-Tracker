<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CacheBypassSettings;
use Illuminate\Http\Request;

class CacheBypassController extends Controller
{
    public function index()
    {
        return view('admin.cache-bypass', [
            'settings' => CacheBypassSettings::get(),
            'pathOptions' => CacheBypassSettings::pathOptions(),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'bypass_authenticated' => ['nullable', 'boolean'],
            'bypass_session_cookies' => ['nullable', 'boolean'],
            'debug_header' => ['nullable', 'boolean'],
            'default_paths' => ['nullable', 'array'],
            'default_paths.*' => ['string'],
            'custom_paths' => ['nullable', 'string', 'max:5000'],
        ]);

        CacheBypassSettings::save($validated + [
            'enabled' => $request->boolean('enabled'),
            'bypass_authenticated' => $request->boolean('bypass_authenticated'),
            'bypass_session_cookies' => $request->boolean('bypass_session_cookies'),
            'debug_header' => $request->boolean('debug_header'),
            'default_paths' => $request->input('default_paths', []),
            'custom_paths' => $request->input('custom_paths', ''),
        ]);

        return redirect()->route('admin.cache-bypass')->with('success', 'Cache-bypass settings saved. Dynamic pages will now send no-store headers according to these rules.');
    }
}
