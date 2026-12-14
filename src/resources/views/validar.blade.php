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
            @php
                $codigoUsp = $validadoc->codigoValidacao ?? $assinatura?->arquivo?->codigo_validacao_usp;
                $urlValidadoc = $codigoUsp ? \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($codigoUsp) : null;
            @endphp
            @if ($validadoc)
                <div class="alert alert-success border-success d-flex align-items-center" id="documento-valido" role="alert">
                    <span style="font-size: 2.5rem; line-height: 1" class="mr-3">&#10004;</span>
                    <div>
                        <h4 class="alert-heading mb-1">Documento válido</h4>
                        <div>Documento {{ $validadoc->situacaoValidacao ?? 'válido' }} no ValidaDoc da USP
                            @if (!empty($validadoc->nomeUnidade)) — {{ $validadoc->nomeUnidade }}@endif
                            @if (!empty($validadoc->nomePessoaCadastro)), registrado por {{ $validadoc->nomePessoaCadastro }} em {{ $validadoc->dataValidacao ?? '' }}@endif.</div>
                        @if ($urlValidadoc)
                            <div class="mt-2">Verificação no ValidaDoc da USP:
                                <a href="{{ $urlValidadoc }}" target="_blank" class="alert-link" id="link-validadoc">{{ $urlValidadoc }}</a></div>
                        @endif
                    </div>
                </div>
            @elseif ($assinatura)
                <div class="alert alert-warning">
                    Documento assinado neste sistema, mas não foi possível confirmar no ValidaDoc{{ $erroValidadoc ? ': ' . $erroValidadoc : '.' }}
                    @if ($urlValidadoc)
                        <div class="mt-2">Verificação no ValidaDoc da USP:
                            <a href="{{ $urlValidadoc }}" target="_blank" class="alert-link">{{ $urlValidadoc }}</a></div>
                    @endif
                </div>
            @else
                <div class="alert alert-danger">
                    Este arquivo não corresponde a nenhum documento assinado (SHA-256 {{ $hash }}).
                    @if ($erroValidadoc)<div class="mt-2">{{ $erroValidadoc }}</div>@endif
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
