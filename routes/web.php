<?php

use App\Http\Controllers\Admin\AdministradorController;
use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\AutenticacaoController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\CampanhaController;
use App\Http\Controllers\Admin\CategoriaController;
use App\Http\Controllers\Admin\ClienteController;
use App\Http\Controllers\Admin\ConfiguracaoPagamentoController;
use App\Http\Controllers\Admin\CupomController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\EquipeController;
use App\Http\Controllers\Admin\EstoqueController;
use App\Http\Controllers\Admin\ImagemProdutoController;
use App\Http\Controllers\Admin\LojaController;
use App\Http\Controllers\Admin\MinhaContaController;
use App\Http\Controllers\Admin\PagamentoManualController;
use App\Http\Controllers\Admin\PaginaController;
use App\Http\Controllers\Admin\PainelController;
use App\Http\Controllers\Admin\ParcelamentoController;
use App\Http\Controllers\Admin\PedidoController;
use App\Http\Controllers\Admin\ProducaoController;
use App\Http\Controllers\Admin\ProdutoController;
use App\Http\Controllers\Admin\ReembolsoController;
use App\Http\Controllers\Admin\RelatorioController;
use App\Http\Controllers\Admin\RetiradaController;
use App\Http\Controllers\Admin\SegurancaController;
use App\Http\Controllers\Admin\SenhaController;
use App\Http\Controllers\Admin\TabelaMedidasController;
use App\Http\Controllers\Admin\TrocaController;
use App\Http\Controllers\Admin\VariacaoController;
use App\Http\Controllers\Admin\VendaManualController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\LojaController as LojaPublicaController;
use App\Http\Controllers\PagamentoController;
use App\Http\Controllers\WebhookMercadoPagoController;
use App\Models\Pagina;
use Illuminate\Support\Facades\Route;

/*
| Loja pública
*/
Route::name('loja.')->controller(LojaPublicaController::class)->group(function () {
    Route::get('/', 'inicio')->name('inicio');
    Route::get('pronta-entrega', 'catalogo')->defaults('tipo', 'estoque')->name('pronta-entrega');
    Route::get('encomendas', 'catalogo')->defaults('tipo', 'encomenda')->name('encomendas');
    Route::get('produto/{slug}', 'produto')->name('produto');
    Route::get('carrinho', 'carrinho')->name('carrinho');
    Route::post('carrinho/conferir', 'conferirCarrinho')->middleware('throttle:60,1')->name('carrinho.conferir');
    Route::get('equipe', 'equipe')->name('equipe');
    Route::get('{pagina}', 'pagina')->whereIn('pagina', array_keys(Pagina::FIXAS))->name('pagina');
});

// Checkout e pagamento (M8)
Route::name('loja.')->group(function () {
    Route::get('checkout', [CheckoutController::class, 'show'])->name('checkout');
    Route::post('checkout', [CheckoutController::class, 'finalizar'])->middleware('throttle:10,1')->name('checkout.finalizar');

    Route::prefix('pagamento/{cobranca}')->name('pagamento')->controller(PagamentoController::class)->group(function () {
        Route::get('/', 'show')->name('');
        Route::get('situacao', 'situacao')->middleware('throttle:60,1')->name('.situacao');
        Route::post('pix', 'pix')->middleware('throttle:10,1')->name('.pix');
        Route::post('cartao', 'cartao')->middleware('throttle:10,1')->name('.cartao');
        Route::post('simular', 'simular')->middleware('throttle:30,1')->name('.simular');
    });
});

// Avisos do Mercado Pago (sem CSRF: ver bootstrap/app.php).
Route::post('webhooks/mercado-pago', WebhookMercadoPagoController::class)->middleware('throttle:120,1')->name('webhooks.mercado-pago');

