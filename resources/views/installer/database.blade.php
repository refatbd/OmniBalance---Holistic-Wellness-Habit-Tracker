@extends('installer.layout')

@section('content')
    <h2 class="text-lg font-semibold text-gray-800 mb-4">Step 2: Database Setup</h2>

    @if(session('error'))
        <div class="mb-4 p-3 bg-red-100 text-red-700 rounded-lg text-sm text-center">
            {{ session('error') }}
        </div>
    @endif

    <form id="db-form" action="{{ route('installer.process') }}" method="POST" class="space-y-4">
        @csrf

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Database Type</label>
            <select name="db_connection" id="db_connection" class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                <option value="mysql" @selected(old('db_connection', 'mysql') === 'mysql')>MySQL / MariaDB</option>
                <option value="sqlite" @selected(old('db_connection') === 'sqlite')>SQLite</option>
            </select>
        </div>

        {{-- MySQL fields --}}
        <div id="mysql-fields" class="space-y-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Database Host</label>
                <input type="text" name="db_host" value="{{ old('db_host', '127.0.0.1') }}" class="db-field w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Database Port</label>
                <input type="text" name="db_port" value="{{ old('db_port', '3306') }}" class="db-field w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Database Name</label>
                <input type="text" name="db_name" value="{{ old('db_name') }}" placeholder="omnibalance_db" class="db-field w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Database Username</label>
                <input type="text" name="db_user" value="{{ old('db_user') }}" placeholder="root" class="db-field w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Database Password</label>
                <input type="password" name="db_pass" placeholder="Leave empty if none" class="db-field w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>
        </div>

        {{-- SQLite fields --}}
        <div id="sqlite-fields" class="space-y-4 hidden">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">SQLite File Path</label>
                <input type="text" name="db_path" value="{{ old('db_path', database_path('database.sqlite')) }}" class="db-field w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                <p class="mt-1 text-xs text-gray-500">The file will be created if it doesn't exist. Make sure its folder is writable.</p>
            </div>
        </div>

        {{-- Test connection --}}
        <div>
            <button type="button" id="test-btn" class="w-full bg-gray-700 hover:bg-gray-800 text-white font-semibold py-2.5 rounded-lg transition-colors">
                Test Connection
            </button>
            <p id="test-status" class="mt-2 text-sm text-center hidden"></p>
        </div>

        {{-- Continue: disabled until a successful test --}}
        <button type="submit" id="submit-btn" disabled
            class="w-full mt-2 bg-emerald-500 text-white font-semibold py-3 rounded-lg transition-colors opacity-50 cursor-not-allowed">
            Connect &amp; Continue
        </button>
    </form>

    <script nonce="{{ $cspNonce ?? '' }}">
        (function () {
            const form        = document.getElementById('db-form');
            const driverSel    = document.getElementById('db_connection');
            const mysqlFields  = document.getElementById('mysql-fields');
            const sqliteFields = document.getElementById('sqlite-fields');
            const testBtn      = document.getElementById('test-btn');
            const submitBtn    = document.getElementById('submit-btn');
            const status       = document.getElementById('test-status');
            const token        = form.querySelector('input[name="_token"]').value;
            const testUrl      = "{{ route('installer.database.test') }}";

            function setSubmitEnabled(enabled) {
                submitBtn.disabled = !enabled;
                submitBtn.classList.toggle('opacity-50', !enabled);
                submitBtn.classList.toggle('cursor-not-allowed', !enabled);
                submitBtn.classList.toggle('hover:bg-emerald-600', enabled);
            }

            function showStatus(message, ok) {
                status.textContent = message;
                status.classList.remove('hidden', 'text-red-600', 'text-emerald-600');
                status.classList.add(ok ? 'text-emerald-600' : 'text-red-600');
            }

            // Any change invalidates a previous successful test.
            function resetTest() {
                setSubmitEnabled(false);
                status.classList.add('hidden');
            }

            function toggleFields() {
                const isSqlite = driverSel.value === 'sqlite';
                sqliteFields.classList.toggle('hidden', !isSqlite);
                mysqlFields.classList.toggle('hidden', isSqlite);
                resetTest();
            }

            driverSel.addEventListener('change', toggleFields);
            form.querySelectorAll('.db-field').forEach(function (el) {
                el.addEventListener('input', resetTest);
            });

            testBtn.addEventListener('click', function () {
                testBtn.disabled = true;
                const original = testBtn.textContent;
                testBtn.textContent = 'Testing…';

                const data = new FormData();
                data.append('_token', token);
                data.append('db_connection', driverSel.value);
                if (driverSel.value === 'sqlite') {
                    data.append('db_path', form.db_path.value);
                } else {
                    data.append('db_host', form.db_host.value);
                    data.append('db_port', form.db_port.value);
                    data.append('db_name', form.db_name.value);
                    data.append('db_user', form.db_user.value);
                    data.append('db_pass', form.db_pass.value);
                }

                fetch(testUrl, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                    body: data
                })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    showStatus(res.message, res.success);
                    setSubmitEnabled(res.success);
                })
                .catch(function () {
                    showStatus('Could not reach the server to test the connection.', false);
                    setSubmitEnabled(false);
                })
                .finally(function () {
                    testBtn.disabled = false;
                    testBtn.textContent = original;
                });
            });

            // Initial state
            toggleFields();
        })();
    </script>
@endsection
