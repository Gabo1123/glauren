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
    $allSigned = $contract->allSigned();
    $pendByName = $contract->signers->whereNull('signed_at')->count();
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
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,300..900;1,9..144,300..700&family=Hanken+Grotesque:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    :root{
        --ink:#17140d; --ink2:#423a2c; --soft:#857b67;
        --gold:#9a7b2e; --gold2:#cBa455; --gold-soft:#d9c58a;
        --paper:#fbf8f1; --paper2:#f4efe2; --line:#e7ddc6; --espresso:#1b1710;
    }
    *{ box-sizing:border-box; margin:0; padding:0 }
    body{ font-family:'Hanken Grotesque',system-ui,sans-serif; color:var(--ink); background:#d9d4c8; padding:26px 20px; line-height:1.68; -webkit-font-smoothing:antialiased }
    .bar{ max-width:840px; margin:0 auto 16px; display:flex; justify-content:center; gap:10px }
    .btn{ background:var(--espresso); color:var(--gold2); text-decoration:none; font-weight:600; font-size:14px; letter-spacing:.02em; padding:12px 26px; border-radius:2px; border:1px solid var(--espresso); cursor:pointer }
    .btn.ghost{ background:transparent; color:#5a5343; border:1px solid #bdb5a3 }
    .sheet{ max-width:840px; margin:0 auto; background:var(--paper); box-shadow:0 18px 60px rgba(40,32,16,.22); overflow:hidden }

    /* ===== Portada / membrete ===== */
    .cover{ position:relative; background:
        radial-gradient(130% 90% at 88% 6%, rgba(203,164,85,.16), transparent 55%),
        linear-gradient(158deg,#221c12 0%,#1b1710 58%,#120f09 100%);
        color:#f3ead7; padding:42px 48px 40px; overflow:hidden }
    .cover::before{ content:''; position:absolute; inset:14px; border:1px solid rgba(203,164,85,.28); pointer-events:none }
    .cover::after{ content:''; position:absolute; left:48px; right:48px; top:104px; height:1px; background:linear-gradient(90deg,transparent,rgba(203,164,85,.6),transparent) }
    .cover .row1{ display:flex; justify-content:space-between; align-items:center; gap:16px; position:relative; z-index:2 }
    .cover .logo{ display:flex; align-items:center; gap:14px }
    .cover .logo img{ height:50px }
    .monogram{ width:50px; height:50px; border:1.5px solid var(--gold2); border-radius:50%; display:grid; place-items:center; font-family:'Fraunces',serif; font-weight:500; font-size:26px; color:var(--gold2); font-style:italic }
    .cover .brand{ font-family:'Fraunces',serif; font-weight:600; font-size:27px; letter-spacing:.3px; line-height:1 }
    .cover .brand small{ display:block; font-family:'Hanken Grotesque',sans-serif; font-weight:600; font-size:9.5px; letter-spacing:.34em; text-transform:uppercase; color:var(--gold-soft); margin-top:6px }
    .cover .meta{ text-align:right; font-size:11px; color:#c6bba4; line-height:1.7; letter-spacing:.01em }
    .cover .meta b{ color:#f3ead7; font-weight:600; letter-spacing:.14em; text-transform:uppercase; font-size:9.5px }
    .cover .title{ position:relative; z-index:2; margin-top:40px }
    .cover .title .ey{ color:var(--gold2); font-weight:600; letter-spacing:.42em; text-transform:uppercase; font-size:10.5px }
    .cover .title h1{ font-family:'Fraunces',serif; font-weight:400; font-size:42px; line-height:1.04; margin:12px 0 18px; letter-spacing:-.01em }
    .cover .title h1 em{ font-style:italic; color:var(--gold2) }
    .cover .chips{ display:flex; gap:0; flex-wrap:wrap; border-top:1px solid rgba(203,164,85,.22); padding-top:16px }
    .cover .chip{ padding:0 22px 0 0; margin-right:22px; border-right:1px solid rgba(203,164,85,.22); font-size:11px; color:#c6bba4; text-transform:uppercase; letter-spacing:.14em }
    .cover .chip:last-child{ border-right:0 }
    .cover .chip b{ display:block; font-family:'Fraunces',serif; font-style:normal; font-size:16px; letter-spacing:.01em; color:#f3ead7; text-transform:none; margin-top:3px }
    .seal{ position:absolute; bottom:30px; right:46px; z-index:3; width:98px; height:98px; border:2px solid rgba(123,201,143,.65); color:#9fe4b4; border-radius:50%; display:grid; place-items:center; text-align:center; transform:rotate(-11deg); font-family:'Fraunces',serif; font-weight:600; font-style:italic; font-size:17px; line-height:1; letter-spacing:.04em }
    .seal small{ display:block; font-family:'Hanken Grotesque',sans-serif; font-style:normal; font-size:8px; font-weight:600; letter-spacing:.14em; margin-top:5px; color:#8fd7a6 }

    .pad{ padding:34px 48px }
    /* ===== Encabezados de sección ===== */
    .section-h{ font-family:'Fraunces',serif; font-weight:500; font-size:22px; color:var(--ink); margin:0 0 4px; display:flex; align-items:baseline; gap:12px }
    .section-h .ix{ font-size:12px; font-style:italic; color:var(--gold); font-weight:600 }
    .section-s{ color:var(--soft); font-size:12.5px; margin-bottom:16px }
    .designs{ display:grid; grid-template-columns:repeat(auto-fill,minmax(155px,1fr)); gap:14px }
    .designs a{ display:block; overflow:hidden; border:1px solid var(--line); background:#fff; padding:6px; box-shadow:0 8px 20px rgba(40,32,16,.1) }
    .designs img{ width:100%; aspect-ratio:3/4; object-fit:cover; display:block }
    .nodesign{ background:var(--paper2); border:1px dashed #d4c69f; padding:20px; color:#9a8a60; font-size:12.5px; text-align:center }
    /* ===== Resumen tipo cotización ===== */
    .summary{ display:grid; grid-template-columns:repeat(4,1fr); gap:0; margin-top:4px; border:1px solid var(--line); background:#fff }
    .sc{ padding:16px 18px; border-right:1px solid var(--line) }
    .sc:last-child{ border-right:0 }
    .sc .k{ font-size:9.5px; text-transform:uppercase; letter-spacing:.16em; color:var(--gold); font-weight:700 }
    .sc .v{ font-family:'Fraunces',serif; font-weight:500; font-size:19px; margin-top:5px; color:var(--ink); line-height:1.2 }
    .sc.big{ grid-column:span 2; background:var(--espresso); color:#f3ead7 }
    .sc.big .k{ color:var(--gold2) } .sc.big .v{ color:#fff; font-size:21px }
    @media(max-width:620px){ .summary{ grid-template-columns:repeat(2,1fr) } .sc{ border-bottom:1px solid var(--line) } .sc.big{ grid-column:span 2 } }
    /* ===== Cuerpo del contrato ===== */
    .rule{ display:flex; align-items:center; gap:14px; margin:30px 0; color:var(--gold) }
    .rule::before,.rule::after{ content:''; height:1px; flex:1; background:linear-gradient(90deg,transparent,var(--line),transparent) }
    .rule .dot{ width:5px; height:5px; background:var(--gold2); transform:rotate(45deg) }
    .body{ font-size:13.2px; text-align:justify; position:relative; color:var(--ink2) }
    .body::before{ content:''; position:absolute; inset:0; background-image:url("{{ $logoUrl }}"); background-repeat:no-repeat; background-position:center 40%; background-size:48%; opacity:.03; pointer-events:none; z-index:0 }
    .body > *{ position:relative; z-index:1 }
    .body h3{ font-family:'Fraunces',serif; font-weight:500; text-align:center; font-size:21px; color:var(--ink); margin:0 0 14px; letter-spacing:-.01em }
    .body h4{ font-family:'Fraunces',serif; font-size:14px; font-weight:600; letter-spacing:.01em; color:var(--ink); margin:22px 0 6px; padding-bottom:5px; border-bottom:1px solid var(--line) }
    .body p{ margin:0 0 10px } .body b,.body strong{ color:var(--ink); font-weight:600 }
    /* ===== Firmas ===== */
    .signs{ display:flex; flex-wrap:wrap; gap:40px; margin-top:14px }
    .sg{ min-width:230px; flex:1 } .sg .img{ height:62px; display:flex; align-items:flex-end } .sg .img img{ max-height:62px; max-width:220px }
    .sg .line{ border-top:1.5px solid var(--ink); margin-top:4px; padding-top:7px; font-size:12.5px } .sg .role{ color:var(--soft); font-size:10.5px; text-transform:uppercase; letter-spacing:.08em }
    .pending{ color:var(--gold); font-style:italic; text-transform:none; letter-spacing:0 }
    .foot{ background:var(--espresso); color:#9b9079; font-size:10.5px; text-align:center; padding:18px 20px; margin-top:34px; letter-spacing:.04em }
    .foot b{ color:var(--gold2); font-family:'Fraunces',serif; font-style:italic; font-weight:500 }
    @media print{
        body{ background:#fff; padding:0 }
        .bar,.btn{ display:none !important }
        .sheet{ box-shadow:none; max-width:none }
        .cover,.sc.big,.foot{ -webkit-print-color-adjust:exact; print-color-adjust:exact }
        @page{ margin:0 }
        .designs{ page-break-inside:avoid } .sg{ page-break-inside:avoid } .body h4{ page-break-after:avoid }
    }
</style>
</head>
<body>
<div class="bar">
    @if($allSigned)
        <button class="btn" onclick="window.print()">🖨️ Descargar PDF / Imprimir</button>
    @else
        <button class="btn" disabled style="opacity:.5;cursor:not-allowed" title="Disponible cuando todos firmen">🔒 Descargar PDF</button>
        <span style="font-size:13px;color:#8a6d1a;background:#fff6dd;border:1px solid #eacf85;border-radius:6px;padding:6px 10px">⏳ El PDF se podrá descargar cuando <b>todos</b> firmen@if($pendByName) (faltan {{ $pendByName }})@endif.</span>
    @endif
    <a class="btn ghost" href="{{ url()->previous() }}">← Volver</a>
</div>

<div class="sheet">
    {{-- Portada --}}
    <div class="cover">
        <div class="row1">
            <div class="logo">
                @if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $brand }}">@else<div class="monogram">{{ mb_substr(preg_replace('/[^A-Za-zÁÉÍÓÚÑ]/u','',$brand) ?: 'G', 0, 1) }}</div>@endif
                <div class="brand">{{ $brand }}<small>Atelier · Chaquetas de Prom</small></div>
            </div>
            <div class="meta"><b>Contratista</b><br>NIT {{ $nit }}<br>{{ $dir }}<br>{{ $mail }} · {{ $phone }}</div>
        </div>
        <div class="title">
            <div class="ey">Contrato de prestación de servicios</div>
            <h1>Promoción {{ $contract->year }}@if($contract->school)<br><em>{{ $contract->school->name }}</em>@endif</h1>
            <div class="chips">
                <span class="chip">Contrato<b>N.º {{ $contract->code }}</b></span>
                <span class="chip">Entrega<b>{{ $eta ? $eta->locale('es')->isoFormat('D MMM YYYY') : 'Al recibir 50%' }}</b></span>
                <span class="chip">Estado<b>{{ $isSigned ? 'Firmado' : 'Borrador' }}</b></span>
            </div>
        </div>
        @if($isSigned)<div class="seal">Firmado<small>{{ optional($contract->signed_at)->format('d/m/Y') }}</small></div>@endif
    </div>

    {{-- Diseño aprobado --}}
    <div class="pad">
        <div class="section-h"><span class="ix">01</span> Diseño aprobado de la promoción</div>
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
            <div class="sc"><div class="k">Entrega</div><div class="v" style="font-size:15px">{{ $eta ? $eta->locale('es')->isoFormat('D MMM YYYY') : 'Al recibir 50%' }}</div></div>
        </div>

        <div class="rule"><span class="dot"></span></div>

        {{-- Cuerpo del contrato --}}
        <div class="body">{!! $contract->renderedContractHtml() !!}</div>

        {{-- Firmas --}}
        <div class="rule"><span class="dot"></span></div>
        <div class="section-h"><span class="ix">02</span> Firmas</div>
        <div class="signs">
            @php $firmaContratista = Setting::get('contratista_firma', ''); @endphp
            <div class="sg">
                <div class="img">@if($contract->company_signed_at && $firmaContratista)<img src="{{ $firmaContratista }}" alt="firma del contratista">@endif</div>
                <div class="line"><b>{{ Setting::get('contratista_nombre', 'Nancy Lorena Gómez Muñoz') }}</b><br>
                    <span class="role">EL CONTRATISTA · CC {{ $nit }} @if($contract->company_signed_at)· firmó el {{ $contract->company_signed_at->format('d/m/Y') }}@else· <span class="pending">pendiente de firma</span>@endif</span></div>
            </div>
            @forelse($contract->signers->sortByDesc('signed_at') as $s)
                <div class="sg">
                    <div class="img">@if($s->signatureUrl())<img src="{{ $s->signatureUrl() }}" alt="firma de {{ $s->name }}">@endif</div>
                    <div class="line"><b>{{ $s->name }}</b>@if($s->signed_document) · CC {{ $s->signed_document }}@endif @if($s->city)de {{ $s->city }}@endif<br>
                        <span class="role">EL CONTRATANTE @if($s->student) (representa a {{ $s->student->name }}) @endif @if($s->signed_at)· firmó el {{ $s->signed_at->format('d/m/Y') }}@else· <span class="pending">pendiente</span>@endif</span></div>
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

@if(request()->boolean('print') && $allSigned)<script>window.addEventListener('load',function(){ setTimeout(function(){ window.print(); }, 500); });</script>@endif
</body>
</html>
