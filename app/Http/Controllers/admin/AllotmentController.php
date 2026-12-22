<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Allotment;
use App\Models\Office;
use App\Models\OfficeCategory;
use App\Models\Transaction;
use App\Models\Expense;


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
        $offices = Office::all();
        $categories = OfficeCategory::where('parent_id', 0)->get();
        
        return view('dashboard.allotments.create',['offices' => $offices, 'categories' => $categories]);
    }

     /**
     * Show the store allotment.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'year'       => 'required',
            'office_id'       => 'required',
            'amount'       => 'required',
        ]);

        $allotment = new Allotment();
        $allotment->year = $request->input('year');
        $allotment->month = $request->input('month');
        $allotment->office_id = $request->input('office_id');
        $allotment->amount = $request->input('amount');
        $allotment->remarks = $request->input('remarks');
        $allotment->save();

        $transaction = new Transaction();
        $transaction->reference_id = $allotment->id;
        $transaction->type = 'allotment';
        $transaction->recepient = $allotment->office_id;
        $transaction->amount = $allotment->amount;
        $transaction->ending_balance = ( $allotment->monthly_allocation($allotment->office_id, $allotment->month, $allotment->year) - Expense::get_total_expenses($allotment->office_id, null, $allotment->year));
        $transaction->remarks = $allotment->remarks;
        $transaction->transaction_date = $allotment->created_at;
        $transaction->allotment_total_quarter = 0;
        $transaction->expense_total = 0;
        $transaction->allotment_available = 0;
        $transaction->save();

        // Recalculate all ending balances for this office since allotment changed
        Transaction::recalculateEndingBalances($allotment->office_id, $allotment->year);

        $request->session()->flash('message', 'Successfully created allotment.');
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
