<?php

use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\Pedido;
use App\Models\Usuario;
use App\Modulos\Conteudo\Configuracoes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Backup\Events\BackupHasFailed;

// M14a: Turnstile, analytics, cabeçalhos de segurança, limite de login e backups.

const VERIFICACAO_TURNSTILE = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

beforeEach(function () {
    $this->admin = Usuario::factory()->create(['nome' => 'Ana Admin', 'email' => 'ana@duckstore.test']);
    $this->turnstileFalso = false;
    $this->turnstileValido = false;
});

function ligarTurnstile(): void
{
    $configuracoes = app(Configuracoes::class);
    $configuracoes->salvar(['turnstile_site_key' => '0x4AAAAAAAsite']);
    $configuracoes->salvarSegredo('turnstile_secret', '0x4AAAAAAAsegredo');
}

/** A Cloudflare responde conforme test()->turnstileValido (o Http::fake vale uma vez por teste). */
function respostaTurnstile(bool $sucesso): void
{
    test()->turnstileValido = $sucesso;
    if (! test()->turnstileFalso) {
        test()->turnstileFalso = true;
        Http::fake([VERIFICACAO_TURNSTILE => fn () => Http::response(['success' => test()->turnstileValido])]);
    }
}

function compraComToken(?string $token)
{
    $camiseta = lojaProduto('Camiseta', ['Único' => 5]);

    return reservar(dadosReserva(
        [['produto_id' => $camiseta->id, 'variacao_id' => variacaoDe($camiseta), 'quantidade' => 1]],
        $token === null ? [] : ['cf-turnstile-response' => $token],
    ));
}

it('sem as chaves o Turnstile fica desligado e nada é conferido', function () {
    Http::fake();

    compraComToken(null)->assertOk();
    $this->get(route('admin.login'))->assertDontSee('cf-turnstile');
    Http::assertNothingSent();
});

it('checkout com Turnstile ligado: recusa sem token ou com token inválido e aceita o válido', function () {
    ligarTurnstile();
    $this->get(route('admin.login'))->assertSee('data-sitekey="0x4AAAAAAAsite"', false);

    respostaTurnstile(false);
    compraComToken(null)->assertStatus(422)->assertJsonValidationErrors('turnstile');
    Http::assertNothingSent();

    compraComToken('token-falso')->assertStatus(422)->assertJsonValidationErrors('turnstile');
    expect(Pedido::count())->toBe(0);

    respostaTurnstile(true);
    compraComToken('token-bom')->assertOk();
    Http::assertSent(fn ($r) => $r->url() === VERIFICACAO_TURNSTILE && $r['secret'] === '0x4AAAAAAAsegredo' && $r['response'] === 'token-bom');
    expect(Pedido::count())->toBe(1);
});

it('se a Cloudflare não responder, a compra segue (o limite de tentativas continua valendo)', function () {
    ligarTurnstile();
    Http::fake([VERIFICACAO_TURNSTILE => fn () => throw new ConnectionException('timeout')]);

    compraComToken('qualquer')->assertOk();
});

it('login e esqueci minha senha exigem o Turnstile quando ligado', function () {
    ligarTurnstile();
    respostaTurnstile(false);

    $this->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'SenhaForte123', 'cf-turnstile-response' => 'x'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post(route('admin.senha.enviar-link'), ['email' => 'ana@duckstore.test', 'cf-turnstile-response' => 'x'])
        ->assertSessionHasErrors('email');

    respostaTurnstile(true);
    $this->post(route('admin.login.entrar'), ['email' => 'ana@duckstore.test', 'password' => 'SenhaForte123', 'cf-turnstile-response' => 'y'])
        ->assertRedirect(route('admin.painel'));
    $this->assertAuthenticatedAs($this->admin);
});

it('login tem limite por IP, mesmo trocando de e-mail', function () {
    foreach (range(1, 20) as $i) {
        $this->post(route('admin.login.entrar'), ['email' => "robo{$i}@x.com", 'password' => 'errada'])->assertSessionHasErrors('email');
    }

    $this->post(route('admin.login.entrar'), ['email' => 'robo21@x.com', 'password' => 'errada'])->assertStatus(429);
});

