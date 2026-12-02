<?php

namespace App\Models;

use App\Models\Concerns\Auditavel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Página institucional com texto em Markdown, editável no painel.
 * As três páginas são fixas; o texto inicial vem de resources/conteudo/paginas/{slug}.md.
 *
 * @property string $slug
 * @property string $titulo
 * @property string $conteudo
 * @property int|null $atualizado_por
 */
class Pagina extends Model
{
    use Auditavel;

    public const FIXAS = [
        'como-funciona' => 'Como funciona',
        'termos' => 'Termos e trocas',
        'privacidade' => 'Política de privacidade',
    ];

    protected $fillable = ['slug', 'titulo', 'conteudo', 'atualizado_por'];

    /** Cria as páginas que ainda não existem, com o rascunho inicial. */
    public static function garantirFixas(): void
    {
        foreach (self::FIXAS as $slug => $titulo) {
            static::firstOrCreate(['slug' => $slug], [
                'titulo' => $titulo,
                'conteudo' => (string) file_get_contents(resource_path("conteudo/paginas/{$slug}.md")),
            ]);
        }
    }

    public static function obter(string $slug): self
    {
        abort_unless(array_key_exists($slug, self::FIXAS), 404);
        self::garantirFixas();

        return static::where('slug', $slug)->firstOrFail();
    }

    /** Converte Markdown em HTML seguro (HTML digitado é descartado e links perigosos bloqueados). */
    public static function markdown(string $texto): string
    {
        return Str::markdown($texto, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 10,
        ]);
    }

    public function html(): string
    {
        return self::markdown($this->conteudo);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'atualizado_por');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Pelo link, a página fixa é criada com o rascunho se ainda não existir. */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return self::obter((string) $value);
    }
}
