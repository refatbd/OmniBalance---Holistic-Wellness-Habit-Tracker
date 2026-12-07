@extends('layouts.app')

@section('content')
@php
    $statusLabel = fn (bool $ok) => $ok ? 'Ready' : 'Needs attention';
    $statusClass = fn (bool $ok) => $ok ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400';
@endphp

<style nonce="{{ $cspNonce }}">
@verbatim
    .ob-progress-bar{height:10px;border-radius:999px;background:rgba(148,163,184,.22);overflow:hidden;position:relative}
    .ob-progress-fill{height:100%;border-radius:999px;background:linear-gradient(90deg,#10b981,#22d3ee,#2563eb);transition:width .35s ease}
    .ob-progress-indeterminate:before{content:'';position:absolute;inset:0;width:46%;border-radius:999px;background:linear-gradient(90deg,transparent,#10b981,#22d3ee,transparent);animation:obSweep 1.15s infinite cubic-bezier(.65,0,.35,1)}
    @keyframes obSweep{0%{transform:translateX(-120%)}100%{transform:translateX(260%)}}
    .ob-confirm-backdrop{position:fixed;inset:0;z-index:80;display:none;place-items:center;background:rgba(15,23,42,.55);padding:18px;backdrop-filter:blur(6px)}
    .ob-confirm-backdrop.is-open{display:grid}
    .ob-confirm-card{width:min(100%,430px);border-radius:24px;background:white;border:1px solid rgba(148,163,184,.35);box-shadow:0 25px 70px rgba(15,23,42,.25);overflow:hidden}
    .dark .ob-confirm-card{background:#1f2937;color:#f8fafc}
    .ob-confirm-icon{width:44px;height:44px;border-radius:999px;display:grid;place-items:center;background:#fee2e2;color:#dc2626;font-weight:900;flex-shrink:0}
    .ob-confirm-actions{display:flex;gap:10px;justify-content:flex-end;border-top:1px solid rgba(148,163,184,.25);padding:14px 18px;background:rgba(148,163,184,.08)}
    .ob-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:12px;padding:8px 12px;font-size:12px;font-weight:800;line-height:1.2;cursor:pointer;text-decoration:none;transition:transform .15s ease,box-shadow .15s ease,opacity .15s ease;box-shadow:0 1px 2px rgba(15,23,42,.08)}
    .ob-btn:hover{transform:translateY(-1px);box-shadow:0 8px 18px rgba(15,23,42,.12)}
    .ob-btn[disabled]{opacity:.55;cursor:not-allowed;transform:none;box-shadow:none}
@endverbatim
</style>

<div class="p-4 pb-24 space-y-6">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 dark:text-gray-100">System Updater</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Electricity-style ZIP updates with upload progress, package selection, backups, logs, downloads, and cleanup.</p>
        </div>
        <a href="{{ route('admin.settings') }}" class="ob-btn bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Settings</a>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700 rounded-2xl p-4 text-sm font-semibold">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-300 border border-red-200 dark:border-red-700 rounded-2xl p-4 text-sm font-semibold">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-2xl p-4 text-sm">
            <p class="font-bold mb-2">Please fix the following:</p>
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(!empty($diagnostics['mode_c_disabled']))
        <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 text-amber-800 dark:text-amber-200 rounded-2xl p-4 text-sm">
            <p class="font-bold">Mode C Detected — Single-Half In-App Updater Disabled</p>
            <p class="text-xs mt-1 leading-relaxed">
                This deployment separates the private Laravel app outside <code>public_html/</code> (<strong>{{ $diagnostics['deployment_mode'] ?? 'Mode C' }}</strong>). Updating only the private half leaves <code>public_html/</code> JavaScript and built assets out of sync. Follow the matched-pair Mode C release checklist in <code>README.md</code> to publish both directories together.
            </p>
        </div>
    @endif

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Updater health check</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Fix any red item before using browser-based updates.</p>
        </div>
        <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach([
                ['PHP ZipArchive', $diagnostics['zip'], 'Required to read and create ZIP files.'],
                ['Project folder writable', $diagnostics['base_writable'], 'Required to replace application files.'],
                ['Storage writable', $diagnostics['storage_writable'], 'Required for packages, logs, backups, and temp files.'],
                ['Temp upload folder', $diagnostics['tmp_writable'], $diagnostics['upload_tmp_dir']],
                ['Detached CLI worker', !empty($diagnostics['proc_open_available']) && !empty($diagnostics['cli_php_available']), !empty($diagnostics['cli_php_binary']) ? 'CLI PHP: ' . basename((string) $diagnostics['cli_php_binary']) : 'proc_open or CLI PHP missing'],
                ['Free disk space', ($diagnostics['free_space_bytes'] ?? 0) === 0 || ($diagnostics['free_space_bytes'] ?? 0) >= 250 * 1024 * 1024, 'Available: ' . ($diagnostics['free_space_human'] ?? 'unknown')],
            ] as [$label, $ok, $hint])
                <div class="rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4">
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</div>
                    <div class="font-black {{ $statusClass((bool) $ok) }}">{{ $statusLabel((bool) $ok) }}</div>
                    <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 break-all">{{ $hint }}</div>
                </div>
            @endforeach
            <div class="rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4">
                <div class="text-xs text-gray-500 dark:text-gray-400">Effective upload limit</div>
                <div class="font-black text-gray-900 dark:text-gray-100">{{ $diagnostics['effective_upload_human'] }}</div>
                <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">upload {{ $diagnostics['upload_max_filesize'] }} / post {{ $diagnostics['post_max_size'] }}</div>
            </div>
            <div class="rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4">
                <div class="text-xs text-gray-500 dark:text-gray-400">Memory / time</div>
                <div class="font-black text-gray-900 dark:text-gray-100">{{ $diagnostics['memory_limit'] }} / {{ $diagnostics['max_execution_time'] }}s</div>
                <div class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">max_input_time {{ $diagnostics['max_input_time'] }}s · Composer {{ $diagnostics['composer'] ? 'available' : 'optional/not found' }}</div>
            </div>
        </div>
        @if(!empty($diagnostics['warnings']))
            <div class="mx-5 mb-5 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-2xl p-4 text-sm text-amber-700 dark:text-amber-300">
                <strong>Server limit warnings:</strong>
                <ul class="list-disc pl-5 mt-2 space-y-1">
                    @foreach($diagnostics['warnings'] as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    @if(!empty($activeRunId))
        <section id="ob-live-tracker" data-run-id="{{ $activeRunId }}" data-public-url="{{ asset('update-progress/' . $activeRunId . '.json') }}" data-fallback-url="{{ route('admin.updater.progress', $activeRunId) }}" class="bg-white dark:bg-gray-800 border border-sky-200 dark:border-sky-800 rounded-2xl shadow-sm overflow-hidden">
            <div class="p-5 border-b border-sky-100 dark:border-sky-800 bg-sky-50/70 dark:bg-sky-900/20 flex flex-wrap justify-between gap-3 items-center">
                <div>
                    <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Live 14-Step System Update Progress</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        Run ID: <code class="font-mono">{{ $activeRunId }}</code> · <span id="ob-tracker-heartbeat">Checking worker report…</span>
                    </p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span id="ob-tracker-status-badge" class="inline-flex rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 px-3 py-1 text-xs font-black uppercase">{{ $activeRun['status'] ?? 'queued' }}</span>
                    <button type="button" id="ob-tracker-refresh" class="ob-btn bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Refresh page</button>
                    @if(empty($activeRun['lock_active']) && ($activeRun['status'] ?? '') !== 'completed')
                        <form method="POST" action="{{ route('admin.updater.archive-stale') }}" class="inline ob-confirm-form" data-confirm-title="Archive stale report?" data-confirm-message="This clears an orphaned progress marker only if the install lock is inactive.">
                            @csrf
                            <input type="hidden" name="run_id" value="{{ $activeRunId }}">
                            <button type="submit" class="ob-btn bg-amber-100 text-amber-800 border border-amber-200">Archive stale report</button>
                        </form>
                    @endif
                </div>
            </div>
            <div class="p-5 space-y-4">
                <div>
                    <div class="flex justify-between text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">
                        <span id="ob-tracker-summary">Preparing detached CLI worker…</span>
                        <span id="ob-tracker-percent">{{ (int) ($activeRun['percent'] ?? 0) }}%</span>
                    </div>
                    <div class="ob-progress-bar">
                        <div id="ob-tracker-fill" class="ob-progress-fill" style="width: {{ (int) ($activeRun['percent'] ?? 0) }}%"></div>
                    </div>
                </div>
                <div id="ob-tracker-error" class="{{ !empty($activeRun['failed']) ? '' : 'hidden' }} rounded-2xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-3 text-xs font-bold text-red-700 dark:text-red-300">
                    {{ $activeRun['failed'] ?? '' }}
                </div>
                <div id="ob-tracker-steps" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach(\App\Services\SystemZipUpdater::PROGRESS_STEPS as $stepKey => $stepLabel)
                        @php $stepState = $activeRun['steps'][$stepKey]['status'] ?? 'pending'; @endphp
                        <div data-step-key="{{ $stepKey }}" class="rounded-xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 px-3 py-2 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <div class="font-bold text-gray-800 dark:text-gray-200 truncate">{{ $loop->iteration }}. {{ $stepLabel }}</div>
                                <div class="ob-step-detail text-[11px] text-gray-500 dark:text-gray-400 truncate">{{ $activeRun['steps'][$stepKey]['detail'] ?? '' }}</div>
                            </div>
                            <span class="ob-step-badge shrink-0 rounded-full px-2 py-0.5 text-[10px] font-black uppercase {{ $stepState === 'completed' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : ($stepState === 'failed' ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' : ($stepState === 'running' ? 'bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300')) }}">{{ $stepState }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Upload update package</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">The ZIP is uploaded, stored, and verified first. Installation is a separate action.</p>
        </div>
        <form id="ob-upload-form" action="{{ route('admin.updater.packages.upload') }}" method="POST" enctype="multipart/form-data" class="p-5 space-y-4">
            @csrf
            <label class="block">
                <span class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">Choose update ZIP</span>
                <input type="file" name="update_package" accept=".zip,application/zip,application/x-zip-compressed,application/octet-stream" required
                       class="w-full px-4 py-4 border-2 border-dashed border-gray-300 dark:border-gray-600 dark:bg-gray-900/40 dark:text-white rounded-2xl file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-bold file:bg-primary file:text-white hover:file:bg-emerald-600">
            </label>
            <div class="flex items-center gap-3 flex-wrap">
                <button type="submit" class="ob-btn bg-primary hover:bg-emerald-600 text-white">Upload & verify ZIP</button>
                <span class="text-xs text-gray-500 dark:text-gray-400">PHP limits: upload {{ $diagnostics['upload_max_filesize'] }}, post {{ $diagnostics['post_max_size'] }}.</span>
            </div>
            <div id="ob-upload-progress" class="hidden border border-blue-200 dark:border-blue-700 bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-300 rounded-2xl p-4 text-sm">
                <div class="flex justify-between gap-3 mb-2 font-bold">
                    <span>Uploading and verifying ZIP…</span>
                    <span id="ob-upload-percent">12%</span>
                </div>
                <div class="ob-progress-bar"><div id="ob-upload-fill" class="ob-progress-fill" style="width:12%"></div></div>
                <p class="text-xs mt-2">If this stops, the next screen will show the exact PHP/server limit to fix.</p>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400">Protected live files are never overwritten: <code>.env</code>, <code>storage/</code>, <code>public/storage/</code>, <code>bootstrap/cache/</code>, <code>database/database.sqlite</code>, <code>node_modules/</code>, and Git folders.</p>
        </form>
    </section>

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Install selected package</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Select an uploaded ZIP, check it, then install with progress feedback.</p>
        </div>
        <div class="p-5 space-y-5">
            @if(empty($packages))
                <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-2xl p-4 text-sm text-amber-700 dark:text-amber-300">No update package is uploaded yet.</div>
            @else
                <div class="space-y-3">
                    @foreach($packages as $package)
                        <div class="rounded-2xl border {{ $selectedPackage === $package['path'] ? 'border-emerald-300 dark:border-emerald-700 bg-emerald-50/60 dark:bg-emerald-900/10' : 'border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/20' }} p-4">
                            <div class="flex justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="font-black text-sm text-gray-900 dark:text-gray-100 break-all">{{ $package['name'] }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ number_format($package['size'] / 1024 / 1024, 2) }} MB · {{ \Illuminate\Support\Carbon::createFromTimestamp($package['modified'])->diffForHumans() }}</div>
                                    @if($selectedPackage === $package['path'])
                                        <span class="inline-flex mt-2 rounded-full bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 px-2 py-1 text-[11px] font-black">Selected</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2 mt-4">
                                @if($selectedPackage !== $package['path'])
                                    <form method="POST" action="{{ route('admin.updater.packages.select') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="package_path" value="{{ $package['path'] }}">
                                        <button type="submit" class="ob-btn bg-gray-900 dark:bg-primary text-white">Use this</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.updater.packages.download', ['path' => $package['path']]) }}" class="ob-btn bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Download</a>
                                <form method="POST" action="{{ route('admin.updater.packages.delete') }}" class="inline ob-confirm-form" data-confirm-title="Delete update package?" data-confirm-message="This only removes the uploaded ZIP package. It will not change the installed project.">
                                    @csrf
                                    <input type="hidden" name="package_path" value="{{ $package['path'] }}">
                                    <button type="submit" class="ob-btn bg-red-600 text-white">Delete</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="rounded-2xl border border-gray-100 dark:border-gray-700 p-4 space-y-3">
                <div class="grid grid-cols-1 gap-3">
                    <label class="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" form="ob-install-form" name="backup_first" value="1" checked class="mt-1 text-primary focus:ring-primary rounded">
                        <span><strong>Create code snapshot before installing</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Recommended. Download/delete options appear below.</span></span>
                    </label>
                    <label class="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" form="ob-install-form" name="run_migrations" value="1" checked class="mt-1 text-primary focus:ring-primary rounded">
                        <span><strong>Run database migrations</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Keeps new database changes in sync.</span></span>
                    </label>
                    <label class="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" form="ob-install-form" name="clear_caches" value="1" checked class="mt-1 text-primary focus:ring-primary rounded">
                        <span><strong>Clear Laravel caches after update</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Runs optimize/config/cache/view/route clear.</span></span>
                    </label>
                    <label class="flex items-start gap-3 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" form="ob-install-form" name="dump_autoload" value="1" class="mt-1 text-primary focus:ring-primary rounded">
                        <span><strong>Try Composer dump-autoload</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Optional. Keep off on shared hosting unless Composer is available.</span></span>
                    </label>
                </div>
            </div>

            <div id="ob-install-progress" class="hidden border border-sky-200 dark:border-sky-700 bg-sky-50 dark:bg-sky-900/20 text-sky-700 dark:text-sky-300 rounded-2xl p-4 text-sm">
                <div class="flex justify-between gap-3 mb-2 font-black"><span>Installing update…</span><span>Working</span></div>
                <div class="ob-progress-bar ob-progress-indeterminate"></div>
                <div class="flex gap-2 flex-wrap text-xs mt-3"><span>Checking package</span><span>•</span><span>Creating backup</span><span>•</span><span>Copying files</span><span>•</span><span>Running migrations</span><span>•</span><span>Clearing cache</span></div>
                <p class="text-xs mt-2">Do not close this tab. The app may briefly enter maintenance mode while files are copied.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.updater.inspect') }}" class="inline">
                    @csrf
                    <input type="hidden" name="package_path" value="{{ $selectedPackage }}">
                    <button type="submit" class="ob-btn bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200" {{ empty($selectedPackage) ? 'disabled' : '' }}>Check package</button>
                </form>
                <form id="ob-install-form" method="POST" action="{{ route('admin.updater.install') }}" class="inline ob-confirm-form" data-progress-target="ob-install-progress" data-confirm-title="Install update now?" data-confirm-message="The app may briefly enter maintenance mode while files are copied. Continue only if this ZIP is trusted." data-confirm-primary="Install update">
                    @csrf
                    <input type="hidden" name="package_path" value="{{ $selectedPackage }}">
                    <button type="submit" class="ob-btn bg-primary text-white" {{ empty($selectedPackage) ? 'disabled' : '' }}>Install update</button>
                </form>
            </div>
        </div>
    </section>

    @if($inspection)
        <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm p-5 space-y-4">
            <div>
                <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Package check result</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">The selected package is valid and ready to install.</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-gray-50 dark:bg-gray-900/30 border border-gray-100 dark:border-gray-700 p-4 col-span-2">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Package</div>
                    <div class="font-black break-all">{{ $inspection['filename'] ?? 'package.zip' }}</div>
                </div>
                <div class="rounded-2xl bg-gray-50 dark:bg-gray-900/30 border border-gray-100 dark:border-gray-700 p-4">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Files</div>
                    <div class="font-black">{{ number_format($inspection['files'] ?? 0) }}</div>
                </div>
                <div class="rounded-2xl bg-gray-50 dark:bg-gray-900/30 border border-gray-100 dark:border-gray-700 p-4">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Size</div>
                    <div class="font-black">{{ number_format(($inspection['size'] ?? 0) / 1024 / 1024, 2) }} MB</div>
                </div>
                <div class="rounded-2xl bg-gray-50 dark:bg-gray-900/30 border border-gray-100 dark:border-gray-700 p-4 col-span-2">
                    <div class="text-xs text-gray-500 dark:text-gray-400">Protected skipped</div>
                    <div class="font-black">{{ number_format($inspection['protected_count'] ?? 0) }}</div>
                </div>
            </div>
            @if(!empty($inspection['warnings']))
                <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-2xl p-4 text-sm text-amber-700 dark:text-amber-300">
                    <strong>Warnings:</strong>
                    <ul class="list-disc pl-5 mt-2 space-y-1">
                        @foreach($inspection['warnings'] as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    @if($lastResult)
        <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm p-5 space-y-4">
            <div>
                <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Last update result</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ ($lastResult['ok'] ?? false) ? 'The update finished successfully.' : 'The update did not complete.' }}</p>
            </div>
            <div class="rounded-2xl p-4 text-sm border {{ ($lastResult['ok'] ?? false) ? 'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-900/20 dark:border-emerald-700 dark:text-emerald-300' : 'bg-red-50 border-red-200 text-red-700 dark:bg-red-900/20 dark:border-red-700 dark:text-red-300' }}">
                @if($lastResult['ok'] ?? false)
                    Updated {{ number_format($lastResult['copied'] ?? 0) }} file(s). Skipped {{ number_format($lastResult['skipped'] ?? 0) }} protected file(s).
                @else
                    {{ $lastResult['failed'] ?? 'Review the update log for details.' }}
                @endif
                @if(!empty($lastResult['log_name']))
                    <div class="mt-2">Log: <a href="{{ route('admin.updater.logs.download', $lastResult['log_name']) }}" class="font-black underline">{{ $lastResult['log_name'] }}</a></div>
                @endif
                @if(!empty($lastResult['code_backup']))
                    <div class="mt-1">Code backup: <a href="{{ route('admin.updater.code-backups.download', $lastResult['code_backup']) }}" class="font-black underline">{{ $lastResult['code_backup'] }}</a></div>
                @endif
            </div>
        </section>
    @endif

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex justify-between gap-3 items-start">
            <div>
                <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Recent update history</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Each browser update writes a log and optional downloadable code snapshot.</p>
            </div>
            @if(!empty($history))
                <form method="POST" action="{{ route('admin.updater.history.clear') }}" class="ob-confirm-form" data-confirm-title="Delete all update history files?" data-confirm-message="This removes recent updater history rows, updater logs, and code snapshot ZIPs.">
                    @csrf
                    <button class="ob-btn bg-red-600 text-white" type="submit">Clear all</button>
                </form>
            @endif
        </div>
        <div class="p-5 space-y-3">
            @forelse($history as $item)
                <div class="rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/20 p-4 space-y-3">
                    <div class="flex justify-between gap-3">
                        <div>
                            <div class="font-black {{ ($item['ok'] ?? false) ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400' }}">{{ ($item['ok'] ?? false) ? 'Success' : 'Failed' }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::parse($item['started_at'])->diffForHumans() }} · {{ number_format($item['copied'] ?? 0) }} copied / {{ number_format($item['skipped'] ?? 0) }} skipped</div>
                        </div>
                    </div>
                    @if(!empty($item['failed']))
                        <div class="text-xs text-red-600 dark:text-red-300">{{ $item['failed'] }}</div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if(!empty($item['log_name']) && ($item['log_exists'] ?? false))
                            <a href="{{ route('admin.updater.logs.download', $item['log_name']) }}" class="ob-btn bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Download log</a>
                        @elseif(!empty($item['log_name']))
                            <span class="ob-btn bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300">Log deleted</span>
                        @endif
                        @if(!empty($item['code_backup']) && ($item['code_backup_exists'] ?? false))
                            <a href="{{ route('admin.updater.code-backups.download', $item['code_backup']) }}" class="ob-btn bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Download code backup</a>
                        @elseif(!empty($item['code_backup']))
                            <span class="ob-btn bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300">Backup deleted</span>
                        @endif
                        <form method="POST" action="{{ route('admin.updater.history.delete') }}" class="inline ob-confirm-form" data-confirm-title="Delete this update history?" data-confirm-message="This removes this history row plus its updater log and code snapshot if they still exist.">
                            @csrf
                            <input type="hidden" name="started_at" value="{{ $item['started_at'] }}">
                            <button type="submit" class="ob-btn bg-red-600 text-white">Delete history</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="text-sm text-gray-500 dark:text-gray-400">No browser updates have been installed yet.</p>
            @endforelse
        </div>
    </section>

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Stored updater files</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Download or delete old updater logs and code snapshot ZIPs.</p>
        </div>
        <div class="p-5 space-y-5">
            <div class="space-y-3">
                <div class="flex justify-between gap-3 items-center">
                    <h4 class="font-black text-gray-900 dark:text-gray-100">Update logs</h4>
                    @if(!empty($logs))
                        <form method="POST" action="{{ route('admin.updater.logs.delete-all') }}" class="ob-confirm-form" data-confirm-title="Delete all updater logs?" data-confirm-message="All updater log files will be removed. Recent history rows will mark those logs as deleted.">
                            @csrf
                            <button class="ob-btn bg-red-600 text-white" type="submit">Delete all</button>
                        </form>
                    @endif
                </div>
                @forelse($logs as $log)
                    <div class="rounded-2xl border border-gray-100 dark:border-gray-700 p-4 flex justify-between gap-3 items-center">
                        <div class="min-w-0">
                            <div class="font-mono text-xs break-all">{{ $log['name'] }}</div>
                            <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::createFromTimestamp($log['modified'])->diffForHumans() }} · {{ number_format($log['size'] / 1024, 1) }} KB</div>
                        </div>
                        <div class="flex gap-2 shrink-0">
                            <a href="{{ route('admin.updater.logs.download', $log['name']) }}" class="ob-btn bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Download</a>
                            <form method="POST" action="{{ route('admin.updater.logs.delete') }}" class="ob-confirm-form" data-confirm-title="Delete this update log?" data-confirm-message="This removes only this updater log file.">
                                @csrf
                                <input type="hidden" name="name" value="{{ $log['name'] }}">
                                <button type="submit" class="ob-btn bg-red-600 text-white">Delete</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">No update logs stored.</p>
                @endforelse
            </div>

            <div class="space-y-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                <div class="flex justify-between gap-3 items-center">
                    <h4 class="font-black text-gray-900 dark:text-gray-100">Code backup snapshots</h4>
                    @if(!empty($codeBackups))
                        <form method="POST" action="{{ route('admin.updater.code-backups.delete-all') }}" class="ob-confirm-form" data-confirm-title="Delete all code snapshots?" data-confirm-message="All updater code snapshot ZIPs will be removed. Recent history rows will mark those snapshots as deleted.">
                            @csrf
                            <button class="ob-btn bg-red-600 text-white" type="submit">Delete all</button>
                        </form>
                    @endif
                </div>
                @forelse($codeBackups as $backup)
                    <div class="rounded-2xl border border-gray-100 dark:border-gray-700 p-4 flex justify-between gap-3 items-center">
                        <div class="min-w-0">
                            <div class="font-mono text-xs break-all">{{ $backup['name'] }}</div>
                            <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Carbon::createFromTimestamp($backup['modified'])->diffForHumans() }} · {{ number_format($backup['size'] / 1024 / 1024, 2) }} MB</div>
                        </div>
                        <div class="flex gap-2 shrink-0">
                            <a href="{{ route('admin.updater.code-backups.download', $backup['name']) }}" class="ob-btn bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Download</a>
                            <form method="POST" action="{{ route('admin.updater.code-backups.delete') }}" class="ob-confirm-form" data-confirm-title="Delete this code snapshot?" data-confirm-message="This removes only this updater code snapshot ZIP.">
                                @csrf
                                <input type="hidden" name="name" value="{{ $backup['name'] }}">
                                <button type="submit" class="ob-btn bg-red-600 text-white">Delete</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">No code snapshot ZIPs stored.</p>
                @endforelse
            </div>

            <div class="space-y-3 pt-3 border-t border-gray-100 dark:border-gray-700">
                <div class="flex justify-between gap-3 items-center">
                    <h4 class="font-black text-gray-900 dark:text-gray-100">Automated pre-update database snapshots</h4>
                    @if(!empty($dbBackups))
                        <form method="POST" action="{{ route('admin.updater.db-backups.delete-all') }}" class="ob-confirm-form" data-confirm-title="Delete all database snapshots?" data-confirm-message="All updater database snapshot files will be deleted.">
                            @csrf
                            <button class="ob-btn bg-red-600 text-white" type="submit">Delete all</button>
                        </form>
                    @endif
                </div>
                @forelse($dbBackups as $dbBackup)
                    <div class="rounded-2xl border border-gray-100 dark:border-gray-700 p-4 flex justify-between gap-3 items-center">
                        <div class="min-w-0">
                            <div class="font-mono text-xs break-all">{{ $dbBackup['name'] }}</div>
                            <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ strtoupper($dbBackup['driver']) }} · {{ \Illuminate\Support\Carbon::createFromTimestamp($dbBackup['modified'])->diffForHumans() }} · {{ number_format($dbBackup['size'] / 1024, 1) }} KB</div>
                        </div>
                        <div class="flex gap-2 shrink-0">
                            <a href="{{ route('admin.updater.db-backups.download', $dbBackup['name']) }}" class="ob-btn bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300">Download</a>
                            <form method="POST" action="{{ route('admin.updater.db-backups.delete') }}" class="ob-confirm-form" data-confirm-title="Delete this database snapshot?" data-confirm-message="Removes only this stored database snapshot file.">
                                @csrf
                                <input type="hidden" name="name" value="{{ $dbBackup['name'] }}">
                                <button type="submit" class="ob-btn bg-red-600 text-white">Delete</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">No automated database snapshots stored yet.</p>
                @endforelse
            </div>
        </div>
    </section>

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm p-5 text-sm text-gray-600 dark:text-gray-300 leading-6">
        <h3 class="text-lg font-black text-gray-900 dark:text-gray-100 mb-2">How future update ZIPs should be prepared</h3>
        <p>For easiest updates, upload a trusted production ZIP that contains the complete project code, built frontend assets, and <code>vendor/</code> when dependencies changed. Small patch ZIPs are also accepted when they contain Laravel project paths.</p>
    </section>
