<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockController extends Controller
{
    public function update(Request $request, $id)
    {
        $request->validate([
            'stock_adjustment' => 'required|integer|min:1',
            'action' => 'required|in:add,subtract,set',
        ]);

        $adjustment = (int) $request->input('stock_adjustment');
        $action = (string) $request->input('action');

        DB::transaction(function () use ($id, $adjustment, $action) {
            $item = Item::where('id', $id)
                ->where('user_id', Auth::id())
                ->lockForUpdate()
                ->firstOrFail();

            if ($action === 'add') {
                $item->stock += $adjustment;
            } elseif ($action === 'subtract') {
                $item->stock = max(0, $item->stock - $adjustment);
            } else {
                $item->stock = max(0, $adjustment);
            }

            $item->save();
        }, 3);

        return redirect()->route('items.index')->with('success', 'Stock updated successfully!');
    }
}
