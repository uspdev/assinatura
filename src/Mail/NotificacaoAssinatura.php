<?php

namespace Uspdev\Assinatura\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Uspdev\Assinatura\Models\Assinatura;

class NotificacaoAssinatura extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Assinatura $assinatura)
    {
    }

    public function build()
    {
        return $this->subject('[' . config('assinatura.nome_sistema') . '] Documento para assinatura: ' . $this->assinatura->arquivo->original_name)
            ->markdown('assinatura::emails.assinatura_check', [
                'assinatura' => $this->assinatura,
                'url' => $this->assinatura->urlAssinatura(),
            ]);
    }
}
