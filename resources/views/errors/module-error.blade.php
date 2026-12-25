<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ route('master.assets.css') }}">
</head>
<body class="flex h-full items-center justify-center font-sans text-slate-800 antialiased p-4">
    <div class="w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 text-center shadow-sm">
        <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-lg font-semibold text-slate-500">
            {{ $status }}
        </div>
        <h1 class="text-base font-semibold text-slate-900">{{ $title }}</h1>
        <p class="mt-2 text-sm text-slate-600">{{ $message }}</p>
    </div>
</body>
</html>
