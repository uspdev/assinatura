@extends(config('assinatura.layout'))

@section('content')
@include('assinatura::partials.mensagens')

<div class="card">
    <div class="card-header"><h4 class="mb-0">Validação de documento</h4></div>
    <div class="card-body">
        <form method="POST" action="{{ route('assinatura.validar.enviar') }}" enctype="multipart/form-data" class="mb-3">
            @csrf
            <p>Envie o PDF assinado para conferir se ele é autêntico.</p>
            <input type="file" name="arquivo" accept="application/pdf" required>
            <button type="submit" class="btn btn-primary">Validar</button>
        </form>

        @if ($resultado)
            @if ($assinatura)
                <div class="alert alert-success">
                    Documento autêntico: é a versão de <b>{{ $assinatura->arquivo->original_name }}</b>
                    gerada na assinatura de {{ $assinatura->nome }} em {{ $assinatura->data_assinatura->format('d/m/Y H:i') }}.
                </div>
                @include('assinatura::partials.assinantes', ['arquivo' => $assinatura->arquivo])
            @else
                <div class="alert alert-danger">Este arquivo não corresponde a nenhum documento assinado neste sistema (SHA-256 {{ $hash }}).</div>
            @endif

            @if ($validadoc)
                <div class="alert alert-info mt-3">
                    <b>ValidaDoc USP:</b> documento {{ $validadoc->situacaoValidacao ?? '' }}
                    @if (!empty($validadoc->codigoValidacao))
                        — <a href="{{ \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($validadoc->codigoValidacao) }}" target="_blank">{{ $validadoc->codigoValidacao }}</a>
                    @endif
                    @if (!empty($validadoc->nomeUnidade)) — {{ $validadoc->nomeUnidade }} @endif
                    @if (!empty($validadoc->nomePessoaCadastro)) — registrado por {{ $validadoc->nomePessoaCadastro }} em {{ $validadoc->dataValidacao ?? '' }} @endif
                </div>
            @elseif ($erroValidadoc)
                <div class="alert alert-warning mt-3">{{ $erroValidadoc }}</div>
            @endif
        @endif
    </div>
</div>
@endsection
