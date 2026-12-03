<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** E-mail autorizado a usar um cupom exclusivo (a lista inteira é auditada pelo cupom). */
class CupomEmail extends Model
{
    public $timestamps = false;

    protected $table = 'cupom_emails';

    protected $fillable = ['email'];

    public function cupom(): BelongsTo
    {
        return $this->belongsTo(Cupom::class);
    }
}
