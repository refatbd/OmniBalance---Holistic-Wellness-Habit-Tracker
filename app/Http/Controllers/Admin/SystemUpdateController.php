<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemZipUpdater;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class SystemUpdateController extends Controller
{
    public function index(SystemZipUpdater $updater)
    {
        $latestPackage = $updater->latestUploadedPackage();
        $selectedPackage = (string) (session('system_update_package') ?: ($latestPackage['path'] ?? ''));

        if ($selectedPackage !== '' && ! $updater->storedPackageExists($selectedPackage)) {
            $selectedPackage = (string) ($latestPackage['path'] ?? '');
            session(['system_update_package' => $selectedPackage]);
        }

        return view('admin.updater', [
            'diagnostics' => $updater->diagnostics(),
            'packages' => $updater->uploadedPackages(),
            'selectedPackage' => $selectedPackage,
            'inspection' => session('system_update_inspection'),
            'lastResult' => session('system_update_result'),
            'activeRun' => $updater->activeRun(),
            'activeRunId' => session('system_update_run_id') ?: ($updater->activeRun()['run_id'] ?? null),
            'history' => $updater->recentHistory(),
            'logs' => $updater->logs(),
            'codeBackups' => $updater->codeBackups(),
            'dbBackups' => $updater->databaseBackups(),
        ]);
    }

    public function upload(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $contentLength = (int) ($request->server('CONTENT_LENGTH') ?: 0);
        $postMaxBytes = $updater->iniBytes((string) ini_get('post_max_size'));
        if ($postMaxBytes > 0 && $contentLength > $postMaxBytes) {
            return back()->withErrors([
                'update_package' => 'The ZIP did not reach Laravel because the request is larger than PHP post_max_size (' . ini_get('post_max_size') . '). Increase post_max_size above the ZIP size and keep upload_max_filesize equal or higher.',
            ]);
        }

        try {
            /** @var UploadedFile|null $rawFile */
            $rawFile = $request->file('update_package');
            if ($rawFile instanceof UploadedFile && ! $rawFile->isValid()) {
                return back()->withErrors(['update_package' => $this->uploadErrorMessage($rawFile, $updater)]);
            }

            $validated = $request->validate([
                'update_package' => ['required', 'file', 'max:' . $updater->maxUploadKilobytes()],
            ], [
                'update_package.required' => 'No ZIP file was received. Common causes: post_max_size/upload_max_filesize is too small, PHP temporary upload folder is not writable, or the web server blocked the request size.',
                'update_package.file' => 'Please choose a valid ZIP file from your device.',
                'update_package.max' => 'The ZIP is larger than the browser updater limit (:max KB). Upload a smaller patch package or deploy manually.',
            ]);

            $file = $validated['update_package'] ?? $rawFile;
            if (! $file instanceof UploadedFile) {
                return back()->withErrors([
                    'update_package' => 'No ZIP file was received. Check upload_max_filesize, post_max_size, max_file_uploads, upload_tmp_dir permissions, and web server request body limits.',
                ]);
            }

            $storedPath = $updater->storeUploadedPackage($file);
            $inspection = $updater->inspectStoredPackage($storedPath);

            session([
                'system_update_package' => $storedPath,
                'system_update_inspection' => $inspection,
            ]);

            return redirect()->route('admin.updater')->with('success', 'Package uploaded and verified: ' . $inspection['filename']);
        } catch (Throwable $e) {
            return back()->withErrors(['update_package' => $e->getMessage()]);
        }
    }

    public function selectPackage(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $request->validate(['package_path' => ['required', 'string']]);
        $path = (string) $request->input('package_path');

        if (! $updater->storedPackageExists($path)) {
            session()->forget(['system_update_package', 'system_update_inspection']);
            return back()->with('error', 'That package is no longer available. Upload it again or choose another package.');
        }

        session([
            'system_update_package' => $path,
            'system_update_inspection' => null,
        ]);

        return redirect()->route('admin.updater')->with('success', 'Package selected: ' . basename($path));
    }

    public function inspect(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $path = $this->selectedPath($request, $updater);
        if ($path instanceof RedirectResponse) {
            return $path;
        }

        try {
            $inspection = $updater->inspectStoredPackage($path);
            session(['system_update_inspection' => $inspection, 'system_update_package' => $path]);

            return redirect()->route('admin.updater')->with('success', 'Package verified and ready to install.');
        } catch (Throwable $e) {
            session()->forget('system_update_inspection');
            return redirect()->route('admin.updater')->with('error', 'Package check failed: ' . $e->getMessage());
        }
    }

    public function install(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $path = $this->selectedPath($request, $updater);
        if ($path instanceof RedirectResponse) {
            return $path;
        }

        try {
            $inspection = $updater->inspectStoredPackage($path);
            $options = [
                'backup_first' => $request->boolean('backup_first', true),
                'run_migrations' => $request->boolean('run_migrations', true),
                'clear_caches' => $request->boolean('clear_caches', true),
                'dump_autoload' => $request->boolean('dump_autoload', false),
            ];

            $launch = $updater->startBackgroundUpdate($path, $options, allowSyncFallback: true);

            if (! empty($launch['queued'])) {
                session([
                    'system_update_package' => $path,
                    'system_update_inspection' => $inspection,
                ]);
                session()->flash('system_update_run_id', $launch['run_id']);

                return redirect()->route('admin.updater')->with(
                    'success',
                    'Detached update worker started (' . $launch['run_id'] . '). Tracking 14-step execution live below.'
                );
            }

            $result = $launch['result'] ?? [];
            session([
                'system_update_package' => $path,
                'system_update_inspection' => $inspection,
                'system_update_result' => $result,
            ]);

            if ($result['ok'] ?? false) {
                return redirect()->route('admin.updater')->with('success', 'System update installed successfully. Review the log and snapshots below.');
            }

            return redirect()->route('admin.updater')->with('error', 'System update failed: ' . ($result['failed'] ?? 'Review the update log for details.'));
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.updater')->with('error', 'System update failed: ' . $e->getMessage());
        }
    }

    public function progress(string $runId, SystemZipUpdater $updater): JsonResponse
    {
        $progress = $updater->readRunProgress($runId);
        abort_unless($progress !== null, 404);
        $progress['lock_active'] = $updater->isLockActive();

        return response()->json($progress)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function archiveStale(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        try {
            $runId = $request->filled('run_id') ? (string) $request->input('run_id') : null;
            $archived = $updater->archiveStaleRun($runId);

            return redirect()->route('admin.updater')->with(
                'success',
                'Archived stale update report (' . ($archived['run_id'] ?? 'run') . ').'
            );
        } catch (Throwable $e) {
            return redirect()->route('admin.updater')->with('error', $e->getMessage());
        }
    }

    public function downloadDbBackup(string $name, SystemZipUpdater $updater): BinaryFileResponse
    {
        $path = $updater->databaseBackupPath($name);
        abort_unless($path !== null, 404);

        return response()->download($path, basename($path));
    }

    public function deleteDbBackup(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $deleted = $updater->deleteDatabaseBackupFile((string) $request->input('name'));

        return redirect()->route('admin.updater')->with('success', $deleted ? 'Database snapshot deleted.' : 'Database snapshot was already missing.');
    }

    public function deleteAllDbBackups(SystemZipUpdater $updater): RedirectResponse
    {
        $deleted = $updater->deleteAllDatabaseBackupFiles();

        return redirect()->route('admin.updater')->with('success', 'Deleted ' . $deleted . ' database snapshot(s).');
    }

    public function deletePackage(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $request->validate(['package_path' => ['required', 'string']]);

        try {
            $path = (string) $request->input('package_path');
            $deleted = $updater->deleteStoredPackage($path);

            if ((string) session('system_update_package') === $path) {
                session()->forget(['system_update_package', 'system_update_inspection']);
            }

            return redirect()->route('admin.updater')->with('success', $deleted ? 'Package deleted: ' . $deleted : 'Package was already missing.');
        } catch (Throwable $e) {
            return redirect()->route('admin.updater')->with('error', 'Could not delete package: ' . $e->getMessage());
        }
    }

    public function downloadPackage(Request $request, SystemZipUpdater $updater): BinaryFileResponse
    {
        $request->validate(['path' => ['required', 'string']]);
        $path = $updater->packagePath((string) $request->query('path'));
        abort_unless($path !== null, 404);

        return response()->download($path, basename($path));
    }

    public function downloadLog(string $name, SystemZipUpdater $updater): BinaryFileResponse
    {
        $path = $updater->logPath($name);
        abort_unless($path !== null, 404);

        return response()->download($path, basename($path));
    }

    public function downloadCodeBackup(string $name, SystemZipUpdater $updater): BinaryFileResponse
    {
        $path = $updater->codeBackupPath($name);
        abort_unless($path !== null, 404);

        return response()->download($path, basename($path));
    }

    public function deleteHistory(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $request->validate(['started_at' => ['required', 'string']]);

        try {
            $result = $updater->deleteHistoryEntry((string) $request->input('started_at'));
            $message = $result['removed']
                ? 'Update history deleted. Removed ' . $result['deleted_logs'] . ' log file(s) and ' . $result['deleted_code_backups'] . ' code snapshot(s).'
                : 'That history entry was already missing.';

            return redirect()->route('admin.updater')->with('success', $message);
        } catch (Throwable $e) {
            return redirect()->route('admin.updater')->with('error', 'Could not delete history: ' . $e->getMessage());
        }
    }

    public function clearHistory(SystemZipUpdater $updater): RedirectResponse
    {
        try {
            $result = $updater->clearUpdateHistoryFiles();

            return redirect()->route('admin.updater')->with('success', 'Removed ' . $result['history'] . ' history row(s), ' . $result['logs'] . ' log file(s), and ' . $result['code_backups'] . ' code snapshot(s).');
        } catch (Throwable $e) {
            return redirect()->route('admin.updater')->with('error', 'Could not clear update history: ' . $e->getMessage());
        }
    }

    public function deleteLog(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $deleted = $updater->deleteLogFile((string) $request->input('name'));

        return redirect()->route('admin.updater')->with('success', $deleted ? 'Update log deleted.' : 'Update log was already missing.');
    }

    public function deleteCodeBackup(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string']]);
        $deleted = $updater->deleteCodeBackupFile((string) $request->input('name'));

        return redirect()->route('admin.updater')->with('success', $deleted ? 'Code snapshot deleted.' : 'Code snapshot was already missing.');
    }

    public function deleteAllLogs(SystemZipUpdater $updater): RedirectResponse
    {
        $deleted = $updater->deleteAllLogFiles();

        return redirect()->route('admin.updater')->with('success', 'Deleted ' . $deleted . ' update log file(s).');
    }

    public function deleteAllCodeBackups(SystemZipUpdater $updater): RedirectResponse
    {
        $deleted = $updater->deleteAllCodeBackupFiles();

        return redirect()->route('admin.updater')->with('success', 'Deleted ' . $deleted . ' code snapshot ZIP(s).');
    }

    private function selectedPath(Request $request, SystemZipUpdater $updater): string|RedirectResponse
    {
        $path = trim((string) ($request->input('package_path') ?: session('system_update_package')));
        if ($path === '') {
            return redirect()->route('admin.updater')->with('error', 'Upload or select an update ZIP first.');
        }
        if (! $updater->storedPackageExists($path)) {
            session()->forget(['system_update_package', 'system_update_inspection']);
            return redirect()->route('admin.updater')->with('error', 'The selected update ZIP is no longer available. Upload it again or choose another package.');
        }

        return $path;
    }

    private function uploadErrorMessage(UploadedFile $file, SystemZipUpdater $updater): string
    {
        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE => 'PHP rejected the ZIP because it is larger than upload_max_filesize (' . ini_get('upload_max_filesize') . '). Increase upload_max_filesize and post_max_size, then try again.',
            UPLOAD_ERR_FORM_SIZE => 'The ZIP is larger than the form limit. Upload a smaller update package or increase the updater limit.',
            UPLOAD_ERR_PARTIAL => 'The ZIP uploaded only partially. Check connection stability, web server timeouts, max_input_time (' . ini_get('max_input_time') . '), and max_execution_time (' . ini_get('max_execution_time') . ').',
            UPLOAD_ERR_NO_FILE => 'No ZIP file was received. If you selected a file, increase upload_max_filesize/post_max_size and check upload_tmp_dir permissions.',
            UPLOAD_ERR_NO_TMP_DIR => 'PHP has no temporary upload folder configured. Set upload_tmp_dir to a writable folder.',
            UPLOAD_ERR_CANT_WRITE => 'PHP could not write the uploaded ZIP to disk. Check upload_tmp_dir and storage permissions.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload. Check server security modules and PHP upload extensions.',
            default => 'Upload failed before Laravel could read the ZIP. Current effective upload limit is about ' . $updater->diagnostics()['effective_upload_human'] . '. Check memory_limit, post_max_size, upload_max_filesize, max_execution_time, and web server request limits.',
        };
    }
}
