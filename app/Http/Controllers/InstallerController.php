<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Models\Setting;
use App\Models\User;
use App\Support\SecurityAuditLogger;
use Database\Seeders\DefaultItemSeeder;
use Database\Seeders\DefaultActivitySeeder;
use Database\Seeders\DefaultFoodSeeder;
use Illuminate\Validation\Rules\Password;

class InstallerController extends Controller
{
    // Step 1: Authorization token gate + welcome/requirements check
    public function index(Request $request)
    {
        $this->ensureInstallerTokenExists();
        $isAuthorized = (bool) $request->session()->get('installer_authorized', false);

        $requirements = [
            'php'          => version_compare(PHP_VERSION, '8.1.0', '>='),
            'pdo'          => extension_loaded('pdo'),
            'mbstring'     => extension_loaded('mbstring'),
            'openssl'      => extension_loaded('openssl'),
            'env_writable' => File::isWritable(base_path('.env')) || File::isWritable(base_path()),
        ];

        return view('installer.index', [
            'requirements' => $requirements,
            'isAuthorized' => $isAuthorized,
            'tokenRelativePath' => 'storage/app/private/installer-token',
        ]);
    }

    public function authorizeSetup(Request $request)
    {
        $request->validate([
            'setup_token' => 'required|string|max:128',
        ]);

        $tokenPath = $this->installerTokenPath();
        if (! File::exists($tokenPath)) {
            $this->ensureInstallerTokenExists();

            return back()->withErrors([
                'setup_token' => 'A fresh setup token was generated at storage/app/private/installer-token. Read that file from your server and enter it below.',
            ]);
        }

        $expected = trim((string) File::get($tokenPath));
        $provided = trim((string) $request->input('setup_token', ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            SecurityAuditLogger::record('installer.token.failed', 'failure', null, 'installer', null, [], $request);

            return back()->withErrors([
                'setup_token' => 'Invalid setup access code. Check storage/app/private/installer-token on your server.',
            ]);
        }

        SecurityAuditLogger::record('installer.token.verified', 'success', null, 'installer', null, [], $request);
        $request->session()->regenerateToken();
        $request->session()->put('installer_authorized', true);

        return redirect()->route('installer.index')->with('success', 'Installer unlocked. Review requirements and proceed to database setup.');
    }

    private function installerTokenPath(): string
    {
        return storage_path('app/private/installer-token');
    }

    private function ensureInstallerTokenExists(): void
    {
        $path = $this->installerTokenPath();
        if (File::exists($path) && trim((string) File::get($path)) !== '') {
            return;
        }

        File::ensureDirectoryExists(dirname($path), 0755, true);
        $token = bin2hex(random_bytes(16));
        File::put($path, $token . "\n");
        @chmod($path, 0600);
    }

    // Step 2: Show database configuration form
    public function database()
    {
        return view('installer.database');
    }

    // Step 3 (AJAX): test the supplied credentials without writing anything.
    // The front-end calls this and only enables the "Continue" button on success.
    public function testConnection(Request $request)
    {
        $driver = $this->normalizeDriver($request->input('db_connection'));
        [$ok, $message] = $this->testDb($driver, $this->paramsFromRequest($request, $driver));

        return response()->json(['success' => $ok, 'message' => $message]);
    }

    // Step 3: Process database credentials and write them to the .env file
    public function processDatabase(Request $request)
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('users') && \App\Models\User::where('role', 'admin')->exists()) {
            abort(403, 'Application already has an administrator configured.');
        }

        $driver = $this->normalizeDriver($request->input('db_connection'));

        if ($driver === 'sqlite') {
            $request->validate(['db_path' => 'required|string']);
        } else {
            $request->validate([
                'db_host' => 'required',
                'db_port' => 'required',
                'db_name' => 'required',
                'db_user' => 'required',
            ]);
        }

        // Re-test server-side: never trust the client's "test passed" state.
        $params = $this->paramsFromRequest($request, $driver);
        [$ok, $message] = $this->testDb($driver, $params);
        if (!$ok) {
            return back()->withInput()->with('error', $message);
        }

