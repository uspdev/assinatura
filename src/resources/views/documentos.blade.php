@extends(config('assinatura.layout'))

@section('content')
@include('assinatura::partials.mensagens')

<div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
        <h4 class="mb-0">Documentos em assinatura</h4>
        <div>
            <a href="{{ route('assinatura.pendentes') }}" class="btn btn-sm btn-primary">Para assinar</a>
            <a href="{{ route('assinatura.arquivo.ass.email') }}" class="btn btn-sm btn-outline-primary">Documentos assinados</a>
            <a href="{{ route('assinatura.consulta') }}" class="btn btn-sm btn-outline-secondary">Consultar</a>
            <a href="{{ route('assinatura.validar') }}" class="btn btn-sm btn-outline-secondary">Validar PDF</a>
        </div>
    </div>
    <div class="card-body p-0">
        @if (!$validadoc)
            <div class="alert alert-warning m-2 mb-0">ValidaDoc desligado (ASSINATURA_VALIDADOC_HABILITADO=false): use só em testes, os documentos não são registrados na USP.</div>
        @endif
        <form method="GET" class="form-inline m-2">
            <input type="text" name="busca" value="{{ $busca }}" class="form-control form-control-sm mr-2"
                   placeholder="Nome do arquivo, código, assinante ou e-mail">
            <button class="btn btn-sm btn-secondary">Buscar</button>
        </form>

        @if ($arquivos->isEmpty())
            <p class="m-3 text-muted">Nenhum documento enviado para assinatura.</p>
        @else
        <table class="table table-sm mb-0">
            <thead>
                <tr><th>Documento</th><th>Assinantes</th><th>Situação</th><th>Ações</th></tr>
            </thead>
            <tbody>
                @foreach ($arquivos as $arquivo)
                <tr>
                    <td>
                        <a href="{{ route('assinatura.documentos.show', $arquivo) }}" class="font-weight-bold">{{ $arquivo->original_name }}</a><br>
                        <small class="text-muted">{{ $arquivo->created_at->format('d/m/Y H:i') }} · código
                            <a href="{{ route('assinatura.consulta', ['codigo' => $arquivo->codigo_validacao]) }}">{{ $arquivo->codigo_validacao }}</a></small>
                    </td>
                    <td>
                        @include('assinatura::partials.assinantes')
                        @foreach ($arquivo->assinaturas->whereNull('data_assinatura') as $pendente)
                            <a href="{{ route('assinatura.reenviar.email', [$arquivo->id, $pendente->email]) }}" class="small reenviar-email">
                                reenviar e-mail para {{ $pendente->nome }}</a><br>
                        @endforeach
                    </td>
                    <td>
                        <a href="{{ route('assinatura.documentos.show', $arquivo) }}" class="d-block small mb-1">
                            {{ $arquivo->assinaturas->whereNotNull('data_assinatura')->count() }}/{{ $arquivo->assinaturas->count() }} assinaram</a>
                        @if ($arquivo->assinado)
                            <span class="badge badge-success">assinado</span>
                            @if ($arquivo->codigo_validacao_usp)
                                <br><a href="{{ \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($arquivo->codigo_validacao_usp) }}" target="_blank" class="small">ValidaDoc {{ $arquivo->codigo_validacao_usp }}</a>
                            @endif
                        @else
                            <span class="badge badge-warning">aguardando</span>
                        @endif
                    </td>
                    <td class="text-nowrap small">
                        <a href="{{ route('assinatura.documentos.show', $arquivo) }}">status</a><br>
                        <a href="{{ route('assinatura.view', $arquivo) }}" target="_blank">ver</a><br>
                        <a href="{{ route('assinatura.arquivo.original', $arquivo) }}">original</a><br>
                        @if ($arquivo->assinado)
                            <a href="{{ route('assinatura.arquivo.assinado', $arquivo->id) }}">baixar assinado</a><br>
                        @endif
                        <a href="{{ route('assinatura.url.assinado', $arquivo->id) }}" target="_blank">URL (JSON)</a>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
<div class="mb-3">{{ $arquivos->links() }}</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Enviar um PDF para assinatura</h5></div>
    <div class="card-body">
        <form method="POST" action="{{ route('assinatura.cadastro') }}" enctype="multipart/form-data">
            @csrf
            <div class="form-group">
                <input type="file" name="arquivo" accept="application/pdf" class="form-control-file" required>
            </div>
            <p class="small text-muted mb-2">
                Assinantes na ordem em que assinam. Com nº USP, a pessoa assina logada com a Senha Única;
                sem nº USP, recebe um link e um código por e-mail. <b>O último precisa ter nº USP</b>
                (o documento é registrado no ValidaDoc em nome dele).
            </p>
            <table class="table table-sm" id="assinantes-cadastro">
                <thead><tr><th>Nome</th><th>E-mail</th><th>Nº USP</th><th></th></tr></thead>
                <tbody>
                    @foreach (old('assinantes', [[], []]) as $i => $a)
                        <tr>
                            <td><input name="assinantes[{{ $i }}][nome]" value="{{ $a['nome'] ?? '' }}" class="form-control form-control-sm" required></td>
                            <td><input type="email" name="assinantes[{{ $i }}][email]" value="{{ $a['email'] ?? '' }}" class="form-control form-control-sm" required></td>
                            <td><input type="number" name="assinantes[{{ $i }}][codpes]" value="{{ $a['codpes'] ?? '' }}" class="form-control form-control-sm"></td>
                            <td><button type="button" class="btn btn-sm btn-outline-danger remover-assinante">&times;</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="adicionar-assinante">+ assinante</button>
            <button type="submit" class="btn btn-success">Enviar para assinatura</button>
        </form>
    </div>
</div>

@include('assinatura::partials.reenviar-email-js')
<script>
    (function () {
        var tbody = document.querySelector('#assinantes-cadastro tbody');
        var proximo = tbody.rows.length;
        document.getElementById('adicionar-assinante').addEventListener('click', function () {
            var linha = tbody.rows[0].cloneNode(true);
            linha.querySelectorAll('input').forEach(function (input) {
                input.value = '';
                input.name = input.name.replace(/assinantes\[\d+\]/, 'assinantes[' + proximo + ']');
            });
            tbody.appendChild(linha);
            proximo++;
        });
        tbody.addEventListener('click', function (e) {
            if (e.target.classList.contains('remover-assinante') && tbody.rows.length > 1) {
                e.target.closest('tr').remove();
            }
        });
    })();
</script>
@endsection
