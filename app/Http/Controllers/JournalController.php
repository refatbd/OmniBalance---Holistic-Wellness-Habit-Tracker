<?php

namespace App\Http\Controllers;

use App\Models\DailyMetric;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class JournalController extends Controller
{
    /**
     * A reverse-chronological timeline of the user's daily mood + notes.
     * Only days that actually carry a mood or a written note are shown.
     */
    public function index(Request $request)
    {
        $entries = DailyMetric::where('user_id', Auth::id())
            ->where(function ($q) {
                $q->whereNotNull('notes')->where('notes', '!=', '')
                  ->orWhereNotNull('mood');
            })
            ->orderByDesc('date')
            ->paginate(30);

        return view('user.journal', compact('entries'));
    }
}
