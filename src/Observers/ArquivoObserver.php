<?php

namespace Uspdev\Assinatura\Observers;

use Illuminate\Support\Facades\Storage;
use Uspdev\Assinatura\Models\Arquivo;
use Uspdev\Assinatura\Service\Assinatura as AssinaturaService;

class ArquivoObserver
{
    public function creating(Arquivo $arquivo)
    {
        if (empty($arquivo->checksum)) {
            $arquivo->checksum = hash('sha256', Storage::disk(config('assinatura.disco'))->get($arquivo->path_arquivo));
        }
        if (empty($arquivo->codigo_validacao)) {
            $arquivo->codigo_validacao = AssinaturaService::geraCodigo();
        }
    }
}
