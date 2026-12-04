@extends('layouts.admin')
@section('title', $contract->exists ? 'Editar contrato' : 'Nuevo contrato')

@section('content')
@php $isNew = ! $contract->exists; @endphp
<h3 class="mb-4">{{ $isNew ? 'Nuevo contrato' : 'Editar contrato '.$contract->code }}</h3>
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

@if($schools->isEmpty())
    <div class="alert alert-warning">Primero crea un <a href="{{ route('admin.schools.create') }}">colegio</a>.</div>
@endif

@if(!empty($fromQuote))
    <div class="alert alert-success" style="max-width:700px"><i class="bi bi-magic"></i> <b>Prellenado desde la cotización {{ $fromQuote->code() }}</b>: prendas, precio por estudiante, cantidad, total y valor en letras. Revisa y ajusta lo que haga falta antes de guardar.</div>
@endif
@php $capPlan = \App\Modules\Chaquetas\Support\ProductionCapacity::configured() ? array_slice(\App\Modules\Chaquetas\Support\ProductionCapacity::plan(5), 0, 5) : []; @endphp
@if($capPlan)
    <div class="card p-3 mb-3" style="max-width:700px">
        <div class="small fw-bold mb-2"><i class="bi bi-calendar3-range"></i> Cupo del taller (prendas libres por mes)</div>
        <div class="d-flex gap-2 flex-wrap">
            @foreach($capPlan as $row)
                <span class="badge {{ $row['free'] <= 0 ? 'bg-danger' : ($row['pct'] >= 85 ? 'bg-warning text-dark' : 'bg-success') }}" style="font-size:12px;font-weight:600">{{ $row['month']->locale('es')->isoFormat('MMM') }}: {{ $row['free'] }} libres</span>
            @endforeach
        </div>
    </div>
