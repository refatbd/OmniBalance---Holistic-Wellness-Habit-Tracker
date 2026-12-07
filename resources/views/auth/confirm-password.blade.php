@extends('layouts.app')

@section('content')
<div class="flex items-center justify-center min-h-[70vh] p-4">
    <div class="w-full max-w-md bg-white dark:bg-gray-800 rounded-3xl shadow-sm p-6 border border-gray-100 dark:border-gray-700">
        <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">Confirm Password (Sudo Mode)</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1 mb-5">Please re-enter your password to authorize sensitive security changes.</p>

        @if($errors->any())
            <div class="bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3 rounded-xl mb-4 text-sm font-medium">
                {{ $errors->first() }}
            </div>
        @endif

        <form action="{{ route('password.confirm.store') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Current Password</label>
                <input type="password" name="password" required autofocus
                       class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
            </div>
            <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3 rounded-xl transition-colors shadow-md">
                Confirm &amp; Continue
            </button>
        </form>
    </div>
</div>
@endsection
