<x-layouts.admin titulo="Backups">
    <div class="max-w-3xl space-y-4">
        <section class="cartao space-y-3 p-5 text-sm">
            <p>
                Todo dia às 02:30 o sistema gera um backup do banco de dados, das imagens da loja e dos comprovantes,
                e guarda aqui no servidor (todos dos últimos 7 dias, depois 1 por semana por 8 semanas e 1 por mês por 12 meses).
                Às 08:00 ele confere se o último backup é recente; se não for, os admins recebem um aviso por e-mail.
            </p>
            <p>
                <strong>Baixe um backup pelo menos uma vez por semana</strong> e guarde fora do servidor
                (computador, pendrive ou nuvem pessoal). Se a hospedagem tiver um problema, é essa cópia que salva a loja.
            </p>

            @if ($criptografado)
                <p class="rounded-md bg-emerald-50 p-3 text-emerald-900">
                    Os arquivos são criptografados (AES-256). Só abrem com a senha do backup, que fica guardada
                    no gerenciador de senhas da atlética, nunca no sistema.
                </p>
            @else
                <p class="rounded-md bg-red-50 p-3 text-red-800" role="alert">
                    <strong>Backup sem senha.</strong> Defina <code>BACKUP_ARCHIVE_PASSWORD</code> no <code>.env</code> do servidor
                    antes de baixar arquivos: eles contêm os dados de todos os clientes.
                </p>
            @endif

            <form method="POST" action="{{ route('admin.backups.gerar') }}" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Gerando…';">
                @csrf
                <button type="submit" class="btn btn-secundario">Gerar backup agora</button>
            </form>
        </section>

        <section class="cartao divide-y divide-zinc-100 text-sm" aria-label="Backups guardados">
            @forelse ($backups as $backup)
                <div class="flex flex-wrap items-center justify-between gap-2 p-4">
                    <div>
                        <p class="font-semibold">{{ $backup['data']->format('d/m/Y H:i') }}</p>
                        <p class="text-zinc-500">{{ $backup['tamanho'] < 1048576 ? number_format($backup['tamanho'] / 1024, 0, ',', '.').' KB' : number_format($backup['tamanho'] / 1048576, 1, ',', '.').' MB' }} · {{ $backup['arquivo'] }}</p>
                    </div>
                    <a href="{{ route('admin.backups.baixar', ['disco' => $backup['disco'], 'arquivo' => $backup['arquivo']]) }}" class="btn btn-secundario">Baixar</a>
                </div>
            @empty
                <p class="p-6 text-center text-zinc-600">Nenhum backup ainda.</p>
            @endforelse
        </section>
    </div>
</x-layouts.admin>
