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
        $this->refreshTerms($contract);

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

        if ($borrados) {
            $this->refreshTerms($contract);
        }

        $msg = $borrados
            ? "Se unieron {$borrados} firmante(s) duplicado(s). Se conservaron las firmas y el contrato se actualizó solo."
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
        $this->refreshTerms($contract);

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

    /** Borrador del contrato con la plantilla de Glauren + datos del contrato (delegado al modelo) */
    private function defaultTerms(Contract $c): string
    {
        return $c->buildTerms();
    }

    /** Regenera el texto del contrato con los datos actuales (solo si ya se había generado). */
    private function refreshTerms(Contract $contract): void
    {
        if (! $contract->terms) {
            return;
        }
        $contract->update(['terms' => $contract->fresh('school', 'signers', 'students')->buildTerms()]);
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
