<?php

namespace App\Http\Controllers;

use App\Models\DocumentScan;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Consulta de los escaneos guardados (solo con sesión iniciada). */
class DocumentScanController extends Controller
{
    /** Vista principal: tabla de escaneos con filtros por estatus y tipo de documento. */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', DocumentScan::STATUSES)],
            'type' => ['nullable', 'string', 'max:30'],
        ]);

        $scans = DocumentScan::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $type === 'sin_tipo'
                ? $q->whereNull('document_type')
                : $q->where('document_type', $type))
            ->latest()
            ->latest('id')
            ->select(['id', 'status', 'document_type', 'documents_count', 'issues_count', 'message', 'created_at'])
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Dashboard', [
            'scans' => $scans,
            'filters' => [
                'status' => $filters['status'] ?? '',
                'type' => $filters['type'] ?? '',
            ],
            'totals' => DocumentScan::query()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),
            'types' => DocumentScan::query()
                ->whereNotNull('document_type')
                ->distinct()
                ->orderBy('document_type')
                ->pluck('document_type'),
        ]);
    }

    public function show(DocumentScan $scan): Response
    {
        return Inertia::render('Escaneos/Show', [
            'scan' => [
                'id' => $scan->id,
                'status' => $scan->status,
                'document_type' => $scan->document_type,
                'created_at' => $scan->created_at,
                'result' => $scan->result,
            ],
        ]);
    }
}
