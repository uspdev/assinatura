@extends(config('assinatura.layout'))

@section('content')
@include('assinatura::partials.mensagens')

<div class="card">
    <div class="card-header"><h4 class="mb-0">Assinatura de documento</h4></div>
    <div class="card-body">
        <p><b>Assinante:</b> {{ $assinatura->nome }} ({{ $assinatura->email }})</p>
        <p><b>Documento:</b> <a href="{{ $assinatura->arquivo->urlDownload() }}" target="_blank">{{ $assinatura->arquivo->original_name }}</a></p>

        @include('assinatura::partials.assinantes', ['arquivo' => $assinatura->arquivo])

        @if ($assinatura->data_assinatura)
            <p class="mt-3 text-success">Você assinou este documento em {{ $assinatura->data_assinatura->format('d/m/Y H:i') }}.</p>
        @elseif ($assinatura->codpes)
            <p class="mt-3">Este assinante tem nº USP: entre no sistema com a Senha Única e acesse
                <a href="{{ route('assinatura.pendentes') }}">seus documentos pendentes</a>.</p>
        @else
            <form method="POST" action="{{ request()->fullUrl() }}" class="mt-3">
                @csrf
                <div class="form-group">
                    <label for="codigo">Código de validação recebido por e-mail</label>
                    <input type="text" name="codigo" id="codigo" class="form-control" style="max-width: 20em"
                           placeholder="XXXX-XXXX-XXXX-XXXX" autocomplete="off" required>
                </div>
                <p class="small text-muted">Ao assinar, você declara estar de acordo com o conteúdo do documento.</p>
                <button type="submit" class="btn btn-primary" id="assinar">Assinar</button>
            </form>
        @endif
    </div>
</div>
@endsection
