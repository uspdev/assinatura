@extends(config('assinatura.layout'))

@section('content')
<div class="card">
    <div class="card-header"><h4 class="mb-0">Documentos pendentes de assinatura</h4></div>
    <div class="card-body">
        @if ($email)
            <div class="alert alert-info">
                Se houver documentos aguardando a assinatura de {{ $email }}, os links para assinar foram enviados para esse e-mail.
            </div>
        @endif
        <p>Tem nº USP? <a href="{{ route('assinatura.pendentes') }}">Entre com a Senha Única</a> para ver seus documentos.</p>
        <p>Assinante externo: informe seu e-mail para receber de novo os links de assinatura.</p>
        <form method="GET" action="{{ route('assinatura.pendente') }}" class="form-inline">
            <input type="email" name="email" class="form-control mr-2" placeholder="seu e-mail" required>
            <button type="submit" class="btn btn-primary">Reenviar links</button>
        </form>
    </div>
</div>
@endsection
