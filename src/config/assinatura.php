<?php

return [
    /*
    | Disco (config/filesystems.php) e pasta onde ficam os PDFs originais e
    | as versões assinadas. O disco precisa ser local (o PDF é lido do disco
    | para gerar a versão assinada).
    */
    'disco' => env('ASSINATURA_DISCO', 'local'),
    'pasta' => env('ASSINATURA_PASTA', 'assinaturas'),

    /*
    | Layout blade usado pelas páginas da biblioteca. Ele deve ter
    | @yield('content').
    */
    'layout' => env('ASSINATURA_LAYOUT', 'laravel-usp-theme::master'),

    /*
    | Gate (Gate::define) de quem administra as assinaturas: acessa qualquer
    | documento, cadastra documentos em /assinatura/cadastro e lista todos em
    | /assinatura/listar-docs-assinados. null = ninguém.
    */
    'gate_admin' => env('ASSINATURA_GATE_ADMIN', 'admin'),

    // Prefixo das rotas da biblioteca: /assinatura/...
    'prefixo_rotas' => 'assinatura',

    // Nome do sistema, que aparece no assunto do e-mail e é enviado ao ValidaDoc
    'nome_sistema' => env('ASSINATURA_NOME_SISTEMA', env('APP_NAME', 'Laravel')),

    // Envia e-mail aos assinantes quando eles são cadastrados
    'enviar_email' => env('ASSINATURA_ENVIAR_EMAIL', true),

    // Validade, em dias, do link enviado por e-mail aos assinantes externos (sem nº USP)
    'validade_link_dias' => env('ASSINATURA_VALIDADE_LINK_DIAS', 30),

    /*
    | ValidaDoc: quando o último assinante assina, o PDF assinado é sempre
    | registrado no serviço da USP (https://uspdigital.usp.br/wsusp/validadoc).
    | Se o registro falhar, a última assinatura é desfeita. Usuário e senha são
    | obrigatórios; "habilitado" = false só para testes automatizados.
    */
    'validadoc' => [
        'habilitado' => env('ASSINATURA_VALIDADOC_HABILITADO', true),
        'url' => env('ASSINATURA_VALIDADOC_URL', 'https://uspdigital.usp.br/wsusp/validadoc'),
        'username' => env('ASSINATURA_VALIDADOC_USERNAME'),
        'password' => env('ASSINATURA_VALIDADOC_PASSWORD'),
        // Chave da sessão com o wsuserid (Senha Única) da pessoa logada, enviado como
        // "Authorization: Bearer" ao registrar documentos. A uspdev/senhaunica-socialite
        // (>= 4.5.15) grava essa chave no login.
        'chave_sessao_token' => env('ASSINATURA_VALIDADOC_CHAVE_SESSAO', 'oauth_wsuserid'),
        'timeout' => 60,
    ],
];
