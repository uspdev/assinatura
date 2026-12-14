<table class="table table-sm mb-0">
    <thead>
        <tr><th>Assinante</th><th>Identificação</th><th>Assinado em</th></tr>
    </thead>
    <tbody>
        @foreach ($arquivo->assinaturas as $a)
            <tr>
                <td>{{ $a->nome }}</td>
                <td>{{ $a->codpes ? 'Nº USP ' . $a->codpes : $a->email }}</td>
                <td>
                    @if ($a->data_assinatura)
                        <span class="text-success">{{ $a->data_assinatura->format('d/m/Y H:i') }}</span>
                    @else
                        <span class="text-muted">pendente</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
