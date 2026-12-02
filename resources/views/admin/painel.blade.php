<x-layouts.admin titulo="Início">
    <div class="cartao p-6">
        <p class="text-lg font-semibold">Olá, {{ auth()->user()->nome }}!</p>
        <p class="mt-1 text-sm text-zinc-600">
            Os indicadores de vendas, campanhas e alertas aparecem aqui assim que os módulos da loja forem construídos.
        </p>
    </div>
</x-layouts.admin>
