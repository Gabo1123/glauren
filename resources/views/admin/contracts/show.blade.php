@extends('layouts.admin')
@section('title', 'Contrato '.$contract->code)

@section('content')
<a href="{{ route('admin.contracts.index') }}" class="text-secondary small text-decoration-none"><i class="bi bi-arrow-left"></i> Contratos</a>
<div class="d-flex justify-content-between align-items-start my-3 flex-wrap gap-2">
    <div>
        <h3 class="mb-1">{{ $contract->code }}</h3>
        <div class="text-secondary">{{ $contract->school?->name }} · {{ $contract->year }} · {{ $contract->jacketType?->name ?? 'Sin tipo' }}</div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @php $schoolWa = $contract->school?->contact_phone ? preg_replace('/\D/','',$contract->school->contact_phone) : null; if($schoolWa && strlen($schoolWa)===10) $schoolWa='57'.$schoolWa; @endphp
        @if($schoolWa && $contract->sign_token && $contract->contract_status !== 'firmado')
            <a href="https://wa.me/{{ $schoolWa }}?text={{ urlencode('Hola '.$contract->school->name.'! Aquí está el contrato de la promoción ('.$contract->code.') para revisar y firmar en línea: '.route('contrato.firmar', $contract->sign_token)) }}" target="_blank" rel="noopener" class="btn btn-sm" style="background:#25d366;color:#04240f;font-weight:700"><i class="bi bi-whatsapp"></i> Enviar para firmar</a>
        @endif
        @if($schoolWa)
            <a href="https://wa.me/{{ $schoolWa }}?text={{ urlencode('Hola '.$contract->school->name.'! Tu promoción (contrato '.$contract->code.') va en la etapa: '.$contract->stageLabel().'. Míralo aquí: '.route('portal.login')) }}" target="_blank" rel="noopener" class="btn btn-sm" style="background:#25d366;color:#04240f;font-weight:600"><i class="bi bi-whatsapp"></i> Avisar al colegio</a>
        @endif
        <button type="button" class="btn btn-sm btn-success" onclick="var j=document.getElementById('joinForm');if(j){j.classList.remove('d-none');document.getElementById('alumnos').scrollIntoView();}"><i class="bi bi-qr-code"></i> Compartir registro</button>
        <a href="{{ route('admin.contracts.contract', $contract) }}" class="btn btn-primary btn-sm"><i class="bi bi-file-earmark-text"></i> Contrato / Firma</a>
        <a href="{{ route('admin.contracts.edit', $contract) }}" class="btn btn-outline-light btn-sm"><i class="bi bi-pencil"></i> Editar</a>
        <form method="POST" action="{{ route('admin.contracts.destroy', $contract) }}" onsubmit="return confirm('¿Eliminar contrato?')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button></form>
    </div>
</div>

@php
    // Línea de progreso del contrato (contratación → producción → entrega)
    $cs = $contract->contract_status; $ps = $contract->production_status;
    $flow = ['Borrador','Enviado','Firmado','En producción','Listo','Entregado'];
    $step = $cs === 'enviado' ? 1 : ($cs === 'firmado' ? 2 : 0);
    if ($cs === 'firmado') {
        if (in_array($ps, ['toma_medidas','en_produccion','control_calidad'], true)) $step = 3;
        elseif ($ps === 'listo') $step = 4;
        elseif ($ps === 'entregado') $step = 5;
    }
    $nextHint = [
        0 => 'Siguiente: revisa los términos y pulsa «Contrato / Firma» para generar el enlace y enviarlo al colegio.',
        1 => 'Siguiente: el colegio abre el enlace y firma. Puedes reenviárselo con «Enviar para firmar».',
        2 => 'Firmado ✓. Siguiente: agrega/importa los alumnos y toma sus medidas.',
        3 => 'En producción. Sube fotos del proceso y gestiona los pagos.',
        4 => 'Listo para entregar. Coordina la entrega con el colegio.',
        5 => 'Entregado ✓. ¡Promoción completada!',
    ][$step] ?? '';
@endphp
<div class="card p-3 mb-3">
    <div class="cflow">
        @foreach($flow as $i => $label)
            <div class="cflow-step {{ $i < $step ? 'done' : ($i === $step ? 'now' : '') }}">
                <div class="cflow-dot">{{ $i < $step ? '✓' : $i+1 }}</div>
                <div class="cflow-lbl">{{ $label }}</div>
            </div>
            @if(!$loop->last)<div class="cflow-bar {{ $i < $step ? 'done' : '' }}"></div>@endif
        @endforeach
    </div>
    <div class="small text-secondary mt-2"><i class="bi bi-signpost-2"></i> {{ $nextHint }}</div>
</div>

{{-- Resumen de un vistazo --}}
@php
    $stuAll  = $contract->students;
    $stuPaid = $stuAll->where('payment_status','pagado')->count();
    $stuRev  = $stuAll->where('payment_status','en_revision')->count();
    $stuTot  = $stuAll->count();
    $stuMeasured = $stuAll->filter(fn($s)=>$s->hasMeasurements())->count();
    // Abonaron: no están pagados ni en revisión, pero ya entregaron algo (primer 50%)
    $stuAbonoCol = $stuAll->filter(fn($s)=>!in_array($s->payment_status,['pagado','en_revision'],true) && (float)$s->amount_paid > 0);
    $stuAbono = $stuAbonoCol->count();
    $abonoMonto = (float) $stuAbonoCol->sum('amount_paid');
    $stuPend = max(0, $stuTot - $stuPaid - $stuRev - $stuAbono);
    $payPct  = $stuTot ? round($stuPaid / $stuTot * 100) : 0;
    $eta     = method_exists($contract,'deliveryDate') ? $contract->deliveryDate() : null;
    $signedN = $contract->signers->whereNotNull('signed_at')->count();
    $signTot = $contract->signers->count();
    $gmoney  = fn($v)=>'$'.number_format((float)$v,0,',','.');
    $saldo   = method_exists($contract,'totalValue') ? max(0,$contract->totalValue()-$contract->paidValue()) : null;
@endphp
<div class="card p-3 mb-3 glance">
    <div class="g-item"><div class="k">Estado</div><div class="v" style="color:var(--g-gold)">{{ $contract->stageLabel() }}</div></div>
    <div class="g-item"><div class="k">Alumnos</div><div class="v">{{ $stuTot }}</div></div>
    <div class="g-item" title="Alumnos con medidas tomadas — la cantidad real que va en el contrato"><div class="k">En contrato (con medidas)</div><div class="v" style="color:var(--g-gold)">{{ $stuMeasured }}</div></div>
    <div class="g-item"><div class="k">Pagaron</div><div class="v" style="color:var(--g-ok)">{{ $stuPaid }}/{{ $stuTot }} · {{ $payPct }}%</div></div>
    <div class="g-item" title="Pagaron una parte (primer 50%)"><div class="k">Abonaron</div><div class="v" style="color:var(--g-warn)">{{ $stuAbono }}</div></div>
    <div class="g-item"><div class="k">Saldo</div><div class="v">{{ $saldo!==null ? $gmoney($saldo) : '—' }}</div></div>
    <div class="g-item"><div class="k">Entrega</div><div class="v">{{ $eta ? $eta->locale('es')->isoFormat('D MMM YYYY') : ($contract->hasDeposit() && !$contract->halfPaid() ? 'Al recibir 50%' : 'Por definir') }}</div></div>
    <div class="g-item"><div class="k">Firmas</div><div class="v">{{ $signTot ? $signedN.'/'.$signTot : '—' }}</div></div>
</div>

{{-- Menú de secciones (fijo) --}}
<div class="sec-nav" id="secNav">
    <a href="#resumen">Resumen</a>
    <a href="#alumnos">Alumnos ({{ $stuTot }})</a>
    @if($contract->jacketType)<a href="#prodSheet">Materiales</a>@endif
    <a href="#fotos">Fotos</a>
    <a href="#muro">Muro</a>
    <a href="#firmas">Firmas</a>
    <a href="#mensajes">Mensajes</a>
</div>

