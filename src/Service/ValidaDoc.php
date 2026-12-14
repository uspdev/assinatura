<?php

namespace Uspdev\Assinatura\Service;

use Illuminate\Support\Facades\Http;
use Uspdev\Assinatura\Exceptions\AssinaturaException;

/**
 * Cliente do ValidaDoc da USP (https://uspdigital.usp.br/wsusp/validadoc).
 */
class ValidaDoc
{
    /** @var callable|null */
    protected static $tokenResolver;

    /**
     * Define como obter o wsuserid (Senha Única) da pessoa logada, enviado
     * no registro de documentos. Padrão: session(config('assinatura.validadoc.chave_sessao_token')).
     */
    public static function tokenUsando(?callable $resolver): void
    {
        static::$tokenResolver = $resolver;
    }

    public static function habilitado(): bool
    {
        return (bool) config('assinatura.validadoc.habilitado')
            && config('assinatura.validadoc.username')
            && config('assinatura.validadoc.password');
    }

    /**
     * Registra um PDF no ValidaDoc.
     * @return object com checksumDocumento, dataValidacao, codigoPessoaCadastro, codigoValidacao
     */
    public static function registrar(string $conteudoPdf, string $nomeArquivo): object
    {
        $token = static::$tokenResolver
            ? call_user_func(static::$tokenResolver)
            : session(config('assinatura.validadoc.chave_sessao_token'));

        $request = static::cliente();
        if ($token) {
            $request = $request->withToken($token);
        }

        $resposta = $request->attach('documentopdf', $conteudoPdf, $nomeArquivo, ['Content-Type' => 'application/pdf'])
            ->post(static::url('/'), ['nomesistemaorigem' => config('assinatura.nome_sistema')]);

        return static::resultado($resposta);
    }

    /**
     * Verifica um PDF no ValidaDoc.
     * @return object com situacaoValidacao, nomeUnidade, codigoValidacao, checksumDocumento...
     */
    public static function verificar(string $conteudoPdf, string $nomeArquivo): object
    {
        $resposta = static::cliente()
            ->attach('documentopdf', $conteudoPdf, $nomeArquivo, ['Content-Type' => 'application/pdf'])
            ->post(static::url('/verificar/'));

        return static::resultado($resposta);
    }

    /** URL pública da validação USP */
    public static function urlPortal(string $codigoValidacaoUsp): string
    {
        return 'https://portalservicos.usp.br/iddigital/' . $codigoValidacaoUsp;
    }

    protected static function cliente()
    {
        if (!static::habilitado()) {
            throw new AssinaturaException('ValidaDoc não configurado (ASSINATURA_VALIDADOC_USERNAME/PASSWORD).');
        }

        return Http::timeout(config('assinatura.validadoc.timeout', 60))->withHeaders([
            'X-USERNAME' => config('assinatura.validadoc.username'),
            'X-PASSWORD' => config('assinatura.validadoc.password'),
        ]);
    }

    protected static function url(string $caminho): string
    {
        return rtrim(config('assinatura.validadoc.url'), '/') . $caminho;
    }

    protected static function resultado($resposta): object
    {
        $json = $resposta->object();
        if (!empty($json->erro)) {
            throw new AssinaturaException('ValidaDoc: ' . $json->erro);
        }
        if ($resposta->failed() || !is_object($json)) {
            throw new AssinaturaException('ValidaDoc respondeu com erro HTTP ' . $resposta->status());
        }

        return $json;
    }
}
