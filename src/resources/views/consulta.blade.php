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
            <p><b>Documento:</b> {{ $arquivo->original_name }}</p>
            <p><b>Situação:</b> {{ $arquivo->assinado ? 'assinado por todos' : 'aguardando assinaturas' }}</p>
            @if ($arquivo->codigo_validacao_usp)
                <p><b>ValidaDoc USP:</b>
                    <a href="{{ \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($arquivo->codigo_validacao_usp) }}" target="_blank">{{ $arquivo->codigo_validacao_usp }}</a>
                    (registrado em {{ $arquivo->data_validacao?->format('d/m/Y') }})</p>
            @endif
            @include('assinatura::partials.assinantes')
            @if ($arquivo->assinado)
                <a href="{{ $arquivo->urlDownload() }}" class="btn btn-secondary mt-3" target="_blank">Baixar documento assinado</a>
            @endif
        @endif
    </div>
</div>
@endsection
