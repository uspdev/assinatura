<?php

namespace Uspdev\Assinatura\Service;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Uspdev\Assinatura\Exceptions\AssinaturaException;
use Uspdev\Assinatura\Models\Arquivo;
use Uspdev\Assinatura\Models\Assinatura as AssinaturaModel;

class Assinatura
{
    /**
     * Cadastra um PDF para assinatura e seus assinantes (que recebem e-mail).
     *
     * @param string|UploadedFile $arquivo caminho absoluto do PDF ou arquivo enviado por upload
     * @param array $assinantes [['nome' => ..., 'email' => ..., 'codpes' => (opcional), 'ordem_assinatura' => (opcional)], ...]
     * @param string|null $nomeOriginal nome do arquivo mostrado aos assinantes
     * @return int id do Arquivo
     */
    public static function create($arquivo, array $assinantes, ?string $nomeOriginal = null): int
    {
        if (empty($assinantes)) {
            throw new AssinaturaException('Informe ao menos um assinante.');
        }

        // O último a assinar precisa ser uma pessoa com nº USP (codpes), que assina
        // logada com a Senha Única: o registro no ValidaDoc é feito em nome dela.
        $ultimaOrdem = max(array_map(fn ($a) => (int) ($a['ordem_assinatura'] ?? 0), $assinantes));
        $ultimos = array_filter($assinantes, fn ($a) => (int) ($a['ordem_assinatura'] ?? 0) === $ultimaOrdem);
        if (array_filter($ultimos, fn ($a) => empty($a['codpes']))) {
            throw new AssinaturaException('O último assinante (maior ordem_assinatura) precisa ser uma pessoa '
                . 'com nº USP (codpes).');
        }

        if ($arquivo instanceof UploadedFile) {
            $nomeOriginal ??= $arquivo->getClientOriginalName();
            $conteudo = $arquivo->get();
        } else {
            if (!is_file($arquivo)) {
                throw new AssinaturaException("Arquivo não encontrado: $arquivo");
            }
            $nomeOriginal ??= basename($arquivo);
            $conteudo = file_get_contents($arquivo);
        }

        if (!str_starts_with($conteudo, '%PDF')) {
            throw new AssinaturaException('Somente arquivos PDF podem ser assinados.');
        }

        $path = config('assinatura.pasta') . '/originais/' . \Str::uuid() . '.pdf';
        static::disco()->put($path, $conteudo);

        return DB::transaction(function () use ($path, $nomeOriginal, $assinantes) {
            $arquivo = Arquivo::create(['path_arquivo' => $path, 'original_name' => $nomeOriginal]);

            foreach ($assinantes as $assinante) {
                if (empty($assinante['nome']) || empty($assinante['email'])) {
                    throw new AssinaturaException('Todo assinante precisa de nome e e-mail.');
                }
                $arquivo->assinaturas()->create([
                    'nome' => $assinante['nome'],
                    'email' => $assinante['email'],
                    'codpes' => $assinante['codpes'] ?? null,
                    'ordem_assinatura' => $assinante['ordem_assinatura'] ?? 0,
                ]);
            }

            return $arquivo->id;
        });
    }

    public static function arquivoInfo(int $idArquivo): ?Arquivo
    {
        return Arquivo::with('assinaturas')->find($idArquivo);
    }

