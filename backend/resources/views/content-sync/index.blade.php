@extends('content-sync.layout')
@section('content')
@if (! $authenticated)
<section>
    <h2>Acceso exclusivo para root</h2>
    <p>Use su cuenta administrativa de este servidor.</p>
    <form method="post" action="{{ route('content-sync.login', [], false) }}">
        @csrf
        <label>Correo<input type="email" name="email" autocomplete="username" required value="{{ old('email') }}"></label>
        <label>Contraseña<input type="password" name="password" autocomplete="current-password" required></label>
        <button>Ingresar</button>
    </form>
</section>
@else
<p>Copie contenido desde el servidor antiguo al nuevo. No requiere consola, nuevas variables de entorno ni cambios en Next.js.</p>
<section>
    <h2>1. En el servidor antiguo: preparar exportación</h2>
    <p>Genera una copia de los datos actuales y habilita su JSON e imágenes durante dos horas. Suspenda la edición de contenido mientras sincroniza.</p>
    <form method="post" action="{{ route('content-sync.create-export', [], false) }}">@csrf<button>Generar clave temporal de exportación</button></form>
    @isset($exportKey)
        <label>Clave temporal (copiar en el servidor nuevo)<input readonly value="{{ $exportKey }}" autocomplete="off" onclick="this.select()"></label>
        <p>URL base del origen: <code>{{ 'https://'.request()->getHttpHost().request()->getBaseUrl() }}</code></p>
        <p>JSON: <code>{{ route('content-sync.export.manifest', [], false) }}</code> (requiere la clave en el encabezado Authorization: Bearer).</p>
        <p>{{ count($exportData['media']) }} imágenes incluidas.</p>
        @foreach ($exportData['warnings'] as $warning)<p class="danger">{{ $warning }}</p>@endforeach
    @endisset
    <form method="post" action="{{ route('content-sync.revoke', [], false) }}">@csrf<button>Revocar exportación</button></form>
</section>
<section>
    <h2>2. En el servidor nuevo: revisar importación</h2>
    <p>Incluye catálogo, categorías, servicios editoriales, artículos, carruseles, bloques (incluidos misión y visión), preferencias de carrusel y redirecciones SEO, junto con sus imágenes locales referenciadas.</p>
    <p class="danger">El origen será la autoridad: reemplazará los registros coincidentes, incluso si el destino tiene una edición más reciente. No elimina registros exclusivos del destino. No importa usuarios, contraseñas, conversaciones, órdenes ni credenciales de integraciones.</p>
    <form method="post" action="{{ route('content-sync.prepare', [], false) }}">
        @csrf
        <label>URL base HTTPS del backend antiguo<input type="url" name="source" placeholder="https://backend-antiguo.ejemplo.com" value="{{ old('source') }}" required></label>
        <small>Indique la raíz del backend, sin /api ni /content-sync.</small>
        <label>Clave temporal generada en el origen<input type="password" name="password" autocomplete="off" required pattern="[a-f0-9]{64}"></label>
        <button>Obtener JSON y mostrar vista previa</button>
    </form>
</section>
<section>
    <h2>3. Al terminar en ambos servidores</h2>
    <p>Descargue primero el respaldo desde la ejecución. Después cierre la herramienta en cada servidor. El cierre impide usar nuevamente todas estas rutas, incluso con una clave temporal vigente.</p>
    <form method="post" action="{{ route('content-sync.close', [], false) }}" onsubmit="return confirm('¿Cerrar permanentemente esta herramienta en este servidor? Descargue antes su respaldo.');">@csrf<button>Cerrar herramienta permanentemente</button></form>
</section>
<form method="post" action="{{ route('content-sync.logout', [], false) }}">@csrf<button>Cerrar sesión</button></form>
@endif
@endsection
