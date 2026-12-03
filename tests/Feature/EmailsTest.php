<?php

use App\Console\Commands\LembretesDePagamento;
use App\Jobs\EnviarEmail;
use App\Mail\EmailDuckStore;
use App\Models\Campanha;
use App\Models\Cobranca;
use App\Models\Configuracao;
use App\Models\Email;
use App\Models\Pagamento;
use App\Models\Pedido;
use App\Models\Produto;
use App\Models\Usuario;
use App\Modulos\Notificacoes\ConfiguracaoEmail;
use App\Modulos\Notificacoes\Modelos;
use App\Modulos\Pagamentos\Gateways\Simulador;
use App\Modulos\Pagamentos\Pagamentos;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;

// M10: e-mails automáticos (RF-NOT), registro, reenvio, lembretes e configuração do Brevo.

beforeEach(fn () => Mail::fake());

function emailsDo(string $tipo)
{
    return Email::where('tipo', $tipo)->orderBy('id')->get();
}

function saiuPara(string $tipo, string $email): bool
{
    return Mail::sent(EmailDuckStore::class, fn (EmailDuckStore $m) => $m->pacote['view'] === "emails.{$tipo}" && $m->hasTo($email))->isNotEmpty();
}

function cobrancaDe(string $email): Cobranca
{
    return Cobranca::whereRelation('cliente', 'email', $email)->sole();
}

it('reserva confirmada sai na hora, fica registrada e aparece no pedido', function () {
    reservar(dadosReserva([linhaEncomenda(lojaEncomenda('Moletom'))]))->assertOk();

    expect(emailsDo('reserva_confirmada')->sole())
        ->status->toBe('enviado')->destinatario->toBe('bia@x.com')->tentativas->toBe(1)
        ->assunto->toBe('[TESTE] Reserva confirmada: Moletons 2027') // simulador = pedido de teste
        ->and(saiuPara('reserva_confirmada', 'bia@x.com'))->toBeTrue();

    $this->actingAs(Usuario::factory()->create())->get(route('admin.pedidos.show', Pedido::sole()))
        ->assertOk()->assertSee('Reserva confirmada')->assertSee('Enviado');
});

it('ciclo da campanha: link na Data X, lembretes às 9h, Não pago e prorrogação', function () {
    $cobranca = duasReservas();
    reservar(dadosReserva([linhaEncomenda(Produto::sole())], ['nome' => 'Caio Reis', 'email' => 'caio@x.com']))->assertOk();
    fecharReservas();

    expect(emailsDo('link_pagamento')->pluck('destinatario')->all())->toBe(['bia@x.com', 'caio@x.com']); // um por cliente

    pagarComPix(cobrancaDe('caio@x.com'))->assertJsonPath('status', 'paga');
    expect(saiuPara('pagamento_confirmado_encomenda', 'caio@x.com'))->toBeTrue();

    [$doisDias, $ultimoDia] = LembretesDePagamento::momentos(Campanha::sole()->data_y);
    $this->travelTo($doisDias->copy()->subMinute());
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 0');
    $this->travelTo($doisDias);
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 1');
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 0'); // não repete
    $this->travelTo($ultimoDia->copy()->addMinutes(2));
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 1');
    expect(emailsDo('lembrete_dois_dias')->sole()->destinatario)->toBe('bia@x.com')
        ->and(emailsDo('lembrete_ultimo_dia')->sole()->destinatario)->toBe('bia@x.com');

    passarDataY();
    expect(emailsDo('reserva_nao_paga')->pluck('destinatario')->all())->toBe(['bia@x.com']);

    $nova = now()->addDays(4)->setTime(23, 59);
    $this->actingAs(Usuario::factory()->create())
        ->patch(route('admin.campanhas.prorrogar', Campanha::sole()), ['data_y' => $nova->format('Y-m-d\TH:i')])->assertRedirect();
    expect(emailsDo('prazo_prorrogado')->pluck('destinatario')->all())->toBe(['bia@x.com'])
        ->and(Campanha::sole()->prorrogada_em)->not->toBeNull();

    // os lembretes seguem a nova data, sem sair na hora da prorrogação
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 0');
    $this->travelTo(LembretesDePagamento::momentos($nova)[0]);
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 1');
    expect(emailsDo('lembrete_dois_dias'))->toHaveCount(2);

    $this->get(route('admin.pedidos.show', $cobranca->pedidos()->first()))->assertOk()
        ->assertSee('Link de pagamento (Data X)')->assertSee('Prazo prorrogado');
});