    /**
     * Assina o documento em nome do assinante.
     * Assinante com nº USP: precisa estar logado com esse nº USP.
     * Assinante externo: precisa informar o código de validação recebido por e-mail.
     *
     * @throws AssinaturaException
     * @return string mensagem de sucesso
     */
    public static function assinar(AssinaturaModel $assinatura, ?string $codigo = null): string
    {
        if ($assinatura->data_assinatura) {
            throw new AssinaturaException('Documento já assinado por ' . $assinatura->nome . ' em ' . $assinatura->data_assinatura->format('d/m/Y H:i'));
        }

        if ($assinatura->codpes) {
            if (!auth()->check() || (int) auth()->user()->codpes !== (int) $assinatura->codpes) {
                throw new AssinaturaException('Para assinar é preciso estar logado com o nº USP ' . $assinatura->codpes . '.');
            }
        } elseif (!$codigo || !hash_equals(strtoupper($assinatura->codigo_validacao), strtoupper(trim($codigo)))) {
            throw new AssinaturaException('Código de validação inválido.');
        }

        $anterior = AssinaturaModel::where('arquivo_id', $assinatura->arquivo_id)
            ->whereNull('data_assinatura')
            ->where('ordem_assinatura', '<', $assinatura->ordem_assinatura)
            ->orderBy('ordem_assinatura')
            ->first();
        if ($anterior) {
            throw new AssinaturaException('O documento só pode ser assinado depois da assinatura de ' . $anterior->nome . '.');
        }

        DB::transaction(function () use ($assinatura) {
            $assinatura->data_assinatura = now();
            $assinatura->save();

            $path = static::gerarArquivoAssinado($assinatura->arquivo()->first());
            $assinatura->path_arquivo_assinado = $path;
            $assinatura->hash = hash('sha256', static::disco()->get($path));
            $assinatura->save();
        });

        $mensagem = 'Documento ' . $assinatura->arquivo->original_name . ' assinado por ' . $assinatura->nome . '.';

        $arquivo = $assinatura->arquivo()->with('assinaturas')->first();
        if ($arquivo->assinado && $assinatura->codpes && ValidaDoc::habilitado()) {
            try {
                static::registrarValidadoc($arquivo);
                $mensagem .= ' Documento registrado no ValidaDoc da USP.';
            } catch (AssinaturaException $e) {
                Log::warning('uspdev/assinatura: ' . $e->getMessage(), ['arquivo_id' => $arquivo->id]);
                $mensagem .= ' Não foi possível registrá-lo no ValidaDoc (' . $e->getMessage() . ').';
            }
        }

        return $mensagem;
    }

    /** Retorna verdadeiro se todos os assinantes já tiverem assinado o arquivo. */
    public static function verificaAssinaturas(int $idArquivo): bool
    {
        return (bool) Arquivo::with('assinaturas')->find($idArquivo)?->assinado;
    }

    /** Caminho (no disco da biblioteca) da versão mais recente do arquivo (assinada, se houver) */
    public static function ultimoDocumento(int $idArquivo): ?string
    {
        return Arquivo::with('assinaturas')->find($idArquivo)?->path_ultima_versao;
    }

    /** Resposta de download da versão mais recente do arquivo */
    public static function obterArquivoAssinado(int $idArquivo)
    {
        $arquivo = Arquivo::with('assinaturas')->findOrFail($idArquivo);

        return static::disco()->download($arquivo->path_ultima_versao, $arquivo->original_name);
    }

    /**
     * URL temporária (link assinado) para ver a versão mais recente do arquivo:
     * a final, se todos já assinaram, ou a última assinada (ou o original) se não.
     * Retorna null se o arquivo não existir.
     */
    public static function obterUrlArquivoAssinado(?int $idArquivo, int $minutos = 60): ?string
    {
        return $idArquivo ? Arquivo::find($idArquivo)?->urlDownload($minutos) : null;
    }

    /**
     * Assina o arquivo em nome do assinante com esse e-mail (forma usada nos sistemas
     * que chamam a biblioteca direto). Retorna a mensagem de sucesso ou de erro.
     */
    public static function geraAssinatura(int $idArquivo, string $email, ?string $codigo_validacao = null): string
    {
        $assinatura = AssinaturaModel::where('arquivo_id', $idArquivo)->where('email', $email)->first();
        if (!$assinatura) {
            return 'E-mail ' . $email . ' não encontrado como assinante deste arquivo';
        }

        try {
            return static::assinar($assinatura, $codigo_validacao);
        } catch (AssinaturaException $e) {
            return $e->getMessage();
        }
    }

    /** Reenvia o e-mail de assinatura ao assinante */
    public static function reenvioEmail(int $idArquivo, string $email): string
    {
        $assinatura = AssinaturaModel::where('arquivo_id', $idArquivo)->where('email', $email)->first();
        if (!$assinatura) {
            return 'Assinante não encontrado para este arquivo.';
        }
        if ($assinatura->data_assinatura) {
            return 'Documento já assinado em ' . $assinatura->data_assinatura->format('d/m/Y H:i');
        }

        \Mail::to($assinatura->email, $assinatura->nome)->queue(new \Uspdev\Assinatura\Mail\NotificacaoAssinatura($assinatura));

        return 'E-mail enviado para ' . $assinatura->email;
    }

    /** Reenvia ao e-mail os links de todos os documentos que ele ainda precisa assinar */
    public static function enviarLinksPendentes(string $email): int
    {
        $pendentes = AssinaturaModel::with('arquivo')->where('email', $email)->whereNull('data_assinatura')->get();
        foreach ($pendentes as $assinatura) {
            \Mail::to($assinatura->email, $assinatura->nome)->queue(new \Uspdev\Assinatura\Mail\NotificacaoAssinatura($assinatura));
        }

        return $pendentes->count();
    }

