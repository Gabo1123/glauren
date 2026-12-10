@extends('layouts.admin')
@section('title', 'Contrato '.$contract->code)

@section('content')
<a href="{{ route('admin.contracts.show', $contract) }}" class="text-secondary small text-decoration-none"><i class="bi bi-arrow-left"></i> Volver al contrato</a>
<h3 class="my-3">Contrato {{ $contract->code }}</h3>

@php $m=['borrador'=>'secondary','enviado'=>'warning','firmado'=>'success']; @endphp
<div class="d-flex align-items-center gap-2 mb-3">
    <span class="badge bg-{{ $m[$contract->contract_status] ?? 'secondary' }}">Estado: {{ $contract->contract_status }}</span>
    @if($contract->signed_at)<span class="text-secondary small">Firmado por {{ $contract->signed_by_name }} (CC {{ $contract->signed_by_document }}) el {{ $contract->signed_at->format('d/m/Y H:i') }}</span>@endif
</div>

@if($contract->sign_token && $contract->contract_status !== 'firmado')
    <div class="card p-3 mb-3">
        <div class="g-card__title" style="color:var(--g-gold)">Enlace para que el colegio firme</div>
        <div class="input-group">
            <input type="text" class="form-control" id="signlink" value="{{ route('contrato.firmar', $contract->sign_token) }}" readonly>
            <button class="btn btn-outline-light" onclick="navigator.clipboard.writeText(document.getElementById('signlink').value);this.innerHTML='<i class=\'bi bi-check\'></i> Copiado'"><i class="bi bi-clipboard"></i> Copiar</button>
            @php $schoolWa = $contract->school?->contact_phone ? preg_replace('/\D/','',$contract->school->contact_phone) : null; if($schoolWa && strlen($schoolWa)===10) $schoolWa='57'.$schoolWa;
                $msg = 'Hola '.($contract->school?->name ?? '').'! Ya está listo el contrato de la promoción '.$contract->year.' (código '.$contract->code.'). Léelo y fírmalo en línea aquí: '.route('contrato.firmar', $contract->sign_token); @endphp
            <a class="btn btn-success" target="_blank" rel="noopener" href="https://wa.me/{{ $schoolWa }}?text={{ urlencode($msg) }}"><i class="bi bi-whatsapp"></i> Enviar al colegio</a>
        </div>
    </div>
@endif

<div class="card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="g-card__title mb-0" style="color:var(--g-gold)">Texto del contrato</div>
        <div class="d-flex gap-2">
            @php $yaFirmaron = $contract->signers->whereNotNull('signed_at')->count() + ($contract->company_signed_at ? 1 : 0); @endphp
            <form method="POST" action="{{ route('admin.contracts.terms.reset', $contract) }}" onsubmit="return confirm(@js($yaFirmaron ? '⚠️ ATENCIÓN: '.$yaFirmaron.' persona(s) ya firmaron este contrato. Sus FIRMAS NO se borran, pero sí cambiarás el TEXTO que ya habían firmado. ¿Regenerar de todas formas?' : '¿Regenerar el contrato con la plantilla completa (21 cláusulas)? Se reemplaza el texto actual.'))">@csrf
                <button class="btn btn-outline-warning btn-sm"><i class="bi bi-arrow-clockwise"></i> Restaurar plantilla</button>
            </form>
            <a href="{{ route('contrato.firmar', $contract->sign_token ?? 'preview') }}" class="btn btn-outline-light btn-sm {{ $contract->sign_token ? '' : 'disabled' }}" target="_blank"><i class="bi bi-eye"></i> Vista previa</a>
            <form method="POST" action="{{ route('admin.contracts.send', $contract) }}" onsubmit="return confirm('¿Dejar el contrato listo para firmar?')">@csrf
                <button class="btn btn-primary btn-sm"><i class="bi bi-send"></i> {{ $contract->sign_token ? 'Regenerar enlace' : 'Enviar a firmar' }}</button>
            </form>
        </div>
    </div>
    <form method="POST" action="{{ route('admin.contracts.terms', $contract) }}">
        @csrf @method('PUT')
        <p class="text-secondary small">Edita el borrador (busca los marcadores <code>[EDITA: ...]</code> y complétalos). Permite HTML.</p>
        <textarea name="terms" class="form-control" rows="20" style="font-family:monospace;font-size:13px">{{ old('terms', $contract->terms) }}</textarea>
        <button class="btn btn-primary mt-3"><i class="bi bi-save"></i> Guardar contrato</button>
    </form>
</div>

{{-- Vista formateada del contrato (como se ve de verdad) --}}
<div class="card p-0 mt-4" id="docCard">
    <div class="d-flex justify-content-between align-items-center p-3 flex-wrap gap-2" style="border-bottom:1px solid var(--g-line)">
        <div class="g-card__title mb-0" style="color:var(--g-gold)"><i class="bi bi-file-text"></i> Vista del contrato <span id="editaCount" class="badge bg-warning text-dark no-print ms-2" style="display:none"></span></div>
        <button type="button" class="btn btn-outline-light btn-sm no-print" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir / PDF</button>
    </div>
    <div id="editaHint" class="small no-print px-3 pt-2" style="display:none;color:#e0a422"><i class="bi bi-exclamation-triangle"></i> Lo resaltado en amarillo son datos por completar. Edítalos arriba (busca <code>[EDITA: …]</code>) y guarda.</div>
    <div id="docPaper" style="background:#fff;color:#1a1a1a;padding:40px 46px;line-height:1.6;max-width:820px;margin:0 auto">
        {!! old('terms', $contract->terms) !!}
    </div>
</div>

<style>
    #docPaper h3{ font-size:19px; text-align:center; margin:0 0 6px }
    #docPaper h4{ font-size:15px; margin:18px 0 4px; color:#111 }
    #docPaper p{ margin:0 0 8px; font-size:14px; text-align:justify }
    #docPaper b{ color:#000 }
    #docPaper mark.edita{ background:#fff3b0; color:#6b4e00; padding:0 3px; border-radius:3px; font-weight:600 }
    @media print{ #docPaper mark.edita{ background:#ffe9a8 !important; -webkit-print-color-adjust:exact; print-color-adjust:exact } }
    @media print{
        body *{ visibility:hidden }
        #docCard, #docCard *{ visibility:visible }
        #docCard{ position:absolute; left:0; top:0; width:100%; border:0 }
        #docCard .no-print, #docCard > div:first-child{ display:none !important }
        #docPaper{ box-shadow:none; max-width:100% }
    }
</style>

<script>
    (function(){
        var paper = document.getElementById('docPaper'); if(!paper) return;
        // Resalta los campos por completar [EDITA: ...]
        var n = 0;
        paper.innerHTML = paper.innerHTML.replace(/\[EDITA:[^\]]*\]/g, function(m){ n++; return '<mark class="edita">'+m+'</mark>'; });
        var badge = document.getElementById('editaCount'), hint = document.getElementById('editaHint');
        if(n > 0){
            if(badge){ badge.textContent = n + (n===1 ? ' dato por completar' : ' datos por completar'); badge.style.display=''; }
            if(hint){ hint.style.display=''; }
        }
    })();
</script>
@endsection
