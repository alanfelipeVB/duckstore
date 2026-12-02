<?php

use App\Http\Controllers\Admin\AdministradorController;
use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\AutenticacaoController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\EquipeController;
use App\Http\Controllers\Admin\LojaController;
use App\Http\Controllers\Admin\MinhaContaController;
use App\Http\Controllers\Admin\PaginaController;
use App\Http\Controllers\Admin\SenhaController;
use App\Http\Controllers\PrototipoController;
use Illuminate\Support\Facades\Route;

// Página provisória até a loja pública (M6).
Route::view('/', 'loja.em-construcao')->name('loja.inicio');

// Protótipo visual do M2 (fora do ar em produção; sai quando a loja real ficar pronta no M6).
Route::prefix('prototipo')->name('prototipo.')->controller(PrototipoController::class)->group(function () {
    Route::get('/', 'inicio')->name('inicio');
    Route::get('produto/{slug}', 'produto')->name('produto');
    Route::get('estados', 'estados')->name('estados');
    Route::get('equipe', 'equipe')->name('equipe');
    Route::get('pagina/{slug}', 'pagina')->name('pagina');
});

/*
| Painel administrativo
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AutenticacaoController::class, 'formulario'])->name('login');
        Route::post('login', [AutenticacaoController::class, 'entrar'])->name('login.entrar');

        Route::get('esqueci-senha', [SenhaController::class, 'formularioEsqueci'])->name('senha.esqueci');
        Route::post('esqueci-senha', [SenhaController::class, 'enviarLink'])
            ->middleware('throttle:5,1')->name('senha.enviar-link');
        Route::get('redefinir-senha/{token}', [SenhaController::class, 'formularioRedefinir'])->name('senha.redefinir');
        Route::post('redefinir-senha', [SenhaController::class, 'redefinir'])
            ->middleware('throttle:10,1')->name('senha.salvar');
    });

    Route::middleware(['auth', 'admin.ativo'])->group(function () {
        Route::view('/', 'admin.painel')->name('painel');
        Route::post('sair', [AutenticacaoController::class, 'sair'])->name('sair');

        Route::resource('administradores', AdministradorController::class)
            ->parameters(['administradores' => 'administrador'])
            ->except(['show', 'destroy']);
        Route::patch('administradores/{administrador}/ativo', [AdministradorController::class, 'alternarAtivo'])
            ->name('administradores.ativo');
        Route::post('administradores/{administrador}/link-senha', [AdministradorController::class, 'enviarLinkSenha'])
            ->middleware('throttle:5,1')->name('administradores.link-senha');

        Route::get('minha-conta', [MinhaContaController::class, 'edit'])->name('minha-conta');
        Route::put('minha-conta', [MinhaContaController::class, 'atualizarDados'])->name('minha-conta.dados');
        Route::put('minha-conta/senha', [MinhaContaController::class, 'atualizarSenha'])->name('minha-conta.senha');

        Route::get('atividades', [AuditoriaController::class, 'index'])->name('atividades');

        // Conteúdo da loja (M3)
        Route::get('loja', [LojaController::class, 'edit'])->name('loja.edit');
        Route::put('loja', [LojaController::class, 'update'])->name('loja.update');

        Route::resource('banners', BannerController::class)->except('show');
        Route::patch('banners/{banner}/mover', [BannerController::class, 'mover'])->name('banners.mover');

        Route::get('paginas', [PaginaController::class, 'index'])->name('paginas.index');
        Route::post('paginas/previa', [PaginaController::class, 'previa'])->name('paginas.previa');
        Route::get('paginas/{pagina}', [PaginaController::class, 'edit'])->name('paginas.edit');
        Route::put('paginas/{pagina}', [PaginaController::class, 'update'])->name('paginas.update');

        Route::prefix('equipe')->name('equipe.')->controller(EquipeController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('diretorias', 'salvarDiretoria')->name('diretorias.store');
            Route::put('diretorias/{diretoria}', 'salvarDiretoria')->name('diretorias.update');
            Route::delete('diretorias/{diretoria}', 'excluirDiretoria')->name('diretorias.destroy');
            Route::patch('diretorias/{diretoria}/mover', 'moverDiretoria')->name('diretorias.mover');

            Route::get('integrantes/novo', 'novoIntegrante')->name('integrantes.create');
            Route::post('integrantes', 'criarIntegrante')->name('integrantes.store');
            Route::get('integrantes/{integrante}/editar', 'editarIntegrante')->name('integrantes.edit');
            Route::put('integrantes/{integrante}', 'atualizarIntegrante')->name('integrantes.update');
            Route::delete('integrantes/{integrante}', 'excluirIntegrante')->name('integrantes.destroy');
            Route::patch('integrantes/{integrante}/mover', 'moverIntegrante')->name('integrantes.mover');
        });
    });
});
