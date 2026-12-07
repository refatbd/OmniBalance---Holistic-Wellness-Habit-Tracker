@extends('layouts.app')

@section('content')
<div class="p-4 pb-24">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">User Management</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Manage registered users &amp; OneID sync</p>
        </div>
        <button type="button" id="openCreateUserBtn" class="bg-emerald-500 hover:bg-emerald-600 text-white p-2 rounded-full shadow-md transition-colors" aria-label="Add User">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
        </button>
    </div>

    @if(session('success'))
        <div class="bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 p-3 rounded-xl mb-4 text-sm text-center">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3 rounded-xl mb-4 text-sm text-center">
            {{ session('error') }}
        </div>
    @endif

    <div class="space-y-4">
        @forelse($users as $user)
            <div class="bg-white dark:bg-gray-800 p-4 rounded-xl shadow-sm border border-gray-100 dark:border-gray-700">
                <div class="flex justify-between items-start mb-3">
                    <div>
                        <h3 class="font-bold text-gray-800 dark:text-gray-100 text-base">{{ $user->name }}</h3>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $user->email }}</p>
                        <p class="text-[10px] text-gray-400 mt-1">Joined: {{ $user->created_at->format('M d, Y') }}</p>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        @if($user->is_suspended)
                            <span class="px-2 py-1 text-xs bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300 rounded-md font-medium">Suspended</span>
                        @else
                            <span class="px-2 py-1 text-xs bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 rounded-md font-medium">Active</span>
                        @endif

                        @if($user->hasVerifiedEmail())
                            <span class="px-2 py-1 text-xs bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 rounded-md font-medium">✓ Verified</span>
                        @else
                            <span class="px-2 py-1 text-xs bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300 rounded-md font-medium">Unverified</span>
                        @endif
                    </div>
                </div>

                <div class="flex justify-end flex-wrap gap-2 pt-3 border-t border-gray-100 dark:border-gray-700 mt-2">
                    <button type="button"
                            class="edit-user-btn text-xs px-3 py-1.5 rounded-lg font-medium bg-blue-50 text-blue-600 hover:bg-blue-100 dark:bg-blue-900/20 dark:text-blue-300 transition-colors"
                            data-id="{{ $user->id }}"
                            data-name="{{ $user->name }}"
                            data-email="{{ $user->email }}"
                            data-dial="{{ $user->phone_country_code ?? '+880' }}"
                            data-phone="{{ $user->phone ?? '' }}"
                            data-country="{{ $user->country ?? 'BD' }}">
                        Edit
                    </button>

                    <form action="{{ route('admin.users.verify', $user->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="text-xs px-3 py-1.5 rounded-lg font-medium transition-colors {{ $user->hasVerifiedEmail() ? 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-300' : 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' }}">
                            {{ $user->hasVerifiedEmail() ? 'Unverify Email' : 'Mark Verified' }}
                        </button>
                    </form>

                    <form action="{{ route('admin.users.suspend', $user->id) }}" method="POST">
                        @csrf
                        <button type="submit" class="text-xs px-3 py-1.5 rounded-lg font-medium transition-colors {{ $user->is_suspended ? 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200' : 'bg-orange-100 text-orange-700 hover:bg-orange-200' }}">
                            {{ $user->is_suspended ? 'Activate' : 'Suspend' }}
                        </button>
                    </form>

                    <form action="{{ route('users.destroy', $user->id) }}" method="POST" onsubmit="confirmUserDelete(event, this)">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-xs px-3 py-1.5 rounded-lg font-medium bg-red-100 text-red-700 hover:bg-red-200 transition-colors">
                            Delete
                        </button>
                    </form>
                </div>
            </div>
        @empty
            <div class="text-center py-8 bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-100 dark:border-gray-700">
                <p class="text-gray-500 dark:text-gray-400">No registered users found.</p>
            </div>
        @endforelse
    </div>

    <div class="mt-6">
        {{ $users->links('pagination::tailwind') }}
    </div>
</div>

