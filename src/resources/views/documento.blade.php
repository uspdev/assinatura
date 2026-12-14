@extends(config('assinatura.layout'))

@php
    $situacao = [
        'assinado' => ['badge-success', 'Assinou'],
        'vez' => ['badge-warning', 'Não assinou (pode assinar agora)'],
        'aguardando' => ['badge-secondary', 'Não assinou (aguardando os anteriores)'],
    ];
@endphp

@section('content')
@include('assinatura::partials.mensagens')

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="mb-0">Status das assinaturas</h4>
        <a href="{{ route('assinatura.documentos') }}" class="btn btn-sm btn-outline-secondary">&larr; Documentos em assinatura</a>
    </div>
    <div class="card-body">
        <h5 class="mb-1"><a href="{{ route('assinatura.view', $arquivo) }}" target="_blank">{{ $arquivo->original_name }}</a></h5>
        <p class="text-muted small mb-3">
            Enviado em {{ $arquivo->created_at->format('d/m/Y H:i') }} · código
            <a href="{{ route('assinatura.consulta', ['codigo' => $arquivo->codigo_validacao]) }}">{{ $arquivo->codigo_validacao }}</a>
        </p>

        <div class="d-flex align-items-center mb-1">
            <strong>{{ $assinados }} de {{ $total }} {{ $total == 1 ? 'assinante assinou' : 'assinantes assinaram' }}</strong>
            <span class="ml-auto">
                @if ($arquivo->assinado)
                    <span class="badge badge-success">Assinado{{ $arquivo->codigo_validacao_usp ? ' · registrado no ValidaDoc' : '' }}</span>
                @else
                    <span class="badge badge-warning">Aguardando {{ $total - $assinados }} {{ $total - $assinados == 1 ? 'assinatura' : 'assinaturas' }}</span>
                @endif
            </span>
        </div>
        <div class="progress mb-4" style="height: 1.25rem">
            <div class="progress-bar {{ $arquivo->assinado ? 'bg-success' : '' }}" role="progressbar"
                 style="width: {{ $percentual }}%" aria-valuenow="{{ $percentual }}" aria-valuemin="0" aria-valuemax="100">{{ $percentual }}%</div>
        </div>

        <table class="table table-sm">
            <thead>
                <tr><th>Ordem</th><th>Assinante</th><th>Identificação</th><th>Situação</th><th>Assinado em</th><th></th></tr>
            </thead>
            <tbody>
                @foreach ($arquivo->assinaturas as $assinatura)
                    @php [$cor, $texto] = $situacao[$situacoes[$assinatura->id]]; @endphp
                    <tr class="{{ $situacoes[$assinatura->id] === 'assinado' ? 'table-success' : '' }}">
                        <td>{{ $assinatura->ordem_assinatura }}º</td>
                        <td>{{ $assinatura->nome }}</td>
                        <td>
                            @if ($assinatura->codpes)
                                Nº USP {{ $assinatura->codpes }} <span class="badge badge-light">Senha Única</span><br>
                                <small class="text-muted">{{ $assinatura->email }}</small>
                            @else
                                {{ $assinatura->email }} <span class="badge badge-light">externo</span>
                            @endif
                        </td>
                        <td><span class="badge {{ $cor }}">{{ $texto }}</span></td>
                        <td>{{ $assinatura->data_assinatura?->format('d/m/Y H:i') ?? '-' }}</td>
                        <td class="text-right text-nowrap">
                            @if (!$assinatura->data_assinatura)
                                <a href="{{ route('assinatura.reenviar.email', [$arquivo->id, $assinatura->email]) }}"
                                   class="btn btn-sm btn-outline-primary py-0 reenviar-email">reenviar e-mail</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="small">
            <a href="{{ route('assinatura.view', $arquivo) }}" target="_blank">ver</a> ·
            <a href="{{ route('assinatura.arquivo.original', $arquivo) }}">original</a>
            @if ($arquivo->assinado)
                · <a href="{{ route('assinatura.arquivo.assinado', $arquivo->id) }}">baixar assinado</a>
                @if ($arquivo->codigo_validacao_usp)
                    · <a href="{{ \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($arquivo->codigo_validacao_usp) }}" target="_blank">ValidaDoc {{ $arquivo->codigo_validacao_usp }}</a>
                @endif
            @endif
        </div>
    </div>
</div>

@include('assinatura::partials.reenviar-email-js')
@endsection
