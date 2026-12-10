<?php

namespace App\Providers;

use App\Backup\DumperMysqlEmPhp;
use App\Models\Banner;
use App\Models\Campanha;
use App\Models\CampoPersonalizacao;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Configuracao;
use App\Models\Cupom;
use App\Models\Diretoria;
use App\Models\ImagemProduto;
use App\Models\Integrante;
use App\Models\ItemKit;
use App\Models\Pagina;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Reembolso;
use App\Models\TabelaJuros;
use App\Models\TabelaMedidas;
use App\Models\Usuario;
use App\Models\Variacao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Backup\Tasks\Backup\DbDumperFactory;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Backup do banco gerado em PHP puro (a Hostinger bloqueia proc_open, que o mysqldump exige).
        DbDumperFactory::extend('mysql', fn () => new DumperMysqlEmPhp('mysql'));
        DbDumperFactory::extend('mariadb', fn () => new DumperMysqlEmPhp('mysql'));

        if ($this->app->environment('production')) {
            URL::forceScheme('https');                    // links e formulários sempre em HTTPS
            Model::preventSilentlyDiscardingAttributes(); // erro em vez de ignorar campo não permitido
        }

        // Senha forte: no mínimo 10 caracteres, com maiúsculas, minúsculas e números.
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());

        // Nomes estáveis das entidades na auditoria (não dependem do nome da classe PHP).
        // Todo modelo auditável precisa estar aqui.
        Relation::enforceMorphMap([
            'usuario' => Usuario::class,
            'configuracao' => Configuracao::class,
            'banner' => Banner::class,
            'pagina' => Pagina::class,
            'diretoria' => Diretoria::class,
            'integrante' => Integrante::class,
            'categoria' => Categoria::class,
            'tabela_medidas' => TabelaMedidas::class,
            'produto' => Produto::class,
            'variacao' => Variacao::class,
            'imagem_produto' => ImagemProduto::class,
            'campo_personalizacao' => CampoPersonalizacao::class,
            'item_kit' => ItemKit::class,
            'cupom' => Cupom::class,
            'tabela_juros' => TabelaJuros::class,
            'pedido' => Pedido::class,
            'campanha' => Campanha::class,
            'cliente' => Cliente::class,
            'reembolso' => Reembolso::class,
        ]);
    }
}
