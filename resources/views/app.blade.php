<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="color-scheme" content="light dark">
        <meta name="theme-color" content="#465fff">
        <meta name="robots" content="noindex, nofollow">

        <title>{{ config('app.name', 'Headway IT') }}</title>

        {{-- Apply the saved (or system) colour theme before first paint to avoid a flash. --}}
        <script>
            (function () {
                var dark = false;
                try {
                    var saved = window.localStorage.getItem('theme');
                    dark = saved === 'dark' || (saved !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                } catch (e) {
                    dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                }
                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>

        <style>
            html { background-color: #f9fafb; }
            html.dark { background-color: #101828; }
        </style>

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts'])
    </head>
    <body class="font-sans antialiased">
        <noscript>
            <div style="padding: 24px; font-family: system-ui, sans-serif; text-align: center;">
                {{ config('app.name', 'Headway IT') }} requires JavaScript. Please enable it in your browser and reload the page.
            </div>
        </noscript>
        <div id="app">
            {{-- Replaced when the SPA mounts (after the session check). --}}
            <div class="flex min-h-screen items-center justify-center" role="status" aria-live="polite">
                <span class="size-10 animate-spin rounded-full border-4 border-brand-100 border-t-brand-500 dark:border-gray-800 dark:border-t-brand-400"></span>
                <span class="sr-only">Loading {{ config('app.name', 'Headway IT') }}…</span>
            </div>
        </div>
    </body>
</html>
