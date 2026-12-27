@props([
    'title' => 'WMSU REO | Research Ethics Office',
    'description' => 'Western Mindanao State University Research Ethics Office (REO) official portal and ethics review platform.',
])

@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#8B0000">
    <meta name="color-scheme" content="light">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    <title>{{ $title }}</title>
    <link rel="icon" type="image/png" href="{{ $logoPath }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body class="min-h-dvh flex flex-col bg-parchment text-ink antialiased">
    {{ $slot }}

    <x-ui.toast-stack />
    <x-ui.confirm-modal />
</body>
</html>
