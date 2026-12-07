@extends('installer.layout')

@section('content')
    <h2 class="text-lg font-semibold text-gray-800 mb-4">Step 3: Super Admin Setup</h2>
    
    <p class="text-sm text-gray-600 mb-6">Database connected successfully! Now, create the main administrator account to manage the application.</p>

    @if(session('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm text-center">
            {{ session('error') }}
        </div>
    @endif

    <form action="{{ route('installer.admin.process') }}" method="POST" class="space-y-4">
        @csrf
        
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Admin Name</label>
            <input type="text" name="admin_name" value="Admin" required class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Admin Email</label>
            <input type="email" name="admin_email" required placeholder="admin@example.com" class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
            <div class="relative">
                <input type="password" name="admin_password" id="admin_password" required placeholder="Min 8 characters" class="w-full px-4 py-2 pr-11 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                <button type="button" data-toggle-password="admin_password" aria-label="Show password"
                        class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400 hover:text-gray-600">
                    <svg class="eye-open w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    <svg class="eye-closed w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path></svg>
                </button>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Timezone</label>
            <select name="timezone" required class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none appearance-none bg-white">
                @foreach(timezone_identifiers_list() as $tz)
                    <option value="{{ $tz }}" {{ $tz === 'Asia/Dhaka' ? 'selected' : '' }}>
                        {{ str_replace('_', ' ', $tz) }}
                    </option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="w-full mt-6 bg-emerald-500 hover:bg-emerald-600 text-white font-semibold py-3 rounded-lg transition-colors">
            Complete Installation
        </button>
    </form>

    <script nonce="{{ $cspNonce ?? '' }}">
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const input = document.getElementById(btn.getAttribute('data-toggle-password'));
                if (!input) return;
                const show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                const open = btn.querySelector('.eye-open');
                const closed = btn.querySelector('.eye-closed');
                if (open && closed) { open.classList.toggle('hidden', show); closed.classList.toggle('hidden', !show); }
            });
        });
    </script>
@endsection