<style>
    .cflow{ display:flex; align-items:center; }
    .glance{ display:grid; grid-template-columns:repeat(6,1fr); gap:10px; }
    @media(max-width:820px){ .glance{ grid-template-columns:repeat(3,1fr); } }
    @media(max-width:480px){ .glance{ grid-template-columns:repeat(2,1fr); } }
    .glance .g-item{ background:var(--g-surface-2); border:1px solid var(--g-line); border-radius:10px; padding:9px 12px; }
    .glance .k{ font-size:10.5px; text-transform:uppercase; letter-spacing:.05em; color:var(--g-muted); }
    .glance .v{ font-family:var(--g-font-display); font-weight:700; font-size:17px; line-height:1.15; margin-top:2px; }
    .sec-nav{ position:sticky; top:0; z-index:25; display:flex; gap:6px; flex-wrap:wrap; background:var(--g-ink); padding:9px 0; margin-bottom:6px; border-bottom:1px solid var(--g-line); }
    .sec-nav a{ font-size:13px; color:var(--g-muted); text-decoration:none; padding:6px 13px; border-radius:999px; border:1px solid var(--g-line); white-space:nowrap; transition:var(--g-t); }
    .sec-nav a:hover,.sec-nav a.on{ color:#1a1405; background:var(--g-gold); border-color:var(--g-gold); }
    .sec-anchor{ scroll-margin-top:60px; }
    .cflow-step{ display:flex; flex-direction:column; align-items:center; gap:6px; flex-shrink:0; }
    .cflow-dot{ width:34px; height:34px; border-radius:50%; display:grid; place-items:center; font-family:var(--g-font-display); font-weight:800; font-size:14px; background:var(--g-surface-3); color:var(--g-muted); border:2px solid var(--g-line); }
    .cflow-lbl{ font-size:11px; color:var(--g-muted); text-transform:uppercase; letter-spacing:.04em; text-align:center; white-space:nowrap; }
    .cflow-step.done .cflow-dot{ background:rgba(37,211,102,.18); color:var(--g-ok); border-color:var(--g-ok); }
    .cflow-step.now .cflow-dot{ background:var(--g-gold); color:#1a1405; border-color:var(--g-gold); }
    .cflow-step.now .cflow-lbl{ color:var(--g-gold); font-weight:700; }
    .cflow-bar{ flex:1; height:3px; background:var(--g-line); margin:0 6px; margin-bottom:22px; border-radius:2px; }
    .cflow-bar.done{ background:var(--g-ok); }
    @media(max-width:640px){ .cflow-lbl{ display:none; } .cflow-bar{ margin-bottom:0; } }
</style>

{{-- Capacidad del taller en el mes de entrega --}}
@if($capacity && $capacity['configured'])
    <div class="alert {{ $capacity['over'] ? 'alert-danger' : ($capacity['pct'] >= 85 ? 'alert-warning' : 'alert-secondary') }} d-flex justify-content-between align-items-center flex-wrap gap-2 py-2 mb-3">
        <div class="small">
            <i class="bi bi-calendar3-range"></i> Entrega en <b>{{ $capacity['month'] }}</b>: el taller queda en <b>{{ $capacity['after'] }}/{{ $capacity['capacity'] }}</b> prendas ({{ $capacity['pct'] }}%) con las {{ $capacity['units'] }} de este contrato.
            @if($capacity['over']) <b>Ese mes está sobrevendido.</b>@if($capacity['suggest']) Hay cupo en <b>{{ $capacity['suggest'] }}</b>.@endif @endif
        </div>
        <a href="{{ route('admin.capacity.index') }}" class="small">Ver capacidad →</a>
    </div>
@endif

{{-- Resumen financiero --}}
<div class="card p-4 mb-4 sec-anchor" id="resumen">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="g-card__title mb-0" style="color:var(--g-gold)"><i class="bi bi-cash-stack"></i> Resumen financiero</div>
        <div class="d-flex gap-2 flex-wrap">
            @php
                $pendCount = $contract->students->where('payment_status','!=','pagado')->count();
                $schoolWaPay = $contract->school?->contact_phone ? preg_replace('/\D/','',$contract->school->contact_phone) : null;
                if($schoolWaPay && strlen($schoolWaPay)===10) $schoolWaPay='57'.$schoolWaPay;
            @endphp
            @if($schoolWaPay && $pendCount > 0)
                <a href="https://wa.me/{{ $schoolWaPay }}?text={{ urlencode('Hola '.$contract->school->name.'! Recordatorio de pago del contrato '.$contract->code.': quedan '.$pendCount.' alumno(s) por pagar (total $'.number_format($fin['pending'],0,',','.').'). Pueden pagar en línea buscando su documento en: '.route('seguimiento')) }}" target="_blank" rel="noopener" class="btn btn-sm" style="background:#25d366;color:#04240f;font-weight:600"><i class="bi bi-whatsapp"></i> Recordar al colegio</a>
            @endif
            @php $studWithPhone = $contract->students->whereNotNull('phone')->where('payment_status','!=','pagado')->count(); @endphp
            @if($studWithPhone > 0)
                <form method="POST" action="{{ route('admin.reminders.students', $contract) }}" class="d-inline" onsubmit="return confirm('¿Enviar recordatorio de abono por WhatsApp a {{ $studWithPhone }} estudiante(s)?')">@csrf
                    <button class="btn btn-sm" style="background:#25d366;color:#04240f;font-weight:600"><i class="bi bi-cash-coin"></i> Recordar abono a estudiantes ({{ $studWithPhone }})</button>
                </form>
            @endif
            <a href="{{ route('admin.expenses.create') }}" class="btn btn-outline-light btn-sm"><i class="bi bi-plus-lg"></i> Registrar gasto</a>
        </div>
    </div>
    <div class="row g-3 text-center">
        <div class="col-6 col-lg-3">
            <div style="border:1px solid var(--g-line);border-radius:10px;padding:14px">
                <div class="small text-secondary">Ingresos esperados</div>
                <div style="font-family:var(--g-font-display);font-size:24px">${{ number_format($fin['expected'],0,',','.') }}</div>
                <div class="small" style="color:var(--g-ok)">Recibido: ${{ number_format($fin['received'],0,',','.') }}@if($fin['deposit'] > 0) <span class="text-secondary">(incl. anticipo)</span>@endif</div>
                @if(($fin['abonado'] ?? 0) > 0)<div class="small" style="color:var(--g-warn)">De eso, abonos parciales: ${{ number_format($fin['abonado'],0,',','.') }}</div>@endif
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div style="border:1px solid var(--g-line);border-radius:10px;padding:14px">
                <div class="small text-secondary">Gastos del contrato</div>
                <div style="font-family:var(--g-font-display);font-size:24px;color:#e0736b">${{ number_format($fin['expenses'],0,',','.') }}</div>
                <div class="small text-secondary">Facturas asignadas</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div style="border:1px solid {{ $fin['profit']>=0 ? 'rgba(37,211,102,.4)' : 'rgba(224,115,107,.4)' }};border-radius:10px;padding:14px">
                <div class="small text-secondary">Utilidad estimada</div>
                <div style="font-family:var(--g-font-display);font-size:24px;color:{{ $fin['profit']>=0 ? 'var(--g-ok)' : '#e0736b' }}">${{ number_format($fin['profit'],0,',','.') }}</div>
                <div class="small text-secondary">Margen {{ $fin['margin'] }}%</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div style="border:1px solid var(--g-line);border-radius:10px;padding:14px">
                <div class="small text-secondary">Pendiente de cobro</div>
                <div style="font-family:var(--g-font-display);font-size:24px;color:var(--g-warn)">${{ number_format($fin['pending'],0,',','.') }}</div>
                <div class="small text-secondary">{{ $contract->students->where('payment_status','!=','pagado')->count() }} alumno(s)</div>
            </div>
        </div>
    </div>
    <div class="small text-secondary mt-2">Ingresos = valor por alumno. Gastos = facturas asignadas a este contrato en <a href="{{ route('admin.expenses.index') }}">Gastos</a>. Utilidad = ingresos esperados − gastos.</div>
</div>

{{-- Anticipo del colegio --}}
@php
    $dst = $contract->depositStatus();
    $dColor = ['pagado' => '#25d366', 'en_revision' => '#4ea1ff', 'parcial' => '#e9b83f', 'pendiente' => '#e9b83f'][$dst] ?? 'var(--g-muted)';
    $suggestDep = (int) (round((float) ($contract->contract_total ?: $fin['expected']) * (int) \App\Modules\Chaquetas\Models\Setting::get('deposit_percent', '30') / 100 / 1000) * 1000);
@endphp
<div class="card p-4 mb-4" id="anticipo" style="border-color:{{ $dst === 'en_revision' ? 'rgba(78,161,255,.5)' : 'var(--g-line)' }}">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="g-card__title mb-0" style="color:var(--g-gold)"><i class="bi bi-safe"></i> Anticipo del colegio</div>
        <span class="badge" style="background:{{ $dColor }};color:#111">{{ $contract->depositLabel() }}</span>
    </div>
    <div class="row g-3 align-items-start">
        <div class="col-md-4">
            <div class="small text-secondary">Anticipo pedido</div>
            <div style="font-family:var(--g-font-display);font-size:26px">{{ $contract->hasDeposit() ? '$'.number_format((float) $contract->deposit_amount, 0, ',', '.') : '—' }}</div>
            @if($contract->hasDeposit())
                <div class="small" style="color:{{ $dColor }}">Pagado: ${{ number_format((float) $contract->deposit_paid, 0, ',', '.') }}@if($contract->depositDue() > 0) · falta ${{ number_format($contract->depositDue(), 0, ',', '.') }}@endif</div>
                @if($contract->deposit_paid_at)<div class="small text-secondary">{{ $contract->deposit_paid_at->format('d/m/Y') }}@if($contract->deposit_method) · {{ $contract->deposit_method }}@endif</div>@endif
            @endif
            <form method="POST" action="{{ route('admin.contracts.deposit', $contract) }}" class="input-group input-group-sm mt-2">
                @csrf @method('PUT')
                <span class="input-group-text">$</span>
                <input type="number" name="deposit_amount" min="0" step="any" class="form-control" value="{{ $contract->deposit_amount ? (int) $contract->deposit_amount : '' }}" placeholder="{{ $suggestDep ?: 'Valor' }}">
                <button class="btn btn-outline-light">{{ $contract->hasDeposit() ? 'Cambiar' : 'Pedir' }}</button>
            </form>
            @unless($contract->hasDeposit())<div class="small text-secondary mt-1">Sugerido: ${{ number_format($suggestDep, 0, ',', '.') }} ({{ \App\Modules\Chaquetas\Models\Setting::get('deposit_percent', '30') }}% del contrato).</div>@endunless
        </div>
        @if($contract->hasDeposit())
            <div class="col-md-8">
                @if($dst === 'en_revision' && $contract->deposit_proof)
                    <div class="p-3 mb-2" style="background:rgba(78,161,255,.08);border:1px solid rgba(78,161,255,.35);border-radius:8px">
                        <div class="small mb-2"><i class="bi bi-receipt"></i> El colegio subió el comprobante el {{ $contract->deposit_declared_at->format('d/m/Y H:i') }}.
                            <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($contract->deposit_proof) }}" target="_blank" class="fw-bold">Ver comprobante →</a></div>
                        <div class="d-flex gap-2 flex-wrap">
                            <form method="POST" action="{{ route('admin.contracts.deposit', $contract) }}">@csrf @method('PUT')
                                <input type="hidden" name="paid" value="{{ (int) $contract->deposit_amount }}"><input type="hidden" name="method" value="Transferencia (comprobante)">
                                <button class="btn btn-success btn-sm"><i class="bi bi-check2-circle"></i> Aprobar ${{ number_format((float) $contract->deposit_amount, 0, ',', '.') }}</button>
                            </form>
                            <form method="POST" action="{{ route('admin.contracts.deposit.reject', $contract) }}" onsubmit="return confirm('¿Rechazar el comprobante?')">@csrf
                                <button class="btn btn-outline-danger btn-sm">No corresponde</button>
                            </form>
                        </div>
                    </div>
                @endif
                @if($dst !== 'pagado')
                    <form method="POST" action="{{ route('admin.contracts.deposit', $contract) }}" class="row g-2 align-items-end">
                        @csrf @method('PUT')
                        <div class="col-sm-4"><label class="form-label small mb-1">Valor recibido</label><input type="number" name="paid" min="0" step="any" class="form-control form-control-sm" value="{{ (int) $contract->deposit_amount }}" required></div>
                        <div class="col-sm-3"><label class="form-label small mb-1">Fecha</label><input type="date" name="paid_at" class="form-control form-control-sm" value="{{ today()->toDateString() }}"></div>
                        <div class="col-sm-3"><label class="form-label small mb-1">Medio</label><select name="method" class="form-select form-select-sm"><option>Transferencia</option><option>Nequi</option><option>Daviplata</option><option>Consignación</option></select></div>
                        <div class="col-sm-2"><button class="btn btn-primary btn-sm w-100">Registrar</button></div>
                    </form>
                    <div class="small text-secondary mt-2">El colegio ve el anticipo en su portal, con tu cuenta y un botón para subir el comprobante.</div>
                @else
                    <div class="small" style="color:#25d366"><i class="bi bi-check2-circle"></i> Anticipo completo. Se suma a lo recibido del contrato y a la cartera.</div>
                @endif
            </div>
        @endif
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card p-4 h-100 d-flex flex-column">
            <div class="g-card__title" style="color:var(--g-gold)">Estado de fabricación</div>
            <form method="POST" action="{{ route('admin.contracts.status', $contract) }}" class="d-flex gap-2 align-items-center">
                @csrf @method('PUT')
                <select name="production_status" class="form-select">
                    @foreach($stages as $k=>$label)<option value="{{ $k }}" {{ $contract->production_status==$k?'selected':'' }}>{{ $label }}</option>@endforeach
                </select>
                <button class="btn btn-primary text-nowrap"><i class="bi bi-check-lg"></i> Actualizar</button>
            </form>
            <div class="text-secondary small mt-auto pt-3">Este estado es el que ve el alumno en su seguimiento.</div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card p-4 h-100">
            <div class="g-card__title" style="color:var(--g-gold)">Agregar alumno</div>
            <form method="POST" action="{{ route('admin.students.store', $contract) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small mb-1" style="color:var(--g-bone)">Tarjeta de identidad <span class="text-danger">*</span></label>
                        <input type="text" name="document" class="form-control form-control-sm" placeholder="Ej. 1012345678" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-1" style="color:var(--g-bone)">Nombre completo <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control form-control-sm" placeholder="Ej. Valentina Ríos" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" style="color:var(--g-bone)">Sexo</label>
                        <select name="gender" class="form-select form-select-sm"><option value="">—</option><option value="hombre">Hombre</option><option value="mujer">Mujer</option></select>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" style="color:var(--g-bone)">Apodo</label>
                        <input type="text" name="nickname" class="form-control form-control-sm" placeholder="Para bordar">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" style="color:var(--g-bone)">Talla</label>
                        <input type="text" name="size" class="form-control form-control-sm" placeholder="S / M / L">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" style="color:var(--g-bone)">Combo</label>
                        <select name="combo" class="form-select form-select-sm">
                            @foreach(\App\Modules\Chaquetas\Models\Student::COMBOS as $ck => $cc)
                                <option value="{{ $ck }}" {{ $contract->defaultCombo() === $ck ? 'selected' : '' }}>{{ $cc['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap mt-3">
                    <button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Agregar alumno</button>
                    <span class="text-secondary small"><i class="bi bi-info-circle"></i> Las medidas se completan al editar el alumno.</span>
                </div>
            </form>
        </div>
    </div>
</div>

@php
    // Cuenta prendas según el combo de cada alumno
    $garmentCounts = ['chaqueta' => 0, 'buzo' => 0, 'polo' => 0, 'gorra' => 0];
    foreach ($contract->students as $st) {
        foreach ($st->garmentUnits() as $g => $qty) {
            if (isset($garmentCounts[$g])) $garmentCounts[$g] += $qty;
        }
    }
    $usedGarments = array_filter($garmentCounts, fn ($n) => $n > 0);
    if (empty($usedGarments)) {
        $usedGarments = ['chaqueta' => max($contract->students->count(), 1)];
    }
    $GMETA = \App\Modules\Chaquetas\Models\Student::GARMENTS;
@endphp
<div class="card p-4 mt-4 sec-anchor" id="prodSheet">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="g-card__title mb-0" style="color:var(--g-gold)"><i class="bi bi-rulers"></i> Materiales a comprar @if($contract->jacketType)· {{ $contract->jacketType->name }}@endif</div>
        <button type="button" onclick="window.print()" class="btn btn-outline-light btn-sm no-print"><i class="bi bi-printer"></i> Imprimir</button>
    </div>

    @if(! $contract->jacketType)
        <p class="text-secondary small mb-0">Asigna un tipo de chaqueta al contrato para calcular los materiales.</p>
    @else
        <div class="d-flex align-items-end gap-3 mb-3 flex-wrap no-print">
            <div>
                <label class="form-label small mb-1">Desperdicio en telas (%)</label>
                <input type="number" id="waste" value="12" min="0" max="60" class="form-control form-control-sm" style="width:120px">
                <div class="small text-secondary">Merma por cortes/encogido</div>
            </div>
            <div class="ms-auto text-end">
                <div class="small text-secondary">Prendas del contrato</div>
                <div class="fw-semibold">
                    @foreach($usedGarments as $gk => $gn)<span class="me-2">{{ $GMETA[$gk]['icon'] ?? '' }} {{ $gn }} {{ $GMETA[$gk]['label'] ?? $gk }}</span>@endforeach
                </div>
            </div>
        </div>
        <div class="d-none d-print-block mb-2"><b>{{ $contract->code }}</b> · {{ $contract->school?->name }} · @foreach($usedGarments as $gk => $gn){{ $gn }} {{ $GMETA[$gk]['label'] ?? $gk }}@if(!$loop->last) · @endif @endforeach</div>

        @foreach($usedGarments as $gk => $gn)
            @php $comps = $contract->materialsFor($gk); $meta = $GMETA[$gk] ?? ['label' => $gk, 'icon' => '']; @endphp
            <div class="mat-sheet mb-4" data-garment="{{ $gk }}">
                <div class="d-flex align-items-end gap-3 flex-wrap mb-2" style="border-bottom:1px solid var(--g-line);padding-bottom:8px">
                    <div class="fw-bold" style="font-size:16px">{{ $meta['icon'] }} {{ $meta['label'] }}</div>
                    <div class="no-print">
                        <label class="form-label small mb-0 text-secondary">Nº de prendas</label>
                        <input type="number" value="{{ $gn }}" min="0" class="form-control form-control-sm mat-count" style="width:90px">
                    </div>
                    <div class="d-none d-print-block"><b>{{ $gn }}</b> prenda(s)</div>
                    <div class="ms-auto text-end">
                        <span class="text-secondary small">Gasto de esta prenda</span>
                        <div class="fw-bold sheet-cost" style="color:var(--g-gold);font-size:17px">—</div>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.contracts.materials', $contract) }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="garment" value="{{ $gk }}">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr>
                                <th style="min-width:170px">Material</th>
                                <th class="text-center" style="min-width:150px">Por prenda</th>
                                <th class="text-end">A comprar<span class="text-secondary">*</span></th>
                                <th class="text-end" style="width:130px">$ / unidad</th>
                                <th class="text-end">Subtotal</th>
                                <th class="no-print" style="width:36px"></th>
                            </tr></thead>
                            <tbody class="mat-body">
                            @foreach($comps as $cp)
                                @php $u = $cp['unit'] ?? 'u'; $cost = (int) ($cp['cost'] ?? 0); $qv = rtrim(rtrim(number_format((float) $cp['qty'], 2, '.', ''), '0'), '.'); @endphp
                                <tr class="mat-row">
                                    <td><input type="text" name="name[]" value="{{ $cp['name'] }}" class="form-control form-control-sm" required></td>
                                    <td class="text-center">
                                        <div class="d-inline-flex gap-1">
                                            <input type="number" step="0.01" min="0" name="qty[]" value="{{ $qv }}" class="form-control form-control-sm mat-qty" style="width:78px">
                                            <select name="unit[]" class="form-select form-select-sm mat-unit" style="width:66px">
                                                <option value="m" {{ $u==='m'?'selected':'' }}>m</option>
                                                <option value="u" {{ $u==='u'?'selected':'' }}>u</option>
                                            </select>
                                        </div>
                                    </td>
                                    <td class="text-end prod-buy fw-semibold">—</td>
                                    <td class="text-end"><input type="number" step="1" min="0" name="cost[]" value="{{ $cost }}" class="form-control form-control-sm mat-cost text-end" style="width:118px"></td>
                                    <td class="text-end fw-bold prod-sub" style="color:var(--g-gold)">—</td>
                                    <td class="no-print text-end"><button type="button" class="btn btn-sm btn-outline-danger mat-del" title="Quitar"><i class="bi bi-x"></i></button></td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot>
                                <tr style="border-top:1px solid var(--g-line)"><td colspan="4" class="text-end text-secondary">Total de tela</td><td class="text-end sheet-tela">—</td><td class="no-print"></td></tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="d-flex gap-2 mt-2 no-print">
                        <button type="button" class="btn btn-outline-light btn-sm addMat"><i class="bi bi-plus-lg"></i> Agregar material</button>
                        <button class="btn btn-primary btn-sm ms-auto"><i class="bi bi-save"></i> Guardar materiales de {{ $meta['label'] }}</button>
                    </div>
                </form>
            </div>
        @endforeach

        <div class="d-flex justify-content-between align-items-center" style="border-top:2px solid var(--g-gold);padding-top:12px">
            <div class="fw-bold" style="font-size:16px">Total de la compra (todas las prendas)</div>
            <div class="fw-bold" id="grandCost" style="color:var(--g-gold);font-size:20px">—</div>
        </div>
        <div class="text-secondary small mt-2 no-print">* Las telas (<b>m</b>) incluyen el % de desperdicio; las unidades (<b>u</b>) se redondean hacia arriba. Los materiales y costos se guardan <b>solo para este contrato</b> ({{ $contract->code }}) — no afectan a otros.</div>
    @endif
</div>

@if($contract->jacketType)
<style>
    @media print{
        body *{visibility:hidden}
        #prodSheet,#prodSheet *{visibility:visible}
        #prodSheet{position:absolute;left:0;top:0;width:100%}
        #prodSheet .no-print,#prodSheet .mat-del{display:none!important}
        #prodSheet input,#prodSheet select{border:none!important;background:transparent!important;padding:0!important;color:#000!important;-webkit-appearance:none;appearance:none;width:auto!important;text-align:inherit}
        #prodSheet *{color:#000!important}
        body{background:#fff!important}
    }
</style>
<script>
(function(){
    var wp=document.getElementById('waste');
    var sheets=Array.prototype.slice.call(document.querySelectorAll('.mat-sheet'));
    function fmtN(n){return (Math.round(n*100)/100).toLocaleString('es-CO');}
    function fmtCOP(n){return '$'+Math.round(n).toLocaleString('es-CO');}
    function newRow(){
        var tr=document.createElement('tr'); tr.className='mat-row';
        tr.innerHTML='<td><input type="text" name="name[]" class="form-control form-control-sm" placeholder="Nuevo material" required></td>'+
            '<td class="text-center"><div class="d-inline-flex gap-1"><input type="number" step="0.01" min="0" name="qty[]" value="1" class="form-control form-control-sm mat-qty" style="width:78px"><select name="unit[]" class="form-select form-select-sm mat-unit" style="width:66px"><option value="m">m</option><option value="u" selected>u</option></select></div></td>'+
            '<td class="text-end prod-buy fw-semibold">—</td>'+
            '<td class="text-end"><input type="number" step="1" min="0" name="cost[]" value="0" class="form-control form-control-sm mat-cost text-end" style="width:118px"></td>'+
            '<td class="text-end fw-bold prod-sub" style="color:var(--g-gold)">—</td>'+
            '<td class="no-print text-end"><button type="button" class="btn btn-sm btn-outline-danger mat-del" title="Quitar"><i class="bi bi-x"></i></button></td>';
        return tr;
    }
    function calcSheet(sheet){
        var n=parseFloat(sheet.querySelector('.mat-count').value)||0,
            w=(parseFloat(wp.value)||0)/100, tela=0, cost=0;
        sheet.querySelectorAll('.mat-row').forEach(function(row){
            var q=parseFloat(row.querySelector('.mat-qty').value)||0,
                unit=row.querySelector('.mat-unit').value||'u',
                c=parseFloat(row.querySelector('.mat-cost').value)||0,
                total=q*n, buy;
            if(unit==='m'||unit==='cm'){ buy=Math.ceil(total*(1+w)); tela+=buy; }
            else { buy=Math.ceil(total); }
            row.querySelector('.prod-buy').textContent=fmtN(buy)+' '+unit;
            var sub=buy*c; cost+=sub;
            row.querySelector('.prod-sub').textContent=fmtCOP(sub);
            row.classList.toggle('text-secondary', q<=0);
        });
        sheet.querySelector('.sheet-tela').textContent=fmtN(tela)+' m';
        sheet.querySelector('.sheet-cost').textContent=fmtCOP(cost);
        return cost;
    }
    function calcAll(){
        var grand=0;
        sheets.forEach(function(s){ grand+=calcSheet(s); });
        document.getElementById('grandCost').textContent=fmtCOP(grand);
    }
    wp.addEventListener('input',calcAll);
    sheets.forEach(function(sheet){
        sheet.addEventListener('input',calcAll);
        sheet.addEventListener('click',function(e){
            var del=e.target.closest('.mat-del');
            if(del){ del.closest('tr').remove(); calcAll(); return; }
            var add=e.target.closest('.addMat');
            if(add){ sheet.querySelector('.mat-body').appendChild(newRow()); calcAll(); }
        });
    });
    calcAll();
})();
</script>
@endif

<div class="card p-4 mt-4 sec-anchor" id="fotos">
    <div class="g-card__title" style="color:var(--g-gold)">Fotos del proceso (las ve el alumno y el colegio)</div>
    <form method="POST" action="{{ route('admin.contracts.photos.store', $contract) }}" enctype="multipart/form-data" class="row g-2 align-items-end mb-3">
        @csrf
        <div class="col-md-5"><label class="form-label small">Fotos (puedes elegir varias)</label><input type="file" name="photos[]" class="form-control form-control-sm" accept="image/*" multiple required></div>
        <div class="col-md-3"><label class="form-label small">Etapa</label><select name="phase" class="form-select form-select-sm"><option value="diseno">🎨 Diseño final (lo ven todos)</option><option value="proceso">Proceso</option><option value="final">Final</option></select></div>
        <div class="col-md-3"><label class="form-label small">Descripción (opcional)</label><input type="text" name="caption" class="form-control form-control-sm"></div>
        <div class="col-md-1"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-upload"></i></button></div>
    </form>
    @if($contract->photos->count())
        <div class="row g-2">
            @foreach($contract->photos as $ph)
                <div class="col-6 col-md-3">
                    <div style="position:relative">
                        <img src="{{ $ph->url() }}" style="width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px;border:1px solid var(--g-line)">
                        <span class="badge bg-{{ $ph->phase=='final'?'success':'secondary' }}" style="position:absolute;top:6px;left:6px">{{ $ph->phase }}</span>
                        <form method="POST" action="{{ route('admin.contracts.photos.destroy', [$contract, $ph]) }}" style="position:absolute;top:6px;right:6px" onsubmit="return confirm('¿Eliminar foto?')">@csrf @method('DELETE')<button class="btn btn-sm btn-danger py-0 px-1"><i class="bi bi-x"></i></button></form>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-secondary small mb-0">Aún no hay fotos. Sube las del avance de producción.</p>
    @endif
</div>

<div class="card p-3 mt-4 sec-anchor" id="alumnos">
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <h5 class="mb-0">Alumnos <span class="text-secondary">({{ $contract->students->count() }})</span></h5>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.students.measures', $contract) }}" class="btn btn-sm btn-primary"><i class="bi bi-table"></i> Tomar medidas (tabla)</a>
            <a href="{{ route('admin.production.show', $contract) }}" class="btn btn-sm btn-outline-warning"><i class="bi bi-scissors"></i> Orden de producción</a>
            <a href="{{ route('admin.students.template', $contract) }}" class="btn btn-sm btn-outline-light"><i class="bi bi-filetype-csv"></i> Plantilla</a>
            <a href="{{ route('admin.students.export', $contract) }}" class="btn btn-sm btn-outline-light"><i class="bi bi-download"></i> Exportar</a>
            <button class="btn btn-sm btn-outline-light" type="button" onclick="document.getElementById('impForm').classList.toggle('d-none')"><i class="bi bi-upload"></i> Importar CSV</button>
            <button class="btn btn-sm btn-warning" type="button" onclick="document.getElementById('sizeForm').classList.toggle('d-none')"><i class="bi bi-rulers"></i> Formato de tallas</button>
            <button class="btn btn-sm btn-success" type="button" onclick="document.getElementById('joinForm').classList.toggle('d-none')"><i class="bi bi-qr-code"></i> Registro por QR / enlace</button>
        </div>
    </div>

    {{-- Auto-registro de alumnos: enlace + QR para enviarles --}}
    @php $joinUrl = route('join.show', $contract->joinToken()); @endphp
    <div id="joinForm" class="d-none mb-3 p-3" style="background:var(--g-surface-2);border:1px solid var(--g-line);border-radius:8px">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
            <div class="fw-semibold"><i class="bi bi-qr-code"></i> Que los alumnos se registren solos</div>
            <form method="POST" action="{{ route('admin.contracts.join.toggle', $contract) }}" class="d-flex align-items-center gap-2">
                @csrf @method('PUT')
                @if($contract->join_open)
                    <span class="badge bg-success"><i class="bi bi-unlock"></i> Registro abierto</span>
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-lock"></i> Cerrar registro</button>
                @else
                    <span class="badge bg-secondary"><i class="bi bi-lock-fill"></i> Registro cerrado</span>
                    <button class="btn btn-sm btn-success"><i class="bi bi-unlock"></i> Abrir registro</button>
                @endif
            </form>
        </div>
        <p class="small text-secondary mb-3">Comparte este enlace o el QR. Cada alumno entra, pone su <b>tarjeta de identidad y nombre</b>, y queda agregado al contrato automáticamente. (Tú luego tomas las medidas.) <b>Cuando ya no quieras más registros, ciérralo</b> para que nadie fuera de tiempo se meta por el link.</p>
        @unless($contract->join_open)<div class="alert alert-warning py-2 small"><i class="bi bi-lock-fill"></i> El registro está <b>cerrado</b>: quien abra el link verá "Registro cerrado" y no podrá agregarse.</div>@endunless
        <div class="d-flex gap-3 flex-wrap align-items-center">
            <div id="qrbox" style="background:#fff;padding:10px;border-radius:10px;width:150px;height:150px;display:grid;place-items:center"></div>
            <div style="flex:1;min-width:240px">
                <div class="small text-secondary mb-1">Enlace de registro</div>
                <div class="d-flex gap-2 flex-wrap">
                    <input type="text" readonly value="{{ $joinUrl }}" id="joinLink" class="form-control form-control-sm" style="max-width:360px;font-family:monospace">
                    <button type="button" class="btn btn-sm btn-outline-light" onclick="navigator.clipboard.writeText('{{ $joinUrl }}');this.innerHTML='<i class=\'bi bi-check2\'></i> Copiado'"><i class="bi bi-clipboard"></i> Copiar</button>
                    <a class="btn btn-sm btn-success" target="_blank" href="https://wa.me/?text={{ urlencode('¡Hola! Regístrate para la chaqueta de la promoción: '.$joinUrl) }}"><i class="bi bi-whatsapp"></i> Compartir por WhatsApp</a>
                </div>
                <div class="small text-secondary mt-2">Imprime el QR y pégalo en el salón, o mándalo por el grupo del curso.</div>
            </div>
        </div>
    </div>
    <div id="sizeForm" class="d-none mb-3 p-3" style="background:var(--g-surface-2);border:1px solid var(--g-line);border-radius:8px">
        <div class="fw-semibold mb-2"><i class="bi bi-rulers"></i> Tallas en Excel, en 3 pasos</div>
        <ol class="small text-secondary mb-3 ps-3">
            <li><b>Descarga el formato</b>: ya viene con los alumnos del curso (documento y nombre).</li>
            <li><b>Ábrelo en Excel</b> y llena Talla y medidas en cm (pecho, cintura, cadera, manga, talle). Puedes agregar alumnos nuevos al final con documento y nombre.</li>
            <li><b>Guárdalo como CSV</b> y súbelo aquí. Se actualiza cada alumno por su documento; las casillas vacías no borran nada.</li>
        </ol>
        <form method="POST" action="{{ route('admin.students.sizes.import', $contract) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-4"><a href="{{ route('admin.students.sizes.template', $contract) }}" class="btn btn-outline-light btn-sm w-100"><i class="bi bi-download"></i> 1. Descargar formato</a></div>
            <div class="col-md-5"><input type="file" name="file" class="form-control form-control-sm" accept=".csv,.txt" required></div>
            <div class="col-md-3"><button class="btn btn-warning btn-sm w-100"><i class="bi bi-upload"></i> 3. Subir tallas</button></div>
        </form>
    </div>
    <form id="impForm" method="POST" action="{{ route('admin.students.import', $contract) }}" enctype="multipart/form-data" class="d-none mb-3 p-3" style="background:var(--g-surface-2);border:1px solid var(--g-line);border-radius:8px">
        @csrf
        <div class="row g-2 align-items-end">
            <div class="col-md-8"><label class="form-label small">Archivo CSV (columnas: documento, nombre, sexo, apodo, talla)</label><input type="file" name="file" class="form-control form-control-sm" accept=".csv,.txt" required></div>
            <div class="col-md-4"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-check-lg"></i> Subir e importar</button></div>
        </div>
        <div class="small text-secondary mt-2">Descarga primero la <a href="{{ route('admin.students.template', $contract) }}">plantilla</a>, llénala en Excel y súbela. Los documentos repetidos se omiten.</div>
    </form>

    @if($stuTot)
    <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
        <span class="badge" style="background:rgba(201,165,75,.18);color:var(--g-gold)" title="Con medidas tomadas = la cantidad que va en el contrato">En contrato (con medidas): {{ $stuMeasured }}</span>
        <span class="badge bg-success">Pagaron: {{ $stuPaid }}</span>
        @if($stuAbono)<span class="badge" style="background:rgba(224,164,34,.9);color:#1a1405">Abonaron: {{ $stuAbono }} · ${{ number_format($abonoMonto,0,',','.') }}</span>@endif
        <span class="badge bg-warning text-dark">En revisión: {{ $stuRev }}</span>
        <span class="badge bg-secondary">Faltan: {{ $stuPend }}</span>
        <input type="text" id="stuSearch" class="form-control form-control-sm ms-auto" style="max-width:260px" placeholder="🔎 Buscar por nombre o documento…" oninput="(function(q){document.querySelectorAll('#stuTable tr.stu-row').forEach(function(r){r.style.display=r.textContent.toLowerCase().includes(q)?'':'none';});})(this.value.toLowerCase())">
    </div>
    @endif
    <div class="table-responsive">
        <table class="table align-middle mb-0" id="stuTable">
            <thead><tr><th>Documento</th><th>Nombre</th><th>Sexo</th><th>Talla</th><th>Medidas</th><th>Pago</th><th>WhatsApp / Avisos</th><th></th></tr></thead>
            <tbody>
            @forelse($contract->students as $st)
                <tr class="stu-row">
                    <td><code>{{ $st->document }}</code></td>
                    <td>{{ $st->name }} @if($st->nickname)<span class="text-secondary small">({{ $st->nickname }})</span>@endif</td>
                    <td class="text-secondary">{{ $st->gender ?? '—' }}</td>
                    <td>{{ $st->size ?: '—' }}</td>
                    <td>{!! $st->hasMeasurements() ? '<span class="badge bg-success">Sí</span>' : '<span class="badge bg-secondary">Faltan</span>' !!}</td>
                    <td>
                        @php
                            $stTotal = (float)($st->amount ?: $contract->price_per_unit ?: 0);
                            $stRec = $st->amount_paid !== null ? (float)$st->amount_paid : ($st->isPaid() ? $stTotal : 0);
                        @endphp
                        <div>
                            @if($st->isPaid())<span class="badge bg-success">Pagado</span>
                            @elseif($stRec > 0)<span class="badge bg-warning text-dark">Abono</span>
                            @else<span class="badge bg-secondary">Pendiente</span>@endif
                        </div>
                        <div class="small text-secondary">Recibido: ${{ number_format($stRec,0,',','.') }}@if($stTotal) / ${{ number_format($stTotal,0,',','.') }}@endif</div>
                        <details>
                            <summary class="small" style="cursor:pointer;color:var(--g-gold)">Registrar</summary>
                            <form method="POST" action="{{ route('admin.students.pay', [$contract, $st]) }}" class="mt-1">@csrf @method('PUT')
                                <div class="input-group input-group-sm mb-1" style="max-width:190px">
                                    <span class="input-group-text">$</span>
                                    <input type="number" name="amount_paid" step="any" min="0" value="{{ $stRec ?: '' }}" placeholder="recibido" class="form-control">
                                </div>
                                <div class="d-flex gap-1 flex-wrap">
                                    <button name="status" value="pagado" class="btn btn-sm btn-success py-0 px-2" title="Marcar pagado completo">✓ Pagado</button>
                                    <button class="btn btn-sm btn-outline-warning py-0 px-2" title="Guardar abono parcial">Abono</button>
                                    <button name="status" value="pendiente" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Marcar sin pagar">Sin pagar</button>
                                </div>
                                @if($stTotal)<div class="small text-secondary mt-1">Mitad (50%): ${{ number_format(round($stTotal*0.5),0,',','.') }}</div>@endif
                            </form>
                        </details>
                    </td>
                    <td>
                        @if($st->phone)
                            <a href="https://wa.me/{{ preg_replace('/\D/','',$st->phone) }}" target="_blank" style="color:#25d366" class="small text-decoration-none"><i class="bi bi-whatsapp"></i> {{ $st->phone }}</a>
                            <form method="POST" action="{{ route('admin.students.notify', [$contract, $st]) }}" class="d-inline">@csrf @method('PUT')
                                @if($st->notify_optin)
                                    <button class="btn btn-sm btn-success py-0 px-2 ms-1" title="Recibe avisos · clic para desactivar"><i class="bi bi-bell-fill"></i></button>
                                @else
                                    <button class="btn btn-sm btn-outline-secondary py-0 px-2 ms-1" title="Avisos apagados · clic para activar"><i class="bi bi-bell-slash"></i></button>
                                @endif
                            </form>
                        @else
                            <span class="text-secondary small">Sin número</span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('admin.students.edit', [$contract, $st]) }}" class="btn btn-sm btn-outline-light"><i class="bi bi-rulers"></i> Medidas</a>
                        <form method="POST" action="{{ route('admin.students.pin', [$contract, $st]) }}" class="d-inline" onsubmit="return confirm('¿Reiniciar el PIN de {{ $st->name }}? Creará uno nuevo al entrar.')">@csrf @method('PUT')<button class="btn btn-sm btn-outline-warning" title="Reiniciar PIN del portal"><i class="bi bi-key"></i></button></form>
                        <form method="POST" action="{{ route('admin.students.destroy', [$contract, $st]) }}" class="d-inline" onsubmit="return confirm('¿Eliminar alumno?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-secondary py-4">Aún no hay alumnos. Agrégalos arriba o súbelos por lista (próximamente).</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- Muro: lo que comparten los estudiantes --}}
