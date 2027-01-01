<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\BankDetails;
use Illuminate\Http\Request;

class BankDetailController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:view,App\Models\Setting')->only(['index']);
        $this->middleware('can:update,App\Models\Setting')->only(['create', 'store', 'update']);
    }

    public function index()
    {
        $bankDetails = BankDetails::all();

        return view('settings.bank-details.index', compact('bankDetails'));
    }

    public function create()
    {
        return view('settings.bank-details.create');
    }

    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'label' => 'required',
            'key' => 'required|unique:bank_details,key',
            'value' => 'required',
        ]);

        BankDetails::create($validatedData);

        return redirect()->route('settings.bank-details')
            ->with('success', 'Bank Detail added successfully.');
    }
    public function update(Request $request, BankDetails $bankDetail)
    {
        $validatedData = $request->validate([
            'label' => 'required',
            'value' => 'required',
        ]);

        $bankDetail->label = $validatedData['label'];
        $bankDetail->value = $validatedData['value'];
        $bankDetail->save();

        session()->flash('success', 'Bank Detail updated successfully.');

        return redirect()->back();
    }
}
