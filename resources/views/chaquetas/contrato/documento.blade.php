@php
    use App\Modules\Chaquetas\Models\Setting;
    $brand   = Setting::get('brand_name', 'G\'Lauren');
    $logo    = Setting::get('logo_image');
    $logoUrl = $logo ? \Illuminate\Support\Facades\Storage::disk('public')->url($logo) : null;
    $nit     = Setting::get('contratista_nit', '1.033.779.133-6');
    $dir     = Setting::get('contact_address', 'Calle 29 sur #12H-92, Bogotá');
    $mail    = Setting::get('contact_email', 'glaurenz@chaquetasdeprom.com');
    $phone   = Setting::get('contact_whatsapp', '3021106592');
    $isSigned = $contract->contract_status === 'firmado';
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Contrato {{ $contract->code }} · {{ $brand }}</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
<style>
    :root{ --gold:#b8922e; --gold2:#e9c86a; --ink:#1b1b1b; --soft:#555; }
    *{ box-sizing:border-box; margin:0; padding:0 }
    body{ font-family:'Source Sans 3',Arial,sans-serif; color:var(--ink); background:#e9ecf1; padding:22px; line-height:1.62 }
    .bar{ max-width:820px; margin:0 auto 14px; display:flex; justify-content:center; gap:10px }
    .btn{ background:linear-gradient(135deg,var(--gold),var(--gold2)); color:#241c05; text-decoration:none; font-weight:700; padding:12px 24px; border-radius:999px; border:0; cursor:pointer; box-shadow:0 8px 20px rgba(184,146,46,.3) }
    .btn.ghost{ background:#fff; color:#333; border:1px solid #d8dbe0; box-shadow:none }
    .sheet{ max-width:820px; margin:0 auto; background:#fff; padding:52px 58px 40px; box-shadow:0 10px 40px rgba(0,0,0,.12); position:relative; overflow:hidden }
    /* marca de agua */
    .sheet::before{ content:''; position:absolute; inset:0; background-image:url("{{ $logoUrl }}"); background-repeat:no-repeat; background-position:center; background-size:52%; opacity:.04; pointer-events:none }
    @if(!$logoUrl).sheet::before{ content:'{{ strtoupper($brand) }}'; display:grid; place-items:center; font-family:'Playfair Display',serif; font-size:120px; font-weight:800; color:#000; opacity:.03; transform:rotate(-18deg) }@endif
    /* membrete */
    .head{ display:flex; justify-content:space-between; align-items:flex-start; gap:16px; border-bottom:3px double var(--gold); padding-bottom:16px; margin-bottom:8px; position:relative; z-index:2 }
    .head .logo{ display:flex; align-items:center; gap:12px }
    .head .logo img{ height:54px }
    .head .brand{ font-family:'Playfair Display',serif; font-weight:800; font-size:28px; letter-spacing:.5px; color:#111 }
    .head .brand small{ display:block; font-family:'Source Sans 3'; font-weight:600; font-size:11px; letter-spacing:.14em; text-transform:uppercase; color:var(--gold); margin-top:2px }
    .head .meta{ text-align:right; font-size:12px; color:var(--soft); line-height:1.5 }
    .head .meta b{ color:#111 }
    .docnum{ text-align:center; margin:14px 0 4px; position:relative; z-index:2 }
    .docnum h1{ font-family:'Playfair Display',serif; font-size:21px; font-weight:700; letter-spacing:.3px }
    .docnum .code{ display:inline-block; margin-top:6px; font-size:12px; letter-spacing:.1em; color:var(--gold); border:1px solid var(--gold); border-radius:999px; padding:3px 14px }
    /* sello firmado */
    .seal{ position:absolute; top:46px; right:48px; z-index:3; width:118px; height:118px; border:3px solid rgba(37,160,90,.6); color:rgba(37,160,90,.8); border-radius:50%; display:grid; place-items:center; text-align:center; transform:rotate(-14deg); font-family:'Playfair Display',serif; font-weight:800; font-size:17px; line-height:1.1; letter-spacing:.04em }
    .seal small{ display:block; font-family:'Source Sans 3'; font-size:9px; font-weight:600; letter-spacing:.06em; margin-top:4px; text-transform:uppercase }
    /* cuerpo del contrato */
    .body{ position:relative; z-index:2; margin-top:22px; font-size:13.5px; text-align:justify }
    .body h3{ font-family:'Playfair Display',serif; text-align:center; font-size:18px; margin:0 0 10px }
    .body h4{ font-size:13px; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:var(--gold); margin:18px 0 5px; padding-left:10px; border-left:3px solid var(--gold) }
    .body p{ margin:0 0 9px }
    .body b,.body strong{ color:#000 }
    /* firmas */
    .signs-title{ font-family:'Playfair Display',serif; font-size:16px; color:#111; margin:34px 0 6px; border-top:1px solid #e7e7e7; padding-top:18px; position:relative; z-index:2 }
    .signs{ display:flex; flex-wrap:wrap; gap:34px; position:relative; z-index:2; margin-top:10px }
    .sg{ min-width:230px; flex:1 }
    .sg .img{ height:64px; display:flex; align-items:flex-end }
    .sg .img img{ max-height:64px; max-width:220px }
    .sg .line{ border-top:1px solid #333; margin-top:4px; padding-top:5px; font-size:12.5px }
    .sg .line b{ color:#000 } .sg .role{ color:var(--soft); font-size:11.5px }
    .pending{ color:#b58a1f; font-size:12px; font-style:italic }
    .foot{ position:relative; z-index:2; margin-top:30px; border-top:1px solid #eee; padding-top:12px; text-align:center; font-size:11px; color:#888 }
    @media print{
        body{ background:#fff; padding:0 }
        .bar{ display:none }
        .sheet{ box-shadow:none; max-width:none; padding:28px 32px }
        .btn{ display:none }
        @page{ margin:14mm }
    }
</style>
</head>
<body>
<div class="bar">
    <button class="btn" onclick="window.print()">🖨️ Descargar PDF / Imprimir</button>
    <a class="btn ghost" href="{{ url()->previous() }}">← Volver</a>
</div>

<div class="sheet">
    @if($isSigned)<div class="seal">FIRMADO<small>{{ optional($contract->signed_at)->format('d/m/Y') }}</small></div>@endif

    <div class="head">
        <div class="logo">
            @if($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $brand }}">@endif
            <div class="brand">{{ $brand }}<small>Chaquetas de Prom</small></div>
        </div>
        <div class="meta">
            <b>Contratista:</b> NIT {{ $nit }}<br>
            {{ $dir }}<br>
            {{ $mail }} · {{ $phone }}
        </div>
    </div>

    <div class="docnum">
        <h1>Contrato de Prestación de Servicios</h1>
        <span class="code">N.º {{ $contract->code }} · Promoción {{ $contract->year }}</span>
    </div>

    <div class="body">{!! $contract->renderedContractHtml() !!}</div>

    <div class="signs-title">Firmas</div>
    <div class="signs">
        {{-- Contratista --}}
        <div class="sg">
            <div class="img"></div>
            <div class="line"><b>{{ Setting::get('contratista_nombre', 'Nancy Lorena Gómez Muñoz') }}</b><br><span class="role">EL CONTRATISTA · CC {{ $nit }}</span></div>
        </div>
        {{-- Contratantes (firmantes) --}}
        @forelse($contract->signers as $s)
            <div class="sg">
                <div class="img">@if($s->signatureUrl())<img src="{{ $s->signatureUrl() }}" alt="firma de {{ $s->name }}">@endif</div>
                <div class="line"><b>{{ $s->name }}</b>@if($s->signed_document) · CC {{ $s->signed_document }}@endif<br>
                    <span class="role">EL CONTRATANTE @if($s->signed_at)· firmó el {{ $s->signed_at->format('d/m/Y') }}@else· <span class="pending">pendiente</span>@endif</span>
                </div>
            </div>
        @empty
            <div class="sg">
                <div class="img">@if($contract->signature_path)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($contract->signature_path) }}" alt="firma">@endif</div>
                <div class="line"><b>{{ $contract->signed_by_name ?: '—' }}</b>@if($contract->signed_by_document) · CC {{ $contract->signed_by_document }}@endif<br>
                    <span class="role">EL CONTRATANTE @if($contract->signed_at)· firmó el {{ $contract->signed_at->format('d/m/Y') }}@else· <span class="pending">pendiente de firma</span>@endif</span>
                </div>
            </div>
        @endforelse
    </div>

    <div class="foot">
        Documento generado por {{ $brand }} · Contrato {{ $contract->code }} ·
        {{ $isSigned ? 'Firmado el '.optional($contract->signed_at)->format('d/m/Y') : 'Borrador — pendiente de firma' }}
    </div>
</div>

@if(request()->boolean('print'))<script>window.addEventListener('load',function(){ setTimeout(function(){ window.print(); }, 400); });</script>@endif
</body>
</html>
