@extends('assinatura::layouts.app')

@section('content')

<h1 class="bg-info text-white">DOCUMENTO {{strtoupper($resultado->situacaoValidacao)}}</h1>

@if(empty($resultado->erro) && $resultado->situacaoValidacao == 'válido')
    <div class="row">
        <div class="col">Unidade validadora:</div>
        <div class="col">{{$resultado->nomeUnidade}}</div>
    </div>
    <div class="row">
        <div class="col">URL USP de validação</div>
        <div class="col"><a href="https://portalservicos.usp.br/iddigital/{{$resultado->codigoValidacao}}">https://portalservicos.usp.br/iddigital/{{$resultado->codigoValidacao}}</a></div>
    </div>
    <div class="row">
        <div class="col">HASH</div>
        <div class="col">{{$resultado->checksumDocumento}}</div>
    </div>
    <div class="row">
        <div class="col">Validado por</div>
        <div class="col">{{$resultado->codigoPessoaCadastro}} - {{$resultado->nomePessoaCadastro}} em {{$resultado->dataValidacao}}</div>
    </div>
    <div class="row">
        <div class="col"><a href="{{$path}}" target="_blank">Baixar Arquivo</a></div>
    </div>
@else
    @if (!empty($resultado->erro))
        <div class="row">
            <div class="col text-danger">{{$resultado->erro}}</div>
        </div>
    @endif
    <div class="row">
        <div class="col text-danger">
            Não foi possível validar o documento
        </div>
        @if (!empty($resultado->situacaoValidacao))
            <div class="row">
                <div class="col">Invalidado por</div>
                <div class="col">{{$resultado->codigoPessoaCadastro}} - {{$resultado->nomePessoaCadastro}} em {{$resultado->dataValidacao}}</div>
            </div>
        @endif
    </div>
@endif

@endsection
