<?php

namespace App\Modules\Chaquetas\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Chaquetas\Models\Contract;
use App\Modules\Chaquetas\Models\Student;
use Illuminate\Http\Request;

class StudentController extends Controller
{
    public function store(Request $request, Contract $contract)
    {
        $data = $this->validated($request, $contract, null);
        if (empty($data['combo'])) {
            $data['combo'] = $contract->defaultCombo();
        }
        $contract->students()->create($data);

        return back()->with('ok', 'Alumno agregado.');
    }

    public function edit(Contract $contract, Student $student)
    {
        abort_unless($student->contract_id === $contract->id, 404);

        return view('admin.contracts.student', compact('contract', 'student'));
    }

    public function update(Request $request, Contract $contract, Student $student)
    {
        abort_unless($student->contract_id === $contract->id, 404);

        $data = $this->validated($request, $contract, $student->id);
        $items = $this->parseItems($request);

        if ($items !== null) {
            $data['items'] = $items;

            // Sincroniza la primera línea de chaqueta a las columnas planas (hoja/export)
            $chaq = collect($items)->firstWhere('garment', 'chaqueta');
            $data['size']          = $chaq['size'] ?? null;
            $data['chest']         = $chaq['m']['chest'] ?? null;
            $data['waist']         = $chaq['m']['waist'] ?? null;
            $data['hip']           = $chaq['m']['hip'] ?? null;
            $data['sleeve_length'] = $chaq['m']['sleeve_length'] ?? null;
            $data['talle_length']  = $chaq['m']['talle_length'] ?? null;

            // Medidas de las prendas extra (buzo/polo/gorra) al JSON measurements
            $meas = [];
            foreach ($items as $it) {
                if ($it['garment'] !== 'chaqueta') {
                    $entry = (array) ($it['m'] ?? []);
                    if (! empty($it['size'])) {
                        $entry['size'] = $it['size'];
                    }
                    if ($entry) {
                        $meas[$it['garment']] = $entry;
                    }
                }
            }
            $data['measurements'] = $meas ?: null;

            // Ajusta el combo al conjunto de prendas (para la vista rápida)
            $data['combo'] = $this->matchCombo($items) ?? $student->combo;
        }

        $student->update($data);

        return redirect()->route('admin.contracts.show', $contract)->with('ok', 'Alumno actualizado.');
    }

    /** Normaliza las líneas de prendas enviadas desde la ficha del alumno. */
    private function parseItems(Request $request): ?array
    {
        $raw = $request->input('items', []);
        if (! is_array($raw)) {
            return null;
        }
        $num = fn ($v) => ($v === null || $v === '') ? null : (float) str_replace(',', '.', (string) $v);

        $out = [];
        foreach ($raw as $line) {
            $g = $line['garment'] ?? null;
            if (! array_key_exists($g, Student::GARMENTS)) {
                continue;
            }
            $m = [];
            foreach ((array) ($line['m'] ?? []) as $f => $v) {
                $n = $num($v);
                if ($n !== null) {
                    $m[$f] = $n;
                }
            }
            $out[] = [
                'garment' => $g,
                'size'    => trim((string) ($line['size'] ?? '')) ?: null,
                'qty'     => max(1, (int) ($line['qty'] ?? 1)),
                'price'   => (float) preg_replace('/[^\d.]/', '', (string) ($line['price'] ?? 0)),
                'm'       => $m ?: null,
            ];
        }

        return $out ?: null;
    }

    /** Busca un combo conocido que coincida con el conjunto de prendas. */
    private function matchCombo(array $items): ?string
    {
        $set = collect($items)->pluck('garment')->unique()->sort()->values()->all();
        foreach (Student::COMBOS as $key => $c) {
            $g = collect($c['garments'])->unique()->sort()->values()->all();
            if ($g === $set) {
                return $key;
            }
        }

        return null;
    }

    public function destroy(Contract $contract, Student $student)
    {
        abort_unless($student->contract_id === $contract->id, 404);
        $student->delete();

        return back()->with('ok', 'Alumno eliminado.');
    }

