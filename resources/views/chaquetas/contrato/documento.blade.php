@php
    use App\Modules\Chaquetas\Models\Setting;
    use App\Modules\Chaquetas\Models\ContractPhoto;
    use Illuminate\Support\Facades\Storage;
    $brand   = Setting::get('brand_name', 'G\'Lauren');
    $logo    = Setting::get('logo_image');
    $logoUrl = $logo ? Storage::disk('public')->url($logo) : null;
    $nit     = Setting::get('contratista_nit', '1.033.779.133-6');
    $dir     = Setting::get('contact_address', 'Calle 29 sur #12H-92, Bogotá');
    $mail    = Setting::get('contact_email', 'glaurenz@chaquetasdeprom.com');
    $phone   = Setting::get('contact_whatsapp', '3021106592');
    $isSigned = $contract->contract_status === 'firmado';
    $money = fn($v)=> $v ? '$'.number_format((float)$v,0,',','.') : null;
    $vCombo = $money($contract->combo_value ?: $contract->price_per_unit);
    $vTotal = $money($contract->contract_total);
    $vLetras = $contract->total_words;
    $eta = method_exists($contract,'deliveryDate') ? $contract->deliveryDate() : null;
    $anticipo = (method_exists($contract,'hasDeposit') && $contract->hasDeposit()) ? $money($contract->deposit_amount) : null;
    $designPhotos = ContractPhoto::where('contract_id',$contract->id)->where('phase','diseno')->orderBy('id')->get();
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Contrato {{ $contract->code }} · {{ $brand }}</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800;900&family=Source+Sans+3:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    :root{ --gold:#b8922e; --gold2:#e9c86a; --ink:#1f1d1a; --soft:#666; --cream:#faf7f1; --dark:#201c16; }
    *{ box-sizing:border-box; margin:0; padding:0 }
    body{ font-family:'Source Sans 3',Arial,sans-serif; color:var(--ink); background:#e7eaef; padding:22px; line-height:1.62 }
    .bar{ max-width:830px; margin:0 auto 14px; display:flex; justify-content:center; gap:10px }
    .btn{ background:linear-gradient(135deg,var(--gold),var(--gold2)); color:#241c05; text-decoration:none; font-weight:700; padding:12px 24px; border-radius:999px; border:0; cursor:pointer; box-shadow:0 8px 20px rgba(184,146,46,.3) }
    .btn.ghost{ background:#fff; color:#333; border:1px solid #d8dbe0; box-shadow:none }
    .sheet{ max-width:830px; margin:0 auto; background:#fff; box-shadow:0 12px 44px rgba(0,0,0,.14); overflow:hidden }
    /* ===== Portada / membrete ===== */
    .cover{ position:relative; background:linear-gradient(135deg,#221d16,#2f2619 60%,#3a2f1c); color:#f6efe2; padding:34px 46px 30px; overflow:hidden }
    .cover::after{ content:''; position:absolute; right:-80px; top:-80px; width:320px; height:320px; border-radius:50%; background:radial-gradient(circle,rgba(233,200,106,.28),transparent 68%) }
    .cover .row1{ display:flex; justify-content:space-between; align-items:flex-start; gap:16px; position:relative; z-index:2 }
    .cover .logo{ display:flex; align-items:center; gap:12px }
    .cover .logo img{ height:52px }
    .cover .brand{ font-family:'Playfair Display',serif; font-weight:800; font-size:30px; letter-spacing:.5px }
    .cover .brand small{ display:block; font-family:'Source Sans 3'; font-weight:600; font-size:10.5px; letter-spacing:.18em; text-transform:uppercase; color:var(--gold2); margin-top:3px }
    .cover .meta{ text-align:right; font-size:11.5px; color:#d8cfbd; line-height:1.55 }
    .cover .title{ position:relative; z-index:2; margin-top:26px }
    .cover .title .ey{ color:var(--gold2); font-weight:700; letter-spacing:.16em; text-transform:uppercase; font-size:12px }
    .cover .title h1{ font-family:'Playfair Display',serif; font-weight:800; font-size:34px; line-height:1.05; margin:6px 0 10px }
    .cover .chips{ display:flex; gap:8px; flex-wrap:wrap }
    .cover .chip{ background:rgba(255,255,255,.08); border:1px solid rgba(233,200,106,.4); border-radius:999px; padding:4px 14px; font-size:12px }
    .cover .chip b{ color:var(--gold2) }
    .seal{ position:absolute; bottom:22px; right:40px; z-index:3; width:106px; height:106px; border:3px solid rgba(120,220,150,.7); color:rgba(150,235,175,.95); border-radius:50%; display:grid; place-items:center; text-align:center; transform:rotate(-12deg); font-family:'Playfair Display',serif; font-weight:800; font-size:16px; line-height:1.1 }
    .seal small{ display:block; font-family:'Source Sans 3'; font-size:8.5px; font-weight:600; margin-top:3px }
    .pad{ padding:30px 46px }
    /* ===== Diseño aprobado ===== */
    .section-h{ font-family:'Playfair Display',serif; font-size:19px; color:#111; margin:0 0 4px }
    .section-s{ color:var(--soft); font-size:13px; margin-bottom:14px }
    .designs{ display:grid; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:12px }
    .designs a{ display:block; border-radius:12px; overflow:hidden; border:1px solid #eadfca; box-shadow:0 6px 16px rgba(0,0,0,.08) }
    .designs img{ width:100%; aspect-ratio:3/4; object-fit:cover; display:block }
    .nodesign{ background:var(--cream); border:1px dashed #d9c89c; border-radius:12px; padding:18px; color:#9a8a60; font-size:13px; text-align:center }
    /* ===== Resumen tipo cotización ===== */
    .summary{ display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-top:4px }
    .sc{ background:var(--cream); border:1px solid #eee3cc; border-radius:12px; padding:14px 16px }
    .sc .k{ font-size:10.5px; text-transform:uppercase; letter-spacing:.05em; color:#a08a55; font-weight:700 }
    .sc .v{ font-family:'Playfair Display',serif; font-weight:700; font-size:18px; margin-top:3px; color:#1a1a1a }
    .sc.big{ grid-column:span 2; background:linear-gradient(135deg,#2f2619,#3a2f1c); border:0; color:#f6efe2 }
    .sc.big .k{ color:var(--gold2) } .sc.big .v{ color:#fff; font-size:20px }
    @media(max-width:620px){ .summary{ grid-template-columns:repeat(2,1fr) } .sc.big{ grid-column:span 2 } }
    /* ===== Cuerpo del contrato ===== */
    .rule{ height:1px; background:linear-gradient(90deg,transparent,#e4d9bf,transparent); margin:28px 0 }
    .body{ font-size:13.3px; text-align:justify; position:relative }
    .body::before{ content:''; position:absolute; inset:0; background-image:url("{{ $logoUrl }}"); background-repeat:no-repeat; background-position:center 40%; background-size:46%; opacity:.035; pointer-events:none; z-index:0 }
    .body > *{ position:relative; z-index:1 }
    .body h3{ font-family:'Playfair Display',serif; text-align:center; font-size:18px; margin:0 0 10px }
    .body h4{ font-size:12.5px; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:var(--gold); margin:17px 0 5px; padding-left:10px; border-left:3px solid var(--gold) }
    .body p{ margin:0 0 9px } .body b,.body strong{ color:#000 }
    /* ===== Firmas ===== */
    .signs{ display:flex; flex-wrap:wrap; gap:34px; margin-top:12px }
    .sg{ min-width:230px; flex:1 } .sg .img{ height:60px; display:flex; align-items:flex-end } .sg .img img{ max-height:60px; max-width:220px }
    .sg .line{ border-top:1px solid #333; margin-top:4px; padding-top:5px; font-size:12.5px } .sg .role{ color:var(--soft); font-size:11.5px }
    .pending{ color:#b58a1f; font-style:italic }
    .foot{ background:var(--dark); color:#b7ab93; font-size:11px; text-align:center; padding:16px 20px; margin-top:30px }
    .foot b{ color:var(--gold2) }
    @media print{
        body{ background:#fff; padding:0 }
        .bar,.btn{ display:none !important }
        .sheet{ box-shadow:none; max-width:none }
        .cover{ -webkit-print-color-adjust:exact; print-color-adjust:exact }
        .sc.big,.foot{ -webkit-print-color-adjust:exact; print-color-adjust:exact }
        @page{ margin:0 }
        .designs{ page-break-inside:avoid } .sg{ page-break-inside:avoid }
    }
</style>
</head>
<body>
<div class="bar">
    <button class="btn" onclick="window.print()">🖨️ Descargar PDF / Imprimir</button>
    <a class="btn ghost" href="{{ url()->previous() }}">← Volver</a>
</div>

<div class="sheet">
    {{-- Portada --}}
    <div class="cover">
        <div class="row1">
            <div class="logo">
                @if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $brand }}">@endif
                <div class="brand">{{ $brand }}<small>Chaquetas de Prom</small></div>
            </div>
            <div class="meta"><b style="color:#fff">Contratista</b><br>NIT {{ $nit }}<br>{{ $dir }}<br>{{ $mail }} · {{ $phone }}</div>
        </div>
        <div class="title">
            <div class="ey">Contrato de prestación de servicios</div>
            <h1>Promoción {{ $contract->year }}@if($contract->school) · {{ $contract->school->name }}@endif</h1>
            <div class="chips">
                <span class="chip">N.º <b>{{ $contract->code }}</b></span>
                @if($eta)<span class="chip">Entrega <b>{{ $eta->locale('es')->isoFormat('D MMM YYYY') }}</b></span>@endif
                <span class="chip">Estado <b>{{ $isSigned ? 'Firmado' : 'Borrador' }}</b></span>
            </div>
        </div>
        @if($isSigned)<div class="seal">FIRMADO<small>{{ optional($contract->signed_at)->format('d/m/Y') }}</small></div>@endif
    </div>

    {{-- Diseño aprobado --}}
    <div class="pad">
        <div class="section-h">🎨 Diseño aprobado de la promoción</div>
        <div class="section-s">Este es el diseño que escogieron y que se confecciona según este contrato.</div>
        @if($designPhotos->count())
            <div class="designs">
                @foreach($designPhotos as $d)
                    <a href="{{ $d->url() }}" target="_blank"><img src="{{ $d->url() }}" alt="Diseño aprobado {{ $contract->code }}"></a>
                @endforeach
            </div>
        @else
            <div class="nodesign">El diseño final se adjuntará aquí cuando el equipo lo cargue. <br>(Admin → contrato → subir foto con etapa “🎨 Diseño final”.)</div>
        @endif

        {{-- Resumen tipo cotización --}}
        <div class="summary" style="margin-top:22px">
            <div class="sc"><div class="k">Prendas</div><div class="v">{{ $contract->jacketType?->name ?? 'Chaqueta' }}</div></div>
            <div class="sc"><div class="k">Valor combo</div><div class="v">{{ $vCombo ?: '—' }}</div></div>
            <div class="sc big"><div class="k">Valor total del contrato</div><div class="v">{{ $vTotal ?: '—' }}@if($vLetras)<div style="font-family:'Source Sans 3';font-size:12px;font-weight:500;color:#e4d8bd;margin-top:2px">{{ $vLetras }}</div>@endif</div></div>
            <div class="sc"><div class="k">Anticipo</div><div class="v">{{ $anticipo ?: '50%' }}</div></div>
            <div class="sc"><div class="k">Entrega</div><div class="v" style="font-size:15px">{{ $eta ? $eta->locale('es')->isoFormat('D MMM YYYY') : '35 días háb.' }}</div></div>
        </div>

        <div class="rule"></div>

        {{-- Cuerpo del contrato --}}
        <div class="body">{!! $contract->renderedContractHtml() !!}</div>

        {{-- Firmas --}}
        <div class="rule"></div>
        <div class="section-h">Firmas</div>
        <div class="signs">
            <div class="sg">
                <div class="img"></div>
                <div class="line"><b>{{ Setting::get('contratista_nombre', 'Nancy Lorena Gómez Muñoz') }}</b><br><span class="role">EL CONTRATISTA · CC {{ $nit }}</span></div>
            </div>
            @forelse($contract->signers as $s)
                <div class="sg">
                    <div class="img">@if($s->signatureUrl())<img src="{{ $s->signatureUrl() }}" alt="firma de {{ $s->name }}">@endif</div>
                    <div class="line"><b>{{ $s->name }}</b>@if($s->signed_document) · CC {{ $s->signed_document }}@endif<br>
                        <span class="role">EL CONTRATANTE @if($s->signed_at)· firmó el {{ $s->signed_at->format('d/m/Y') }}@else· <span class="pending">pendiente</span>@endif</span></div>
                </div>
            @empty
                <div class="sg">
                    <div class="img">@if($contract->signature_path)<img src="{{ Storage::disk('public')->url($contract->signature_path) }}" alt="firma">@endif</div>
                    <div class="line"><b>{{ $contract->signed_by_name ?: '—' }}</b>@if($contract->signed_by_document) · CC {{ $contract->signed_by_document }}@endif<br>
                        <span class="role">EL CONTRATANTE @if($contract->signed_at)· firmó el {{ $contract->signed_at->format('d/m/Y') }}@else· <span class="pending">pendiente de firma</span>@endif</span></div>
                </div>
            @endforelse
        </div>
    </div>

    <div class="foot">Documento generado por <b>{{ $brand }}</b> · Contrato {{ $contract->code }} · {{ $isSigned ? 'Firmado el '.optional($contract->signed_at)->format('d/m/Y') : 'Pendiente de firma' }}</div>
</div>

@if(request()->boolean('print'))<script>window.addEventListener('load',function(){ setTimeout(function(){ window.print(); }, 500); });</script>@endif
</body>
</html>
