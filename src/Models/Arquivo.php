<?php

namespace Uspdev\Assinatura\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PDF a ser assinado. path_arquivo é o original; cada assinatura gera uma
 * nova versão (Assinatura::path_arquivo_assinado).
 */
class Arquivo extends Model
{
    protected $table = 'assinatura_arquivos';

    protected $fillable = ['path_arquivo', 'original_name', 'checksum', 'codigo_validacao'];

    protected $casts = [
        'data_validacao' => 'date',
    ];

    public function assinaturas()
    {
        return $this->hasMany(Assinatura::class, 'arquivo_id')->orderBy('ordem_assinatura')->orderBy('id');
    }

    /** Todos os assinantes já assinaram? */
    public function getAssinadoAttribute(): bool
    {
        return $this->assinaturas->isNotEmpty() && $this->assinaturas->every(fn ($a) => $a->data_assinatura);
    }

    /** Caminho (no disco da biblioteca) da versão mais recente: a última assinada ou o original */
    public function getPathUltimaVersaoAttribute(): string
    {
        return $this->assinaturas
            ->whereNotNull('path_arquivo_assinado')
            // desempate: o nome do arquivo tem data/hora com milissegundos
            ->sortBy([['data_assinatura', 'desc'], ['path_arquivo_assinado', 'desc']])
            ->first()?->path_arquivo_assinado ?? $this->path_arquivo;
    }

    /** Link temporário para ver a versão mais recente */
    public function urlDownload(int $minutos = 60): string
    {
        return \URL::temporarySignedRoute('assinatura.view', now()->addMinutes($minutos), ['arquivo' => $this->id]);
    }

    /** A pessoa é assinante deste arquivo (pelo nº USP ou e-mail)? */
    public function temAssinante($user): bool
    {
        return $user && $this->assinaturas->contains(fn ($a) => ($a->codpes && (int) $a->codpes === (int) ($user->codpes ?? 0))
            || strcasecmp($a->email, (string) $user->email) === 0);
    }
}
