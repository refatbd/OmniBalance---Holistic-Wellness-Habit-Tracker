@include('errors.partials.shell', [
    'code'    => '419',
    'title'   => 'Your session expired',
    'message' => 'For your security, this page timed out after a period of inactivity. Please head back and try again — your data is safe.',
    'icon'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
])