<div class="card p-3 mt-4 sec-anchor" id="muro">
    <h5 class="mb-2"><i class="bi bi-chat-heart"></i> Lo que comparten los estudiantes @if($wallPosts->count())<span class="badge bg-secondary">{{ $wallPosts->count() }}</span>@endif</h5>
    <p class="small text-secondary">Publicaciones del muro del curso (portal del estudiante). Lo mismo que ve el colegio.</p>
    @if($wallPosts->isEmpty())
        <p class="small text-secondary mb-0">Todavía no hay publicaciones de los estudiantes.</p>
    @else
        <div class="row g-3">
            @foreach($wallPosts as $p)
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="h-100" style="background:var(--g-surface-2);border:1px solid var(--g-line);border-radius:10px;overflow:hidden">
                        @if($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="" style="width:100%;height:180px;object-fit:cover;display:block">@endif
                        <div class="p-2">
                            <div class="d-flex justify-content-between align-items-center">
                                <b class="small">{{ $p->student?->name ?? 'Estudiante' }}</b>
                                <span class="text-secondary" style="font-size:11px">{{ $p->created_at?->locale('es')->isoFormat('D MMM') }}</span>
                            </div>
                            @if($p->body)<div class="small text-secondary mt-1">{{ $p->body }}</div>@endif
                            <div class="text-secondary mt-1" style="font-size:11px"><i class="bi bi-heart-fill text-danger"></i> {{ $p->likes_count }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

{{-- Firmantes del contrato --}}
<div class="card p-3 mt-4 sec-anchor" id="firmas">
    @php $signed = $contract->signers->where('signed_at','!=',null)->count(); $totalSign = $contract->signers->count(); @endphp
    <h5 class="mb-2"><i class="bi bi-pen"></i> Firmantes del contrato @if($totalSign)<span class="badge {{ $signed===$totalSign ? 'bg-success' : 'bg-warning text-dark' }}">{{ $signed }}/{{ $totalSign }} firmaron</span>@endif</h5>
    <p class="small text-secondary">Agrega los acudientes que deben firmar (papá, mamá, etc.). Cada uno recibe su <b>enlace único</b> y firma con un código por WhatsApp.</p>

    <form method="POST" action="{{ route('admin.contracts.studentsign.toggle', $contract) }}" class="d-flex align-items-center gap-2 p-2 px-3 mb-3" style="background:var(--g-surface-2,#22222a);border-radius:8px">
        @csrf @method('PUT')
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" id="stuSign" onchange="this.form.submit()" {{ $contract->student_portal_sign ? 'checked' : '' }}>
            <label class="form-check-label small" for="stuSign">
                <b>Que el acudiente firme desde el portal del estudiante</b>
                <span class="d-block text-secondary">Si lo activas, cada alumno verá en su portal un botón para que su acudiente firme. Si lo dejas apagado, solo firman los acudientes que agregues aquí con su enlace por WhatsApp.</span>
            </label>
        </div>
    </form>

    {{-- Firma de Glauren (EL CONTRATISTA) --}}
    @php
        $firmaImg = \App\Modules\Chaquetas\Models\Setting::get('contratista_firma', '');
        $contratistaNombre = \App\Modules\Chaquetas\Models\Setting::get('contratista_nombre', 'Nancy Lorena Gómez Muñoz');
        // "Vigente desde": la última firma (padres + Glauren), que marca el inicio del contrato
        $fechasFirma = $contract->signers->pluck('signed_at')->filter();
        if ($contract->company_signed_at) { $fechasFirma = $fechasFirma->push($contract->company_signed_at); }
        $todosFirmaron = $contract->signers->count() && $contract->signers->whereNull('signed_at')->isEmpty() && $contract->company_signed_at;
        $vigenteDesde = $todosFirmaron ? $fechasFirma->max() : null;
    @endphp
    <div class="p-3 mb-3 rounded d-flex flex-wrap align-items-center gap-3" style="background:var(--g-surface-2,#22222a);border:1px solid {{ $contract->company_signed_at ? 'rgba(37,211,102,.4)' : 'var(--g-line)' }}">
        <div class="flex-grow-1">
            <div class="small"><i class="bi bi-pen"></i> <b>Tu firma (Glauren · EL CONTRATISTA)</b> — {{ $contratistaNombre }}</div>
            @if($contract->company_signed_at)
                <div class="small text-success mt-1"><i class="bi bi-check-circle-fill"></i> Firmado el {{ $contract->company_signed_at->format('d/m/Y') }}</div>
            @else
                <div class="small text-secondary mt-1">Aún no has firmado este contrato como Glauren.</div>
            @endif
            @if(!$firmaImg)
                <div class="small text-warning mt-1"><i class="bi bi-exclamation-triangle"></i> No has subido la imagen de tu firma. <a href="{{ route('admin.settings.edit') }}#firma">Súbela en Ajustes</a> para que salga dibujada en el contrato.</div>
            @endif
        </div>
        @if($firmaImg)<img src="{{ $firmaImg }}" alt="firma Glauren" style="max-height:48px;background:#fff;border-radius:6px;padding:4px">@endif
        <form method="POST" action="{{ route('admin.contracts.companysign.toggle', $contract) }}">
            @csrf @method('PUT')
            @if($contract->company_signed_at)
                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('¿Quitar tu firma de este contrato?')"><i class="bi bi-x-lg"></i> Quitar mi firma</button>
            @else
                <button class="btn btn-sm btn-success"><i class="bi bi-pen"></i> Firmar como Glauren</button>
            @endif
        </form>
    </div>
    @if($vigenteDesde)
        <div class="alert alert-success py-2 px-3 small mb-3"><i class="bi bi-calendar-check"></i> <b>Contrato vigente desde el {{ $vigenteDesde->format('d/m/Y') }}</b> (último en firmar). Todas las partes firmaron.</div>
    @endif

    @if($contract->signers->count())
    @php
        // Posibles duplicados: mismo teléfono (o nombre) en más de un firmante
        $dupGroups = $contract->signers->groupBy(function($s){
            $p = preg_replace('/\D/','',(string)$s->phone);
            return $p !== '' ? 'p:'.$p : 'n:'.mb_strtolower(trim((string)$s->name));
        })->filter(fn($g)=>$g->count() > 1);
        $dupCount = $dupGroups->sum(fn($g)=>$g->count() - 1);
    @endphp
    @if($dupCount > 0)
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 alert alert-warning py-2 px-3 mb-2">
        <span class="small"><i class="bi bi-exclamation-triangle"></i> Hay <b>{{ $dupCount }}</b> firmante(s) repetido(s) (mismo teléfono o nombre).</span>
        <form method="POST" action="{{ route('admin.contracts.signers.dedupe', $contract) }}" onsubmit="return confirm('Se unirán los firmantes repetidos (mismo teléfono o nombre). Las firmas NO se borran: se conserva el que ya firmó o el más completo. ¿Continuar?')">
            @csrf
            <button class="btn btn-sm btn-warning"><i class="bi bi-magnet"></i> Unir duplicados</button>
        </form>
    </div>
    @endif
    <div class="table-responsive mb-3">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Nombre</th><th>Cédula</th><th>Ciudad</th><th>Representa a</th><th>Rol</th><th>WhatsApp</th><th>Estado</th><th class="text-end">Enlace</th></tr></thead>
            <tbody>
            @foreach($contract->signers as $sg)
                <tr>
                    <td>{{ $sg->name }}</td>
                    <td class="small">{{ $sg->signed_document ?: $sg->document ?: '—' }}</td>
                    <td class="small">{{ $sg->city ?: '—' }}</td>
                    <td class="small">{{ $sg->student?->name ?: '—' }}</td>
                    <td class="text-secondary small">{{ $sg->role ?: '—' }}</td>
                    <td class="small">{{ $sg->phone ?: '—' }}</td>
                    <td>
                        @if($sg->hasSigned())
                            <span class="text-success"><i class="bi bi-check-circle-fill"></i> Firmó</span>
                        @elseif(!$sg->phone)
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="bi bi-exclamation-triangle-fill"></i> Falta WhatsApp</span>
                            <div class="small text-secondary">Sin WhatsApp no le llega el código para firmar.</div>
                        @else
                            <span class="text-warning">Listo para firmar</span>
                        @endif
                    </td>
                    <td class="text-end" style="white-space:nowrap">
                        @if(!$sg->hasSigned() && $sg->phone)
                            <a href="https://wa.me/{{ preg_replace('/\D/','',$sg->phone) }}?text={{ urlencode('Hola '.$sg->name.', firma el contrato de la promoción aquí: '.$sg->signUrl()) }}" target="_blank" class="btn btn-sm" style="background:#25d366;color:#04240f"><i class="bi bi-whatsapp"></i> Enviar enlace</a>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-light" onclick="navigator.clipboard.writeText('{{ $sg->signUrl() }}');this.textContent='✓ Copiado'"><i class="bi bi-link-45deg"></i></button>
                        <form method="POST" action="{{ route('admin.contracts.signer.delete', [$contract, $sg]) }}" class="d-inline" onsubmit="return confirm('¿Eliminar firmante?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
    @php
        $norm = fn($v) => mb_strtolower(trim((string)$v));
        $digits = fn($v) => preg_replace('/\D/','',(string)$v);
        $signerNames = $contract->signers->map(fn($sg)=>$norm($sg->name))->filter()->all();
        $signerPhones = $contract->signers->map(fn($sg)=>$digits($sg->phone))->filter()->all();
        $withParent = $contract->students->filter(function($s) use ($norm,$digits,$signerNames,$signerPhones){
            if (trim((string)$s->parent_name) === '') return false;
            if (in_array($norm($s->parent_name), $signerNames, true)) return false;
            $ph = $digits($s->parent_phone);
            if ($ph !== '' && in_array($ph, $signerPhones, true)) return false;
            return true;
        });
    @endphp
    @if($withParent->count())
        <div class="mb-2" style="max-width:520px">
            <label class="form-label small"><i class="bi bi-person-badge"></i> Usar el acudiente de un alumno registrado</label>
            <select class="form-select form-select-sm" onchange="fillParent(this)">
                <option value="">— Elegir alumno para traer su acudiente —</option>
                @foreach($withParent as $s)
                    <option value="{{ e($s->parent_name) }}|{{ e($s->parent_phone) }}">{{ $s->name }} → {{ $s->parent_name }}@if($s->parent_phone) · {{ $s->parent_phone }}@endif</option>
                @endforeach
            </select>
            <div class="small text-secondary mt-1">Rellena el nombre y WhatsApp abajo; completa la cédula y agrégalo como firmante.</div>
        </div>
        <script>
        function fillParent(sel){ if(!sel.value) return; var p=sel.value.split('|'); var f=document.getElementById('signerForm'); f.querySelector('[name=name]').value=p[0]||''; if(p[1]) f.querySelector('[name=phone]').value=p[1]; f.querySelector('[name=document]').focus(); }
        </script>
    @endif
    <form method="POST" action="{{ route('admin.contracts.signer.add', $contract) }}" class="row g-2 align-items-end" id="signerForm">
        @csrf
        <div class="col-md-4"><label class="form-label small">Nombre del acudiente *</label><input type="text" name="name" class="form-control form-control-sm" required></div>
        <div class="col-md-3"><label class="form-label small">Cédula</label><input type="text" name="document" class="form-control form-control-sm" placeholder="1.234.567.890"></div>
        <div class="col-md-3"><label class="form-label small">Ciudad</label><input type="text" name="city" class="form-control form-control-sm" placeholder="Bogotá"></div>
        <div class="col-md-2"><label class="form-label small">Rol</label><input type="text" name="role" class="form-control form-control-sm" placeholder="Papá / Mamá"></div>
        <div class="col-md-4"><label class="form-label small">WhatsApp <span class="text-warning">*</span></label><input type="text" name="phone" value="{{ old('phone') }}" class="form-control form-control-sm @error('phone') is-invalid @enderror" placeholder="3001234567" required><div class="small text-secondary">Ahí le llega el código para firmar.</div>@error('phone')<div class="small text-danger">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label small">Correo</label><input type="email" name="email" value="{{ old('email') }}" class="form-control form-control-sm" placeholder="correo@ejemplo.com"></div>
        <div class="col-md-4"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg"></i> Agregar firmante</button></div>
    </form>
    @if($errors->any())<div class="alert alert-danger py-2 px-3 small mt-2 mb-0">{{ $errors->first() }}</div>@endif
    <p class="small text-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> La <b>cédula</b> y la <b>ciudad</b> se usan automáticamente en el contrato: aparecen en el encabezado del contratante y en el espacio de firma. No tienes que volver a escribirlas.</p>
</div>

{{-- Votación de diseño --}}
<div class="card p-3 mt-4">
    <h5 class="mb-3"><i class="bi bi-check2-square"></i> Votación de diseño del curso @if($totalVotes)<span class="badge bg-secondary">{{ $totalVotes }} votos</span>@endif</h5>
    <p class="small text-secondary">Sube 2 o 3 opciones de diseño. Los estudiantes votan desde su portal cuál prefieren.</p>

    <form method="POST" action="{{ route('admin.contracts.voting', $contract) }}" class="d-flex gap-4 flex-wrap mb-3 p-2 px-3" style="background:var(--g-surface-2,#22222a);border-radius:8px">
        @csrf @method('PUT')
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="voting_enabled" value="1" id="v_en" {{ $contract->voting_enabled ? 'checked' : '' }}>
            <label class="form-check-label small" for="v_en">Votación activa (los alumnos pueden votar)</label>
        </div>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="voting_show_results" value="1" id="v_res" {{ $contract->voting_show_results ? 'checked' : '' }}>
            <label class="form-check-label small" for="v_res">Mostrar la opción ganadora / resultados a los alumnos</label>
        </div>
        <button class="btn btn-sm btn-outline-warning py-0">Guardar</button>
    </form>
    @if($designOptions->count())
    <div class="row g-3 mb-3">
        @foreach($designOptions as $op)
            @php $vpct = $totalVotes ? round($op->votes_count/$totalVotes*100) : 0; @endphp
            <div class="col-6 col-md-4">
                <div class="border rounded p-2" style="border-color:var(--g-line)!important">
                    <img src="{{ $op->imageUrl() }}" alt="{{ $op->label }}" class="img-fluid rounded mb-2" style="width:100%;object-fit:cover;aspect-ratio:1;background:#fff">
                    <div class="d-flex justify-content-between align-items-center">
                        <b class="small">{{ $op->label }}</b>
                        <span class="badge bg-warning text-dark">{{ $op->votes_count }} · {{ $vpct }}%</span>
                    </div>
                    <div class="progress mt-1" style="height:6px"><div class="progress-bar bg-warning" style="width:{{ $vpct }}%"></div></div>
                    <form method="POST" action="{{ route('admin.contracts.design.delete', [$contract, $op]) }}" onsubmit="return confirm('¿Eliminar opción?')" class="mt-2">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger w-100 py-0">Eliminar</button></form>
                </div>
            </div>
        @endforeach
    </div>
    @endif
    <form method="POST" action="{{ route('admin.contracts.design.add', $contract) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-5"><label class="form-label small">Nombre de la opción</label><input type="text" name="label" class="form-control form-control-sm" placeholder="Ej: Diseño A"></div>
        <div class="col-md-4"><label class="form-label small">Imagen</label><input type="file" name="image" class="form-control form-control-sm" accept="image/*" required></div>
        <div class="col-md-3"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg"></i> Agregar opción</button></div>
    </form>
</div>

{{-- Mensajes con el colegio --}}
<div class="card p-3 mt-4 sec-anchor" id="mensajes">
    <h5 class="mb-3"><i class="bi bi-chat-dots"></i> Mensajes con el colegio</h5>
    <div class="d-flex flex-column gap-2 mb-3" style="max-height:340px;overflow-y:auto">
        @forelse($messages as $m)
            @php $glauren = $m->sender === 'glauren'; @endphp
            <div class="{{ $glauren ? 'ms-auto text-end' : '' }}" style="max-width:78%">
                <div class="p-2 px-3 d-inline-block text-start" style="background:{{ $glauren ? 'var(--g-gold,#c9a54b)' : 'var(--g-surface-2,#22222a)' }};color:{{ $glauren ? '#1a1405' : '#e7e3d8' }};border-radius:12px">{!! nl2br(e($m->body)) !!}</div>
                <div class="small text-secondary mt-1">{{ $glauren ? 'Glauren (tú)' : ($contract->school?->name ?? 'Colegio') }} · {{ $m->created_at->diffForHumans() }}</div>
            </div>
        @empty
            <p class="text-secondary small text-center py-3 mb-0">No hay mensajes con este colegio todavía.</p>
        @endforelse
    </div>
    <form method="POST" action="{{ route('admin.contracts.reply', $contract) }}" class="d-flex gap-2">
        @csrf
        <input type="text" name="body" maxlength="1000" required class="form-control" placeholder="Responder al colegio…">
        <button class="btn btn-primary"><i class="bi bi-send"></i> Enviar</button>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
    (function(){
        var box = document.getElementById('qrbox');
        if (box && window.QRCode) {
            new QRCode(box, { text: @json($joinUrl), width: 130, height: 130, colorDark:'#111', colorLight:'#fff' });
        }
    })();

    // Resalta el menú de secciones según lo que se esté viendo
    (function(){
        var nav = document.getElementById('secNav'); if(!nav || !('IntersectionObserver' in window)) return;
        var links = {}; nav.querySelectorAll('a').forEach(function(a){ links[a.getAttribute('href').slice(1)] = a; });
        var io = new IntersectionObserver(function(entries){
            entries.forEach(function(e){
                if(e.isIntersecting){ Object.values(links).forEach(function(x){x.classList.remove('on');}); if(links[e.target.id]) links[e.target.id].classList.add('on'); }
            });
        }, { rootMargin:'-55px 0px -70% 0px', threshold:0 });
        document.querySelectorAll('.sec-anchor[id]').forEach(function(s){ io.observe(s); });
    })();
</script>
@endsection
