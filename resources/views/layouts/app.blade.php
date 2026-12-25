<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CoreBank Master')</title>

    <link rel="stylesheet" href="{{ route('master.assets.css') }}">

    @php
        $primaryColor = app(\CoreBank\Master\Core\BankConfig::class)->theme()['primary_color'] ?? '#0a66c2';
    @endphp
    <style>:root { --brand-primary: {{ $primaryColor }}; }</style>

    @livewireStyles
</head>
<body class="h-full font-sans text-slate-800 antialiased">
    <div class="flex h-full">
        {{-- Sidebar: built from ModuleNavigationBuilder, so it only ever
             lists modules this bank+role combination can actually open
             (feature-active AND permission-allowed). --}}
        <aside class="hidden md:flex md:w-64 md:flex-col border-r border-slate-200 bg-white">
            <div class="flex h-16 shrink-0 items-center gap-2 px-5 border-b border-slate-200">
                <span class="h-2.5 w-2.5 rounded-full" style="background-color: var(--brand-primary)"></span>
                <span class="font-semibold tracking-tight text-slate-900 truncate">{{ strtoupper($bankCode ?? '') }}</span>
            </div>
            <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
                @foreach ($navItems ?? [] as $item)
                    <a href="{{ $item['url'] }}"
                       class="flex items-center rounded-lg px-3 py-2 text-sm font-medium transition-colors
                              {{ ($item['key'] ?? null) === ($activeModuleKey ?? null)
                                  ? 'bg-slate-100 text-slate-900'
                                  : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </aside>

        <div class="flex flex-1 flex-col min-w-0">
            {{-- Topbar --}}
            <header class="flex h-16 shrink-0 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6">
                <h1 class="text-base font-semibold text-slate-900 truncate">@yield('title', '')</h1>
                <div class="flex items-center gap-3 text-sm text-slate-600">
                    <span class="hidden sm:inline">{{ strtoupper($role ?? '') }}</span>
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-full text-white text-xs font-semibold shrink-0"
                          style="background-color: var(--brand-primary)">
                        {{ strtoupper(substr($role ?? '?', 0, 1)) }}
                    </span>
                </div>
            </header>

            <main class="flex-1 overflow-y-auto p-4 sm:p-6">
                <div class="mx-auto max-w-7xl space-y-4">
                    @if (session('status'))
                        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                            {{ session('status') }}
                        </div>
                    @endif

                    @if (session('error'))
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                            {{ session('error') }}
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
