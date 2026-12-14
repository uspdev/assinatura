@extends(config('assinatura.layout'))

@section('content')
<div class="card">
    <div class="card-header"><h4 class="mb-0">Consulta de documento assinado</h4></div>
    <div class="card-body">
        <form method="GET" action="{{ route('assinatura.consulta') }}" class="form-inline mb-3">
            <input type="text" name="codigo" value="{{ $codigo }}" class="form-control mr-2" style="min-width: 20em"
                   placeholder="Código de verificação" required>
            <button type="submit" class="btn btn-primary">Consultar</button>
        </form>

        @if ($codigo && !$arquivo)
            <div class="alert alert-danger">Nenhum documento encontrado com o código {{ $codigo }}.</div>
        @elseif ($arquivo)
            @if ($arquivo->assinado)
                @php $conclusao = $arquivo->assinaturas->max('data_assinatura'); @endphp
                <div class="alert alert-success border-success d-flex align-items-center" id="documento-valido" role="alert">
                    <span style="font-size: 2.5rem; line-height: 1" class="mr-3">&#10004;</span>
                    <div>
                        <h4 class="alert-heading mb-1">Documento válido e assinado</h4>
                        <div><b>{{ $arquivo->original_name }}</b> foi assinado por todos os assinantes
                            ({{ $arquivo->assinaturas->count() }}), com a assinatura concluída em {{ $conclusao?->format('d/m/Y H:i') }}.</div>
                        @if ($arquivo->codigo_validacao_usp)
                            @php $urlValidadoc = \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($arquivo->codigo_validacao_usp); @endphp
                            <div class="mt-2">Verificação no ValidaDoc da USP:
                                <a href="{{ $urlValidadoc }}" target="_blank" class="alert-link" id="link-validadoc">{{ $urlValidadoc }}</a></div>
                        @endif
                    </div>
                </div>
            @else
                <div class="alert alert-warning">
                    <b>{{ $arquivo->original_name }}</b>: aguardando assinaturas
                    ({{ $arquivo->assinaturas->whereNotNull('data_assinatura')->count() }} de {{ $arquivo->assinaturas->count() }}).
                    O documento só fica assinado quando o último assinante assinar.
                </div>
            @endif
            @include('assinatura::partials.assinantes')
            @if ($arquivo->assinado)
                <a href="{{ $arquivo->urlDownload() }}" class="btn btn-secondary mt-3" target="_blank">Baixar documento assinado</a>
            @endif
        @endif
    </div>
</div>
@endsection
