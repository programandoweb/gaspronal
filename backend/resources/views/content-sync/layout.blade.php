<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sincronización de contenido · Gaspronal</title>
    <style>
        :root { --brand: #005c99; --text: #1f252b; --accent: #f37021; }
        * { box-sizing: border-box; } body { margin: 0; color: var(--text); background: #f5f6f7; font: 16px/1.5 system-ui,sans-serif; }
        main { max-width: 960px; margin: auto; padding: 24px 16px; } h1 { font-size: 1.7rem; } h2 { font-size: 1.2rem; }
        section { background: white; padding: 20px; margin: 20px 0; border: 1px solid #ddd; border-radius: 8px; }
        label { display: block; margin: 12px 0; } input:not([type=checkbox]) { display: block; width: 100%; padding: 12px; border: 1px solid #888; border-radius: 4px; }
        button,a.button { display: inline-block; border: 0; border-radius: 4px; background: var(--brand); color: white; padding: 12px 16px; cursor: pointer; font: inherit; text-decoration: none; margin: 6px 0; }
        button:disabled { opacity: .5; cursor: wait; } .danger { border-left: 4px solid var(--accent); padding: 12px; background: #fff4e9; }
        .error { color: #a31515; overflow-wrap: anywhere; } code { overflow-wrap: anywhere; } .scroll { overflow-x: auto; } table { width: 100%; border-collapse: collapse; } th,td { text-align: left; padding: 8px; border-bottom: 1px solid #ddd; }
        progress { width: 100%; } input[type=checkbox] { width: 20px; height: 20px; vertical-align: middle; } small { display: block; }
    </style>
</head>
<body><main>
<h1>Sincronización de contenido</h1>
<p>Servidor actual: <strong>{{ request()->getHost() }}</strong></p>
@if ($errors->any())<div class="error" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if (session('status'))<p role="status">{{ session('status') }}</p>@endif
@yield('content')
</main></body></html>
