<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Consulta do registro de atividades (RF-ACE-04). Somente leitura.
 */
class AuditoriaController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'usuario' => ['nullable', 'integer', 'exists:usuarios,id'],
            'acao' => ['nullable', 'string', 'in:'.implode(',', array_keys(Auditoria::ROTULOS))],
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
        ], [
            'ate.after_or_equal' => 'A data final deve ser igual ou depois da inicial.',
        ]);

        $registros = Auditoria::query()
            ->with('usuario:id,nome')
            ->when($filtros['usuario'] ?? null, fn ($q, $id) => $q->where('usuario_id', $id))
            ->when($filtros['acao'] ?? null, fn ($q, $acao) => $q->where('acao', $acao))
            ->when($filtros['de'] ?? null, fn ($q, $de) => $q->where('created_at', '>=', $de.' 00:00:00'))
            ->when($filtros['ate'] ?? null, fn ($q, $ate) => $q->where('created_at', '<=', $ate.' 23:59:59'))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.auditoria.index', [
            'registros' => $registros,
            'filtros' => $filtros,
            'usuarios' => Usuario::query()->orderBy('nome')->get(['id', 'nome']),
        ]);
    }
}
