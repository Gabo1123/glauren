<?php

namespace App\Modules\Chaquetas\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Chaquetas\Models\Contract;
use App\Modules\Chaquetas\Models\JacketType;
use App\Modules\Chaquetas\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ContractController extends Controller
{
    public function index()
    {
        $contracts = Contract::with('school', 'jacketType')->withCount('students')->latest()->get();

        return view('admin.contracts.index', compact('contracts'));
    }

    /** Lista de contratos para abrir su orden de producción. */
    public function productionIndex()
    {
        $contracts = Contract::with('school', 'jacketType')->withCount('students')
            ->where('production_status', '!=', 'entregado')->latest()->get();

        return view('admin.contracts.production-index', compact('contracts'));
    }

    /** Orden de producción del taller: insumos calculados desde las medidas. */
    public function production(Contract $contract, Request $request)
    {
        $contract->load(['students', 'jacketType', 'school']);

        // Chaquetas con medidas (la base del cálculo)
        $chaquetas = $contract->students->filter(
            fn ($s) => in_array('chaqueta', $s->garments(), true) && $s->hasMeasurements()
        );
        $n = $chaquetas->count();

        $sumTalle = (float) $chaquetas->sum(fn ($s) => (float) $s->talle_length);
        $mangas   = $chaquetas->map(fn ($s) => (float) $s->sleeve_length)->filter(fn ($v) => $v > 0);
        $avgManga = $mangas->count() ? round($mangas->avg(), 1) : 0.0;
        $totalManga = round($n * 2 * $avgManga, 1);

        // Pretinas y puños
        $pretinas      = $n;                       // 1 por chaqueta
        $punosFaltan   = $n;                       // de cada pretina sale 1 puño; falta 1 por chaqueta
        $pretinasExtra = (int) ceil($n / 5);       // de 1 pretina salen 5 puños
        $pretinasTotal = $pretinas + $pretinasExtra;

        // Forro = mangas + talle
        $forro = round($totalManga + $sumTalle, 1);

        // Cierre: botones (varsity) o cremallera
        $name   = mb_strtolower((string) ($contract->jacketType?->name ?? ''));
        $cierre = $request->query('cierre');
        if (! in_array($cierre, ['botones', 'cremallera'], true)) {
            $cierre = str_contains($name, 'varsity') ? 'botones' : 'cremallera';
        }
        $botones     = $cierre === 'botones' ? $n * 5 : 0;
        $cremalleras = $cierre === 'cremallera' ? $n : 0;

        return view('admin.contracts.production', compact(
            'contract', 'n', 'sumTalle', 'avgManga', 'totalManga',
            'pretinas', 'punosFaltan', 'pretinasExtra', 'pretinasTotal',
            'forro', 'cierre', 'botones', 'cremalleras'
        ));
    }

    public function create()
    {
        $contract = new Contract(['year' => (int) date('Y'), 'production_status' => 'cotizado']);
        // Viene de "Convertir en colegio" en una cotización
        if (request()->filled('school_id')) {
            $contract->school_id = (int) request('school_id');
        }
        // Viene de una cotización ganada: el contrato queda prellenado con lo cotizado
        $fromQuote = request()->filled('quote_id') ? \App\Modules\Chaquetas\Models\Quote::find((int) request('quote_id')) : null;
        if ($fromQuote) {
            $contract->fill(\App\Modules\Chaquetas\Support\QuoteToContract::fields($fromQuote));
            $contract->school_id = $contract->school_id ?: $fromQuote->school_id;
        }

        return view('admin.contracts.form', $this->formData($contract) + ['fromQuote' => $fromQuote]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);
        $data['code'] = $data['code'] ?: $this->nextCode();
        $contract = Contract::create($data);
        if ($request->filled('quote_id') && ($q = \App\Modules\Chaquetas\Models\Quote::find((int) $request->input('quote_id')))) {
            $q->log('estado', 'Contrato '.$contract->code.' creado desde esta cotización.');
        }

        return redirect()->route('admin.contracts.show', $contract)->with('ok', 'Contrato creado. Ahora agrega los alumnos.');
    }

    public function show(Contract $contract)
    {
        $contract->load('school', 'jacketType', 'students', 'photos', 'signers.student');

        // Resumen financiero del contrato
        $unit = (float) ($contract->price_per_unit ?? 0);
        // Recibido de alumnos: incluye pagos completos Y abonos parciales (amount_paid)
        $studentsReceived = (float) $contract->students->sum(function ($s) use ($unit) {
            if ($s->amount_paid !== null) {
                return (float) $s->amount_paid;
            }

            return $s->payment_status === 'pagado' ? (float) ($s->amount ?? $unit) : 0;
        });
        // Cuánto se ha abonado (pagos parciales de quienes aún no completan)
        $abonado = (float) $contract->students->sum(function ($s) {
            return ! in_array($s->payment_status, ['pagado'], true) && (float) $s->amount_paid > 0
                ? (float) $s->amount_paid : 0;
        });
        $fin = [
            'expected' => $contract->students->sum(fn ($s) => (float) ($s->amount ?? $unit)),
            'received' => $studentsReceived,
            'abonado'  => $abonado,
            'expenses' => (float) \App\Modules\Chaquetas\Models\Expense::where('contract_id', $contract->id)->sum('amount'),
        ];
        // El anticipo del colegio también es plata recibida
        $fin['deposit'] = (float) $contract->deposit_paid;
        $fin['received'] += $fin['deposit'];
        $fin['profit'] = $fin['expected'] - $fin['expenses'];
        $fin['margin'] = $fin['expected'] > 0 ? round($fin['profit'] / $fin['expected'] * 100) : 0;
        $fin['pending'] = max(0, $fin['expected'] - $fin['received']);

        // ¿Cabe en el taller el mes de entrega?
        $delivery = $contract->deliveryDate();
        $capacity = $delivery && $contract->production_status !== 'entregado'
            ? \App\Modules\Chaquetas\Support\ProductionCapacity::check($delivery, \App\Modules\Chaquetas\Support\ProductionCapacity::contractUnits($contract), $contract->id)
            : null;

        // Mensajes con el colegio
        $messages = \App\Modules\Chaquetas\Models\ContractMessage::where('contract_id', $contract->id)->orderBy('id')->get();
        \App\Modules\Chaquetas\Models\ContractMessage::where('contract_id', $contract->id)->where('sender', 'colegio')->where('read', false)->update(['read' => true]);

        // Votación de diseño (opciones + conteo)
        $designOptions = \App\Modules\Chaquetas\Models\DesignOption::where('contract_id', $contract->id)
            ->withCount('votes')->orderBy('sort')->orderBy('id')->get();
        $totalVotes = $designOptions->sum('votes_count');

        // Lo que comparten los estudiantes en su muro
        $wallPosts = \App\Modules\Chaquetas\Models\StudentPost::where('contract_id', $contract->id)
            ->where('hidden', false)->with('student')->withCount('likes')->latest()->get();

        return view('admin.contracts.show', ['contract' => $contract, 'stages' => Contract::STAGES, 'fin' => $fin, 'messages' => $messages, 'designOptions' => $designOptions, 'totalVotes' => $totalVotes, 'capacity' => $capacity, 'wallPosts' => $wallPosts]);
    }

    /** Registra (o aprueba) el anticipo que pagó el colegio. */
    public function deposit(Request $request, Contract $contract)
    {
        $data = $request->validate([
            'deposit_amount' => 'nullable|numeric|min:0',
            'paid'           => 'nullable|numeric|min:0',
            'paid_at'        => 'nullable|date',
            'method'         => 'nullable|string|max:60',
        ]);
        $update = [];
        if ($request->filled('deposit_amount')) {
            $update['deposit_amount'] = $data['deposit_amount'];
        }
        if ($request->filled('paid')) {
            $update['deposit_paid'] = $data['paid'];
            $update['deposit_paid_at'] = isset($data['paid_at']) ? \Carbon\Carbon::parse($data['paid_at'])->setTimeFrom(now()) : now();
            $update['deposit_method'] = $data['method'] ?? null;
        }
        $contract->update($update);

        $msg = isset($update['deposit_paid'])
            ? 'Anticipo registrado: $'.number_format((float) $update['deposit_paid'], 0, ',', '.').'.'
            : 'Anticipo actualizado.';

        return back()->with('ok', $msg)->withFragment('anticipo');
    }

    /** El comprobante no corresponde: se le pide al colegio que lo vuelva a subir. */
    public function rejectDeposit(Contract $contract)
    {
        $contract->update(['deposit_declared_at' => null]);

        return back()->with('ok', 'Comprobante rechazado. El colegio verá que debe subirlo de nuevo.')->withFragment('anticipo');
    }

    /** Guarda los materiales de una prenda para ESTE contrato (no el modelo global). */
    public function saveMaterials(Request $request, Contract $contract)
    {
        $garment = $request->input('garment', 'chaqueta');
        if (! in_array($garment, ['chaqueta', 'buzo', 'polo', 'gorra'], true)) {
            $garment = 'chaqueta';
        }

        $names = (array) $request->input('name', []);
        $qtys  = (array) $request->input('qty', []);
        $units = (array) $request->input('unit', []);
        $costs = (array) $request->input('cost', []);

        $comps = [];
        foreach ($names as $i => $n) {
            $n = trim((string) $n);
            if ($n === '') {
                continue;
            }
            $unit = in_array(($units[$i] ?? 'u'), ['m', 'u'], true) ? $units[$i] : 'u';
            $comps[] = [
                'name' => $n,
                'qty'  => (float) str_replace(',', '.', (string) ($qtys[$i] ?? 0)),
                'unit' => $unit,
                'cost' => (float) preg_replace('/[^\d.]/', '', (string) ($costs[$i] ?? 0)),
            ];
        }

        $materials = is_array($contract->materials) ? $contract->materials : [];
        $materials[$garment] = $comps;
        $contract->update(['materials' => array_filter($materials) ?: null]);

        $label = ['chaqueta' => 'la chaqueta', 'buzo' => 'el buzo', 'polo' => 'el polo', 'gorra' => 'la gorra'][$garment];

        return back()->with('ok', 'Materiales de '.$label.' guardados para este contrato.')->withFragment('prodSheet');
    }

    /** Agrega un firmante (acudiente) al contrato. */
    public function addSigner(Request $request, Contract $contract)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:160',
            'document' => 'nullable|string|max:40',
            'city'     => 'nullable|string|max:80',
            'role'     => 'nullable|string|max:40',
            'phone'    => ['required', 'string', 'max:40', 'regex:/^[\d\s+()-]{7,40}$/'],
            'email'    => 'nullable|email|max:160',
        ], [
            'phone.required' => 'El WhatsApp del acudiente es obligatorio: ahí le llega el código para firmar.',
            'phone.regex'    => 'Escribe un WhatsApp válido (solo números).',
        ]);
        $contract->signers()->create($data);

        return back()->with('ok', 'Firmante agregado. Envíale su enlace para firmar.')->withFragment('firmas');
    }

    /** Abre o cierra el link de auto-registro de alumnos. */
    public function toggleJoin(Contract $contract)
    {
        $contract->update(['join_open' => ! $contract->join_open]);

        $msg = $contract->join_open
            ? 'Registro ABIERTO: los alumnos ya pueden registrarse por el link.'
            : 'Registro CERRADO: el link ya no acepta nuevos alumnos.';

        return back()->with('ok', $msg)->withFragment('alumnos');
    }

    public function toggleStudentSign(Contract $contract)
    {
        $contract->update(['student_portal_sign' => ! $contract->student_portal_sign]);

        $msg = $contract->student_portal_sign
            ? 'Firma desde el portal ACTIVADA: cada alumno puede pedir que su acudiente firme desde su portal.'
            : 'Firma desde el portal DESACTIVADA: solo firman los acudientes que agregues con su enlace.';

        return back()->with('ok', $msg)->withFragment('firmas');
    }

    public function dedupeSigners(Contract $contract)
    {
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);
        $norm = fn ($v) => mb_strtolower(trim((string) $v));

        $signers = $contract->signers()->get();
        $groups = $signers->groupBy(function ($s) use ($digits, $norm) {
            $p = $digits($s->phone);

            return $p !== '' ? 'p:'.$p : 'n:'.$norm($s->name);
        });

        $borrados = 0;
        foreach ($groups as $grp) {
            if ($grp->count() < 2) {
                continue;
            }
            // El "mejor" se queda: firmado > ligado a estudiante > con cédula > con ciudad
            $best = $grp->sortByDesc(function ($s) {
                return ($s->signed_at ? 1000 : 0) + ($s->student_id ? 100 : 0) + ($s->signed_document ? 10 : 0) + ($s->city ? 1 : 0);
            })->first();

            foreach ($grp as $s) {
                if ($s->id === $best->id) {
                    continue;
                }
                if ($s->signed_at) {
                    continue; // nunca borrar un firmante que ya firmó
                }
                if ($s->student_id && $s->student_id !== $best->student_id) {
                    continue; // representa a otro alumno: no es duplicado
                }
                // Si el que se queda no tiene estudiante y el duplicado sí, se lo pasamos
                if (! $best->student_id && $s->student_id) {
                    $best->update(['student_id' => $s->student_id]);
                }
                $s->delete();
                $borrados++;
            }
        }

        $msg = $borrados
            ? "Se unieron {$borrados} firmante(s) duplicado(s). Se conservaron las firmas."
            : 'No se encontraron duplicados por teléfono o nombre.';

        return back()->with('ok', $msg)->withFragment('firmas');
    }

    public function toggleCompanySign(Contract $contract)
    {
        if ($contract->company_signed_at) {
            $contract->update(['company_signed_at' => null]);
            $msg = 'Se quitó la firma de Glauren de este contrato.';
        } else {
            $contract->update(['company_signed_at' => now()]);
            $msg = 'Firmaste como Glauren el '.$contract->company_signed_at->format('d/m/Y').'.';
            if (! \App\Modules\Chaquetas\Models\Setting::get('contratista_firma', '')) {
                $msg .= ' Ojo: aún no has subido la imagen de la firma en Ajustes, así que en el contrato saldrá solo el nombre.';
            }
        }

        return back()->with('ok', $msg)->withFragment('firmas');
    }

    public function deleteSigner(Contract $contract, \App\Modules\Chaquetas\Models\ContractSigner $signer)
    {
        abort_unless($signer->contract_id === $contract->id, 404);
        if ($signer->signature_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($signer->signature_path);
        }
        $signer->delete();

        return back()->with('ok', 'Firmante eliminado.');
    }

    /** Agrega una opción de diseño para que el curso vote. */
    public function addDesignOption(Request $request, Contract $contract)
    {
        $request->validate([
            'label' => 'nullable|string|max:80',
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:6144',
        ]);
        $path = $request->file('image')->store('diseno-opciones', 'public');
        \App\Modules\Chaquetas\Models\DesignOption::create([
            'contract_id' => $contract->id,
            'label'       => $request->input('label') ?: 'Opción',
            'image_path'  => $path,
        ]);

        return back()->with('ok', 'Opción de diseño agregada para votación.');
    }

    /** Activa/desactiva la votación y si se muestra la ganadora. */
    public function saveVotingSettings(Request $request, Contract $contract)
    {
        $contract->update([
            'voting_enabled'      => $request->boolean('voting_enabled'),
            'voting_show_results' => $request->boolean('voting_show_results'),
        ]);

        return back()->with('ok', 'Ajustes de votación guardados.');
    }

    public function deleteDesignOption(Contract $contract, \App\Modules\Chaquetas\Models\DesignOption $option)
    {
        abort_unless($option->contract_id === $contract->id, 404);
        if ($option->image_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($option->image_path);
        }
        \App\Modules\Chaquetas\Models\DesignVote::where('design_option_id', $option->id)->delete();
        $option->delete();

        return back()->with('ok', 'Opción eliminada.');
    }

    /** El equipo Glauren responde al colegio. */
    public function reply(Request $request, Contract $contract)
    {
        $data = $request->validate(['body' => 'required|string|max:1000']);
        \App\Modules\Chaquetas\Models\ContractMessage::create([
            'contract_id' => $contract->id, 'sender' => 'glauren', 'body' => $data['body'],
        ]);

        return back()->with('ok', 'Respuesta enviada al colegio.');
    }

    public function edit(Contract $contract)
    {
        return view('admin.contracts.form', $this->formData($contract));
    }

    public function update(Request $request, Contract $contract)
    {
        $contract->update($this->validated($request, $contract->id));

        return redirect()->route('admin.contracts.show', $contract)->with('ok', 'Contrato actualizado.');
    }

    public function updateStatus(Request $request, Contract $contract)
    {
        $data = $request->validate(['production_status' => 'required|in:'.implode(',', array_keys(Contract::STAGES))]);
        $contract->update($data);

        return back()->with('ok', 'Estado de fabricación actualizado.');
    }

    public function destroy(Contract $contract)
    {
        $contract->delete();

        return redirect()->route('admin.contracts.index')->with('ok', 'Contrato eliminado.');
    }

    /** Editor del texto del contrato (genera un borrador si está vacío) */
    public function contract(Contract $contract)
    {
        $contract->load('school');
        if (! $contract->terms) {
            $contract->terms = $this->defaultTerms($contract);
        }

        return view('admin.contracts.contrato', compact('contract'));
    }

    public function saveTerms(Request $request, Contract $contract)
    {
        $contract->update(['terms' => $request->input('terms')]);

        return back()->with('ok', 'Contrato guardado.');
    }

    /** Regenera el texto del contrato desde la plantilla base (21 cláusulas) con los datos actuales. */
    public function resetTerms(Contract $contract)
    {
        $contract->load('school', 'signers');
        $contract->update(['terms' => $this->defaultTerms($contract)]);

        return back()->with('ok', 'Contrato regenerado desde la plantilla base. Revisa los campos resaltados por completar.');
    }

    /** Deja el contrato listo para firmar y genera el enlace único */
    public function send(Contract $contract)
    {
        if (! $contract->sign_token) {
            $contract->sign_token = Str::random(48);
        }
        if (! $contract->terms) {
            $contract->terms = $this->defaultTerms($contract->loadMissing('school'));
        }
        $contract->contract_status = 'enviado';
        $contract->sent_at = now();
        $contract->save();

        return back()->with('ok', 'Contrato listo para firmar. Comparte el enlace con el colegio.');
    }

    /** Borrador del contrato con la plantilla de Glauren + datos del contrato */
    private function defaultTerms(Contract $c): string
    {
        $S = fn ($k, $d) => \App\Modules\Chaquetas\Models\Setting::get($k, $d);
        $money = fn ($v) => $v ? '$'.number_format((float) $v, 0, ',', '.').' pesos colombianos' : null;

        $colegio = e($c->school?->name ?? '[EDITA: colegio]');
        $anio    = $c->year ?: date('Y');
        $numero  = e($c->code);
        $fecha   = \Carbon\Carbon::now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY');

        // Contratista (editable desde Configuración)
        $cNombre = e($S('contratista_nombre', 'Nancy Lorena Gómez Muñoz'));
        $cNit    = e($S('contratista_nit', '1.033.779.133-6'));
        $cCuenta = e($S('contratista_cuenta', 'Bancolombia – Ahorros N.º 91201212184 a nombre de Lorena Gómez Muñoz, CC 1.033.779.133'));
        $cDir    = e($S('contact_address', 'Calle 29 sur #12H-92, Bogotá'));
        $cMail   = e($S('contact_email', 'glaurenz@chaquetasdeprom.com'));

        // Valores
        $valorCombo = $money($c->combo_value ?: $c->price_per_unit) ?: '[EDITA: valor del combo]';
        $valorTotal = $money($c->contract_total) ?: '[EDITA: valor total en números]';
        $valorLetras = $c->total_words ? e($c->total_words) : '[EDITA: valor total en letras]';

        // Tabla de valor por estudiante (cláusula segunda) — refleja a quién se le cobra un valor distinto
        $tablaValores = $c->valuesTableHtml();

        // Días hábiles de entrega (configurable en el contrato; festivos de Colombia)
        $dias = (int) ($c->delivery_business_days ?: 35);
        $objeto = $c->objeto ? e($c->objeto) : 'Diseño y confección de [EDITA: cantidad] chaquetas y [EDITA: cantidad] busos para el grado once del '.$colegio.'.';

        // Especificaciones de las prendas (cláusula quinta)
        if ($c->product_details) {
            $especificaciones = nl2br(e($c->product_details));
        } else {
            $especificaciones = '<b>CHAQUETA</b><br>Estilo: [EDITA: estilo] en tela [EDITA: tela]<br>Tela contorno: [EDITA: color]<br>Mangas: [EDITA: color]<br>Bordados — Frente: [EDITA], Manga derecha: [EDITA: logo], Espalda: [EDITA: número y nombre]<br>Bolsillos: [EDITA]<br>Pretina y puños: [EDITA: material y líneas]<br>Cremallera: [EDITA: marca]<br><br>'
                .'<b>BUSO</b><br>Estilo: [EDITA: estilo] en tela [EDITA: tela]<br>Tela contorno: [EDITA: color]<br>Mangas: [EDITA: color]<br>Bordados — Frente: [EDITA], Espalda: [EDITA], Manga derecha: [EDITA: logo]<br>Pretina y puños: del mismo material del contorno.';
        }

        // Contratantes (acudientes firmantes), sin duplicar (mismo teléfono o nombre)
        $contratantes = '';
        if ($c->signers->count()) {
            $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);
            $norm = fn ($v) => mb_strtolower(trim((string) $v));
            $unicos = $c->signers
                ->sortByDesc(fn ($s) => ($s->signed_at ? 1000 : 0) + ($s->signed_document ? 10 : 0) + ($s->city ? 1 : 0))
                ->unique(fn ($s) => $digits($s->phone) !== '' ? 'p:'.$digits($s->phone) : 'n:'.$norm($s->name))
                ->sortBy('name');
            foreach ($unicos as $s) {
                $doc    = e($s->signed_document ?: $s->document ?: '[EDITA: cédula]');
                $ciudad = e($s->city ?: 'Bogotá');
                $contratantes .= '<p>Yo <b>'.e($s->name).'</b> con cédula '.$doc.' de '.$ciudad.' en representación del Grado 11 para la promoción '.$anio.' del '.$colegio.', quien para todos los efectos del presente contrato se llamará <b>EL CONTRATANTE</b>.</p>';
            }
        } else {
            $contratantes = '<p>Yo <b>[EDITA: nombre del acudiente]</b> con cédula [EDITA: cédula] de [EDITA: ciudad] en representación del Grado 11 para la promoción '.$anio.' del '.$colegio.', quien para todos los efectos del presente contrato se llamará <b>EL CONTRATANTE</b>.</p>';
        }

        return <<<HTML