        // Update the .env file with the validated connection settings
        if ($driver === 'sqlite') {
            // Make sure the database file exists so the next request can connect
            if (!file_exists($params['db_path'])) {
                @touch($params['db_path']);
            }
            $this->setEnvValue('DB_CONNECTION', 'sqlite');
            $this->setEnvValue('DB_DATABASE', $params['db_path']);
            // Blank the MySQL-only credentials so they can't be mistaken for active settings
            $this->setEnvValue('DB_USERNAME', '');
            $this->setEnvValue('DB_PASSWORD', '');
        } else {
            $this->setEnvValue('DB_CONNECTION', 'mysql');
            $this->setEnvValue('DB_HOST', $params['db_host']);
            $this->setEnvValue('DB_PORT', $params['db_port']);
            $this->setEnvValue('DB_DATABASE', $params['db_name']);
            $this->setEnvValue('DB_USERNAME', $params['db_user']);
            $this->setEnvValue('DB_PASSWORD', $params['db_pass'] ?: '');
        }

        // Auto-detect and set APP_URL and Timezone
        $this->setEnvValue('APP_URL', rtrim($request->getSchemeAndHttpHost(), '/'));
        $this->setEnvValue('APP_TIMEZONE', date_default_timezone_get());

        // Forcefully delete the config cache file so the next step loads the new .env
        $configCachePath = base_path('bootstrap/cache/config.php');
        if (file_exists($configCachePath)) {
            unlink($configCachePath);
        }