it('lembrete não sai de um momento anterior ao fechamento das reservas', function () {
    $dataY = now()->addDays(8)->setTime(23, 59);
    $campanha = lojaCampanha(['data_x' => $dataY->copy()->subHours(30), 'data_y' => $dataY]);
    reservar(dadosReserva([linhaEncomenda(lojaEncomenda('Moletom', $campanha))]))->assertOk();
    fecharReservas(); // já passou do momento de "faltam 2 dias"

    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 0');
    $this->travelTo(LembretesDePagamento::momentos($dataY)[1]);
    $this->artisan('emails:lembretes')->expectsOutputToContain('enviados: 1');
    expect(emailsDo('lembrete_dois_dias'))->toHaveCount(0)->and(emailsDo('lembrete_ultimo_dia'))->toHaveCount(1);
});

it('Data Y antes das 9h: o lembrete do dia sai 3 horas antes', function () {
    $dataY = now()->addDays(10)->setTime(8, 0);

    expect(LembretesDePagamento::momentos($dataY)[1]->format('Y-m-d H:i'))->toBe($dataY->copy()->subHours(3)->format('Y-m-d H:i'));
});

it('pagamento de pronta entrega confirma com o local de retirada', function () {
    $camiseta = lojaProduto('Camiseta', ['P' => 3]);
    $resposta = $this->postJson(route('loja.checkout.finalizar'), [
        'itens' => [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta, 'P'), 'quantidade' => 1]],
        'nome' => 'Ana Souza', 'email' => 'ana@x.com', 'whatsapp' => '38999991234', 'curso' => 'Odontologia', 'periodo' => '3º', 'aceite_termos' => true,
    ])->assertOk();
    $cobranca = Cobranca::where('token', basename(parse_url($resposta->json('url'), PHP_URL_PATH)))->sole();

    pagarComPix($cobranca)->assertJsonPath('status', 'paga');

    $enviado = Mail::sent(EmailDuckStore::class, fn ($m) => $m->pacote['view'] === 'emails.pagamento_confirmado')->sole();
    expect($enviado->hasTo('ana@x.com'))->toBeTrue()
        ->and($enviado->render())->toContain('Como retirar')->toContain('Sala da atlética')->toContain($cobranca->pedidos()->sole()->codigo);
    expect(Email::count())->toBe(1); // pedido expirado ou só criado não gera e-mail (RN-15)
});

it('estorno avisa o cliente e os admins ativos; contestação só os admins', function () {
    Usuario::factory()->count(2)->create();
    Usuario::factory()->create(['ativo' => false]);
    $cobranca = duasReservas();
    fecharReservas();
    pagarComPix($cobranca);
    $pix = Pagamento::where('status', 'aprovado')->sole();

    app(Simulador::class)->definir($pix->mp_pagamento_id, 'contestado');
    app(Pagamentos::class)->sincronizar($pix->fresh());
    expect(emailsDo('alerta_admin'))->toHaveCount(2)
        ->and(emailsDo('alerta_admin')->first()->dados['evento'])->toBe('contestacao')
        ->and(emailsDo('estorno'))->toHaveCount(0);

    app(Simulador::class)->definir($pix->mp_pagamento_id, 'estornado');
    app(Pagamentos::class)->sincronizar($pix->fresh());
    expect(emailsDo('estorno')->sole()->destinatario)->toBe('bia@x.com')
        ->and(emailsDo('alerta_admin'))->toHaveCount(4);

    $alerta = Mail::sent(EmailDuckStore::class, fn ($m) => $m->pacote['view'] === 'emails.alerta_admin')->last();
    expect($alerta->pacote['assunto'])->toContain('Estorno no pedido')->and($alerta->render())->toContain('Resolver alerta');
});

