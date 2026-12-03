<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use App\Notifications\LinkDeSenha;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Administrador do painel. Todos têm o mesmo acesso.
 *
 * @property int $id
 * @property string $nome
 * @property string $email
 * @property bool $ativo
 * @property Carbon|null $ultimo_acesso_em
 */
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use Auditavel, HasFactory, Notifiable;

    protected $table = 'usuarios';

    protected $fillable = ['nome', 'email', 'password', 'ativo'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
            'ultimo_acesso_em' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** E-mail sempre em minúsculas e sem espaços. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $valor) => mb_strtolower(trim($valor)));
    }

    public function scopeAtivos(Builder $consulta): void
    {
        $consulta->where('ativo', true);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new LinkDeSenha($token));
    }

    public function auditoriaCamposIgnorados(): array
    {
        return ['created_at', 'updated_at', 'ultimo_acesso_em', 'remember_token'];
    }

    public function auditoriaCamposOcultos(): array
    {
        return ['password'];
    }
}