</div>

<div id="ob-confirm-backdrop" class="ob-confirm-backdrop" aria-hidden="true">
    <div class="ob-confirm-card">
        <div class="p-5">
            <div class="flex gap-4 items-start">
                <div class="ob-confirm-icon">!</div>
                <div class="min-w-0 flex-1">
                    <h3 id="ob-confirm-title" class="text-lg font-black text-gray-900 dark:text-gray-100">Confirm action</h3>
                    <p id="ob-confirm-message" class="text-sm text-gray-500 dark:text-gray-300 mt-2 leading-6">Are you sure?</p>
                </div>
            </div>
        </div>
        <div class="ob-confirm-actions">
            <button type="button" id="ob-confirm-cancel" class="ob-btn bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Cancel</button>
            <button type="button" id="ob-confirm-submit" class="ob-btn bg-red-600 text-white">Yes, continue</button>
        </div>
    </div>
</div>

<script nonce="{{ $cspNonce }}">
(function () {
    let pendingForm = null;
    const backdrop = document.getElementById('ob-confirm-backdrop');
    const title = document.getElementById('ob-confirm-title');
    const message = document.getElementById('ob-confirm-message');
    const submit = document.getElementById('ob-confirm-submit');
    const cancel = document.getElementById('ob-confirm-cancel');

    function openConfirm(form) {
        pendingForm = form;
        title.textContent = form.dataset.confirmTitle || 'Confirm action';
        message.textContent = form.dataset.confirmMessage || 'Are you sure you want to continue?';
        submit.textContent = form.dataset.confirmPrimary || 'Yes, continue';
        submit.classList.toggle('bg-primary', form.dataset.confirmPrimary === 'Install update');
        submit.classList.toggle('bg-red-600', form.dataset.confirmPrimary !== 'Install update');
        backdrop.classList.add('is-open');
        backdrop.setAttribute('aria-hidden', 'false');
    }

    function closeConfirm() {
        backdrop.classList.remove('is-open');
        backdrop.setAttribute('aria-hidden', 'true');
        pendingForm = null;
    }

    document.querySelectorAll('.ob-confirm-form').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmed === '1') {
                return true;
            }
            event.preventDefault();
            openConfirm(form);
        });
    });

    submit.addEventListener('click', function () {
        if (!pendingForm) return;
        const form = pendingForm;
        const progressId = form.dataset.progressTarget;
        form.dataset.confirmed = '1';
        closeConfirm();
        if (progressId) {
            const progress = document.getElementById(progressId);
            if (progress) progress.classList.remove('hidden');
        }
        form.submit();
    });

    cancel.addEventListener('click', closeConfirm);
    backdrop.addEventListener('click', function (event) {
        if (event.target === backdrop) closeConfirm();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeConfirm();
    });

    const uploadForm = document.getElementById('ob-upload-form');
    if (uploadForm) {
        uploadForm.addEventListener('submit', function () {
            const wrap = document.getElementById('ob-upload-progress');
            const fill = document.getElementById('ob-upload-fill');
            const text = document.getElementById('ob-upload-percent');
            let progress = 12;
            if (wrap) wrap.classList.remove('hidden');
            window.setInterval(function () {
                progress = Math.min(94, progress + Math.random() * 9);
                if (fill) fill.style.width = progress + '%';
                if (text) text.textContent = Math.round(progress) + '%';
            }, 450);
        });
    }

    const tracker = document.getElementById('ob-live-tracker');
    if (tracker) {
        const refreshBtn = document.getElementById('ob-tracker-refresh');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () { window.location.reload(); });
        }

        const badge = document.getElementById('ob-tracker-status-badge');
        const heartbeat = document.getElementById('ob-tracker-heartbeat');
        const summary = document.getElementById('ob-tracker-summary');
        const percentEl = document.getElementById('ob-tracker-percent');
        const fillEl = document.getElementById('ob-tracker-fill');
        const errEl = document.getElementById('ob-tracker-error');
        const publicUrl = tracker.dataset.publicUrl;
        const fallbackUrl = tracker.dataset.fallbackUrl;

        const badgeClassFor = function (st) {
            if (st === 'completed') return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300';
            if (st === 'failed') return 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300';
            if (st === 'running') return 'bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300';
            if (st === 'skipped' || st === 'archived') return 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200';
            return 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-300';
        };

        const renderProgress = function (data) {
            if (!data || typeof data !== 'object') return false;
            const st = String(data.status || 'running');
            const pct = Number(data.percent || 0);
            if (badge) badge.textContent = st;
            if (percentEl) percentEl.textContent = pct + '%';
            if (fillEl) fillEl.style.width = pct + '%';
            if (summary) summary.textContent = 'Current step: ' + String(data.current_step || 'done') + ' · Copied ' + String(data.copied || 0) + ' files';
            if (heartbeat && data.heartbeat_at) {
                const ageSec = Math.max(0, Math.round((Date.now() - Date.parse(data.heartbeat_at)) / 1000));
                heartbeat.textContent = 'Last worker report: ' + ageSec + 's ago';
            }
            if (errEl) {
                if (data.failed) {
                    errEl.textContent = String(data.failed);
                    errEl.classList.remove('hidden');
                } else {
                    errEl.classList.add('hidden');
                }
            }
            if (data.steps) {
                Object.keys(data.steps).forEach(function (k) {
                    const row = tracker.querySelector('[data-step-key="' + k + '"]');
                    if (!row) return;
                    const step = data.steps[k];
                    const detail = row.querySelector('.ob-step-detail');
                    const stepBadge = row.querySelector('.ob-step-badge');
                    if (detail && step.detail) detail.textContent = String(step.detail);
                    if (stepBadge) {
                        stepBadge.textContent = String(step.status || 'pending');
                        stepBadge.className = 'ob-step-badge shrink-0 rounded-full px-2 py-0.5 text-[10px] font-black uppercase ' + badgeClassFor(step.status);
                    }
                });
            }
            return st === 'completed' || st === 'failed' || st === 'archived';
        };

        let timer = null;
        const poll = async function () {
            let data = null;
            try {
                const res = await fetch(publicUrl + '?t=' + Date.now(), { cache: 'no-store' });
                if (res.ok) data = await res.json();
            } catch (e) {}
            if (!data) {
                try {
                    const res2 = await fetch(fallbackUrl + '?t=' + Date.now(), { cache: 'no-store' });
                    if (res2.ok) data = await res2.json();
                } catch (e) {}
            }
            if (data && renderProgress(data)) {
                if (timer) window.clearInterval(timer);
            }
        };

        poll();
        timer = window.setInterval(poll, 1500);
    }
})();
</script>
@endsection