it('falha no envio fica registrada e o painel reenvia', function () {
    reservar(dadosReserva([linhaEncomenda(lojaEncomenda('Moletom'))]))->assertOk();
    $email = Email::create(['tipo' => 'reserva_confirmada', 'destinatario' => 'bia@x.com', 'pedido_id' => Pedido::sole()->id]);
    $quebrado = Mockery::mock(ConfiguracaoEmail::class);
    $quebrado->shouldReceive('mailer')->andThrow(new RuntimeException('SMTP fora do ar'));
    $job = new EnviarEmail($email->id);

    expect(fn () => $job->handle(app(Modelos::class), $quebrado))->toThrow(RuntimeException::class);
    $job->failed(new RuntimeException('SMTP fora do ar'));
    expect($email->fresh())->status->toBe('falhou')->tentativas->toBe(1)->erro->toBe('SMTP fora do ar');

    $admin = Usuario::factory()->create();
    $this->actingAs($admin)->get(route('admin.emails.index', ['status' => 'falhou']))->assertOk()
        ->assertSee('SMTP fora do ar')->assertSee('e-mail(s) que falharam');

    $this->post(route('admin.emails.reenviar', $email))->assertRedirect()->assertSessionHas('sucesso');
    expect(Email::latest('id')->first())->status->toBe('enviado')->usuario_id->toBe($admin->id)->tipo->toBe('reserva_confirmada');
});

it('guarda o acesso do Brevo criptografado e envia o e-mail de teste', function () {
    $admin = Usuario::factory()->create(['email' => 'diretoria@x.com']);
    $this->actingAs($admin);

    $this->post(route('admin.emails.teste'))->assertSessionHas('sucesso', fn ($m) => str_contains($m, 'gravado no log'));

    $this->put(route('admin.emails.update'), [
        'email_remetente' => 'loja@duckstore.test', 'smtp_host' => 'smtp-relay.brevo.com', 'smtp_porta' => 587,
        'smtp_usuario' => 'conta@brevo.test', 'smtp_chave' => 'xsmtpsib-chave-secreta',
    ])->assertRedirect()->assertSessionHas('sucesso');

    expect(Configuracao::where('chave', 'smtp_chave')->value('valor'))->not->toContain('xsmtpsib-chave-secreta')
        ->and(app(ConfiguracaoEmail::class)->configurado())->toBeTrue();
    $this->get(route('admin.emails.index'))->assertOk()->assertDontSee('xsmtpsib-chave-secreta')->assertSee('(cadastrada)');

    $this->post(route('admin.emails.teste'))->assertSessionHas('sucesso', fn ($m) => str_contains($m, 'diretoria@x.com'));
    expect(config('mail.mailers.brevo.password'))->toBe('xsmtpsib-chave-secreta');
    $teste = Mail::sent(EmailDuckStore::class)->last();
    expect($teste->hasTo('diretoria@x.com'))->toBeTrue()->and($teste->pacote['assunto'])->toStartWith('[Teste de envio]')
        ->and($teste->envelope()->from->address)->toBe('loja@duckstore.test');

    $this->put(route('admin.emails.update'), ['smtp_host' => 'smtp-relay.brevo.com', 'smtp_porta' => 587, 'email_remetente' => 'loja@duckstore.test', 'smtp_usuario' => 'conta@brevo.test', 'remover_chave' => '1']);
    expect(app(ConfiguracaoEmail::class)->configurado())->toBeFalse();
});

it('os 17 modelos têm prévia em HTML e versão em texto', function () {
    $this->actingAs(Usuario::factory()->create());
    $modelos = app(Modelos::class);

    expect(Modelos::TIPOS)->toHaveCount(17);
    foreach (array_keys(Modelos::TIPOS) as $tipo) {
        $this->get(route('admin.emails.previa', $tipo))->assertOk()->assertSee('Afya FIPMoc');
        $pacote = $modelos->exemplo($tipo);
        expect((string) app(Markdown::class)->renderText($pacote['view'], $pacote['dados']))->not->toBeEmpty();
    }
    $this->get(route('admin.emails.previa', 'inventado'))->assertNotFound();
    $this->get(route('admin.emails.index'))->assertOk()->assertSee('Retirada registrada')->assertSee('em breve');
});
