@extends('layouts.admin')
@section('title', 'Orden de producción · '.$contract->code)

@section('content')
<style>
    .op-head{ display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:18px; }
    .op-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:14px; }
    .op-card{ background:var(--g-surface); border:1px solid var(--g-line); border-radius:12px; padding:18px 20px; }
    .op-card .lbl{ color:var(--g-muted); font-size:12px; text-transform:uppercase; letter-spacing:.06em; }
    .op-card .val{ font-family:var(--g-font-display); font-size:30px; line-height:1.1; margin-top:4px; }
    .op-card .sub{ color:var(--g-muted); font-size:12px; margin-top:6px; }
    .op-card .val .u{ font-size:14px; color:var(--g-muted); font-family:var(--g-font-body); }
    .op-sec-title{ font-family:var(--g-font-label); text-transform:uppercase; letter-spacing:.08em; font-size:12px; color:var(--g-gold); margin:22px 0 10px; }
    @media print{
        .g-side, .side-show, .op-noprint, .g-badge{ display:none !important; }
        .g-main{ padding:0 !important; }
        body{ background:#fff !important; color:#000 !important; }
        .op-card{ border:1px solid #bbb !important; background:#fff !important; }
        .op-card .val{ color:#000 !important; }
        .op-card .lbl, .op-card .sub, .op-card .val .u{ color:#444 !important; }
        .op-sec-title{ color:#000 !important; }
    }
</style>

<div class="op-head">
    <div>
        <a href="{{ route('admin.production.index') }}" class="text-secondary small text-decoration-none op-noprint"><i class="bi bi-arrow-left"></i> Todas las órdenes</a>
        <h3 class="mb-1 mt-1">Orden de producción</h3>
        <p class="small text-secondary mb-0">{{ $contract->school->name ?? 'Colegio' }} · {{ $contract->code }} · {{ $contract->jacketType->name ?? 'Prenda' }} · <b>{{ $n }} chaqueta(s) con medidas</b></p>
    </div>
    <div class="op-noprint d-flex gap-2">
        <div class="btn-group">
            <a href="{{ route('admin.production.show', [$contract, 'cierre' => 'cremallera']) }}" class="btn btn-sm {{ $cierre==='cremallera' ? 'btn-primary' : 'btn-outline-light' }}">Cremallera</a>
            <a href="{{ route('admin.production.show', [$contract, 'cierre' => 'botones']) }}" class="btn btn-sm {{ $cierre==='botones' ? 'btn-primary' : 'btn-outline-light' }}">Botones (varsity)</a>
        </div>
        <button onclick="window.print()" class="btn btn-sm btn-primary"><i class="bi bi-download"></i> Descargar / Imprimir</button>
    </div>
</div>

@if($n === 0)
    <div class="card p-4"><p class="text-secondary mb-0">Todavía no hay chaquetas con medidas en este contrato. Toma las medidas primero en <a href="{{ route('admin.students.measures', $contract) }}">la hoja de medidas</a>.</p></div>
@else

<div class="op-sec-title">Telas (metros)</div>
<div class="op-grid">
    <div class="op-card">
        <div class="lbl">📏 Largos de talle (suma)</div>
        <div class="val">{{ number_format($sumTalle/100,2,',','.') }} <span class="u">m</span></div>
        <div class="sub">Suma del largo de talle de las {{ $n }} chaquetas ({{ number_format($sumTalle,1,',','.') }} cm).</div>
    </div>
    <div class="op-card">
        <div class="lbl">🧵 Largos de manga (total)</div>
        <div class="val">{{ number_format($totalManga/100,2,',','.') }} <span class="u">m</span></div>
        <div class="sub">{{ $n }} chaquetas × 2 mangas × {{ number_format($avgManga,1,',','.') }} cm (promedio) = {{ number_format($totalManga,1,',','.') }} cm.</div>
    </div>
    <div class="op-card" style="border-color:rgba(201,165,75,.4)">
        <div class="lbl">🧶 Forro</div>
        <div class="val" style="color:var(--g-gold)">{{ number_format($forro/100,2,',','.') }} <span class="u">m</span></div>
        <div class="sub">Mangas ({{ number_format($totalManga/100,2,',','.') }} m) + talle ({{ number_format($sumTalle/100,2,',','.') }} m).</div>
    </div>
</div>

<div class="op-sec-title">Pretinas y puños</div>
<div class="op-grid">
    <div class="op-card">
        <div class="lbl">Pretinas (base)</div>
        <div class="val">{{ $pretinas }}</div>
        <div class="sub">Una pretina por chaqueta.</div>
    </div>
    <div class="op-card">
        <div class="lbl">Puños faltantes</div>
        <div class="val">{{ $punosFaltan }}</div>
        <div class="sub">De cada pretina sale 1 puño → falta 1 por chaqueta.</div>
    </div>
    <div class="op-card">
        <div class="lbl">Pretinas extra para puños</div>
        <div class="val">{{ $pretinasExtra }}</div>
        <div class="sub">De 1 pretina salen 5 puños ({{ $punosFaltan }} ÷ 5).</div>
    </div>
    <div class="op-card" style="border-color:rgba(201,165,75,.4)">
        <div class="lbl">Pretinas totales</div>
        <div class="val" style="color:var(--g-gold)">{{ $pretinasTotal }}</div>
        <div class="sub">{{ $pretinas }} base + {{ $pretinasExtra }} para puños.</div>
    </div>
</div>

<div class="op-sec-title">Cierre</div>
<div class="op-grid">
    @if($cierre === 'botones')
    <div class="op-card">
        <div class="lbl">🔘 Botones (varsity)</div>
        <div class="val">{{ $botones }}</div>
        <div class="sub">5 botones por prenda × {{ $n }}.</div>
    </div>
    @else
    <div class="op-card">
        <div class="lbl">🤐 Cremalleras</div>
        <div class="val">{{ $cremalleras }}</div>
        <div class="sub">1 cremallera por prenda × {{ $n }}.</div>
    </div>
    @endif
</div>

<div class="small text-secondary mt-3 op-noprint"><i class="bi bi-info-circle"></i> Cálculos tomados de las medidas registradas. Cambia entre <b>Cremallera</b> y <b>Botones</b> arriba según el tipo de chaqueta.</div>
@endif
@endsection
