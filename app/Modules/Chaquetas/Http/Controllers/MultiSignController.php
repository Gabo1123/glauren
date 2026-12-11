<?php

namespace App\Modules\Chaquetas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Chaquetas\Models\ContractSigner;
use App\Modules\Chaquetas\Models\Setting;
use App\Modules\Chaquetas\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class MultiSignController extends Controller
{
    public function __construct(private WhatsAppService $wa) {}

    private function signer(string $token): ContractSigner
    {
        return ContractSigner::with('contract.school', 'contract.jacketType', 'contract.students')
            ->where('token', $token)->firstOrFail();
    }

    /** ¿Este firmante necesita verificarse con código de WhatsApp? */
    private function needsOtp(ContractSigner $s): bool
    {
        return $s->phone && $this->wa->configured();
    }

    private function verifiedInSession(Request $request, ContractSigner $s): bool
    {
        return in_array($s->id, (array) $request->session()->get('signer_verified', []), true);
    }

    /** Documento del contrato con diseño (para descargar en PDF). */
    public function document(string $token)
    {
        $signer = $this->signer($token);
        $contract = $signer->contract->load('school', 'signers.student');

        return view('chaquetas.contrato.documento', compact('contract'));
    }

    public function show(Request $request, string $token)
    {
        $signer = $this->signer($token);
        $contract = $signer->contract;

        $step = 'sign';
        if (! $signer->hasSigned() && $this->needsOtp($signer) && ! $this->verifiedInSession($request, $signer)) {
            $step = 'verify';
        }

        return view('chaquetas.contrato.firmar-multi', compact('signer', 'contract', 'step'));
    }

    /** Envía el código de verificación al WhatsApp del firmante. */
    public function sendCode(Request $request, string $token)
    {
        $signer = $this->signer($token);
        if (! $this->needsOtp($signer)) {
            return back();
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $signer->update(['otp' => Hash::make($code), 'otp_expires' => now()->addMinutes(10)]);

        $brand = \App\Modules\Chaquetas\Support\Brand::name();
        $this->wa->sendText($this->wa->normalize($signer->phone),
            "🔐 {$brand} — Código para firmar el contrato: {$code}\nVence en 10 minutos.");

        return back()->with('ok', 'Te enviamos un código por WhatsApp.');
    }

    public function verify(Request $request, string $token)
    {
        $signer = $this->signer($token);
        $data = $request->validate(['code' => 'required|digits:6']);

        if (! $signer->otp || ! $signer->otp_expires || now()->greaterThan($signer->otp_expires)) {
            return back()->withErrors(['code' => 'El código expiró. Pide uno nuevo.']);
        }
        if (! Hash::check($data['code'], $signer->otp)) {
            return back()->withErrors(['code' => 'Código incorrecto.']);
        }

        $verified = (array) $request->session()->get('signer_verified', []);
        $verified[] = $signer->id;
        $request->session()->put('signer_verified', array_unique($verified));

        return redirect()->route('firmar.multi', $token);
    }

    public function sign(Request $request, string $token)
    {
        $signer = $this->signer($token);

        if ($signer->hasSigned()) {
            return redirect()->route('firmar.multi', $token);
        }
        // Debe estar verificado si aplica
        if ($this->needsOtp($signer) && ! $this->verifiedInSession($request, $signer)) {
            return redirect()->route('firmar.multi', $token);
        }

        $rules = [
            'signer_name'     => 'required|string|max:120',
            'signed_document' => 'required|string|max:40',
            'signature'       => 'required|string',
            'city'            => 'required|string|max:80',
            'student_id'      => 'nullable|integer',
        ];
        // El estudiante que representa es obligatorio si aún no está ligado y el contrato tiene alumnos
        if (! $signer->student_id && $signer->contract->students()->exists()) {
            $rules['student_id'] = 'required|integer';
        }
        $data = $request->validate($rules, [
            'signer_name.required'     => 'Escribe tu nombre completo.',
            'signed_document.required' => 'Escribe tu número de cédula.',
            'city.required'            => 'Escribe la ciudad de expedición de tu cédula.',
            'student_id.required'      => 'Selecciona a qué estudiante representas.',
            'signature.required'       => 'Dibuja tu firma para continuar.',
        ]);

        $path = $this->saveSignature($data['signature']);
        if (! $path) {
            return back()->withErrors(['signature' => 'La firma no se pudo procesar. Vuelve a firmar.']);
        }

        $update = [
            'name'            => $data['signer_name'],
            'signed_document' => $data['signed_document'],
            'city'            => $data['city'],
            'signature_path'  => $path,
            'signed_at'       => now(),
        ];
        // Solo aceptar un estudiante que pertenezca a este contrato
        if (! empty($data['student_id']) && $signer->contract->students()->whereKey($data['student_id'])->exists()) {
            $update['student_id'] = $data['student_id'];
        }
        $signer->update($update);

        // Regenera el texto del contrato con los datos actuales (cédula, ciudad, contratantes sin duplicar)
        $contract = $signer->contract->fresh('school', 'signers', 'students');
        if ($contract->terms) {
            $contract->update(['terms' => $contract->buildTerms()]);
        }

        // Si ya firmaron todos, marca el contrato como firmado
        if ($contract->allSigned()) {
            $first = $contract->signers->firstWhere('signed_at', '!=', null);
            $contract->update([
                'contract_status'    => 'firmado',
                'signed_by_name'     => $contract->signers->pluck('name')->implode(', '),
                'signed_by_document' => $first?->signed_document,
                'signature_path'     => $first?->signature_path,
                'signed_at'          => now(),
            ]);
        }

        return redirect()->route('firmar.multi', $token)->with('signed', true);
    }

    private function saveSignature(string $dataUrl): ?string
    {
        if (! str_starts_with($dataUrl, 'data:image')) {
            return null;
        }
        $parts = explode(',', $dataUrl, 2);
        if (count($parts) !== 2) {
            return null;
        }
        $binary = base64_decode($parts[1], true);
        if ($binary === false) {
            return null;
        }
        // Debe ser una imagen real (evita guardar bytes arbitrarios como .png)
        $info = @getimagesizefromstring($binary);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            return null;
        }
        $name = 'firmas/'.date('Ymd_His').'_'.bin2hex(random_bytes(6)).'.png';
        Storage::disk('public')->put($name, $binary);

        return $name;
    }
}
