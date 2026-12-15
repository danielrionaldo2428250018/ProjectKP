<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title') · Hadir</title>
    <link rel="stylesheet" href="{{ asset('assets/style.css') }}">
</head>
<body class="login-page">
<main class="login-main">
    <div class="login-card">
        <p class="eyebrow">HADIR · @yield('code')</p>
        <h1>@yield('title')</h1>
        <p class="subtitle">@yield('message')</p>
        <a class="btn btn-primary" href="{{ url('login') }}">Kembali ke sistem</a>
    </div>
</main>
</body>
</html>
