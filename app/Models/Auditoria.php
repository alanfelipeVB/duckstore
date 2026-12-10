<?php

namespace App\Models;

use App\Exceptions\RegistroImutavelException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Registro de atividade. Só aceita inclusão: nunca é alterado nem apagado.
 *
 * @property int $id
 * @property int|null $usuario_id
 * @property string $acao
 * @property string|null $entidade_tipo
 * @property int|null $entidade_id
 * @property array|null $antes
 * @property array|null $depois
 * @property string $origem
 * @property string|null $ip
 */
class Auditoria extends Model
{
    protected $table = 'auditoria';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** Nome legível de cada ação. */
    public const ROTULOS = [
        'criado' => 'Cadastro',
        'alterado' => 'Alteração',
        'excluido' => 'Exclusão',
        'login' => 'Login',
        'login_falhou' => 'Login recusado',
        'logout' => 'Saída',
        'senha_redefinida' => 'Senha definida pelo link do e-mail',
        'link_senha_enviado' => 'Link de senha enviado',
        'administrador_criado' => 'Administrador criado',
        'administrador_ativado' => 'Administrador reativado',
        'administrador_desativado' => 'Administrador desativado',
        'pedido_cancelado' => 'Pedido cancelado',
        'campanha_prorrogada' => 'Data Y prorrogada',
        'campanha_producao' => 'Produção da campanha (em lote)',
        'pedido_atencao_resolvida' => 'Alerta de pedido resolvido',
        'venda_manual' => 'Venda manual',
        'reserva_manual' => 'Reserva manual',
        'pagamento_manual' => 'Pagamento manual',
        'campanha_cancelada' => 'Campanha cancelada',
        'pedido_estornado' => 'Estorno pelo painel',
        'reembolso_concluido' => 'Devolução manual registrada',
        'reembolso_tentado' => 'Estorno tentado de novo',
        'troca_registrada' => 'Troca de tamanho',
        'cliente_anonimizado' => 'Cliente anonimizado (LGPD)',
        'backup_gerado' => 'Backup gerado pelo painel',
        'backup_baixado' => 'Backup baixado',
        'seguranca_alterada' => 'Configurações de segurança e estatísticas alteradas',
    ];

    /** Nome legível de cada tipo de entidade. */
    public const ENTIDADES = [
        'usuario' => 'Administrador',
        'configuracao' => 'Configuração da loja',
        'banner' => 'Banner',
        'pagina' => 'Página',
        'diretoria' => 'Diretoria',
        'integrante' => 'Integrante da equipe',
        'categoria' => 'Categoria',
        'tabela_medidas' => 'Tabela de medidas',
        'produto' => 'Produto',
        'variacao' => 'Variação de produto',
        'imagem_produto' => 'Foto de produto',
        'campo_personalizacao' => 'Campo de personalização',
        'item_kit' => 'Peça de kit',
        'cupom' => 'Cupom',
        'tabela_juros' => 'Juros do parcelamento',
        'pedido' => 'Pedido',
        'campanha' => 'Campanha',
        'cliente' => 'Cliente',
        'reembolso' => 'Reembolso',
    ];

    protected function casts(): array
    {
        return [
            'antes' => 'array',
            'depois' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw RegistroImutavelException::para('O registro de atividade'));
        static::deleting(fn () => throw RegistroImutavelException::para('O registro de atividade'));
    }

    /**
     * Grava uma atividade. Identifica sozinho o usuário logado, o IP e se veio da tela ou do terminal.
     *
     * @param  array<string, mixed>|null  $antes
     * @param  array<string, mixed>|null  $depois
     */
    public static function registrar(
        string $acao,
        ?Model $entidade = null,
        ?array $antes = null,
        ?array $depois = null,
        ?int $usuarioId = null,
    ): self {
        $requisicao = request();
        $veioDaTela = $requisicao->route() !== null;

        return static::create([
            'usuario_id' => $usuarioId ?? auth()->id(),
            'acao' => $acao,
            'entidade_tipo' => $entidade?->getMorphClass(),
            'entidade_id' => $entidade?->getKey(),
            'antes' => $antes,
            'depois' => $depois,
            'origem' => $veioDaTela ? 'web' : 'console',
            'ip' => $veioDaTela ? $requisicao->ip() : null,
            'user_agent' => $veioDaTela ? Str::limit((string) $requisicao->userAgent(), 252) : null,
        ]);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function rotulo(): string
    {
        return self::ROTULOS[$this->acao] ?? $this->acao;
    }

    public function rotuloEntidade(): ?string
    {
        return $this->entidade_tipo ? (self::ENTIDADES[$this->entidade_tipo] ?? $this->entidade_tipo) : null;
    }
}