<h3>CONTRATO DE PRESTACIÓN DE SERVICIOS N.º {$numero}</h3>
<p style="text-align:center"><b>CONTRATISTA: {$cNombre}</b><br>NIT {$cNit}<br>{$fecha}</p>

<p>Entre los suscritos a saber, por una parte:</p>
{$contratantes}
<p><b>{$cNombre}</b>, mayor de edad, vecino y residente en la ciudad de Bogotá, identificado con la cédula de ciudadanía número <b>{$cNit}</b> de Bogotá, quien actúa a nombre propio como comerciante (G'Lauren), y para todos los efectos del presente contrato se llamará <b>EL CONTRATISTA</b>.</p>
<p>Acuerdan con la cordialidad y transparencia que ha caracterizado las relaciones entre las partes y dentro de los lineamientos de ley, suscribir el presente <b>CONTRATO DE PRESTACIÓN DE SERVICIOS</b>.</p>

<h4>CLÁUSULA PRIMERA — OBJETO DEL CONTRATO</h4>
<p>{$objeto}</p>

<h4>CLÁUSULA SEGUNDA — VALOR</h4>
<p>VALOR COMBO: <b>{$valorCombo}</b><br>VALOR DEL CONTRATO: <b>{$valorTotal}</b> ({$valorLetras}).</p>
{$tablaValores}

<h4>CLÁUSULA TERCERA — PERIODICIDAD DE PAGO</h4>
<p>50% al inicio y firma del contrato, y el otro 50% un (1) día antes de la entrega formal.</p>

<h4>CLÁUSULA CUARTA — DURACIÓN DEL CONTRATO</h4>
<p>{$dias} días hábiles (calculados según el calendario de festivos de Colombia), contados a partir de la consignación del primer 50%, la firma de este documento y la entrega de los diseños y nombres de los bordados; de estos tres, a partir del último que ocurra.</p>

<h4>CLÁUSULA QUINTA — OBLIGACIONES DEL CONTRATISTA</h4>
<p>El Contratista se obliga a la creación de las prendas de prom con las siguientes características:</p>
<p>{$especificaciones}</p>
<p><b>Garantía para las prendas:</b> cubre exclusivamente defectos de fábrica relacionados con broches, cremalleras y costuras durante el año escolar. No se otorgará garantía por el material (adquirido de terceros), daños causados a este, mal uso, lavado inadecuado, desgaste del material, motas o roce con otras prendas o maletas.</p>

<h4>CLÁUSULA SEXTA — OBLIGACIONES DEL CONTRATANTE</h4>
<p><b>Pagos:</b> primer pago del 50% al inicio y firma del contrato, y segundo pago del 50% a la entrega de las prendas. El pago se realizará a la cuenta {$cCuenta}.</p>
<p><b>Entrega de información:</b> El Contratante se obliga a enviar oportunamente la información solicitada por el Contratista para la adecuada gestión y desarrollo de este contrato, como imágenes para los bordados, fuentes, tallas o demás información requerida.</p>

<h4>CLÁUSULA SÉPTIMA — SUPERVISIÓN</h4>
<p>EL CONTRATANTE podrá formular las observaciones que estime convenientes con un plan de trabajo para mejorar el servicio prestado por el CONTRATISTA, que serán analizadas conjuntamente por las partes.</p>

<h4>CLÁUSULA OCTAVA — DIVISIBILIDAD</h4>
<p>Si cualquier cláusula o disposición de este contrato fuere declarada judicialmente nula, inexistente, ineficaz, ilegal o inexigible, las demás cláusulas no se afectarán y permanecerán vigentes, siempre que la cláusula declarada no haga parte o dependa de ellas, excepto si aparece que las partes no habrían celebrado el contrato sin dicha cláusula.</p>

<h4>CLÁUSULA NOVENA — CONFIDENCIALIDAD</h4>
<p>El Contratista se obliga a guardar la confidencialidad de los datos e información registrada en este contrato y en la información recolectada y almacenada, y no podrá divulgarlas, venderlas ni distribuirlas a ningún tercero, como nombres, teléfonos o información personal.</p>
<p><b>Autorización de uso de imagen:</b> Yo como contratante y en representación de los padres del grado once, quienes por medio de la entrega del dinero me autorizan para representarlos, autorizo a G'Lauren ({$cNit}) para que capte, reproduzca y utilice la imagen, fotografías, videos, voz y/o cualquier representación gráfica de los menores de edad en actividades relacionadas con la entrega de chaquetas de prom en la institución, con fines de publicidad en redes sociales, página web o afiches publicitarios. Esta autorización no implica compensación económica y tiene vigencia de quince (15) años a partir de la firma.</p>

<h4>CLÁUSULA DÉCIMA — SUBSISTENCIA DE OBLIGACIONES</h4>
<p>La terminación de este contrato por cualquier razón no relevará a las partes de las obligaciones causadas o surgidas con anterioridad a dicha terminación.</p>

<h4>CLÁUSULA UNDÉCIMA — SOLUCIÓN DE CONFLICTOS</h4>
<p>Las diferencias se resolverán mediante mecanismos alternativos (amigable composición o conciliación). Si pasados cuarenta y cinco (45) días calendario no se solucionan, serán resueltas por tribunal de arbitramento (un árbitro si la cuantía es igual o inferior a 1 SMLMV, o tres árbitros si es superior a 2 SMLMV), designado por la Cámara de Comercio de Bogotá, conforme a la Ley 1563 de 2012, en español, en Bogotá D.C.</p>

<h4>CLÁUSULA DUODÉCIMA — NOTIFICACIONES</h4>
<p>Cualquier comunicación entre las partes deberá hacerse por escrito. Estamos ubicados en {$cDir}. Correo: {$cMail}.</p>

<h4>CLÁUSULA DECIMOTERCERA — MODIFICACIONES Y AMPLIACIONES</h4>
<p>Cualquier modificación deberá efectuarse por escrito y firmada por ambas partes; las ampliaciones mediante anexos suscritos por ambas partes. Sin este procedimiento, ninguna modificación o ampliación tendrá validez.</p>

<h4>CLÁUSULA DECIMOCUARTA — INEXISTENCIA DE EXCLUSIVIDAD</h4>
<p>El Contratante podrá, directa o indirectamente, promover los productos y/o servicios de su objeto social, por lo cual no otorga exclusividad al Contratista; ni el Contratista otorga exclusividad de prestación de servicios al Contratante.</p>

<h4>CLÁUSULA DECIMOQUINTA — CLÁUSULA PENAL</h4>
<p>En caso de incumplimiento, la parte incumplida pagará a la cumplida, a título de pena, una suma equivalente al 5% del valor total del contrato.</p>

<h4>CLÁUSULA DECIMOSEXTA — AUSENCIA DE RENUNCIA IMPLÍCITA</h4>
<p>La omisión o demora de cualquiera de las partes en exigir una disposición del contrato no se interpretará como renuncia, ni afectará la validez del contrato ni el derecho de exigir su cumplimiento en el futuro.</p>

<h4>CLÁUSULA DECIMOSÉPTIMA — TÍTULOS</h4>
<p>Los títulos de las cláusulas se utilizan únicamente por conveniencia y no deberán usarse para interpretar el presente contrato.</p>

<h4>CLÁUSULA DECIMOCTAVA — LEY APLICABLE</h4>
<p>El presente contrato se regirá por las disposiciones en él contenidas y por la Ley de la República de Colombia. <b>Parágrafo:</b> las partes aceptan regirse expresamente por lo contenido en este documento.</p>

<h4>CLÁUSULA DECIMONOVENA — ANÁLISIS</h4>
<p>Las partes manifiestan que el presente contrato es fruto del análisis concienzudo de cada una de las cláusulas, afines a los intereses de cada parte, exento de cualquier vicio del consentimiento.</p>

<h4>CLÁUSULA VIGÉSIMA — EMERGENCIA SANITARIA</h4>
<p>En caso de inconveniente por emergencia sanitaria, el contratante se obliga a pagar la totalidad del contrato y a recibir los productos solicitados.</p>

<h4>CLÁUSULA VIGÉSIMA PRIMERA — PERFECCIONAMIENTO</h4>
<p>El presente contrato se entiende perfeccionado con las firmas de las partes. Para constancia se suscribe el presente Contrato N.º {$numero} de manera virtual el {$fecha}, en dos copias de igual tenor y contenido.</p>
<p>Se conviene que, en el evento en que el contrato sea firmado de manera digitalizada, bastará con una sola firma digitalizada por cada parte en el respectivo acápite de firmas, sin que ello afecte la validez del documento, actuando de buena fe y sin presión alguna.</p>

<p style="margin-top:24px">Las firmas de <b>EL CONTRATISTA</b> y de cada <b>CONTRATANTE</b> (acudiente), con su número de cédula, ciudad de expedición y la fecha de firma, se registran en el <b>acápite de firmas</b> de este documento.</p>
HTML;
    }

    private function formData(Contract $contract): array
    {
        return [
            'contract' => $contract,
            'schools'  => School::orderBy('name')->get(),
            'types'    => JacketType::orderBy('sort')->get(),
            'stages'   => Contract::STAGES,
        ];
    }

    private function validated(Request $request, ?int $id): array
    {
        $data = $request->validate([
            'school_id'         => 'required|exists:schools,id',
            'jacket_type_id'    => 'nullable|exists:jacket_types,id',
            'default_combo'     => 'nullable|in:'.implode(',', array_keys(\App\Modules\Chaquetas\Models\Student::COMBOS)),
            'code'              => 'nullable|string|max:60|unique:contracts,code'.($id ? ",$id" : ''),
            'year'             => 'nullable|integer|min:2020|max:2100',
            'price_per_unit'    => 'nullable|numeric|min:0',
            'production_status' => 'required|in:'.implode(',', array_keys(Contract::STAGES)),
            'notes'             => 'nullable|string',
            'deposit_amount'    => 'nullable|numeric|min:0',
            'objeto'            => 'nullable|string',
            'product_details'   => 'nullable|string',
            'combo_value'       => 'nullable|numeric|min:0',
            'contract_total'    => 'nullable|numeric|min:0',
            'total_words'       => 'nullable|string|max:255',
            'delivery_date'     => 'nullable|date',
            'delivery_business_days' => 'nullable|integer|min:1|max:200',
        ]);

        // Mostrar el modelo 3D a los estudiantes (checkbox con hidden 0 + checkbox 1)
        $data['show_3d'] = $request->boolean('show_3d');

        return $data;
    }

    private function nextCode(): string
    {
        $n = Contract::whereYear('created_at', date('Y'))->count() + 1;

        return 'CTR-'.date('Y').'-'.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }
}
