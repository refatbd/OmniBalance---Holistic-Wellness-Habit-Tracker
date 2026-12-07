@include('errors.partials.shell', [
    'code'    => '403',
    'title'   => 'Access not allowed',
    'message' => 'You don’t have permission to view this page. If you think this is a mistake, try signing in with an account that has access.',
    'icon'    => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
])
