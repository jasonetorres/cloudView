<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CloudView</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect width='16' height='16' fill='%230f6e56'/%3E%3Cpath d='M3 4h10v2H3zm0 3h10v2H3zm0 3h7v2H3z' fill='%23f7fffb'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ route('cloudview.asset', ['path' => 'css/app.css']) }}">
</head>
<body>
    <div
        id="cloudview-root"
        data-api-base="{{ $apiBase }}"
        data-allow-application="{{ $allowApplication ? '1' : '0' }}"
        data-preset="{{ $presetEnabled ? '1' : '0' }}"
        data-per-page="{{ $perPage }}"
    ></div>
    <noscript>CloudView needs JavaScript to browse tables.</noscript>
    <script src="{{ route('cloudview.asset', ['path' => 'js/app.js']) }}" defer></script>
</body>
</html>
