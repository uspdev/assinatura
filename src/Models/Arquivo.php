<?php

namespace Uspdev\Assinatura\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * PDF a ser assinado. path_arquivo é o original; o PDF assinado só é gerado
 * (e registrado no ValidaDoc) quando o último assinante assina, e fica em
 * path_arquivo_assinado da assinatura dele.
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

    /** Assinatura concluída? (todos assinaram e o PDF assinado foi gerado) */
    public function getAssinadoAttribute(): bool
    {
        return $this->assinaturas->isNotEmpty()
            && $this->assinaturas->every(fn ($a) => $a->data_assinatura)
            && $this->path_arquivo_final;
    }

    /** Caminho do PDF assinado (só existe depois da última assinatura) */
    public function getPathArquivoFinalAttribute(): ?string
    {
        return $this->assinaturas->whereNotNull('path_arquivo_assinado')->first()?->path_arquivo_assinado;
    }

    /** Caminho (no disco da biblioteca) do PDF assinado, se concluído, ou do original */
    public function getPathUltimaVersaoAttribute(): string
    {
        return $this->assinado ? $this->path_arquivo_final : $this->path_arquivo;
    }

    /** Link temporário para ver o documento (o assinado, se concluído, ou o original) */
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
