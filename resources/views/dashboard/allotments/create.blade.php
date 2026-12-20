@extends('layouts.modern')

@section('title', 'Create Allotment / Appropriation')

@section('breadcrumbs')
    <li><a href="{{ route('dashboard.index') }}">Home</a></li>
    <li><a href="{{ route('allotment.index') }}">Allotments & Appropriations</a></li>
    <li class="text-gray-500">Create</li>
@endsection

@section('page-header')
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Create Allotment / Appropriation</h1>
            <p class="mt-1 text-sm text-gray-500">Add a new allotment or appropriation</p>
        </div>
        <a href="{{ route('allotment.index') }}" class="btn-outline">
            <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Back to Allotments
        </a>
    </div>
@endsection

@section('content')
    <div class="card">
        <form id="frmCreateAllotment" action="{{ route('allotment.store') }}" method="post" class="space-y-6">
            @csrf

            <div class="card-body space-y-4">
                <div class="rounded-lg bg-blue-50 p-4 border border-blue-200">
                    <p class="text-sm text-blue-800">
                        <i class="fas fa-info-circle mr-2"></i>
                        <strong>Note:</strong> Leave the month blank if you want to add it as appropriation.
                    </p>
                </div>

                <div>
                    <label for="year" class="form-label">Year <span class="text-red-500">*</span></label>
                    <select name="year" id="year" class="form-input" required>
                        <option value="">Select Year</option>
                        @for($i = 2021; $i <= date('Y'); $i++)
                            <option value="{{ $i }}" {{ $i == date('Y') ? 'selected' : '' }}>{{ $i }}</option>
                        @endfor
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Please select year</p>
                </div>

                <div>
                    <label for="month" class="form-label">Month</label>
                    <select name="month" id="month" class="form-input">
                        <option value="0">-----------</option>
                        @foreach(range(1, 12) as $m)
                            <option value="{{ $m }}" {{ $m == date('m') ? 'selected' : '' }}>
                                {{ date('F', mktime(0, 0, 0, $m, 1)) }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Please select month (leave blank for appropriation)</p>
                </div>

                <div>
                    <label for="office_category_id" class="form-label">Office Group <span class="text-red-500">*</span></label>
                    <select name="office_category_id" id="category" class="form-input js-searchable" required>
                        <option value="">Select Office Group</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Please select office group</p>
                </div>

                <div>
                    <label for="object_of_expenditures" class="form-label">Object of Expenditures <span class="text-red-500">*</span></label>
                    <select name="object_of_expenditures" id="object_of_expenditures" class="form-input js-searchable" required>
                        <option value="">Select Object of Expenditures</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Please select object of expenditures</p>
                </div>

                <div>
                    <label for="office_id" class="form-label">Expense Class <span class="text-red-500">*</span></label>
                    <select name="office_id" id="office_id" class="form-input js-searchable" required>
                        <option value="">Select Expense Class</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Please select expense class</p>
                </div>

                <x-input-group label="Amount" for="amount" required>
                    <input 
                        type="text" 
                        class="form-input" 
                        id="amount" 
                        name="amount" 
                        placeholder="Enter amount..." 
                        required
                        value="{{ old('amount') }}"
                    />
                    <x-slot name="help">Please enter amount</x-slot>
                                    @include('dashboard.allotments._percent_buttons')
                </x-input-group>

                <div>
                    <input type="hidden" id="initial_approriation_balance" />
                    <label for="appropriation_balance" class="form-label">Appropriation Balance</label>
                    <input 
                        type="text" 
                        class="form-input bg-gray-50" 
                        id="appropriation_balance" 
                        readonly
                    />
                    <p class="mt-1 text-xs text-gray-500">This will be calculated automatically</p>
                </div>

                <x-input-group label="Remarks" for="remarks">
                    <textarea 
                        class="form-input" 
                        id="remarks" 
                        name="remarks" 
                        rows="4" 
                        placeholder="Enter remarks..."
                    >{{ old('remarks') }}</textarea>
                    <x-slot name="help">Optional remarks for this allotment</x-slot>
                </x-input-group>
            </div>

            <div class="card-footer flex justify-end gap-3">
                <a href="{{ route('allotment.index') }}" class="btn-outline">Cancel</a>
                <button type="submit" class="btn-primary">Save Allotment</button>
            </div>
        </form>
    </div>
@endsection

@section('scripts')
    <script>
        var url = "{{ url('offices/expense_classes/load_ooes/') }}/";
        var url_expense_classes = "{{ url('offices/load_expense_classes/') }}/";
        
        $(document).ready(function(){
            $('#category').change(function(){
                var id = $(this).val();
                // The old choice belongs to the previous category
                $("#office_id").html('<option value="">Select Expense Class</option>');
                if (id) {
                    $.ajax({
                        url: url + id,
                        method: "GET",
                        success: function(data){
                            $("select[name=object_of_expenditures]").html('<option value="">Select Object of Expenditures</option>' + data);
                        }
                    });
                } else {
                    $("select[name=object_of_expenditures]").html('<option value="">Select Object of Expenditures</option>');
                }
            });

            $('#object_of_expenditures').change(function(){
                var id = $(this).val();
                var year = $("#year").val();

                if (id && year) {
                    $.ajax({
                        url: url_expense_classes + id + "?year=" + year,
                        method: "GET",
                        success: function(data){
                            $("#office_id").html('<option value="">Select Expense Class</option>' + data);
                        }
                    });
                } else {
                    $("#office_id").html('<option value="">Select Expense Class</option>');
                }
            });

            $("#office_id").change(function(){
                var balance = $(this).find(':selected').attr('data-balance');
                if (balance) {
                    $("#initial_approriation_balance").val(balance);
                    $("#appropriation_balance").val($("#initial_approriation_balance").val());
                }
            });

            $('#amount').on('keyup', function(e){
                var amount = $(this).val();
                var init_balance = $("#initial_approriation_balance").val();
                if (init_balance && amount) {
                    $("#appropriation_balance").val(init_balance - amount);
                }
            });

            $("#frmCreateAllotment").submit(function(e){
                var balance = parseInt($("#appropriation_balance").val());
                var month = $('#month').val();
                // Only check balance restriction for allotments (when month is selected), not for appropriations (when month is empty)
                if(balance < 0 && month != '' && month != '0'){
                    e.preventDefault();
                    alert('Insufficient appropriation balance.');
                }
            });
        });
    </script>
    @stack('percent-scripts')
@endsection
