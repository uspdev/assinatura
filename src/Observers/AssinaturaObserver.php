<?php

namespace Uspdev\Assinatura\Observers;

use Illuminate\Support\Facades\Mail;
use Uspdev\Assinatura\Mail\NotificacaoAssinatura;
use Uspdev\Assinatura\Models\Assinatura;
use Uspdev\Assinatura\Service\Assinatura as AssinaturaService;

class AssinaturaObserver
{
    /**
     * Código secreto que o assinante externo (sem nº USP) usa para assinar.
     * Quem é da USP assina logado com a Senha Única e não tem código.
     */
    public function creating(Assinatura $assinatura)
    {
        if (empty($assinatura->codpes) && empty($assinatura->codigo_validacao)) {
            $assinatura->codigo_validacao = AssinaturaService::geraCodigo();
        }
    }

    /** Avisa o assinante por e-mail */
    public function created(Assinatura $assinatura)
    {
        if (config('assinatura.enviar_email')) {
            Mail::to($assinatura->email, $assinatura->nome)->queue(new NotificacaoAssinatura($assinatura));
        }
    }
}
