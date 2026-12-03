<?php

namespace App\Http\Controllers;

use App\Modulos\Conteudo\Configuracoes;
use App\Modulos\Pagamentos\AssinaturaMercadoPago;
use App\Modulos\Pagamentos\WebhookMercadoPago;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * POST /webhooks/mercado-pago. Sem a assinatura secreta cadastrada, ou com assinatura errada, o aviso
 * é recusado (RNF-08); a conferência periódica continua confirmando os pagamentos.
 */
class WebhookMercadoPagoController extends Controller
{
    public function __invoke(Request $request, Configuracoes $configuracoes, WebhookMercadoPago $webhook): Response
    {
        // O MP assina o data.id da URL (o PHP troca o ponto por "_" no nome do parâmetro).
        $dataId = $request->query('data_id');
        $dataId = is_scalar($dataId) ? (string) $dataId : null;

        $segredo = $configuracoes->segredo('mp_webhook_segredo');
        if ($segredo === null) {
            $webhook->registrarRecusa('A assinatura secreta do webhook não está cadastrada no painel.');

            return response('Webhook não configurado.', 401);
        }

        if (! AssinaturaMercadoPago::valida($segredo, $request->header('x-signature'), $request->header('x-request-id'), $dataId)) {
            $webhook->registrarRecusa('Assinatura inválida (confira a assinatura secreta cadastrada no painel).');

            return response('Assinatura inválida.', 401);
        }

        try {
            $webhook->processar($request->json()->all(), $dataId);
        } catch (Throwable) {
            return response('Erro ao processar; tente de novo.', 500);
        }

        return response('ok', 200);
    }
}