    /** Importa alumnos desde un archivo CSV (documento, nombre, sexo, apodo, talla). */
    public function import(Request $request, Contract $contract)
    {
        $request->validate(['file' => 'required|file|max:4096']);

        $lines = file($request->file('file')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! $lines) {
            return back()->withErrors(['file' => 'El archivo está vacío.']);
        }

        // Detecta separador (Excel Colombia suele usar ;)
        $delim = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';

        $created = 0;
        $skipped = 0;
        foreach ($lines as $i => $line) {
            $c = array_map('trim', str_getcsv($line, $delim));
            $doc = $c[0] ?? '';

            // Salta encabezado o filas sin documento válido
            if ($doc === '' || ! preg_match('/^\d{5,}$/', preg_replace('/\D/', '', $doc))) {
                continue;
            }
            $doc = preg_replace('/\D/', '', $doc);

            if ($contract->students()->where('document', $doc)->exists()) {
                $skipped++;
                continue;
            }

            $contract->students()->create([
                'document' => $doc,
                'name'     => $c[1] ?? 'Sin nombre',
                'gender'   => $this->normalizeGender($c[2] ?? ''),
                'nickname' => $c[3] ?? null,
                'size'     => $c[4] ?? null,
            ]);
            $created++;
        }

        return back()->with('ok', "Importación lista: $created alumno(s) agregado(s), $skipped ya existían.");
    }

    private function normalizeGender(string $g): ?string
    {
        $g = mb_strtolower(trim($g));
        if (in_array($g, ['m', 'masculino', 'hombre', 'h'], true)) {
            return 'hombre';
        }
        if (in_array($g, ['f', 'femenino', 'mujer'], true)) {
            return 'mujer';
        }

        return null;
    }