<div id="adminUserModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-[60] flex items-end justify-center sm:items-center p-4">
    <div class="bg-white dark:bg-gray-800 rounded-2xl w-full max-w-md overflow-hidden shadow-2xl">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 flex justify-between items-center bg-gray-50 dark:bg-gray-800/80">
            <h3 id="adminUserModalTitle" class="text-lg font-bold text-gray-900 dark:text-white">Create User</h3>
            <button type="button" id="closeAdminUserModalBtn" class="text-gray-400 hover:text-gray-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        <form id="adminUserForm" action="{{ route('users.store') }}" method="POST" class="p-5 space-y-3">
            @csrf
            <input type="hidden" name="_method" id="adminUserMethod" value="POST">
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Full Name</label>
                <input type="text" name="name" id="adminUserName" required class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Email</label>
                <input type="email" name="email" id="adminUserEmail" required class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Dial</label>
                    <input type="text" name="phone_country_code" id="adminUserDial" value="+880" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
                </div>
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Phone</label>
                    <input type="text" name="phone" id="adminUserPhone" placeholder="1712345678" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
                </div>
            </div>
            <input type="hidden" name="country" id="adminUserCountry" value="BD">
            <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Password <span id="adminUserPassHint" class="text-[10px] text-gray-400"></span></label>
                <input type="password" name="password" id="adminUserPassword" class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
            </div>
            <button type="submit" id="adminUserSubmitBtn" class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-bold py-3 rounded-xl shadow-md">Save User</button>
        </form>
    </div>
</div>

<script nonce="{{ $cspNonce }}">
    (function () {
        const modal = document.getElementById('adminUserModal');
        const form = document.getElementById('adminUserForm');
        const method = document.getElementById('adminUserMethod');
        const title = document.getElementById('adminUserModalTitle');
        const passInput = document.getElementById('adminUserPassword');
        const passHint = document.getElementById('adminUserPassHint');

        document.getElementById('openCreateUserBtn')?.addEventListener('click', function () {
            title.innerText = 'Create User';
            form.action = '{{ route('users.store') }}';
            method.value = 'POST';
            document.getElementById('adminUserName').value = '';
            document.getElementById('adminUserEmail').value = '';
            document.getElementById('adminUserDial').value = '+880';
            document.getElementById('adminUserPhone').value = '';
            document.getElementById('adminUserCountry').value = 'BD';
            passInput.value = '';
            passInput.required = true;
            passHint.innerText = '(min 8 chars)';
            modal.classList.remove('hidden');
        });

        document.getElementById('closeAdminUserModalBtn')?.addEventListener('click', function () {
            modal.classList.add('hidden');
        });

        document.querySelectorAll('.edit-user-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                title.innerText = 'Edit User';
                form.action = '/admin/users/' + btn.dataset.id;
                method.value = 'PUT';
                document.getElementById('adminUserName').value = btn.dataset.name || '';
                document.getElementById('adminUserEmail').value = btn.dataset.email || '';
                document.getElementById('adminUserDial').value = btn.dataset.dial || '+880';
                document.getElementById('adminUserPhone').value = btn.dataset.phone || '';
                document.getElementById('adminUserCountry').value = btn.dataset.country || 'BD';
                passInput.value = '';
                passInput.required = false;
                passHint.innerText = '(leave blank to keep current)';
                modal.classList.remove('hidden');
            });
        });
    })();

    // SweetAlert function for high-risk user deletion confirmation
    function confirmUserDelete(event, form) {
        event.preventDefault(); // Stop immediate form submission
        
        Swal.fire({
            title: 'WARNING: Delete User?',
            text: "This will permanently delete the user and ALL their data. Are you sure?",
            icon: 'error', // using error icon for high destructive actions
            showCancelButton: true,
            confirmButtonColor: '#ef4444', // red-500
            cancelButtonColor: '#6b7280', // gray-500
            confirmButtonText: 'Yes, delete permanently!'
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit(); // Submit the form if confirmed
            }
        });
    }
</script>
@endsection