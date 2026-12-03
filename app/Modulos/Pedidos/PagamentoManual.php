<?php

namespace App\Modulos\Pedidos;

use App\Models\Pagamento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Pagamento recebido direto pela atlética (RN-58/RN-60): forma, data (hoje ou passado) e comprovante opcional.
 */
final class PagamentoManual
{
    public function __construct(
        public readonly string $metodo,
        public readonly Carbon $pagoEm,
        public readonly ?UploadedFile $comprovante = null,
    ) {}

    public function rotuloMetodo(): string
    {
        return Pagamento::METODOS[$this->metodo] ?? $this->metodo;
    }

    public function descricao(): string
    {
        return 'Pagamento manual: '.$this->rotuloMetodo().' em '.$this->pagoEm->format('d/m/Y');
    }

    /** Dados extras dos e-mails RF-NOT-15/16. */
    public function paraEmail(): array
    {
        return ['forma' => $this->rotuloMetodo(), 'data' => $this->pagoEm->format('d/m/Y')];
    }
}