    /** Descarga una plantilla CSV de ejemplo. */
    public function template(Contract $contract)
    {
        $csv = "documento,nombre,sexo,apodo,talla\n"
            ."1010101010,Valentina Ríos,mujer,Vale,M\n"
            ."2020202020,Juan Torres,hombre,Juancho,L\n";

        return response("\xEF\xBB\xBF".$csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-alumnos.csv"',
        ]);
    }

    /** Exporta los alumnos del contrato a CSV (abre en Excel). */
    public function export(Contract $contract)
    {
        $rows = [['Documento', 'Nombre', 'Sexo', 'Apodo', 'Talla', 'Pecho', 'Cintura', 'Cadera', 'Manga', 'Talle', 'Pago']];
        foreach ($contract->students()->orderBy('name')->get() as $s) {
            $rows[] = [
                $s->document, $s->name, $s->gender, $s->nickname, $s->size,
                $s->chest, $s->waist, $s->hip, $s->sleeve_length, $s->talle_length,
                $s->isPaid() ? 'Pagado' : 'Pendiente',
            ];
        }

        $csv = collect($rows)->map(fn ($r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $r)))->implode("\n");

        return response("\xEF\xBB\xBF".$csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="alumnos-'.$contract->code.'.csv"',
        ]);
    }

    /** Formato de tallas: ya trae los alumnos del curso, solo se llenan talla y medidas. */
    public function sizesTemplate(Contract $contract)
    {
        $rows = [['Documento', 'Nombre', 'Apodo', 'Sexo', 'Talla', 'Pecho (cm)', 'Cintura (cm)', 'Cadera (cm)', 'Manga (cm)', 'Talle (cm)']];
        $students = $contract->students()->orderBy('name')->get();
        foreach ($students as $s) {
            $rows[] = [$s->document, $s->name, $s->nickname, $s->gender, $s->size,
                $s->chest, $s->waist, $s->hip, $s->sleeve_length, $s->talle_length];
        }
        if ($students->isEmpty()) {
            $rows[] = ['1010101010', 'Valentina Ríos', 'Vale', 'mujer', 'M', '88', '70', '94', '58', '42'];
        }

        return \App\Modules\Chaquetas\Support\StudentSheet::download('tallas-'.($contract->code ?: $contract->id).'.csv', $rows);
    }

    /** Sube el formato de tallas: actualiza a cada alumno por documento (y crea los que no existan). */
    public function sizesImport(Request $request, Contract $contract)
    {
        $request->validate(['file' => 'required|file|max:4096']);
        $S = \App\Modules\Chaquetas\Support\StudentSheet::class;
        $rows = $S::read($request->file('file'));
        if (! $rows || ! array_key_exists('documento', $rows[0])) {
            return back()->withErrors(['file' => 'No encontré la columna "Documento". Descarga el formato de tallas y súbelo sin cambiar los encabezados.']);
        }

        $updated = $created = 0;
        $skipped = [];
        foreach ($rows as $i => $r) {
            $doc = $S::document($r['documento'] ?? '');
            if (strlen($doc) < 5) {
                if (trim(implode('', $r)) !== '') {
                    $skipped[] = 'fila '.($i + 2);
                }
                continue;
            }
            $data = array_filter([
                'size'          => isset($r['talla']) && trim($r['talla']) !== '' ? mb_strtoupper(trim($r['talla'])) : null,
                'chest'         => $S::number($r['pecho'] ?? null),
                'waist'         => $S::number($r['cintura'] ?? null),
                'hip'           => $S::number($r['cadera'] ?? null),
                'sleeve_length' => $S::number($r['manga'] ?? null),
                'talle_length'  => $S::number($r['talle'] ?? null),
                'gender'        => $S::gender($r['sexo'] ?? null),
                'nickname'      => trim($r['apodo'] ?? '') ?: null,
            ], fn ($v) => $v !== null);

            $student = $contract->students()->where('document', $doc)->first();
            if ($student) {
                if ($data) {
                    $student->update($data);
                    $updated++;
                }
            } elseif (trim($r['nombre'] ?? '') !== '') {
                $contract->students()->create($data + [
                    'document' => $doc,
                    'name'     => trim($r['nombre']),
                    'combo'    => $contract->defaultCombo(),
                ]);
                $created++;
            } else {
                $skipped[] = $doc;
            }
        }

        $msg = "Tallas cargadas: $updated alumno(s) actualizado(s)".($created ? ", $created nuevo(s)" : '').'.';
        if ($skipped) {
            $msg .= ' Sin procesar: '.implode(', ', array_slice($skipped, 0, 8)).(count($skipped) > 8 ? '…' : '').' (revisa documento y nombre).';
        }

        return back()->with('ok', $msg);
    }

    /** Vista tipo Excel: toma de medidas de todo el curso. */
    public function measures(Contract $contract)
    {
        $contract->load(['school', 'jacketType']);

        // Pendientes por medir primero (arriba); los ya tomados/llenados bajan.
        $students = $contract->students()->orderBy('name')->get()
            ->sortBy(fn ($s) => $s->hasMeasurements() ? 1 : 0)
            ->values();

        $totalStu    = $students->count();
        $measuredStu = $students->filter(fn ($s) => $s->hasMeasurements())->count();
        $pendingStu  = $totalStu - $measuredStu;

        return view('admin.contracts.measures', compact('contract', 'students', 'totalStu', 'measuredStu', 'pendingStu'));
    }

    /** Guarda de una vez las medidas de todos los alumnos (grid editable). */
    public function saveMeasures(Request $request, Contract $contract)
    {
        $rows = (array) $request->input('students', []);
        $num = fn ($v) => ($v === null || $v === '') ? null : (float) str_replace(',', '.', $v);
        $count = 0;

        // Nombres personalizados de columnas (bordados, colores...) por contrato
        if ($request->has('labels')) {
            $labels = [];
            foreach ((array) $request->input('labels', []) as $k => $v) {
                $v = trim((string) $v);
                if ($v !== '') {
                    $labels[$k] = mb_substr($v, 0, 40);
                }
            }
            $contract->update(['measure_labels' => $labels ?: null]);
        }

        foreach ($rows as $id => $d) {
            $s = $contract->students()->find($id);
            if (! $s) {
                continue;
            }
            $paid = ! empty($d['paid']);

            $s->update([
                'name'           => trim($d['name'] ?? '') ?: $s->name,
                'document'       => trim($d['document'] ?? '') ?: $s->document,
                'gender'         => in_array(($d['gender'] ?? ''), ['hombre', 'mujer'], true) ? $d['gender'] : null,
                'nickname'       => trim($d['nickname'] ?? '') ?: null,
                'notes'          => trim($d['notes'] ?? '') ?: null,
                'notes2'         => trim($d['notes2'] ?? '') ?: null,
                'colors'         => trim($d['colors'] ?? '') ?: null,
                'amount'         => $num($d['amount'] ?? null),
                'price_note'     => trim($d['price_note'] ?? '') ?: null,
                'size'           => trim($d['size'] ?? '') ?: null,
                'combo'          => array_key_exists(($d['combo'] ?? ''), Student::COMBOS) ? $d['combo'] : $s->combo,
                'measurements'   => $this->cleanMeasurements($d['measurements'] ?? null),
                'chest'          => $num($d['chest'] ?? null),
                'waist'          => $num($d['waist'] ?? null),
                'hip'            => $num($d['hip'] ?? null),
                'sleeve_length'  => $num($d['sleeve_length'] ?? null),
                'talle_length'   => $num($d['talle_length'] ?? null),
                'payment_status' => $paid ? 'pagado' : 'pendiente',
                'paid_at'        => $paid ? ($s->paid_at ?? now()) : null,
            ]);
            $count++;
        }

        // Filas nuevas agregadas en la hoja (se crean como alumnos)
        $created = 0;
        foreach ((array) $request->input('new', []) as $d) {
            $name = trim($d['name'] ?? '');
            $doc  = trim($d['document'] ?? '');
            if ($name === '' && $doc === '') {
                continue; // fila vacía, se ignora
            }
            if ($doc === '') {
                continue; // sin documento no se crea
            }
            if ($contract->students()->where('document', $doc)->exists()) {
                continue; // ya existe ese documento en el contrato
            }
            $paid = ! empty($d['paid']);
            $contract->students()->create([
                'document'       => $doc,
                'name'           => $name ?: 'Sin nombre',
                'gender'         => in_array(($d['gender'] ?? ''), ['hombre', 'mujer'], true) ? $d['gender'] : null,
                'nickname'       => trim($d['nickname'] ?? '') ?: null,
                'notes'          => trim($d['notes'] ?? '') ?: null,
                'notes2'         => trim($d['notes2'] ?? '') ?: null,
                'colors'         => trim($d['colors'] ?? '') ?: null,
                'amount'         => $num($d['amount'] ?? null),
                'price_note'     => trim($d['price_note'] ?? '') ?: null,
                'size'           => trim($d['size'] ?? '') ?: null,
                'combo'          => array_key_exists(($d['combo'] ?? ''), Student::COMBOS) ? $d['combo'] : 'chaqueta',
                'measurements'   => $this->cleanMeasurements($d['measurements'] ?? null),
                'chest'          => $num($d['chest'] ?? null),
                'waist'          => $num($d['waist'] ?? null),
                'hip'            => $num($d['hip'] ?? null),
                'sleeve_length'  => $num($d['sleeve_length'] ?? null),
                'talle_length'   => $num($d['talle_length'] ?? null),
                'payment_status' => $paid ? 'pagado' : 'pendiente',
                'paid_at'        => $paid ? now() : null,
            ]);
            $created++;
        }

        $msg = "Medidas guardadas ($count alumno(s))";
        $msg .= $created ? ". $created alumno(s) nuevo(s) agregado(s)." : '.';

        return back()->with('ok', $msg);
    }

    /** Limpia el arreglo de medidas por prenda (buzo/polo): quita vacíos, castea a número. */
    private function cleanMeasurements($raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $num = fn ($v) => ($v === null || $v === '') ? null : (float) str_replace(',', '.', (string) $v);
        $out = [];
        foreach ($raw as $garment => $fields) {
            if (! is_array($fields)) {
                continue;
            }
            $clean = array_filter(array_map($num, $fields), fn ($v) => $v !== null);
            if (! empty($clean)) {
                $out[$garment] = $clean;
            }
        }

        return $out ?: null;
    }

    /**
     * Marca el pago manual y registra cuánto se recibió (permite abonos 50/50).
     * - Sin datos → alterna pagado/pendiente (como antes).
     * - status=pagado|pendiente → fija el estado.
     * - amount_paid sin status → guarda el abono e infiere: pagado si cubre el total.
     */
    public function togglePay(Request $request, Contract $contract, Student $student)
    {
        abort_unless($student->contract_id === $contract->id, 404);

        $request->validate([
            'status'      => 'nullable|in:pagado,pendiente',
            'amount_paid' => 'nullable|numeric|min:0',
        ]);

        $hasStatus = $request->filled('status');
        $hasAmount = $request->has('amount_paid');

        // Compatibilidad: botón simple sin campos → alterna
        if (! $hasStatus && ! $hasAmount) {
            $paid = $student->isPaid();
            $student->update([
                'payment_status' => $paid ? 'pendiente' : 'pagado',
                'paid_at'        => $paid ? null : now(),
            ]);

            return back()->with('ok', $paid ? 'Pago revertido a pendiente.' : 'Alumno marcado como pagado.')->withFragment('alumnos');
        }

        $update = [];
        if ($hasAmount) {
            $update['amount_paid'] = $request->input('amount_paid') === null || $request->input('amount_paid') === ''
                ? null
                : round((float) $request->input('amount_paid'), 2);
        }

        $total = (float) ($student->amount ?: $contract->price_per_unit ?: 0);

        if ($hasStatus) {
            $status = $request->input('status');
        } elseif (array_key_exists('amount_paid', $update) && $update['amount_paid'] !== null) {
            // Solo monto: pagado si cubre el total; si no, abono parcial (queda pendiente)
            $status = ($total > 0 && $update['amount_paid'] >= $total - 1) ? 'pagado' : 'pendiente';
        } else {
            $status = $student->payment_status;
        }

        $update['payment_status'] = $status;
        $update['paid_at'] = $status === 'pagado' ? ($student->paid_at ?? now()) : null;
        // Si lo marca pagado completo y no indicó monto, registra el total recibido
        if ($status === 'pagado' && ! array_key_exists('amount_paid', $update) && $total > 0) {
            $update['amount_paid'] = $total;
        }

        $student->update($update);

        $recibido = $student->amount_paid !== null ? '$'.number_format((float) $student->amount_paid, 0, ',', '.') : '—';

        return back()->with('ok', 'Pago actualizado ('.$status.', recibido '.$recibido.').')->withFragment('alumnos');
    }

    /** Reinicia el PIN del estudiante (creará uno nuevo al entrar). O fija uno si se envía. */
    public function resetPin(Request $request, Contract $contract, Student $student)
    {
        abort_unless($student->contract_id === $contract->id, 404);

        $newPin = preg_replace('/\D/', '', (string) $request->input('pin'));
        if ($newPin && strlen($newPin) === 4) {
            $student->update(['pin' => \Illuminate\Support\Facades\Hash::make($newPin)]);

            return back()->with('ok', "PIN de {$student->name} fijado en {$newPin}.");
        }

        $student->update(['pin' => null]);

        return back()->with('ok', "PIN de {$student->name} reiniciado. Creará uno nuevo al entrar (o recupéralo por WhatsApp).");
    }

    /** Activa/desactiva los avisos por WhatsApp para este alumno. */
    public function toggleNotify(Contract $contract, Student $student)
    {
        abort_unless($student->contract_id === $contract->id, 404);
        $student->update(['notify_optin' => ! $student->notify_optin]);

        return back()->with('ok', $student->notify_optin ? 'Este alumno SÍ recibirá avisos por WhatsApp.' : 'Avisos desactivados para este alumno.');
    }

    private function validated(Request $request, Contract $contract, ?int $id): array
    {
        $unique = 'unique:students,document,'.($id ?? 'NULL').',id,contract_id,'.$contract->id;

        $data = $request->validate([
            'document'      => 'required|string|max:40|'.$unique,
            'name'          => 'required|string|max:160',
            'gender'        => 'nullable|in:hombre,mujer',
            'nickname'      => 'nullable|string|max:60',
            'size'          => 'nullable|string|max:20',
            'combo'         => 'nullable|in:'.implode(',', array_keys(Student::COMBOS)),
            'measurements'      => 'nullable|array',
            'measurements.*'    => 'nullable|array',
            'measurements.*.*'  => 'nullable|numeric',
            'talle_length'  => 'nullable|numeric',
            'sleeve_length' => 'nullable|numeric',
            'chest'         => 'nullable|numeric',
            'waist'         => 'nullable|numeric',
            'hip'           => 'nullable|numeric',
            'payment_status' => 'nullable|in:pendiente,pagado',
            'amount'        => 'nullable|numeric|min:0',
        ]);

        // Limpia medidas vacías de las prendas extra (buzo/polo)
        if (! empty($data['measurements'])) {
            $data['measurements'] = collect($data['measurements'])
                ->map(fn ($fields) => array_filter((array) $fields, fn ($v) => $v !== null && $v !== ''))
                ->filter(fn ($fields) => ! empty($fields))
                ->toArray();
            if (empty($data['measurements'])) {
                $data['measurements'] = null;
            }
        }

        return $data;
    }
}
