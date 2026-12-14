<?php

use Illuminate\Support\Facades\Route;
use Uspdev\Assinatura\Http\Controllers\ArquivoController;
use Uspdev\Assinatura\Http\Controllers\AssinaturaController;

Route::middleware('web')
    ->prefix(config('assinatura.prefixo_rotas', 'assinatura'))
    ->name('assinatura.')
    ->group(function () {
        // Arquivos: acesso por link assinado, por quem é assinante (logado) ou pelo gate admin
        Route::get('arquivo/{arquivo}', [ArquivoController::class, 'show'])->name('arquivo.original');
        Route::get('view/{arquivo}', [ArquivoController::class, 'view'])->name('view');
        Route::get('doc_assinado/{idArquivo}', [AssinaturaController::class, 'obterArquivoAssinado'])->name('arquivo.assinado');
        Route::get('url/{idArquivo}', [AssinaturaController::class, 'obterUrlArquivoAssinado'])->name('url.assinado');

        // Pessoa logada
        Route::middleware('auth')->group(function () {
            Route::get('pendentes', [AssinaturaController::class, 'pendentes'])->name('pendentes');
            Route::post('pendentes', [AssinaturaController::class, 'assinarPendentes'])->name('assinar.pendentes');
            Route::post('geraAssinatura', [AssinaturaController::class, 'geraAssinaturas'])->name('geraassinaturas');
            Route::get('listar-docs-assinados', [AssinaturaController::class, 'listaArquivosAssinados'])->name('arquivo.ass.email');
            Route::post('cadastro', [ArquivoController::class, 'store'])->name('cadastro');

            // Administração (gate admin): todos os documentos e o status de cada um
            Route::get('documentos', [AssinaturaController::class, 'documentos'])->name('documentos');
            Route::get('documentos/{arquivo}', [AssinaturaController::class, 'documento'])->name('documentos.show');
        });

        // Pendências por e-mail: logado vai para /pendentes; sem login, reenvia os links para o e-mail
        Route::get('pendente/{email?}', [AssinaturaController::class, 'formCheckAssinatura'])
            ->middleware('throttle:10,1')->name('pendente');
        Route::get('reenviarEmail/{arquivo}/{email}', [AssinaturaController::class, 'reenvioEmail'])
            ->middleware('throttle:5,1')->name('reenviar.email');

        // Assinantes externos: link assinado (temporário) enviado por e-mail
        Route::middleware('signed')->group(function () {
            Route::get('assinar/{assinatura}', [AssinaturaController::class, 'externo'])->name('externo');
            Route::post('assinar/{assinatura}', [AssinaturaController::class, 'assinarExterno'])
                ->middleware('throttle:10,1')->name('assinar.externo');
        });

        // Públicas: consulta pelo código impresso no documento e validação de PDF
        Route::get('consulta', [AssinaturaController::class, 'consulta'])->name('consulta');
        Route::get('validar', [AssinaturaController::class, 'formArquivo'])->name('validar');
        Route::post('validar', [AssinaturaController::class, 'validaDocumento'])
            ->middleware('throttle:10,1')->name('validar.enviar');
    });
