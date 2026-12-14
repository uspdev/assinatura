<?php

namespace Uspdev\Assinatura\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/**
 * Um assinante de um Arquivo. Com codpes: assina logado com a Senha Única.
 * Sem codpes (externo): assina pelo link enviado por e-mail + código de validação.
 */
class Assinatura extends Model
{
    protected $table = 'assinatura_assinaturas';

    protected $fillable = ['arquivo_id', 'nome', 'email', 'codpes', 'ordem_assinatura'];

    protected $hidden = ['codigo_validacao'];

    protected $casts = [
        'data_assinatura' => 'datetime',
    ];

    public function arquivo()
    {
        return $this->belongsTo(Arquivo::class, 'arquivo_id');
    }

    /** Link para a pessoa assinar */
    public function urlAssinatura(): string
    {
        if ($this->codpes) {
            return route('assinatura.pendentes');
        }

        return URL::temporarySignedRoute(
            'assinatura.externo',
            now()->addDays((int) config('assinatura.validade_link_dias', 30)),
            ['assinatura' => $this->id]
        );
    }
}
