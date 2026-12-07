@include('errors.partials.shell', [
    'code'    => '500',
    'title'   => 'Something went wrong',
    'message' => 'An unexpected error occurred on our end. We’ve noted it down — please try again in a moment.',
    'icon'    => '<path d="M10.3 4.3 1.8 18a1.5 1.5 0 0 0 1.3 2.3h17.8A1.5 1.5 0 0 0 22.2 18L13.7 4.3a1.6 1.6 0 0 0-2.7 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
])
