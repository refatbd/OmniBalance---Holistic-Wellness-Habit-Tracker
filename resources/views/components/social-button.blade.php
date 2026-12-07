@props([
    'provider' => 'google',
    'name' => null,
    'url' => '#',
    'action' => __('Continue with'),
])

@php
    $key = strtolower((string) $provider);
    $displayName = $name ?: ucfirst($key);
    if ($key === 'github') $displayName = 'GitHub';
    if ($key === 'x') $displayName = 'X';
    if ($key === 'gitlab') $displayName = 'GitLab';
    if ($key === 'linkedin') $displayName = 'LinkedIn';

    $label = trim($action . ' ' . $displayName);
@endphp

@if ($key === 'google')
    <a href="{{ $url }}" class="flex items-center justify-center w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 rounded-xl shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 transition duration-150">
        <svg class="h-5 w-5 mr-2 shrink-0" viewBox="0 0 24 24">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@elseif ($key === 'github')
    <a href="{{ $url }}" style="background-color: #24292F;" class="flex items-center justify-center w-full px-4 py-2.5 rounded-xl shadow-sm text-sm font-medium text-white border border-transparent dark:border-gray-600 transition duration-150">
        <svg class="h-5 w-5 mr-2 fill-current shrink-0" viewBox="0 0 24 24">
            <path fill-rule="evenodd" clip-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.53 1.032 1.53 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@elseif ($key === 'apple')
    <a href="{{ $url }}" style="background-color: #000000;" class="flex items-center justify-center w-full px-4 py-2.5 rounded-xl shadow-sm text-sm font-medium text-white border border-transparent dark:border-gray-600 transition duration-150">
        <svg class="h-5 w-5 mr-2 fill-current shrink-0" viewBox="0 0 170 170">
            <path d="M150.37 130.25c-2.45 5.66-5.35 10.87-8.71 15.66-4.58 6.53-8.33 11.05-11.22 13.56-4.48 4.12-9.28 6.23-14.42 6.35-3.69 0-8.14-1.05-13.32-3.18-5.19-2.12-9.97-3.17-14.34-3.17-4.58 0-9.49 1.05-14.75 3.17-5.26 2.13-9.5 3.24-12.74 3.35-4.35.13-9.16-1.9-14.42-6.08-3.69-3.08-7.7-7.9-12.04-14.46-6.03-9.08-10.8-19.38-14.3-30.89-3.5-11.51-5.25-22.38-5.25-32.61 0-14.54 3.65-26.47 10.96-35.79 7.31-9.32 16.4-14.1 27.27-14.34 5.38 0 11.24 1.44 17.59 4.34 6.35 2.9 10.37 4.39 12.06 4.47 1.34 0 5.49-1.57 12.46-4.71 6.97-3.14 13.08-4.55 18.33-4.22 13.68.83 24.51 5.69 32.48 14.58-11.91 7.23-17.74 17.15-17.49 29.77.25 10.05 4.12 18.49 11.62 25.32 7.5 6.83 16.32 10.74 26.46 11.73-2.03 6.31-4.59 12.59-7.68 18.84zm-37.12-106.91c0-6.19 2.29-12.24 6.87-18.15 4.58-5.91 10.27-9.84 17.07-11.79.88 7.37-.88 13.9-5.29 19.59-4.41 5.69-10.45 9.47-18.12 11.33-.18-.33-.35-.66-.53-.98z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@elseif ($key === 'facebook')
    <a href="{{ $url }}" style="background-color: #1877F2;" class="flex items-center justify-center w-full px-4 py-2.5 rounded-xl shadow-sm text-sm font-medium text-white border border-transparent dark:border-blue-700 transition duration-150">
        <svg class="h-5 w-5 mr-2 fill-current shrink-0" viewBox="0 0 24 24">
            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@elseif ($key === 'microsoft')
    <a href="{{ $url }}" style="background-color: #2F2F2F;" class="flex items-center justify-center w-full px-4 py-2.5 rounded-xl shadow-sm text-sm font-medium text-white border border-transparent dark:border-gray-600 transition duration-150">
        <svg class="h-5 w-5 mr-2 shrink-0" viewBox="0 0 23 23">
            <path fill="#f35325" d="M1 1h10v10H1z"/>
            <path fill="#81bc06" d="M12 1h10v10H12z"/>
            <path fill="#05a6f0" d="M1 12h10v10H1z"/>
            <path fill="#ffba08" d="M12 12h10v10H12z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@elseif ($key === 'discord')
    <a href="{{ $url }}" style="background-color: #5865F2;" class="flex items-center justify-center w-full px-4 py-2.5 rounded-xl shadow-sm text-sm font-medium text-white border border-transparent dark:border-indigo-700 transition duration-150">
        <svg class="h-5 w-5 mr-2 fill-current shrink-0" viewBox="0 0 24 24">
            <path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028c.462-.63.874-1.295 1.226-1.994.021-.041.001-.09-.041-.106a13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.929 1.793 8.18 1.793 12.061 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.893.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.028z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@elseif ($key === 'x')
    <a href="{{ $url }}" style="background-color: #000000;" class="flex items-center justify-center w-full px-4 py-2.5 rounded-xl shadow-sm text-sm font-medium text-white border border-transparent dark:border-gray-600 transition duration-150">
        <svg class="h-4 w-4 mr-2 fill-current shrink-0" viewBox="0 0 24 24">
            <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@else
    <a href="{{ $url }}" class="flex items-center justify-center w-full px-4 py-2.5 border border-gray-300 dark:border-gray-600 rounded-xl shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 transition duration-150">
        <svg class="h-5 w-5 mr-2 text-gray-500 dark:text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
        </svg>
        <span>{{ $label }}</span>
    </a>
@endif
