<?php

namespace Uspdev\Assinatura\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Uspdev\Assinatura\Exceptions\AssinaturaException;
use Uspdev\Assinatura\Models\Arquivo;
use Uspdev\Assinatura\Service\Assinatura as AssinaturaService;

class ArquivoController extends Controller
{
    /** Download do PDF original (antes das assinaturas) */
    public function show(Request $request, Arquivo $arquivo)
    {
        static::autorizar($request, $arquivo);
        abort_unless(AssinaturaService::disco()->exists($arquivo->path_arquivo), 404, 'Arquivo não encontrado.');

        return AssinaturaService::disco()->download($arquivo->path_arquivo, $arquivo->original_name);
    }

    /** Mostra no navegador o PDF assinado, se concluído, ou o original */
    public function view(Request $request, Arquivo $arquivo)
    {
        static::autorizar($request, $arquivo);
        abort_unless(AssinaturaService::disco()->exists($arquivo->path_ultima_versao), 404, 'Arquivo não encontrado.');

        return AssinaturaService::disco()->response($arquivo->path_ultima_versao, $arquivo->original_name, [
            'Content-Type' => 'application/pdf',
        ], 'inline');
    }

    /**
     * Cadastra um PDF para assinatura (somente gate admin).
     * Campos: arquivo (PDF), assinantes[i][nome|email|codpes|ordem_assinatura]
     * (sem ordem_assinatura, vale a posição na lista)
     */
    public function store(Request $request)
    {
        abort_unless(static::admin(), 403);
        $request->validate([
            'arquivo' => 'required|file|mimes:pdf|max:20480',
            'assinantes' => 'required|array|min:1',
            'assinantes.*.nome' => 'required|string|max:100',
            'assinantes.*.email' => 'required|email|max:100',
            'assinantes.*.codpes' => 'nullable|integer',
            'assinantes.*.ordem_assinatura' => 'nullable|integer',
        ]);

        try {
            // sem ordem_assinatura, a ordem é a posição na lista
            $assinantes = array_map(fn ($a, $i) => ['ordem_assinatura' => ($a['ordem_assinatura'] ?? null) ?: $i + 1] + $a,
                array_values($request->assinantes), array_keys(array_values($request->assinantes)));
            $id = AssinaturaService::create($request->file('arquivo'), $assinantes);
        } catch (AssinaturaException $e) {
            return $request->expectsJson()
                ? response()->json(['erro' => $e->getMessage()], 422)
                : back()->withErrors($e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['arquivo_id' => $id], 201)
            : back()->with('assinatura_sucesso', ['Documento enviado para assinatura.']);
    }

    /** Link assinado válido, assinante logado ou gate admin */
    public static function autorizar(Request $request, Arquivo $arquivo): void
    {
        if ($request->hasValidSignature()) {
            return;
        }
        $arquivo->loadMissing('assinaturas');
        abort_unless($arquivo->temAssinante(auth()->user()) || static::admin(), 403);
    }

    public static function admin(): bool
    {
        $gate = config('assinatura.gate_admin');

        return $gate && auth()->check() && Gate::has($gate) && Gate::allows($gate);
    }
}
