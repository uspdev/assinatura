@extends(config('assinatura.layout'))

@section('content')
@include('assinatura::partials.mensagens')

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="mb-0">{{ $admin ? 'Documentos assinados' : 'Documentos que você assinou' }}</h4>
        <a href="{{ route('assinatura.pendentes') }}" class="btn btn-sm btn-outline-primary">Pendentes</a>
    </div>
    <div class="card-body">
        @if ($admin)
            <form method="GET" class="form-inline mb-3">
                <input type="email" name="email" value="{{ $email }}" class="form-control form-control-sm mr-2" placeholder="Filtrar por e-mail do assinante">
                <button class="btn btn-sm btn-secondary">Filtrar</button>
            </form>
        @endif

        @if ($arquivos->isEmpty())
            <p class="mb-0 text-muted">Nenhum documento assinado.</p>
        @else
            <table class="table table-sm">
                <thead><tr><th>Documento</th><th>Assinantes</th><th>Situação</th></tr></thead>
                <tbody>
                @foreach ($arquivos as $arquivo)
                    <tr>
                        <td>
                            <a href="{{ $arquivo->urlDownload() }}" target="_blank">{{ $arquivo->original_name }}</a><br>
                            <small>
                                <a href="{{ route('assinatura.arquivo.original', $arquivo) }}">original</a>
                                @if ($arquivo->assinado)
                                    · <a href="{{ route('assinatura.arquivo.assinado', $arquivo->id) }}">baixar assinado</a>
                                @endif
                                · código <a href="{{ route('assinatura.consulta', ['codigo' => $arquivo->codigo_validacao]) }}">{{ $arquivo->codigo_validacao }}</a>
                            </small>
                        </td>
                        <td>@include('assinatura::partials.assinantes')</td>
                        <td>
                            @if ($arquivo->codigo_validacao_usp)
                                registrado no ValidaDoc
                            @elseif ($arquivo->assinado)
                                assinado por todos
                            @else
                                aguardando assinaturas
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $arquivos->links() }}
        @endif
    </div>
</div>
@endsection
