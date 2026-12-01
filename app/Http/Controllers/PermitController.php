<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\AppRole;

class PermitController extends Controller
{
    /**
     * Display a listing of the resource.
     */

    public function index()
    {
        $isApp = AppRole::isApp();

        $items = \App\Models\Permit::when(auth()->user()->role != 0, function ($query) use ($isApp) {
            $query->whereHas('employee', function ($q) use ($isApp) {
                $q->where('app_id', $isApp);
            });
        })
        ->with('employee')
        ->latest()
        ->get();

        return view('master.izin.index', compact('items'));
    }

    public function update(Request $request, string $id)
    {
        $permit = \App\Models\Permit::findOrFail($id);
        
        $request->validate([
            'status' => 'required|in:0,1,2,3'
        ]);

        $permit->update(['status' => $request->status]);

        return back()->with('success', 'Status izin berhasil diupdate');
    }
}
