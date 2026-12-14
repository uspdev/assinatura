<?php

namespace Uspdev\Assinatura\Observers;

use Illuminate\Support\Facades\Mail;
use Uspdev\Assinatura\Mail\NotificacaoAssinatura;
use Uspdev\Assinatura\Models\Assinatura;
use Uspdev\Assinatura\Service\Assinatura as AssinaturaService;

class AssinaturaObserver
{
    /** Código secreto do assinante (externos o usam para assinar) */
    public function creating(Assinatura $assinatura)
    {
        if (empty($assinatura->codigo_validacao)) {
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
