@extends('content-sync.layout')
@section('content')
<p>Origen: <strong>{{ $state['source'] }}</strong></p>
<p>Primero se copian y verifican las imágenes; después se aplica el contenido en una transacción. Los archivos existentes se conservan y las imágenes importadas usan nombres nuevos.</p>
<section>
    <h2>Vista previa</h2>
    <div class="scroll"><table>
        <thead><tr><th>Contenido</th><th>Insertar</th><th>Reemplazar</th><th>Destino más reciente</th></tr></thead>
        <tbody>@foreach ($state['stats'] as $table => $stats)
            <tr><td>{{ $table }}</td><td>{{ $stats['insert'] }}</td><td>{{ $stats['update'] }}</td><td>{{ $stats['newer_destination'] }}</td></tr>
        @endforeach</tbody>
    </table></div>
    <small>Reemplazar incluye coincidencias sin cambios.</small>
    @foreach ($state['warnings'] as $warning)<p class="danger">{{ $warning }}</p>@endforeach
    <p><a class="button" href="{{ route('content-sync.backup', $id, false) }}">Descargar respaldo del contenido de destino</a></p>
    <label><input id="confirm" type="checkbox"> Confirmo que el contenido del servidor antiguo debe reemplazar las coincidencias del nuevo.</label>
    <button id="start" type="button" @disabled($state['status'] === 'completed')>Iniciar / continuar sincronización</button>
    <progress id="progress" value="{{ $state['cursor'] }}" max="{{ max(1, count($state['media'])) }}"></progress>
    <p id="status" role="status">{{ $state['status'] === 'completed' ? 'Sincronización completada.' : $state['cursor'].' de '.count($state['media']).' imágenes copiadas.' }}</p>
    <p id="error" class="error" role="alert"></p>
</section>
<p>Si se interrumpe la conexión, abra nuevamente esta misma URL y continúe dentro de las dos horas de vigencia. Mantenga la pestaña abierta hasta ver la confirmación final.</p>
<a href="{{ route('content-sync.index', [], false) }}">Volver a la herramienta</a>
<script>
const start = document.getElementById('start');
start.addEventListener('click', async () => {
    if (!document.getElementById('confirm').checked) {
        document.getElementById('error').textContent = 'Debe confirmar el reemplazo del contenido.';
        return;
    }
    start.disabled = true;
    document.getElementById('error').textContent = '';
    try {
        while (true) {
            const response = await fetch(@json(route('content-sync.step', $id, false)), {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                body: JSON.stringify({confirm: true})
            });
            if (response.redirected) throw new Error('La sesión venció. Ingrese nuevamente y abra esta misma URL.');
            let data;
            try { data = await response.json(); } catch { throw new Error('Respuesta inesperada del servidor. Puede reintentar desde esta URL.'); }
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo completar el lote.');
            document.getElementById('progress').value = data.copied;
            document.getElementById('status').textContent = data.status === 'completed'
                ? 'Sincronización completada. Revise el contenido público y descargue el respaldo antes de cerrar la herramienta.'
                : `${data.copied} de ${data.total} imágenes copiadas. Al terminar se aplicarán los datos.`;
            if (data.status === 'completed') break;
            await new Promise(resolve => setTimeout(resolve, 350));
        }
    } catch (error) {
        document.getElementById('error').textContent = error.message;
        start.disabled = false;
    }
});
</script>
@endsection
