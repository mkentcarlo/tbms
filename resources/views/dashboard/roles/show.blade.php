@extends('layouts.modern')

@section('title', 'Role Details')

@section('breadcrumbs')
    <li><a href="{{ route('dashboard.index') }}">Home</a></li>
    <li><a href="{{ route('roles.index') }}">Roles</a></li>
    <li class="text-gray-500">Details</li>
@endsection

@section('page-header')
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Role: {{ $role->name }}</h1>
            <p class="mt-1 text-sm text-gray-500">Role details</p>
        </div>
        <a href="{{ route('roles.index') }}" class="btn-outline">
            <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
            Back to Roles
        </a>
    </div>
@endsection

@section('content')
    <div class="card">
        <div class="card-body">
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                <div><dt class="text-gray-500">Name</dt><dd class="mt-1 font-semibold text-gray-900">{{ $role->name }}</dd></div>
                <div><dt class="text-gray-500">Created</dt><dd class="mt-1 text-gray-900">{{ $role->created_at }}</dd></div>
                <div><dt class="text-gray-500">Updated</dt><dd class="mt-1 text-gray-900">{{ $role->updated_at }}</dd></div>
            </dl>
        </div>
        <div class="card-footer flex justify-end gap-3">
            <a href="{{ route('roles.edit', $role->id) }}" class="btn-primary">Edit Role</a>
        </div>
    </div>
@endsection
