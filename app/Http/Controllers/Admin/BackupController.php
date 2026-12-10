<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Backups do servidor (RNF-17): lista, gera na hora e baixa (cópia fora do servidor feita pelo admin).
 * Os arquivos são zip criptografados: sem a senha do backup, não abrem.
 */
class BackupController extends Controller
{
    public function index(): View
    {
        return view('admin.backups.index', [
            'backups' => $this->listar(),
            'criptografado' => filled(config('backup.backup.password')),
        ]);
    }

    public function gerar(): RedirectResponse
    {
        set_time_limit(300); // com as imagens, pode levar mais que o limite padrão
        $codigo = Artisan::call('backup:run');

        Auditoria::registrar('backup_gerado', depois: ['sucesso' => $codigo === 0]);

        return redirect()->route('admin.backups.index')->with(
            $codigo === 0 ? 'sucesso' : 'erro',
            $codigo === 0 ? 'Backup gerado.' : 'O backup falhou. Os admins receberam um aviso por e-mail; detalhes em storage/logs/laravel.log.'
        );
    }

    public function baixar(string $disco, string $arquivo): StreamedResponse
    {
        $backup = collect($this->listar())->first(fn ($b) => $b['disco'] === $disco && $b['arquivo'] === $arquivo);

        if (! $backup) {
            throw new NotFoundHttpException;
        }

        Auditoria::registrar('backup_baixado', depois: ['arquivo' => $arquivo]);

        return Storage::disk($disco)->download($backup['caminho'], $arquivo);
    }

    /** @return list<array{disco: string, caminho: string, arquivo: string, tamanho: int, data: CarbonImmutable}> */
    private function listar(): array
    {
        $backups = [];

        foreach (config('backup.backup.destination.disks') as $disco) {
            $armazenamento = Storage::disk($disco);

            foreach ($armazenamento->files(config('backup.backup.name')) as $caminho) {
                if (str_ends_with($caminho, '.zip')) {
                    $backups[] = [
                        'disco' => $disco,
                        'caminho' => $caminho,
                        'arquivo' => basename($caminho),
                        'tamanho' => $armazenamento->size($caminho),
                        'data' => CarbonImmutable::createFromTimestamp($armazenamento->lastModified($caminho), config('app.timezone')),
                    ];
                }
            }
        }

        usort($backups, fn ($a, $b) => $b['data'] <=> $a['data']);

        return $backups;
    }
}
