@extends('installer.layout')

@section('content')
    @if(session('success'))
        <div class="mb-4 p-3 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-lg text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
            {{ session('error') }}
        </div>
    @endif

    @if(!($isAuthorized ?? false))
        <h2 class="text-lg font-semibold text-gray-800 mb-2">Step 0: Verify Server Setup Code</h2>
        <p class="text-xs text-gray-600 mb-4 leading-relaxed">
            For security, open your server File Manager or SSH and copy the generated one-time access code from:
            <code class="block mt-2 p-2 bg-gray-100 rounded border border-gray-200 font-mono text-gray-800 break-all">{{ $tokenRelativePath ?? 'storage/app/private/installer-token' }}</code>
        </p>

        @if($errors->has('setup_token'))
            <div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-xs">
                {{ $errors->first('setup_token') }}
            </div>
        @endif

        <form action="{{ route('installer.authorize') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Setup Access Code</label>
                <input type="text" name="setup_token" required autocomplete="off"
                       placeholder="Paste token from installer-token"
                       class="w-full px-4 py-2.5 border border-gray-300 rounded-lg font-mono text-sm focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>
            <button type="submit" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-semibold py-3 rounded-lg transition-colors">
                Unlock Installer
            </button>
        </form>
    @else
        <h2 class="text-lg font-semibold text-gray-800 mb-4">Step 1: Server Requirements</h2>

        <ul class="space-y-3 mb-6">
            <li class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                <span class="text-gray-700">PHP >= 8.1.0</span>
                @if($requirements['php'])
                    <span class="text-emerald-500 font-bold">✔ OK</span>
                @else
                    <span class="text-red-500 font-bold">✖ Failed</span>
                @endif
            </li>
            <li class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                <span class="text-gray-700">PDO Extension</span>
                @if($requirements['pdo'])
                    <span class="text-emerald-500 font-bold">✔ OK</span>
                @else
                    <span class="text-red-500 font-bold">✖ Failed</span>
                @endif
            </li>
            <li class="flex items-center justify-between p-3 bg-gray-50 rounded-lg">
                <span class="text-gray-700">.env Writable</span>
                @if($requirements['env_writable'])
                    <span class="text-emerald-500 font-bold">✔ OK</span>
                @else
                    <span class="text-red-500 font-bold">✖ Failed</span>
                @endif
            </li>
        </ul>

        @php
            $canContinue = !in_array(false, $requirements);
        @endphp

        @if($canContinue)
            <a href="{{ route('installer.database') }}" class="block w-full text-center bg-emerald-500 hover:bg-emerald-600 text-white font-semibold py-3 rounded-lg transition-colors">
                Continue to Database Setup
            </a>
        @else
            <div class="p-4 bg-red-100 text-red-700 rounded-lg text-sm text-center">
                Please resolve the failed requirements to continue.
            </div>
        @endif
    @endif
@endsection
