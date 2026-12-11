<?php

namespace App\Modules\Chaquetas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contract extends Model
{
    /** Etapas de fabricación en orden */
    public const STAGES = [
        'cotizado'         => 'Cotizado',
        'aprobado'         => 'Aprobado',
        'toma_medidas'     => 'Toma de medidas',
        'en_produccion'    => 'En producción',
        'control_calidad'  => 'Control de calidad',
        'listo'            => 'Listo',
        'entregado'        => 'Entregado',
    ];

    protected $fillable = [
        'school_id', 'jacket_type_id', 'code', 'year', 'production_status', 'price_per_unit',
        'terms', 'contract_status', 'sign_token', 'signed_by_name', 'signed_by_document',
        'signature_path', 'sent_at', 'signed_at', 'company_signed_at', 'notes', 'payment_reminder_at',
        'voting_enabled', 'voting_show_results', 'show_3d',
        'design_approved_at', 'join_token', 'join_open', 'student_portal_sign', 'delivery_date', 'default_combo', 'materials',
        'objeto', 'product_details', 'combo_value', 'contract_total', 'total_words', 'delivery_business_days', 'measure_labels',
        'deposit_amount', 'deposit_paid', 'deposit_paid_at', 'deposit_method', 'deposit_proof', 'deposit_declared_at',
    ];

    protected function casts(): array
    {
        return [
            'price_per_unit'      => 'decimal:2',
            'sent_at'             => 'datetime',
            'signed_at'           => 'datetime',
            'company_signed_at'   => 'datetime',
            'payment_reminder_at' => 'datetime',
            'voting_enabled'      => 'boolean',
            'voting_show_results' => 'boolean',
            'show_3d'             => 'boolean',
            'join_open'           => 'boolean',
            'student_portal_sign' => 'boolean',
            'materials'           => 'array',
            'measure_labels'      => 'array',
            'deposit_paid_at'     => 'datetime',
            'deposit_declared_at' => 'datetime',
        ];
    }

    /**
     * Materiales de una prenda para ESTE contrato.
     * Usa los propios del contrato; si no, los del modelo de chaqueta; si no, los por defecto.
     */
    public function materialsFor(string $garment): array
    {
        $own = data_get($this->materials, $garment);
        if (is_array($own) && count($own)) {
            return $own;
        }
        if ($this->jacketType) {
            return $this->jacketType->componentsFor($garment);
        }

        return \App\Modules\Chaquetas\Models\JacketType::defaultsFor($garment);
    }

    protected static function booted(): void
    {
        // Cuando cambia la etapa de producción, la IA avisa sola por WhatsApp
        static::updated(function (Contract $contract) {
            if ($contract->wasChanged('production_status')) {
                try {
                    app(\App\Modules\Chaquetas\Services\OrderNotifier::class)->notifyStage($contract);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('OrderNotifier error', ['msg' => $e->getMessage()]);
                }
                // Al entregar: encuesta de satisfacción + reseña en Google al contacto del colegio
                if ($contract->production_status === 'entregado') {
                    try {
                        \App\Modules\Chaquetas\Support\DeliverySurvey::sendToSchool($contract);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('DeliverySurvey error', ['msg' => $e->getMessage()]);
                    }
                }
            }
        });
    }

    public function studentsTotal(): int
    {
        return $this->students()->count();
    }

    /** Nombre (personalizable) de una columna de la hoja de medidas. */
    public function measureLabel(string $key, string $default): string
    {
        return trim((string) data_get($this->measure_labels, $key)) ?: $default;
    }

    /**
     * Alumnos con medidas tomadas = la cantidad real que va en el contrato.
     * Aunque se coticen o registren más, el contrato cuenta a quienes ya
     * tienen medidas (los confirmados para producción).
     */
    public function measuredCount(): int
    {
        return $this->students->filter(fn ($s) => $s->hasMeasurements())->count();
    }

    public function studentsPaidCount(): int
    {
        return $this->students()->where('payment_status', 'pagado')->count();
    }

