@extends(config('assinatura.layout'))

@section('content')
@include('assinatura::partials.mensagens')

<div class="card mb-3">
    <div class="card-header"><h4 class="mb-0">Documentos para assinar</h4></div>
    <div class="card-body">
        @if ($pendentes->isEmpty())
            <p class="mb-0 text-muted">Não há documentos aguardando sua assinatura.</p>
        @else
            <form method="POST" action="{{ route('assinatura.assinar.pendentes') }}">
                @csrf
                <table class="table table-sm">
                    <thead><tr><th></th><th>Documento</th><th>Assinantes</th></tr></thead>
                    <tbody>
                    @foreach ($pendentes as $assinatura)
                        <tr>
                            <td><input type="checkbox" name="assinaturas[]" value="{{ $assinatura->id }}" id="assinatura-{{ $assinatura->id }}"></td>
                            <td>
                                <label for="assinatura-{{ $assinatura->id }}" class="mb-0">{{ $assinatura->arquivo->original_name }}</label><br>
                                <a href="{{ $assinatura->arquivo->urlDownload() }}" target="_blank">ver documento</a>
                            </td>
                            <td>@include('assinatura::partials.assinantes', ['arquivo' => $assinatura->arquivo])</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="small text-muted">Ao assinar, você declara estar de acordo com o conteúdo dos documentos selecionados.</p>
                <button type="submit" class="btn btn-primary" id="assinar-selecionados">Assinar documentos selecionados</button>
            </form>
        @endif
    </div>
</div>

@if ($assinadas->isNotEmpty())
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center"><h4 class="mb-0">Documentos que você já assinou</h4><a href="{{ route('assinatura.arquivo.ass.email') }}" class="btn btn-sm btn-outline-primary">Ver todos</a></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            @foreach ($assinadas as $assinatura)
                <tr>
                    <td><a href="{{ $assinatura->arquivo->urlDownload() }}" target="_blank">{{ $assinatura->arquivo->original_name }}</a></td>
                    <td>assinado em {{ $assinatura->data_assinatura->format('d/m/Y H:i') }}</td>
                    <td>{{ $assinatura->arquivo->assinado ? 'concluído' : 'aguardando outros assinantes' }}</td>
                </tr>
            @endforeach
        </table>
    </div>
</div>
@endif
@endsection
