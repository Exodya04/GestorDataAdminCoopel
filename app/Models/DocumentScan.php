<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resultado de un escaneo: la respuesta de la API de OCR, o la de RAD ya traducida a esa forma (App\Services\RadReader).
 *
 * @property int|null $user_id quién escaneó; vacío en los escaneos de cuando el escáner era público
 * @property string $status ok | con_observaciones | rechazado
 * @property string|null $document_type tipo del documento; "varios" si la foto traía varias credenciales
 * @property array $result respuesta completa de la API (cifrada en la base)
 */
class DocumentScan extends Model
{
    public const STATUSES = ['ok', 'con_observaciones', 'rechazado'];

    public const MULTIPLE = 'varios';

    protected $fillable = [
        'status',
        'document_type',
        'documents_count',
        'issues_count',
        'message',
        'result',
    ];

    /** El resultado no viaja en listados ni en JSON por accidente. */
    protected $hidden = ['result'];

    protected function casts(): array
    {
        return [
            'result' => 'encrypted:array',
            'documents_count' => 'integer',
            'issues_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Arma el registro a partir de un resultado con la forma de `POST /v1/documents/extract`. */
    public static function fromApiResult(array $result): self
    {
        $documents = $result['documents'] ?? [];

        $issues = count($result['issues'] ?? []);
        foreach ($documents as $document) {
            $issues += count($document['issues'] ?? []);
        }

        return new self([
            'status' => $result['status'],
            'document_type' => $documents
                ? self::MULTIPLE
                : ($result['classification']['document_type'] ?? null),
            'documents_count' => max(1, count($documents)),
            'issues_count' => $issues,
            'message' => (string) ($result['message'] ?? ''),
            'result' => $result,
        ]);
    }
}
