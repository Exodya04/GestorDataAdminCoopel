<?php

namespace App\Http\Controllers;

use App\Models\DocumentScan;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Consulta de los escaneos guardados de todos (solo administradores). */
class DocumentScanController extends Controller
{
    /** Vista principal: tabla de escaneos con filtros por estatus, tipo de documento y quién escaneó. */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', DocumentScan::STATUSES)],
            'type' => ['nullable', 'string', 'max:30'],
            'user' => ['nullable', 'regex:/^(\d{1,18}|sin_usuario)$/'],
        ]);

        $scans = DocumentScan::query()
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $type === 'sin_tipo'
                ? $q->whereNull('document_type')
                : $q->where('document_type', $type))
            ->when($filters['user'] ?? null, fn ($q, $user) => $user === 'sin_usuario'
                ? $q->whereNull('user_id')
                : $q->where('user_id', $user))
            ->with('user')
            ->latest()
            ->latest('id')
            ->select(['id', 'user_id', 'status', 'document_type', 'documents_count', 'issues_count', 'message', 'created_at'])
            ->paginate(20)
            ->withQueryString()
            ->through(fn (DocumentScan $scan) => [
                ...$scan->only(['id', 'status', 'document_type', 'documents_count', 'issues_count', 'message', 'created_at']),
                'user' => $scan->user?->only(['name', 'email']),
            ]);

        return Inertia::render('Dashboard', [
            'scans' => $scans,
            'filters' => [
                'status' => $filters['status'] ?? '',
                'type' => $filters['type'] ?? '',
                'user' => $filters['user'] ?? '',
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
            'users' => User::query()
                ->whereIn('id', DocumentScan::query()->select('user_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => $user->only(['id', 'name', 'email'])),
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
                'user' => $scan->user?->only(['name', 'email']),
                'result' => $scan->result,
            ],
        ]);
    }
}
