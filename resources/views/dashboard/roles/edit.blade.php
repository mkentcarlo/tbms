@extends('layouts.modern')

@section('title', 'Edit Role')

@section('breadcrumbs')
    <li><a href="{{ route('dashboard.index') }}">Home</a></li>
    <li><a href="{{ route('roles.index') }}">Roles</a></li>
    <li class="text-gray-500">Edit</li>
@endsection

@section('page-header')
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Edit Role</h1>
            <p class="mt-1 text-sm text-gray-500">Rename this role</p>
        </div>
        <a href="{{ route('roles.index') }}" class="btn-outline">
            <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
            Back to Roles
        </a>
    </div>
@endsection

@section('content')
    <div class="card">
        <form method="POST" action="{{ route('roles.update', $role->id) }}" class="space-y-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="id" value="{{ $role->id }}"/>
            <div class="card-body space-y-4">
                <x-input-group label="Role Name" for="name" required>
                    <input type="text" class="form-input" id="name" name="name" placeholder="Enter role name..." required value="{{ old('name', $role->name) }}" />
                    @error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <x-slot name="help">Use a short name, for example: clerk</x-slot>
                </x-input-group>
            </div>

            <div class="card-footer flex justify-end gap-3">
                <a href="{{ route('roles.index') }}" class="btn-outline">Cancel</a>
                <button type="submit" class="btn-primary">Save Role</button>
            </div>
        </form>
    </div>
@endsection
