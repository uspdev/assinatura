<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; }
    h2 { font-size: 15px; border-bottom: 1px solid #555; padding-bottom: 4px; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #999; padding: 5px; text-align: left; }
    th { background: #eee; }
    .codigo { font-size: 14px; font-weight: bold; letter-spacing: 1px; }
</style>
</head>
<body>
    <h2>Assinaturas eletrônicas</h2>
    <p><b>Documento:</b> {{ $arquivo->original_name }}</p>
    <p><b>SHA-256 do original:</b> {{ $arquivo->checksum }}</p>

    <table>
        <tr><th>Assinante</th><th>Identificação</th><th>Data e hora</th></tr>
        @foreach ($assinaturas as $a)
            <tr>
                <td>{{ $a->nome }}</td>
                <td>{{ $a->codpes ? 'Nº USP ' . $a->codpes . ' (Senha Única)' : $a->email . ' (código enviado por e-mail)' }}</td>
                <td>{{ $a->data_assinatura->format('d/m/Y H:i:s') }}</td>
            </tr>
        @endforeach
    </table>

    <p style="margin-top: 20px">A autenticidade deste documento pode ser verificada em
        <a href="{{ $urlConsulta }}">{{ $urlConsulta }}</a> com o código:</p>
    <p class="codigo">{{ $arquivo->codigo_validacao }}</p>
    <p>ou enviando este PDF em <a href="{{ route('assinatura.validar') }}">{{ route('assinatura.validar') }}</a>.</p>

    @if ($arquivo->codigo_validacao_usp)
        @php $urlValidadoc = \Uspdev\Assinatura\Service\ValidaDoc::urlPortal($arquivo->codigo_validacao_usp); @endphp
        <p style="margin-top: 20px"><b>Validação na USP (ValidaDoc):</b> este documento é registrado no ValidaDoc
            da Universidade de São Paulo. Para conferir, acesse
            <a href="{{ $urlValidadoc }}">{{ $urlValidadoc }}</a> .</p>
    @endif
</body>
</html>
