<?php

namespace App\Modules\Chaquetas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ContractSigner extends Model
{
    protected $fillable = [
        'contract_id', 'student_id', 'name', 'role', 'phone', 'email', 'document', 'city', 'token',
        'otp', 'otp_expires', 'signed_document', 'signature_path', 'signed_at', 'sort',
    ];

    protected function casts(): array
    {
        return ['otp_expires' => 'datetime', 'signed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (ContractSigner $s) {
            if (! $s->token) {
                $s->token = Str::random(48);
            }
        });
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * Devuelve el firmante del acudiente de este estudiante, sin duplicar:
     * 1) el que ya está ligado al estudiante, 2) uno agregado a mano con el mismo
     * teléfono o nombre (lo liga al estudiante), o 3) crea uno nuevo.
     */
    public static function findOrCreateForStudent(Contract $contract, Student $student): self
    {
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);
        $norm = fn ($v) => mb_strtolower(trim((string) $v));
        $phone = $digits($student->parent_phone);
        $name = $norm($student->parent_name);

        $signers = $contract->signers()->get();

        if ($s = $signers->firstWhere('student_id', $student->id)) {
            return $s;
        }

        $s = $signers->first(function ($sg) use ($digits, $norm, $phone, $name) {
            if ($sg->student_id) {
                return false;
            }
            if ($phone !== '' && $digits($sg->phone) === $phone) {
                return true;
            }

            return $name !== '' && $norm($sg->name) === $name;
        });
        if ($s) {
            $s->update(['student_id' => $student->id]);

            return $s;
        }

        return $contract->signers()->create([
            'student_id' => $student->id,
            'name'       => trim((string) $student->parent_name) ?: ('Acudiente de '.$student->name),
            'role'       => 'Acudiente',
            'phone'      => $student->parent_phone,
        ]);
    }

    public function hasSigned(): bool
    {
        return (bool) $this->signed_at;
    }

    public function signatureUrl(): ?string
    {
        return $this->signature_path ? Storage::disk('public')->url($this->signature_path) : null;
    }

    public function signUrl(): string
    {
        return url('/firmar/'.$this->token);
    }
}
