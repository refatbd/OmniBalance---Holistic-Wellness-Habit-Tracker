<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConsumptionLog;
use App\Models\User;
use App\Support\Cron\SchedulerHealth;

class AdminDashboardController extends Controller
{
    public function index(SchedulerHealth $health)
    {
        $totalUsers = User::where('role', 'user')->count();
        $totalAdmins = User::where('role', 'admin')->count();
        $totalLogs = ConsumptionLog::count();
        $schedulerHealth = $health->status(null, auth()->user()?->timezone ?: config('app.timezone'));

        return view('admin.dashboard', compact('totalUsers', 'totalAdmins', 'totalLogs', 'schedulerHealth'));
    }
}
