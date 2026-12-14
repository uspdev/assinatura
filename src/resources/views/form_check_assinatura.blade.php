@extends('assinatura::layouts.app')

@section('content')

@if ($errors->any())
    <div id="div-error" class="alert alert-danger alert-dismissible fade show" role="alert">
        <ul>
            @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    <script>
      setTimeout(function(){
        var a = document.getElementById("div-error");
        a.style="display:none"
      }, 3000);
    </script>
@endif

@if (empty($email))

    <form action="/assinatura/pendente">
        <input type="text" name="email" id="email">
        <input type="submit" name="enviar" value="Informar e-mail">
    </form>

@else
    <h1>Assinaturas Pendentes</h1>

    @if ($assinaturas->isEmpty())
        <div class="row">
            <div class="col text-danger">NÃO HÁ DOCUMENTOS PARA SEREM ASSINADOS</div>
        </div>
    @else

        <form id="form_check_assinaturas" action="/assinatura/geraAssinatura" method="POST">
            @csrf

            <h2>Selecione os documentos que quer assinar</h2>
            <input type="hidden" name="email" value="{{ $email }}">
            @foreach ($assinaturas as $key=>$assinatura)
                @if ($key == 0)
                    <div class="row">
                        <div class="col"><b>Nome do assinante</b>: {{ $assinatura->nome }}</div>
                    </div>
                @endif
                <div class="row">
                    <div class="col">
                        <input type="checkbox" name="arq_assinatura[]" id="arq_{{$assinatura->arquivo->id}}" value="{{ $assinatura->arquivo->id }}"> <a href="{{ Storage::url($assinatura->arquivo->path_arquivo) }}" target="arquivo_frame" onclick="$('#arq_{{$assinatura->arquivo->id}}').prop('checked',true);">{{ $assinatura->arquivo->original_name }}</a>
                    </div>
                </div>
                @if (empty($assinatura->codpes))
                    <div class="row">
                        <div class="col-7">
                            Informe o código de validação do arquivo que foi informado no e-mail para o arquivo acima:
                            <input type="text" size="5" maxlength="4" value="{{ old('codigo_validacao1'.$assinatura->arquivo->id) }}" id="codigo_validacao1{{$assinatura->arquivo->id}}" name="codigo_validacao1{{$assinatura->arquivo->id}}">-
                            <input type="text" size="5" maxlength="4" value="{{ old('codigo_validacao2'.$assinatura->arquivo->id) }}" id="codigo_validacao2{{$assinatura->arquivo->id}}" name="codigo_validacao2{{$assinatura->arquivo->id}}">-
                            <input type="text" size="5" maxlength="4" value="{{ old('codigo_validacao3'.$assinatura->arquivo->id) }}" id="codigo_validacao3{{$assinatura->arquivo->id}}" name="codigo_validacao3{{$assinatura->arquivo->id}}">-
                            <input type="text" size="5" maxlength="4" value="{{ old('codigo_validacao4'.$assinatura->arquivo->id) }}" id="codigo_validacao4{{$assinatura->arquivo->id}}" name="codigo_validacao4{{$assinatura->arquivo->id}}">
                        </div>
                        <input type="hidden" id="arquivoId_{{$assinatura->arquivo->id}}" value="{{$assinatura->arquivo->id}}">
                        <div class="col-5"><button class="btn btn-info" onclick="return false;" id="reenvioEmail">Reenviar e-mail com código</button></div>
                    </div>
                @endif
            @endforeach
            <div class="row">
                <div class="col">
                    <iframe name="arquivo_frame" id="arquivo_frame" frameborder="0" width="80%" height="300px"></iframe>
                </div>
            </div>

            <input type="submit" value="Assinar documentos selecionados">
        </form>

        <script>
            $(document).ready(function() {
                $('#reenvioEmail').click(function(){
                    $.ajax({
                        type: "GET",
                        url: 'assinatura/reenviarEmail/'+$('#arquivoId_{{$assinatura->arquivo->id}}').val()+'/{{$email}}',
                        data: { _token:$('input[name=_token]').val() },
                        success: function( data ) {
                            alert(data);
                        },
                        error: function ( data ) {
                            alert( "Erro: "+data.status+"-"+data.error);
                        },
                        //dataType: dataType
                    });
                    return false;
                });
            });
        </script>
    @endif
@endif
@endsection