@endif
<div class="card p-4" style="max-width:700px">
    <form method="POST" action="{{ $isNew ? route('admin.contracts.store') : route('admin.contracts.update', $contract) }}">
        @csrf @unless($isNew) @method('PUT') @endunless
        @if(!empty($fromQuote))<input type="hidden" name="quote_id" value="{{ $fromQuote->id }}">@endif
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label small">Colegio</label>
                <select name="school_id" class="form-select" required>
                    <option value="">— Elegir —</option>
                    @foreach($schools as $s)<option value="{{ $s->id }}" {{ old('school_id', $contract->school_id)==$s->id?'selected':'' }}>{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-4"><label class="form-label small">Año</label><input type="number" name="year" class="form-control" value="{{ old('year', $contract->year) }}"></div>

            <div class="col-md-6">
                <label class="form-label small">Tipo de chaqueta</label>
                <select name="jacket_type_id" class="form-select">
                    <option value="">— (opcional) —</option>
                    @foreach($types as $t)<option value="{{ $t->id }}" {{ old('jacket_type_id', $contract->jacket_type_id)==$t->id?'selected':'' }}>{{ $t->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small">🧥 Combo de prendas del contrato</label>
                <select name="default_combo" class="form-select">
                    @foreach(\App\Modules\Chaquetas\Models\Student::COMBOS as $ck => $cc)
                        <option value="{{ $ck }}" {{ old('default_combo', $contract->default_combo ?: 'chaqueta')===$ck?'selected':'' }}>{{ $cc['label'] }}</option>
                    @endforeach
                </select>
                <div class="small text-secondary mt-1">Los alumnos que agregues heredan este combo (puedes cambiarlo por alumno).</div>
            </div>
            <div class="col-md-6"><label class="form-label small">Código (opcional — se genera solo)</label><input type="text" name="code" class="form-control" value="{{ old('code', $contract->code) }}" placeholder="CTR-{{ date('Y') }}-001"></div>

            <div class="col-md-6"><label class="form-label small">Precio por unidad</label><input type="number" step="0.01" name="price_per_unit" class="form-control" value="{{ old('price_per_unit', $contract->price_per_unit) }}"></div>
            <div class="col-md-6">
                <label class="form-label small">Estado de fabricación</label>
                <select name="production_status" class="form-select">
                    @foreach($stages as $k=>$label)<option value="{{ $k }}" {{ old('production_status', $contract->production_status)==$k?'selected':'' }}>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-12"><label class="form-label small">Notas internas</label><textarea name="notes" class="form-control" rows="2">{{ old('notes', $contract->notes) }}</textarea></div>
        </div>

        <hr class="my-4" style="border-color:var(--g-line)">
        <h6 class="mb-1"><i class="bi bi-file-earmark-text"></i> Datos para el contrato (se auto-rellenan en el documento)</h6>
        <p class="small text-secondary">Estos campos completan la plantilla del contrato que firman los acudientes.</p>
        <div class="row g-3">
            <div class="col-12"><label class="form-label small">Objeto (cláusula primera)</label><textarea name="objeto" class="form-control" rows="2" placeholder="Ej: Diseño y confección de 17 chaquetas beisboleras y 18 busos para el grado once del Colegio X.">{{ old('objeto', $contract->objeto) }}</textarea></div>
            <div class="col-md-4"><label class="form-label small">Valor combo (por unidad)</label><input type="number" step="0.01" name="combo_value" class="form-control" value="{{ old('combo_value', $contract->combo_value) }}" placeholder="310500"></div>
            <div class="col-md-4"><label class="form-label small">Valor total del contrato</label><input type="number" step="0.01" name="contract_total" class="form-control" value="{{ old('contract_total', $contract->contract_total) }}" placeholder="5589000"></div>
            @php $depPct = (int) \App\Modules\Chaquetas\Models\Setting::get('deposit_percent', '30'); @endphp
            <div class="col-md-4"><label class="form-label small">Anticipo al firmar</label>
                <input type="number" step="1000" min="0" name="deposit_amount" id="depAmt" class="form-control" value="{{ old('deposit_amount', $contract->deposit_amount ? (int) $contract->deposit_amount : '') }}" placeholder="Sin anticipo">
                <div class="d-flex gap-1 mt-1">@foreach(array_unique([$depPct ?: 30, 50]) as $p)<button type="button" class="btn btn-outline-light btn-sm py-0" onclick="var t=+document.querySelector('[name=contract_total]').value||0;document.getElementById('depAmt').value=Math.round(t*{{ $p }}/100/1000)*1000">{{ $p }}%</button>@endforeach</div>
            </div>
            <div class="col-md-4"><label class="form-label small">Días hábiles de entrega</label><input type="number" name="delivery_business_days" class="form-control" value="{{ old('delivery_business_days', $contract->delivery_business_days ?? 35) }}" placeholder="35"><div class="small text-secondary mt-1">Se cuentan con festivos de Colombia, <b>desde que se recibe el 50%</b>.</div></div>
            <div class="col-md-4"><label class="form-label small">O fecha exacta (opcional)</label><input type="date" name="delivery_date" class="form-control" value="{{ old('delivery_date', optional($contract->delivery_date)->format('Y-m-d')) }}"><div class="small text-secondary mt-1">Si la pones, manda sobre los días hábiles.</div></div>
            <div class="col-12"><label class="form-label small">Valor en letras</label><input type="text" name="total_words" class="form-control" value="{{ old('total_words', $contract->total_words) }}" placeholder="Cinco millones quinientos ochenta y nueve mil pesos"></div>
            <div class="col-12"><label class="form-label small">Detalle y bordados de las prendas (cláusula quinta)</label><textarea name="product_details" class="form-control" rows="6" placeholder="CHAQUETA — Estilo: ... Tela: ... Bordados: Frente..., Manga..., Espalda...">{{ old('product_details', $contract->product_details) }}</textarea></div>
            <div class="col-12">
                <input type="hidden" name="show_3d" value="0">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_3d" value="1" id="show3d" {{ old('show_3d', $contract->show_3d ?? true) ? 'checked' : '' }}>
                    <label class="form-check-label small" for="show3d">🧊 Mostrar el <b>modelo 3D</b> a los estudiantes de este contrato <span class="text-secondary">(solo si la prenda tiene modelo cargado)</span></label>
                </div>
            </div>
        </div>

        <div class="mt-4"><button class="btn btn-primary"><i class="bi bi-save"></i> Guardar</button> <a href="{{ route('admin.contracts.index') }}" class="btn btn-outline-light">Cancelar</a></div>
    </form>
</div>
@endsection
