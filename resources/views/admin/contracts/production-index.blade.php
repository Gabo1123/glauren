@extends('layouts.admin')
@section('title', 'Órdenes de producción')

@section('content')
<div class="g-topbar">
    <div>
        <h3 class="mb-1">Órdenes de producción</h3>
        <p class="small text-secondary mb-0">Elige un contrato para ver los insumos del taller calculados desde las medidas.</p>
    </div>
</div>

@if($contracts->isEmpty())
    <div class="card p-4"><p class="text-secondary mb-0">No hay contratos activos.</p></div>
@else
<div class="card p-0">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Colegio</th><th>Código</th><th>Prenda</th><th>Alumnos</th><th>Etapa</th><th class="text-end"></th></tr></thead>
            <tbody>
                @foreach($contracts as $c)
                    <tr>
                        <td>{{ $c->school->name ?? '—' }}</td>
                        <td><code>{{ $c->code }}</code></td>
                        <td>{{ $c->jacketType->name ?? '—' }}</td>
                        <td>{{ $c->students_count }}</td>
                        <td><span class="badge bg-secondary">{{ $c->stageLabel() }}</span></td>
                        <td class="text-end"><a href="{{ route('admin.production.show', $c) }}" class="btn btn-sm btn-primary"><i class="bi bi-clipboard-data"></i> Ver orden</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection
