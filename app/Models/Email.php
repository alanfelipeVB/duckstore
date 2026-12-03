<?php

namespace App\Models;

use App\Modulos\Notificacoes\Modelos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Um e-mail automático: quem recebe, de quê, e se foi enviado (RNF-16).
 * O conteúdo é montado na hora de enviar (Modelos), a partir do pedido, da cobrança ou da campanha.
 *
 * @property int $id
 * @property string $tipo
 * @property string $destinatario
 * @property ?array $dados
 * @property string $status
 * @property int $tentativas
 * @property ?Carbon $enviado_em
 */
class Email extends Model
{
    public const STATUS = ['pendente' => 'Na fila', 'enviado' => 'Enviado', 'falhou' => 'Falhou'];

    protected $fillable = ['tipo', 'destinatario', 'pedido_id', 'cobranca_id', 'campanha_id', 'usuario_id', 'chave', 'dados'];

    protected function casts(): array
    {
        return ['dados' => 'array', 'enviado_em' => 'datetime', 'tentativas' => 'integer'];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function cobranca(): BelongsTo
    {
        return $this->belongsTo(Cobranca::class);
    }

    public function campanha(): BelongsTo
    {
        return $this->belongsTo(Campanha::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function rotuloTipo(): string
    {
        return Modelos::TIPOS[$this->tipo]['rotulo'] ?? $this->tipo;
    }

    public function rotuloStatus(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }
}