    /**
     * Registra a versão mais recente (totalmente assinada) no ValidaDoc da USP.
     * Pode ser chamado de novo se o registro falhou na hora da assinatura.
     *
     * @throws AssinaturaException
     */
    public static function registrarValidadoc(Arquivo $arquivo): Arquivo
    {
        if (!$arquivo->assinado) {
            throw new AssinaturaException('O documento ainda não foi assinado por todos os assinantes.');
        }

        $path = $arquivo->path_ultima_versao;
        $resultado = ValidaDoc::registrar(static::disco()->get($path), $arquivo->original_name);

        $arquivo->checksum_doc_valido = $resultado->checksumDocumento ?? null;
        $arquivo->data_validacao = !empty($resultado->dataValidacao) ? \Carbon\Carbon::createFromFormat('d/m/Y', $resultado->dataValidacao) : now();
        $arquivo->codpes_validador = $resultado->codigoPessoaCadastro ?? null;
        $arquivo->codigo_validacao_usp = $resultado->codigoValidacao ?? null;
        $arquivo->path_arquivo_validado = $path;
        $arquivo->save();

        return $arquivo;
    }

    /**
     * Gera uma versão do PDF com rodapé de verificação em todas as páginas
     * e uma página final com as assinaturas feitas até agora.
     *
     * @return string caminho do novo arquivo no disco da biblioteca
     */
    public static function gerarArquivoAssinado(Arquivo $arquivo): string
    {
        $arquivo->load('assinaturas');
        $urlConsulta = route('assinatura.consulta', ['codigo' => $arquivo->codigo_validacao]);

        $paginaAssinaturas = Pdf::loadView('assinatura::pdf.assinatura', [
            'arquivo' => $arquivo,
            'assinaturas' => $arquivo->assinaturas->whereNotNull('data_assinatura')->sortBy('data_assinatura'),
            'urlConsulta' => $urlConsulta,
        ])->output();

        $rodape = static::latin1('Documento assinado eletronicamente. Código de verificação: '
            . $arquivo->codigo_validacao . ' - ' . $urlConsulta);

        try {
            $pdf = new Fpdi();
            $pdf->SetAutoPageBreak(false);
            $pdf->SetTitle(static::latin1($arquivo->original_name));

            $paginas = $pdf->setSourceFile(StreamReader::createByString(static::disco()->get($arquivo->path_arquivo)));
            for ($i = 1; $i <= $paginas; $i++) {
                $tpl = $pdf->importPage($i);
                $tamanho = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($tamanho['orientation'], [$tamanho['width'], $tamanho['height']]);
                $pdf->useTemplate($tpl);

                $pdf->SetFont('Helvetica', '', 6.5);
                $pdf->SetTextColor(90, 90, 90);
                $pdf->SetXY(5, $tamanho['height'] - 6);
                $pdf->Cell($tamanho['width'] - 10, 4, $rodape, 0, 0, 'C');
            }

            $paginas = $pdf->setSourceFile(StreamReader::createByString($paginaAssinaturas));
            for ($i = 1; $i <= $paginas; $i++) {
                $tpl = $pdf->importPage($i);
                $tamanho = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($tamanho['orientation'], [$tamanho['width'], $tamanho['height']]);
                $pdf->useTemplate($tpl);
            }

            $conteudo = $pdf->Output('S');
        } catch (\setasign\Fpdi\PdfParser\PdfParserException $e) {
            throw new AssinaturaException('Não foi possível processar o PDF (' . $e->getMessage() . '). '
                . 'PDFs protegidos ou com compressão de PDF 1.5+ não são suportados: salve-o como PDF 1.4 e envie de novo.');
        }

        $path = config('assinatura.pasta') . '/assinados/' . $arquivo->id . '-' . now()->format('YmdHisv') . '.pdf';
        static::disco()->put($path, $conteudo);

        return $path;
    }

    /** Código aleatório no formato XXXX-XXXX-XXXX-XXXX (sem caracteres ambíguos) */
    public static function geraCodigo(): string
    {
        $caracteres = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codigo = '';
        for ($i = 0; $i < 16; $i++) {
            if ($i > 0 && $i % 4 == 0) {
                $codigo .= '-';
            }
            $codigo .= $caracteres[random_int(0, strlen($caracteres) - 1)];
        }

        return $codigo;
    }

    public static function disco()
    {
        return Storage::disk(config('assinatura.disco'));
    }

    private static function latin1(string $texto): string
    {
        return mb_convert_encoding($texto, 'Windows-1252', 'UTF-8');
    }
}