        return redirect()->route('installer.admin');
    }

    // Only two drivers are supported by the installer.
    private function normalizeDriver(?string $driver): string
    {
        return $driver === 'sqlite' ? 'sqlite' : 'mysql';
    }

    // Collect the relevant connection parameters for the chosen driver.
    private function paramsFromRequest(Request $request, string $driver): array
    {
        if ($driver === 'sqlite') {
            $path = $request->input('db_path') ?: database_path('database.sqlite');
            return ['db_path' => $this->resolveSqlitePath($path)];
        }

        return [
            'db_host' => $request->input('db_host', '127.0.0.1'),
            'db_port' => $request->input('db_port', '3306'),
            'db_name' => $request->input('db_name'),
            'db_user' => $request->input('db_user'),
            'db_pass' => $request->input('db_pass'),
        ];
    }

    // Resolve a SQLite path to an absolute path (relative paths are relative to the app root).
    private function resolveSqlitePath(string $path): string
    {
        $path = trim($path);
        // Already absolute (unix "/..." or windows "C:\...")? leave it alone.
        if (preg_match('#^(/|[A-Za-z]:[\\\\/])#', $path)) {
            return $path;
        }
        return base_path($path);
    }

    // Attempt a real connection for the given driver. Returns [bool $ok, string $message].
    private function testDb(string $driver, array $p): array
    {
        try {
            if ($driver === 'sqlite') {
                if (!extension_loaded('pdo_sqlite')) {
                    return [false, 'The pdo_sqlite PHP extension is not installed on this server.'];
                }

                $dir = dirname($p['db_path']);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                if (!is_dir($dir) || !is_writable($dir)) {
                    return [false, "The directory for the SQLite file is not writable: {$dir}"];
                }

                // PDO creates the file if it doesn't exist; a trivial query proves it's usable.
                $pdo = new \PDO('sqlite:' . $p['db_path']);
                $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
                $pdo->query('SELECT 1');

                return [true, 'SQLite database file is writable and ready.'];
            }

            if (!extension_loaded('pdo_mysql')) {
                return [false, 'The pdo_mysql PHP extension is not installed on this server.'];
            }

            $pdo = new \PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s', $p['db_host'], $p['db_port'], $p['db_name']),
                $p['db_user'],
                $p['db_pass']
            );
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

            return [true, 'Successfully connected to the MySQL database.'];
        } catch (\Throwable $e) {
            // The installer is operated by the deployer, so surfacing the driver's
            // own error (e.g. "Access denied", "Unknown database") is helpful here.
            return [false, 'Connection failed: ' . $e->getMessage()];
        }
    }

    // Step 4: Show Super Admin Setup Form
    public function adminSetup()
    {
        return view('installer.admin');
    }

    // Step 5: Process Super Admin, run migrations, and finalize
    public function processAdminSetup(Request $request)
    {
        $request->validate([
            'admin_name'     => 'required|string|max:255',
            'admin_email'    => 'required|string|email|max:255',
            'admin_password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()],
            'timezone'       => 'required|string|timezone',
        ]);

        // C3 fix: hard-stop if an admin already exists — prevents data loss from accidental reinstall.
        // Guard with hasTable() because on a fresh install (especially a brand-new SQLite file)
        // the migrations haven't run yet, so the users table doesn't exist.
        if (Schema::hasTable('users') && User::where('role', 'admin')->exists()) {
            abort(403, 'Application is already installed.');
        }

        try {
            // Delete config cache again just in case
            $configCachePath = base_path('bootstrap/cache/config.php');
            if (file_exists($configCachePath)) {
                unlink($configCachePath);
            }

            // Purge the old DB connection so Laravel uses the fresh .env data.
            // Use the configured default connection so this works for both mysql and sqlite.
            DB::purge(config('database.default'));

            // C3 fix: migrate --force runs only pending migrations; migrate:fresh would drop all tables
            Artisan::call('migrate', ['--force' => true, '--seed' => true]);

            // Create the Super Admin User
            $admin = new User([
                'name'              => $request->admin_name,
                'email'             => $request->admin_email,
                'password'          => Hash::make($request->admin_password),
                'language'          => 'en',
                'timezone'          => $request->timezone,
            ]);
            $admin->forceFill(['role' => 'admin'])->save();

            // Mark the email verified immediately — the admin entered their own email during install.
            // Done separately because email_verified_at is not mass-assignable ($fillable), so passing
            // it to User::create() above would be silently dropped, leaving the admin "unverified".
            $admin->markEmailAsVerified();

            // Seed the admin's account with the default foods/supplements and activities,
            // exactly like a normal registration does — otherwise the admin's Items page is empty.
            foreach (DefaultItemSeeder::getDefaultItems() as $item) {
                $admin->items()->create(array_merge($item, ['stock' => 50]));
            }
            foreach (DefaultActivitySeeder::getDefaultActivities() as $activity) {
                $admin->activities()->create($activity);
            }
            foreach (DefaultFoodSeeder::getDefaultFoods() as $food) {
                $admin->foods()->create($food);
            }

            // Always generate a fresh APP_KEY during installation so no pre-generated key is ever shipped with the zip
            Artisan::call('key:generate', ['--force' => true]);

            // Auto-generate a secure CRON_SECRET token so the admin never has to do it manually
            $existingCronSecret = trim((string) config('app.cron_secret', ''));
            if ($existingCronSecret === '') {
                $cronSecret = Str::random(48);
                $this->setEnvValue('CRON_SECRET', $cronSecret);
            }

            // Clear application cache AFTER tables are created
            Artisan::call('cache:clear');

            // Dual-layer immutable installation lock (DB timestamp + filesystem markers)
            Setting::setValue('installer.completed_at', now('UTC')->toIso8601String());
            File::put(storage_path('installed'), 'installed_on_' . date('Y-m-d_H:i:s'));
            File::ensureDirectoryExists(storage_path('framework'));
            File::put(storage_path('framework/install-finished.flag'), now('UTC')->toIso8601String());
            File::delete($this->installerTokenPath());
            $request->session()->forget('installer_authorized');
            SecurityAuditLogger::record('installer.completed', 'success', $admin->id, 'installer', $admin->id, [], $request);

            return redirect('/login')->with('success', 'Application installed successfully! Please login as Admin.');
        } catch (\Exception $e) {
            // M11 fix: never expose raw exception messages; log internally and return a generic message
            \Illuminate\Support\Facades\Log::error('Installation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return back()->with('error', 'Installation failed. Please check the server logs for details.');
        }
    }

    // Helper method to safely write values to the .env file
    private function setEnvValue($key, $value)
    {
        $path = base_path('.env');

        // If .env doesn't exist, create it from .env.example
        if (!File::exists($path)) {
            File::copy(base_path('.env.example'), $path);
        }

        $envContent = file_get_contents($path);

        // Reject CR/LF/NUL characters to prevent .env directive injection
        if (preg_match('/[\r\n\0]/', $key . $value)) {
            throw new \InvalidArgumentException('Invalid newline or control character in environment value.');
        }

        // Use single quotes to prevent PHP dotenv from breaking passwords with $ or # signs
        $escapedValue = str_replace("'", "\'", $value);
        $newLine = "{$key}='{$escapedValue}'";

        if (preg_match("/^{$key}=/m", $envContent)) {
            $envContent = preg_replace_callback("/^{$key}=.*/m", function () use ($newLine) {
                return $newLine;
            }, $envContent);
        } else {
            $envContent .= "\n" . $newLine;
        }

        file_put_contents($path, $envContent);
    }
}
