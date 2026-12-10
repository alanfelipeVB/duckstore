<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modulos\Relatorios\PainelInicial;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Painel inicial (RF-DSH-01..03). */
class PainelController extends Controller
{
    public function __invoke(Request $request, PainelInicial $painel): View
    {
        $incluirTeste = $request->boolean('teste');

        return view('admin.painel', ['dados' => $painel->dados($incluirTeste), 'incluirTeste' => $incluirTeste]);
    }
}
