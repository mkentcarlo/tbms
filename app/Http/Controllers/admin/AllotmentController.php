<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Allotment;
use App\Models\Office;
use App\Models\OfficeCategory;
use App\Models\Transaction;
use App\Services\OfficeAllotments;


class AllotmentController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the offices list.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index(Request $request)
    {
        $offices = Office::all();
        $query = Allotment::select('*');
        $office_id = $request->input('office_id');
        $categories = OfficeCategory::where('parent_id', 0)->get();
        $ooes = [];
        $expense_classes = [];

        
        if(isset($_GET[ 'office_group' ]) && $_GET[ 'office_group' ] != ''){
            $office_group = $_GET[ 'office_group' ];
            $ooes = OfficeCategory::where('parent_id', $_GET[ 'office_group' ])->get();
            $query = $query->whereHas('expense_class', function($que){
                if( isset($_GET[ 'ooe' ]) && $_GET[ 'ooe' ]!='' ) {
                    $que->where( 'office_category_id',  $_GET[ 'ooe' ]);
                } else{
                    $que->whereHas( 'category', function($q){
                        $q->where( 'parent_id',  $_GET[ 'office_group' ]);
                    } );
                }
               
            });
        }

        if( isset($_GET[ 'ooe' ]) && $_GET[ 'ooe' ]!='' ) {
            $expense_classes = Office::where('office_category_id', $_GET[ 'ooe' ])->get();
        }
        
        if($office_id!=''){
            $query = $query->where('office_id', $office_id);
        }
        $allotments = $query->orderBy('id', 'asc')->paginate(20);
        return view('dashboard.allotments.index',['allotments' => $allotments, 'offices' => $offices, 'categories'  =>  $categories, 'ooes' =>  $ooes, 'expense_classes'    =>  $expense_classes]);
    }

    /**
     * Show the allotment create form.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function create()
    {
        $categories = OfficeCategory::where('parent_id', 0)->get();
        // Only filled when the form comes back with an error.
        $offices = old('office_group_id') ? OfficeCategory::where('parent_id', old('office_group_id'))->get() : collect();

        return view('dashboard.allotments.create', ['offices' => $offices, 'categories' => $categories]);
    }

    /** The expense classes of one office with their balances, for the rows on the Add page. */
    public function officeRows(Request $request)
    {
        $input = $request->validate([
            'category_id' => 'required|integer',
            'year' => 'required|integer',
            'month' => 'nullable|integer|between:0,12',
        ]);
        return response()->json(OfficeAllotments::rows((int) $input['category_id'], (int) $input['year'], (int) ($input['month'] ?? 0)));
    }

    /** Save an allotment (or appropriation, when the month is blank) for every amount filled in. */
    public function store(Request $request)
    {
        $input = $request->validate([
            'year' => 'required|integer|between:2000,2100',
            'month' => 'nullable|integer|between:0,12',
            'office_category_id' => 'required|integer|min:1',
            'amounts' => 'required|array',
            'remarks' => 'nullable|string|max:255',
        ], [
            'office_category_id.*' => 'Select an office.',
            'amounts.required' => 'Enter an amount for at least one expense class.',
        ]);
        $month = (int) ($input['month'] ?? 0);
        $count = OfficeAllotments::save((int) $input['office_category_id'], (int) $input['year'], $month, $input['amounts'], $input['remarks'] ?? null);

        $what = $month ? 'allotment' : 'appropriation';
        $request->session()->flash('message', "Successfully created {$count} " . ($count === 1 ? $what : $what . 's') . '.');
        return redirect()->route('allotment.index');
    }

    /**
     * Show the allotment edit form.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function edit($id)
    {
        $allotment = Allotment::find($id);
        $categories = OfficeCategory::where('parent_id', 0)->get();
        $category = optional($allotment->expense_class)->category;
        $object_expenditures = $category ? OfficeCategory::where('parent_id', $category->parent_id)->get() : collect();
        $expense_classes = $category
            ? Office::where('office_category_id', $category->id)->get()
            : Office::whereKey($allotment->office_id)->get();
        $appropriations = $expense_classes->mapWithKeys(fn ($expense_class) => [$expense_class->id => $expense_class->getAppropriation($allotment->year)]);
        return view('dashboard.allotments.edit',['allotment' => $allotment, 'categories' => $categories, 'expense_classes' => $expense_classes, 'object_expenditures' => $object_expenditures, 'appropriations' => $appropriations]);
    }

    /**
     * Show the update allotment.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function update($id, Request $request)
    {
        $validatedData = $request->validate([
            'year'       => 'required',
            'office_id'       => 'required',
            'amount'       => 'required',
        ]);

        $allotment = Allotment::find($id);
        $oldOfficeId = $allotment->office_id;
        $oldYear = $allotment->year;
        
        $allotment->year = $request->input('year');
        $allotment->month = !$request->input('month') ? 0: $request->input('month');
        $allotment->office_id = $request->input('office_id');
        $allotment->amount = $request->input('amount');
        $allotment->remarks = $request->input('remarks');

        $allotment->save();

        $transaction = $allotment->transaction;
        if ($transaction) {
            $transaction->recepient = $allotment->office_id;
            $transaction->amount = $allotment->amount;
            $transaction->remarks = $allotment->remarks;
            $transaction->save();
        }

        // Recalculate ending balances for the new office/year
        Transaction::recalculateEndingBalances($allotment->office_id, $allotment->year);
        
        // If office or year changed, also recalculate for the old office/year
        if ($oldOfficeId != $allotment->office_id || $oldYear != $allotment->year) {
            Transaction::recalculateEndingBalances($oldOfficeId, $oldYear);
        }

        $request->session()->flash('message', 'Successfully updated allotment.');
        return redirect()->route('allotment.index');
    }

     /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function delete($id, Request $request)
    {
        $allotment = Allotment::find($id);

        if (!$allotment) {
            $request->session()->flash('error', 'Allotment not found.');
            return redirect()->route('allotment.index');
        }

        // Store office and year before deleting
        $officeId = $allotment->office_id;
        $year = $allotment->year;

        if($allotment->transaction){
            $allotment->transaction->delete();
        }
        
        $allotment->delete();

        // Recalculate ending balances for this office after deletion
        Transaction::recalculateEndingBalances($officeId, $year);

        $request->session()->flash('message', 'Successfully deleted allotment.');
        return redirect()->route('allotment.index');
    }
    
    
}