it('tela de segurança: salva as chaves, a secreta criptografada e nunca mostrada', function () {
    $this->actingAs($this->admin)->put(route('admin.seguranca.update'), [
        'turnstile_site_key' => '0x4AAAAAAAsite',
        'turnstile_secret' => '0x4AAAAAAAsegredo',
        'analytics_token' => 'ABCDEF0123456789abcdef0123456789',
    ])->assertSessionHas('sucesso');

    expect(Configuracao::where('chave', 'turnstile_secret')->value('valor'))->not->toContain('0x4AAAAAAAsegredo')
        ->and(app(Configuracoes::class)->segredo('turnstile_secret'))->toBe('0x4AAAAAAAsegredo')
        ->and(app(Configuracoes::class)->get('analytics_token'))->toBe('abcdef0123456789abcdef0123456789')
        ->and(Auditoria::where('acao', 'seguranca_alterada')->sole()->depois)->toMatchArray(['turnstile_secret' => 'trocada', 'analytics' => 'ligado']);

    $this->get(route('admin.seguranca.edit'))->assertOk()->assertSee('Ligado')->assertDontSee('0x4AAAAAAAsegredo');

    $this->put(route('admin.seguranca.update'), ['turnstile_site_key' => '0x4AAAAAAAsite', 'analytics_token' => 'curto'])
        ->assertSessionHasErrors('analytics_token');

    $this->put(route('admin.seguranca.update'), ['turnstile_site_key' => '0x4AAAAAAAsite', 'remover_segredo' => '1'])->assertSessionHas('sucesso');
    expect(app(Configuracoes::class)->temSegredo('turnstile_secret'))->toBeFalse();
});

it('analytics só na loja pública e só com o token cadastrado', function () {
    $this->get(route('loja.inicio'))->assertOk()->assertDontSee('cloudflareinsights');

    app(Configuracoes::class)->salvar(['analytics_token' => 'abcdef0123456789abcdef0123456789']);

    $this->get(route('loja.inicio'))->assertSee('static.cloudflareinsights.com/beacon.min.js', false)
        ->assertSee('abcdef0123456789abcdef0123456789');
    $this->actingAs($this->admin)->get(route('admin.painel'))->assertDontSee('cloudflareinsights');
});

it('responde com os cabeçalhos de segurança; o painel pede para não ser indexado', function () {
    $this->get(route('loja.inicio'))
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security')
        ->assertHeaderMissing('X-Robots-Tag');

    $this->get(route('admin.login'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('tela de backups: lista, baixa (com registro) e gera pelo painel', function () {
    Storage::fake('backups');
    Storage::disk('backups')->put('duckstore/2026-12-10-02-30-00.zip', 'zip');
    $this->actingAs($this->admin);

    $this->get(route('admin.backups.index'))->assertOk()->assertSee('2026-12-10-02-30-00.zip');
    $this->get(route('admin.backups.baixar', ['disco' => 'backups', 'arquivo' => '2026-12-10-02-30-00.zip']))->assertOk()->assertDownload('2026-12-10-02-30-00.zip');
    $this->get(route('admin.backups.baixar', ['disco' => 'backups', 'arquivo' => 'outro.zip']))->assertNotFound();
    expect(Auditoria::where('acao', 'backup_baixado')->count())->toBe(1);

    Artisan::shouldReceive('call')->once()->with('backup:run')->andReturn(0);
    $this->post(route('admin.backups.gerar'))->assertRedirect(route('admin.backups.index'))->assertSessionHas('sucesso');
    expect(Auditoria::where('acao', 'backup_gerado')->sole()->depois)->toBe(['sucesso' => true]);

    auth()->logout();
    $this->get(route('admin.backups.index'))->assertRedirect(route('admin.login'));
});

it('falha no backup avisa por e-mail cada admin ativo', function () {
    Usuario::factory()->create(['email' => 'bia@duckstore.test']);
    Usuario::factory()->inativo()->create(['email' => 'velho@duckstore.test']);

    event(new BackupHasFailed(new Exception('disco cheio')));

    $enviados = collect(Mail::mailer()->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage());
    expect($enviados->map(fn ($m) => $m->getTo()[0]->getAddress())->sort()->values()->all())->toBe(['ana@duckstore.test', 'bia@duckstore.test'])
        ->and($enviados->first()->getSubject())->toBe('O backup da DuckStore falhou')
        ->and($enviados->first()->getTextBody())->toContain('disco cheio');
});
