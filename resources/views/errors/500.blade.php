<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Something went wrong - TBMS</title>
    @vite(['resources/css/app.css'])
</head>
<body class="h-full">
    <main class="flex min-h-full items-center justify-center px-6 py-24">
        <div class="text-center">
            <p class="text-5xl font-bold text-blue-600">500</p>
            <h1 class="mt-4 text-2xl font-bold text-gray-900">Something went wrong</h1>
            <p class="mt-2 text-sm text-gray-600">Please try again. If it keeps happening, tell your system administrator.</p>
            <div class="mt-8">
                <a href="{{ url('/dashboard') }}" class="btn-primary">Go to Dashboard</a>
            </div>
        </div>
    </main>
</body>
</html>
