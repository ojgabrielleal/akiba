<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0091ff">
    <meta name="google-adsense-account" content="ca-pub-8675050263618388">
    <meta name="application-name" content="Rede Akiba">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Rede Akiba">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    @if (config('services.stream.url'))
        <meta name="stream-url" content="{{ config('services.stream.url') }}">
        @php
            $streamParts = parse_url(config('services.stream.url'));
            $streamOrigin = ($streamParts['scheme'] ?? '') && ($streamParts['host'] ?? '')
                ? $streamParts['scheme'] . '://' . $streamParts['host'] . (isset($streamParts['port']) ? ':' . $streamParts['port'] : '')
                : null;
        @endphp
        @if ($streamOrigin)
            <link rel="preconnect" href="{{ $streamOrigin }}" crossorigin>
        @endif
    @endif
    <link rel="manifest" href="/manifest.json?v=8">
    <link rel="apple-touch-icon" href="/img/pwa/icon-256.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans:ital,wght@0,100..900;1,100..900&display=swap" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@100..900&family=Noto+Sans+KR:wght@100..900&family=Noto+Sans+SC:wght@100..900&family=Noto+Sans+TC:wght@100..900&display=swap" media="print" onload="this.media='all'">
    <noscript>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans:ital,wght@0,100..900;1,100..900&display=swap">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@100..900&family=Noto+Sans+KR:wght@100..900&family=Noto+Sans+SC:wght@100..900&family=Noto+Sans+TC:wght@100..900&display=swap">
    </noscript>
    @inertiaHead
    @vite([
        'resources/js/app.js', 
        'resources/js/css/app.css',
        'resources/js/css/custom.css',
        'resources/js/css/quill.css', 
    ])
</head>
<body>
    @if (config('services.stream.url') && !request()->is('painel*', 'admin*'))
        <audio
            id="akiba-radio-audio"
            src="{{ config('services.stream.url') }}"
            preload="auto"
            autoplay
            crossorigin="anonymous"
            hidden
        ></audio>
    @endif
    @inertia
</body>
</html>
