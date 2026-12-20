@extends('layouts.modern')

@section('title', 'Bulk Appropriations')

@section('breadcrumbs')
    <li><a href="{{ route('dashboard.index') }}">Home</a></li>
    <li><a href="{{ route('allotment.index') }}">Allotments</a></li>
    <li class="text-gray-500">Bulk Appropriations</li>
@endsection

@section('page-header')
    <div>
        <h1 class="text-3xl font-bold text-gray-900">Bulk Appropriations</h1>
        <p class="mt-1 text-sm text-gray-500">Download the sheet, fill in the appropriations, then upload it to review and save.</p>
    </div>
@endsection

@section('content')
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @if(session('error'))
            <div class="lg:col-span-2 rounded-lg bg-red-50 p-4 border border-red-200 text-sm text-red-800">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="lg:col-span-2 rounded-lg bg-red-50 p-4 border border-red-200 text-sm text-red-800">
                @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">1. Download sheet</h3></div>
            <form action="{{ route('bulk_appropriation.download') }}" method="GET" class="card-body space-y-4">
                <p class="text-sm text-gray-600">The sheet lists every expense class with its current appropriation for the year.</p>
                <div>
                    <label for="year" class="form-label">Year</label>
                    <select name="year" id="year" class="form-input">
                        @for($i = 2021; $i <= $maxYear; $i++)
                            <option value="{{ $i }}" {{ $i == date('Y') ? 'selected' : '' }}>{{ $i }}</option>
                        @endfor
                    </select>
                </div>
                <button type="submit" class="btn-primary">Download sheet</button>
            </form>
        </div>

        @if(Route::has('bulk_appropriation.upload'))
        <div class="card">
            <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">2. Upload sheet</h3></div>
            <form action="{{ route('bulk_appropriation.upload') }}" method="POST" enctype="multipart/form-data" class="card-body space-y-4">
                @csrf
                <p class="text-sm text-gray-600">Upload the filled-in sheet (.xlsx). You will see the changes before anything is saved.</p>
                <div>
                    <label for="sheet" class="form-label">Sheet</label>
                    <input type="file" name="sheet" id="sheet" accept=".xlsx" class="form-input" required>
                </div>
                <button type="submit" class="btn-primary">Upload and review</button>
            </form>
        </div>
        @endif
    </div>
@endsection
