@extends('assinatura::layouts.app')

@section('content')

<form id="form_valida_assinaturas" action="/assinatura/validar" method="POST" enctype="multipart/form-data">
    @csrf
    <h1>Validação de Documento</h1>
    <h2>Envie o documento que pretende validar</h2>

    <input type="file" name="arquivo" id="arquivo">
    <input type="submit" value="Validar">
</form>

@endsection
