<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ?? 'Feed' }} - {{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <header class="sticky top-0 z-10 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90">
            <nav class="mx-auto flex max-w-2xl items-center gap-6 px-4 py-3">
                <a href="{{ route('home') }}" wire:navigate class="font-semibold tracking-tight">{{ config('app.name') }}</a>

                <a href="{{ route('home') }}" wire:navigate @class([
                    'flex items-center gap-2 text-sm',
                    'font-medium text-sky-600 dark:text-sky-400' => request()->routeIs('home', 'feeds.show'),
                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' => ! request()->routeIs('home', 'feeds.show'),
                ])>
                    Feeds
                    <livewire:unseen-count />
                </a>

                <a href="{{ route('settings') }}" wire:navigate @class([
                    'text-sm',
                    'font-medium text-sky-600 dark:text-sky-400' => request()->routeIs('settings'),
                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' => ! request()->routeIs('settings'),
                ])>Settings</a>
            </nav>
        </header>

        <main class="mx-auto max-w-2xl px-4 py-6">
            {{ $slot }}
        </main>
    </body>
</html>
