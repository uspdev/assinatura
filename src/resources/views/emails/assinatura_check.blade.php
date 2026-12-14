@component('mail::message')
# Prezado(a) {{ $assinatura->nome }}

Há um documento aguardando sua assinatura eletrônica: **{{ $assinatura->arquivo->original_name }}**.

@if ($assinatura->codpes)
Entre no sistema com sua Senha Única USP para assiná-lo.
@else
Para assinar, abra o link abaixo e informe o código de validação:

**{{ $assinatura->codigo_validacao }}**

O link vale por {{ config('assinatura.validade_link_dias') }} dias.
@endif

@component('mail::button', ['url' => $url])
Assinar documento
@endcomponent

Obrigado,<br>
{{ config('assinatura.nome_sistema') }}
@endcomponent