/*
| Painel administrativo
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AutenticacaoController::class, 'formulario'])->name('login');
        Route::post('login', [AutenticacaoController::class, 'entrar'])->middleware('throttle:20,1')->name('login.entrar');

        Route::get('esqueci-senha', [SenhaController::class, 'formularioEsqueci'])->name('senha.esqueci');
        Route::post('esqueci-senha', [SenhaController::class, 'enviarLink'])
            ->middleware('throttle:5,1')->name('senha.enviar-link');
        Route::get('redefinir-senha/{token}', [SenhaController::class, 'formularioRedefinir'])->name('senha.redefinir');
        Route::post('redefinir-senha', [SenhaController::class, 'redefinir'])
            ->middleware('throttle:10,1')->name('senha.salvar');
    });

    Route::middleware(['auth', 'admin.ativo'])->group(function () {
        Route::get('/', PainelController::class)->name('painel');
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

        // Catálogo (M4)
        Route::get('categorias', [CategoriaController::class, 'index'])->name('categorias.index');
        Route::post('categorias', [CategoriaController::class, 'store'])->name('categorias.store');
        Route::put('categorias/{categoria}', [CategoriaController::class, 'update'])->name('categorias.update');
        Route::patch('categorias/{categoria}/ativo', [CategoriaController::class, 'alternarAtivo'])->name('categorias.ativo');
        Route::patch('categorias/{categoria}/mover', [CategoriaController::class, 'mover'])->name('categorias.mover');
        Route::delete('categorias/{categoria}', [CategoriaController::class, 'destroy'])->name('categorias.destroy');

        Route::resource('medidas', TabelaMedidasController::class)->parameters(['medidas' => 'tabela'])->except('show');

        // Vendas
        Route::get('pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [PedidoController::class, 'show'])->name('pedidos.show');
        Route::patch('pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->name('pedidos.cancelar');
        Route::patch('pedidos/{pedido}/resolver', [PedidoController::class, 'resolver'])->name('pedidos.resolver');
        Route::post('pedidos/{pedido}/simular', [PedidoController::class, 'simular'])->name('pedidos.simular');
        Route::get('pagamentos', [ConfiguracaoPagamentoController::class, 'edit'])->name('pagamentos.edit');
        Route::put('pagamentos', [ConfiguracaoPagamentoController::class, 'update'])->name('pagamentos.update');
        Route::get('emails', [EmailController::class, 'index'])->name('emails.index');
        Route::put('emails', [EmailController::class, 'update'])->name('emails.update');
        Route::post('emails/teste', [EmailController::class, 'teste'])->name('emails.teste');
        Route::get('emails/previa/{tipo}', [EmailController::class, 'previa'])->name('emails.previa');
        Route::post('emails/{email}/reenviar', [EmailController::class, 'reenviar'])->name('emails.reenviar');
        Route::resource('cupons', CupomController::class)->parameters(['cupons' => 'cupom'])->except('show');
        Route::resource('campanhas', CampanhaController::class)->except('show');
        Route::patch('campanhas/{campanha}/publicar', [CampanhaController::class, 'publicar'])->name('campanhas.publicar');
        Route::patch('campanhas/{campanha}/despublicar', [CampanhaController::class, 'despublicar'])->name('campanhas.despublicar');
        Route::patch('campanhas/{campanha}/prorrogar', [CampanhaController::class, 'prorrogar'])->name('campanhas.prorrogar');
        Route::get('campanhas/{campanha}/producao', [ProducaoController::class, 'show'])->name('campanhas.producao');
        Route::get('campanhas/{campanha}/producao/exportar', [ProducaoController::class, 'exportar'])->name('campanhas.producao.exportar');
        Route::patch('campanhas/{campanha}/producao', [ProducaoController::class, 'status'])->name('campanhas.producao.status');
        Route::get('retirada', [RetiradaController::class, 'index'])->name('retirada.index');
        Route::patch('pedidos/{pedido}/retirar', [RetiradaController::class, 'retirar'])->name('pedidos.retirar');
        Route::patch('pedidos/{pedido}/avancar', [PedidoController::class, 'avancar'])->name('pedidos.avancar');
        Route::get('vendas/nova', [VendaManualController::class, 'create'])->name('vendas.create');
        Route::post('vendas', [VendaManualController::class, 'store'])->name('vendas.store');
        Route::post('pedidos/{pedido}/pagamento-manual', [PagamentoManualController::class, 'store'])->name('pedidos.pagamento-manual');
        Route::get('pagamentos/{pagamento}/comprovante', [PagamentoManualController::class, 'comprovante'])->name('pagamentos.comprovante');
        Route::patch('campanhas/{campanha}/cancelar', [CampanhaController::class, 'cancelar'])->name('campanhas.cancelar');
        Route::post('pedidos/{pedido}/estornar', [PedidoController::class, 'estornar'])->name('pedidos.estornar');
        Route::post('pedidos/{pedido}/trocas', [TrocaController::class, 'store'])->name('pedidos.trocas.store');
        Route::get('reembolsos', [ReembolsoController::class, 'index'])->name('reembolsos.index');
        Route::get('relatorios', [RelatorioController::class, 'index'])->name('relatorios.index');
        Route::get('seguranca', [SegurancaController::class, 'edit'])->name('seguranca.edit');
        Route::put('seguranca', [SegurancaController::class, 'update'])->name('seguranca.update');
        Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [BackupController::class, 'gerar'])->middleware('throttle:3,10')->name('backups.gerar');
        Route::get('backups/{disco}/{arquivo}', [BackupController::class, 'baixar'])
            ->where('arquivo', '[A-Za-z0-9_\-\.]+\.zip')->name('backups.baixar');
        Route::get('relatorios/exportar/{formato}', [RelatorioController::class, 'exportar'])->name('relatorios.exportar');
        Route::patch('reembolsos/{reembolso}/concluir', [ReembolsoController::class, 'concluir'])->name('reembolsos.concluir');
        Route::patch('reembolsos/{reembolso}/tentar', [ReembolsoController::class, 'tentar'])->name('reembolsos.tentar');
        Route::get('reembolsos/{reembolso}/comprovante', [ReembolsoController::class, 'comprovante'])->name('reembolsos.comprovante');
        Route::get('clientes/{cliente}', [ClienteController::class, 'show'])->name('clientes.show');
        Route::patch('clientes/{cliente}/anonimizar', [ClienteController::class, 'anonimizar'])->name('clientes.anonimizar');
        Route::get('parcelamento', [ParcelamentoController::class, 'edit'])->name('parcelamento.edit');
        Route::put('parcelamento', [ParcelamentoController::class, 'update'])->name('parcelamento.update');

        Route::resource('produtos', ProdutoController::class)->except('show');
        Route::prefix('produtos/{produto}')->name('produtos.')->group(function () {
            Route::patch('mover', [ProdutoController::class, 'mover'])->name('mover');
            Route::put('personalizacao', [ProdutoController::class, 'personalizacao'])->name('personalizacao');
            Route::put('kit', [ProdutoController::class, 'kit'])->name('kit');
            Route::post('variacoes/gerar', [VariacaoController::class, 'gerar'])->name('variacoes.gerar');
            Route::put('variacoes', [VariacaoController::class, 'atualizar'])->name('variacoes.atualizar');
            Route::post('fotos', [ImagemProdutoController::class, 'store'])->name('fotos.store');
            Route::patch('fotos/{imagem}', [ImagemProdutoController::class, 'update'])->name('fotos.update');
            Route::patch('fotos/{imagem}/mover', [ImagemProdutoController::class, 'mover'])->name('fotos.mover');
            Route::delete('fotos/{imagem}', [ImagemProdutoController::class, 'destroy'])->name('fotos.destroy');
        });

        // Estoque (M5)
        Route::get('estoque', [EstoqueController::class, 'index'])->name('estoque.index');
        Route::post('estoque/produtos/{produto}/lote', [EstoqueController::class, 'lote'])->name('estoque.lote');
        Route::get('estoque/produtos/{produto}/historico', [EstoqueController::class, 'historico'])->name('estoque.historico');
        Route::post('estoque/variacoes/{variacao}', [EstoqueController::class, 'movimentar'])->name('estoque.movimentar');
    });
});
