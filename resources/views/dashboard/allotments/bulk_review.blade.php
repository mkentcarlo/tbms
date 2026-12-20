@extends('layouts.modern')

@section('title', 'Review Appropriations')

@php
    $money = fn ($v) => $v === null ? 'none' : number_format($v, 2);
    $hasChanges = count($r['targets']) > 0;
@endphp

@section('breadcrumbs')
    <li><a href="{{ route('dashboard.index') }}">Home</a></li>
    <li><a href="{{ route('bulk_appropriation.index') }}">Bulk Appropriations</a></li>
    <li class="text-gray-500">Review</li>
@endsection

@section('page-header')
    <div>
        <h1 class="text-3xl font-bold text-gray-900">Review Appropriations for {{ $r['year'] }}</h1>
        <p class="mt-1 text-sm text-gray-500">{{ $r['rows_read'] }} rows read. Nothing has been saved yet.</p>
    </div>
@endsection

@section('content')
    <div class="space-y-6">
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="card"><div class="card-body"><p class="text-2xl font-bold text-blue-700">{{ count($r['changed']) }}</p><p class="text-sm text-gray-500">{{ count($r['changed']) }} changed</p></div></div>
            <div class="card"><div class="card-body"><p class="text-2xl font-bold text-green-700">{{ count($r['new']) }}</p><p class="text-sm text-gray-500">{{ count($r['new']) }} new</p></div></div>
            <div class="card"><div class="card-body"><p class="text-2xl font-bold text-gray-700">{{ $r['unchanged'] }}</p><p class="text-sm text-gray-500">{{ $r['unchanged'] }} no change</p></div></div>
            <div class="card"><div class="card-body"><p class="text-2xl font-bold text-red-700">{{ count($r['problems']) }}</p><p class="text-sm text-gray-500">{{ count($r['problems']) }} {{ count($r['problems']) == 1 ? 'problem' : 'problems' }}</p></div></div>
        </div>

        @if(count($r['problems']))
            <div class="card">
                <div class="card-header"><h3 class="text-lg font-semibold text-red-700">Problems (these rows will be skipped)</h3></div>
                <div class="card-body">
                    <ul class="space-y-1 text-sm text-red-800">
                        @foreach($r['problems'] as $p)<li>Row {{ $p['row'] }}: {{ $p['message'] }}</li>@endforeach
                    </ul>
                </div>
            </div>
        @endif

        @foreach(['changed' => 'Changed', 'new' => 'New'] as $key => $title)
            @if(count($r[$key]))
                <div class="card">
                    <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">{{ $title }}</h3></div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left font-medium text-gray-500">Expense Class</th>
                                    <th class="px-4 py-2 text-right font-medium text-gray-500">Current</th>
                                    <th class="px-4 py-2 text-right font-medium text-gray-500">New amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($r[$key] as $c)
                                    <tr>
                                        <td class="px-4 py-2 text-gray-900">{{ $c['label'] }}</td>
                                        <td class="px-4 py-2 text-right text-gray-500">{{ $money($c['from']) }}</td>
                                        <td class="px-4 py-2 text-right font-semibold text-gray-900">{{ $money($c['to']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endforeach

        @if($r['unchanged'])
            <details class="card"><summary class="card-body cursor-pointer text-sm text-gray-600">{{ $r['unchanged'] }} expense classes have no change</summary></details>
        @endif

        <div class="flex items-center gap-3">
            @if(Route::has('bulk_appropriation.save'))
                <form action="{{ route('bulk_appropriation.save') }}" method="POST" onsubmit="this.querySelector('button').disabled = true">
                    @csrf
                    <input type="hidden" name="token" value="{{ $r['token'] ?? '' }}">
                    <button type="submit" class="btn-primary disabled:opacity-50 disabled:cursor-not-allowed" id="save-changes"{{ $hasChanges ? '' : ' disabled' }}>Save changes</button>
                </form>
            @else
                <button type="button" class="btn-primary opacity-50 cursor-not-allowed" id="save-changes" disabled>Save changes</button>
            @endif
            <a href="{{ route('bulk_appropriation.index') }}" class="btn-secondary">Cancel</a>
            @unless($hasChanges)<span class="text-sm text-gray-500">There is nothing to save.</span>@endunless
        </div>
    </div>
@endsection
