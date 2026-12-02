<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/**
 * Guarda imagens enviadas pelo painel: corrige a rotação da foto de celular,
 * reduz para o tamanho máximo, converte para WebP e remove os metadados (EXIF, localização).
 */
class Imagens
{
    public const DISCO = 'public';

    /** Regras de validação comuns a todo envio de imagem (até 8 MB). */
    public const REGRAS = ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'];

    /**
     * @param  bool  $recortar  true = recorta no formato exato (ex.: foto quadrada); false = só reduz mantendo a proporção
     */
    public function salvar(UploadedFile $arquivo, string $pasta, int $largura, ?int $altura = null, bool $recortar = false): string
    {
        $imagem = ImageManager::usingDriver(Driver::class)->decodePath($arquivo->getRealPath());

        if ($recortar && $altura) {
            $imagem->coverDown($largura, $altura);
        } else {
            $imagem->scaleDown($largura, $altura);
        }

        $caminho = trim($pasta, '/').'/'.Str::random(32).'.webp';
        Storage::disk(self::DISCO)->put($caminho, (string) $imagem->encode(new WebpEncoder(quality: 82, strip: true)));

        return $caminho;
    }

    public function apagar(?string $caminho): void
    {
        if ($caminho) {
            Storage::disk(self::DISCO)->delete($caminho);
        }
    }

    public static function url(?string $caminho): ?string
    {
        return $caminho ? Storage::disk(self::DISCO)->url($caminho) : null;
    }
}