    public function studentsPendingCount(): int
    {
        return $this->students()->where(function ($q) {
            $q->where('payment_status', '!=', 'pagado')->orWhereNull('payment_status');
        })->count();
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function jacketType(): BelongsTo
    {
        return $this->belongsTo(JacketType::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ContractPhoto::class);
    }

    public function signers(): HasMany
    {
        return $this->hasMany(ContractSigner::class)->orderBy('sort')->orderBy('id');
    }

    public function priceChanges(): HasMany
    {
        return $this->hasMany(ContractChange::class)->latest();
    }

    /** Token para el registro por QR; se genera y guarda la primera vez. */
    public function joinToken(): string
    {
        if (! $this->join_token) {
            $this->join_token = \Illuminate\Support\Str::random(24);
            $this->save();
        }

        return $this->join_token;
    }

    /** Valor total del contrato (precio unitario × estudiantes) + cambios aprobados. */
    public function totalValue(): float
    {
        $unit = (float) ($this->price_per_unit ?? 0);
        $base = $this->students->sum(fn ($s) => (float) ($s->amount ?? $unit));
        $delta = (float) $this->priceChanges->where('status', 'aprobado')->sum('amount_delta');

        return $base + $delta;
    }

    public function paidValue(): float
    {
        $unit = (float) ($this->price_per_unit ?? 0);

        // Cuenta el monto recibido real (incluye abonos parciales). Si no se registró
        // un monto, usa el total del alumno cuando está marcado como pagado.
        return (float) $this->students->sum(function ($s) use ($unit) {
            if ($s->amount_paid !== null) {
                return (float) $s->amount_paid;
            }

            return $s->payment_status === 'pagado' ? (float) ($s->amount ?? $unit) : 0;
        });
    }

    /** Contrato final: plantilla con los datos rellenados. */
    /**
     * Contrato listo para mostrar en HTML: si el texto trae formato (párrafos, negritas…)
     * se respeta; si es texto plano se convierten los saltos de línea. Siempre sin scripts.
     */
    /** Genera el texto completo del contrato (21 cláusulas) con los datos actuales. */
    public function buildTerms(): string
    {
        $c = $this;
        $S = fn ($k, $d) => Setting::get($k, $d);
        $money = fn ($v) => $v ? '$'.number_format((float) $v, 0, ',', '.').' pesos colombianos' : null;

        $colegio = e($c->school?->name ?? '[EDITA: colegio]');
        $anio    = $c->year ?: date('Y');
        $numero  = e($c->code);
        $fecha   = \Carbon\Carbon::now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY');

        $cNombre = e($S('contratista_nombre', 'Nancy Lorena Gómez Muñoz'));
        $cNit    = e($S('contratista_nit', '1.033.779.133-6'));
        $cCuenta = e($S('contratista_cuenta', 'Bancolombia – Ahorros N.º 91201212184 a nombre de Lorena Gómez Muñoz, CC 1.033.779.133'));
        $cDir    = e($S('contact_address', 'Calle 29 sur #12H-92, Bogotá'));
        $cMail   = e($S('contact_email', 'glaurenz@chaquetasdeprom.com'));

        $valorCombo = $money($c->combo_value ?: $c->price_per_unit) ?: '[EDITA: valor del combo]';
        $valorTotal = $money($c->contract_total) ?: '[EDITA: valor total en números]';
        $valorLetras = $c->total_words ? e($c->total_words) : '[EDITA: valor total en letras]';
        $tablaValores = $c->valuesTableHtml();

        $dias = (int) ($c->delivery_business_days ?: 35);
        $objeto = $c->objeto ? e($c->objeto) : 'Diseño y confección de [EDITA: cantidad] chaquetas y [EDITA: cantidad] busos para el grado once del '.$colegio.'.';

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

    public function renderedContractHtml(): string
    {
        $text = $this->renderedContract();
        if ($text === strip_tags($text)) {
            return nl2br(e($text));
        }
        $html = strip_tags($text, '<p><br><b><strong><i><em><u><ul><ol><li><h1><h2><h3><h4><h5><table><thead><tbody><tfoot><tr><td><th><span><div><hr>');
        $html = preg_replace('/\s+on\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);

        return (string) preg_replace('/javascript\s*:/i', '', $html);
    }

    /** Tabla HTML del valor por estudiante (cláusula segunda). Vacía si no hay alumnos. */
    public function valuesTableHtml(): string
    {
        $base = (float) ($this->combo_value ?: $this->price_per_unit);
        $estudiantes = $this->students->sortBy('name');
        $filas = '';
        $suma = 0.0;
        foreach ($estudiantes as $st) {
            $val = ($st->amount !== null && (float) $st->amount > 0) ? (float) $st->amount : $base;
            $suma += $val;
            $nota = trim((string) $st->price_note);
            $filas .= '<tr><td>'.e($st->name).'</td><td style="text-align:right">'.($val ? '$'.number_format($val, 0, ',', '.') : '—').'</td><td>'.($nota !== '' ? e($nota) : '').'</td></tr>';
        }
        if ($filas === '') {
            return '';
        }

        return '<p>El valor se discrimina por estudiante a continuación. Algunos incluyen bordados u opciones adicionales, por lo que su valor puede ser mayor:</p>'
            .'<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;margin-top:6px">'
            .'<thead><tr><th style="text-align:left">Estudiante</th><th style="text-align:right">Valor</th><th style="text-align:left">Observación</th></tr></thead>'
            .'<tbody>'.$filas.'</tbody>'
            .'<tfoot><tr><td><b>Total ('.$estudiantes->count().' estudiantes)</b></td><td style="text-align:right"><b>$'.number_format($suma, 0, ',', '.').'</b></td><td></td></tr></tfoot>'
            .'</table>';
    }

    public function renderedContract(): string
    {
        $tpl = Setting::get('contract_template', '');
        if (! $tpl) {
            return (string) $this->terms;
        }
        $money = fn ($v) => $v ? '$'.number_format((float) $v, 0, ',', '.').' pesos colombianos' : '[valor]';

        // Lista de contratantes desde los firmantes
        $contratantes = $this->signers->map(function ($s) {
            $doc = $s->signed_document ?: '__________';

            return '• Yo '.$s->name.' con cédula '.$doc.' de Bogotá en representación del Grado 11 para la promoción '
                .$this->year.' del '.($this->school?->name ?? 'Colegio')
                .', quien para todos los efectos del presente contrato se llamará EL CONTRATANTE.';
        })->implode("\n");
        if ($contratantes === '') {
            $contratantes = '• [Acudiente(s) contratante(s)]';
        }

        $repl = [
            '{codigo}'         => $this->code,
            '{fecha}'          => now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY'),
            '{contratantes}'   => $contratantes,
            '{colegio}'        => $this->school?->name ?? '',
            '{promo}'          => $this->year,
            '{objeto}'         => $this->objeto ?: '[Objeto: cantidad y tipo de prendas]',
            '{detalle}'        => $this->product_details ?: '[Detalle y bordados de las prendas]',
            '{valor_combo}'    => $money($this->combo_value ?: $this->price_per_unit),
            '{valor_total}'    => $money($this->contract_total ?: $this->totalValue()),
            '{valor_letras}'   => $this->total_words ?: '[valor en letras]',
            '{tabla_valores}'  => $this->valuesTableHtml(),
            '{anticipo}'       => $this->hasDeposit() ? $money($this->deposit_amount) : '[anticipo]',
            '{anticipo_letras}' => $this->hasDeposit() ? \App\Modules\Chaquetas\Support\NumberToWords::pesos((float) $this->deposit_amount) : '[anticipo en letras]',
            '{contratista}'    => Setting::get('contratista_nombre', \App\Modules\Chaquetas\Support\Brand::name()),
            '{nit}'            => Setting::get('contratista_nit', ''),
            '{cuenta}'         => Setting::get('contratista_cuenta', ''),
            '{cuenta_direccion}' => Setting::get('contact_address', 'Bogotá, Colombia'),
            '{correo}'         => Setting::get('contact_email', 'glauren@chaquetasdeprom.com'),
        ];

        return strtr($tpl, $repl);
    }

    /* ===================== Anticipo del colegio ===================== */

    public function hasDeposit(): bool
    {
        return (float) $this->deposit_amount > 0;
    }

    /** pendiente | en_revision | parcial | pagado | (null si no hay anticipo) */
    public function depositStatus(): ?string
    {
        if (! $this->hasDeposit()) {
            return null;
        }
        $paid = (float) $this->deposit_paid;
        if ($paid >= (float) $this->deposit_amount) {
            return 'pagado';
        }
        if ($this->deposit_declared_at && (! $this->deposit_paid_at || $this->deposit_declared_at->gt($this->deposit_paid_at))) {
            return 'en_revision';
        }

        return $paid > 0 ? 'parcial' : 'pendiente';
    }

    public function depositLabel(): string
    {
        return ['pagado' => 'Anticipo pagado', 'en_revision' => 'Comprobante por revisar', 'parcial' => 'Anticipo parcial', 'pendiente' => 'Anticipo pendiente'][$this->depositStatus()] ?? 'Sin anticipo';
    }

    public function depositDue(): float
    {
        return max(0, (float) $this->deposit_amount - (float) $this->deposit_paid);
    }

    /** Combo por defecto del contrato (lo heredan los alumnos nuevos). */
    public function defaultCombo(): string
    {
        return $this->default_combo ?: 'chaqueta';
    }

    /** ¿El contrato ya está firmado? (cierra la lista de alumnos) */
    public function isSigned(): bool
    {
        return $this->contract_status === 'firmado' || $this->signed_at !== null;
    }

    /** ¿Todos los firmantes registrados ya firmaron? */
    public function allSigned(): bool
    {
        $signers = $this->signers;

        return $signers->count() > 0 && $signers->every(fn ($s) => $s->hasSigned());
    }

    /** ¿Todos los estudiantes ya pagaron? (o el colegio paga todo) */
    public function allStudentsPaid(): bool
    {
        if ($this->school?->schoolPays()) {
            return true;
        }
        $students = $this->students;

        return $students->count() > 0 && $students->every(fn ($s) => $s->payment_status === 'pagado');
    }

    /** Dinero efectivamente recibido: anticipo del colegio + pagos de los alumnos. */
    public function receivedValue(): float
    {
        return (float) $this->deposit_paid + $this->paidValue();
    }

    /** ¿Ya se recibió al menos el 50% del valor del contrato? (dispara el conteo de entrega) */
    public function halfPaid(): bool
    {
        $received = $this->receivedValue();
        if ($received <= 0) {
            return false;
        }
        $total = (float) ($this->contract_total ?: $this->totalValue());
        if ($total > 0) {
            return $received >= ($total * 0.5) - 1; // tolerancia de redondeo
        }

        // Sin valor total conocido: basta con que el anticipo acordado esté pagado
        return $this->hasDeposit() && (float) $this->deposit_paid >= (float) $this->deposit_amount;
    }

    /**
     * Fecha en la que arranca el conteo de días hábiles para la entrega.
     * Según el contrato (cláusula cuarta) el plazo corre una vez entra el primer 50%.
     * Devuelve null mientras no se haya recibido ese 50%: la entrega aún no tiene fecha firme.
     */
    public function deliveryCountStart(): ?\Carbon\Carbon
    {
        $toCarbon = fn ($v) => $v instanceof \Carbon\Carbon ? $v : \Carbon\Carbon::parse($v);

        if (! $this->halfPaid()) {
            return null;
        }

        // Ya entró el 50%: contamos desde el evento más tardío entre la firma y la
        // consignación del anticipo (lo que marque realmente el arranque del taller).
        $anchors = array_filter([$this->signed_at, $this->deposit_paid_at]);
        if (! $anchors) {
            $anchors = array_filter([$this->created_at]);
        }
        if (! $anchors) {
            return null;
        }

        return collect($anchors)->map($toCarbon)->sort()->last();
    }

    /**
     * Fecha de entrega. Usa la fecha manual si existe; si no, calcula los días
     * hábiles colombianos (con festivos) desde que se recibe el 50%. Devuelve
     * null si el 50% todavía no ha ingresado (la entrega aún no tiene fecha firme).
     */
    public function deliveryDate(): ?\Carbon\Carbon
    {
        if ($this->delivery_date) {
            return $this->delivery_date instanceof \Carbon\Carbon
                ? $this->delivery_date
                : \Carbon\Carbon::parse($this->delivery_date);
        }
        $start = $this->deliveryCountStart();
        if (! $start) {
            return null;
        }
        $days = (int) ($this->delivery_business_days ?: 35);

        return \App\Modules\Chaquetas\Support\ColombiaHolidays::addBusinessDays($start->copy(), $days);
    }

    /** Índice de la etapa actual (para dibujar la línea de tiempo) */
    public function stageIndex(): int
    {
        return array_search($this->production_status, array_keys(self::STAGES), true) ?: 0;
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->production_status] ?? $this->production_status;
    }
}
