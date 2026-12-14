@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $erro)
                <li>{{ $erro }}</li>
            @endforeach
        </ul>
    </div>
@endif
@foreach ((array) session('assinatura_sucesso', []) as $mensagem)
    <div class="alert alert-success">{{ $mensagem }}</div>
@endforeach
