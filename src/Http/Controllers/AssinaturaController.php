<?php

namespace Uspdev\Assinatura\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Uspdev\Assinatura\Exceptions\AssinaturaException;
use Uspdev\Assinatura\Models\Arquivo;
use Uspdev\Assinatura\Models\Assinatura;
use Uspdev\Assinatura\Service\Assinatura as AssinaturaService;
use Uspdev\Assinatura\Service\ValidaDoc;

class AssinaturaController extends Controller
{
    /** Documentos que a pessoa logada (nº USP) tem para assinar */
    public function pendentes()
    {
        $codpes = auth()->user()->codpes ?? null;

        $assinaturas = $codpes
            ? Assinatura::with('arquivo.assinaturas')->where('codpes', $codpes)->latest()->get()
            : collect();

        return view('assinatura::pendentes', [
            'pendentes' => $assinaturas->whereNull('data_assinatura'),
            'assinadas' => $assinaturas->whereNotNull('data_assinatura'),
        ]);
    }

    public function assinarPendentes(Request $request)
    {
        $request->validate(['assinaturas' => 'required|array'], ['assinaturas.required' => 'Selecione ao menos um documento.']);

        $mensagens = [];
        $erros = [];
        foreach (Assinatura::whereIn('id', $request->assinaturas)->get() as $assinatura) {
            try {
                $mensagens[] = AssinaturaService::assinar($assinatura);
            } catch (AssinaturaException $e) {
                $erros[] = $assinatura->arquivo->original_name . ': ' . $e->getMessage();
            }
        }

        $redirect = redirect()->route('assinatura.pendentes')->with('assinatura_sucesso', $mensagens);

        return $erros ? $redirect->withErrors($erros) : $redirect;
    }

    /** Página do assinante externo (link assinado recebido por e-mail) */
    public function externo(Assinatura $assinatura)
    {
        return view('assinatura::externo', [
            'assinatura' => $assinatura->load('arquivo.assinaturas'),
        ]);
    }

    public function assinarExterno(Request $request, Assinatura $assinatura)
    {
        $request->validate(['codigo' => 'required|string'], ['codigo.required' => 'Informe o código de validação.']);

        try {
            $mensagem = AssinaturaService::assinar($assinatura, $request->codigo);
        } catch (AssinaturaException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('assinatura_sucesso', [$mensagem]);
    }

    /**
     * Assina, como a pessoa logada, os arquivos selecionados (arq_assinatura[] = ids de arquivo).
     * Assinante sem nº USP informa o código do e-mail em codigo_validacao{id}
     * (ou nas 4 partes codigo_validacao1{id}..codigo_validacao4{id}).
     */
    public function geraAssinaturas(Request $request)
    {
        $request->validate(['arq_assinatura' => 'required|array'], ['arq_assinatura.required' => 'Selecione ao menos um documento.']);
        $user = auth()->user();

        $mensagens = [];
        $erros = [];
        foreach (Arquivo::with('assinaturas')->whereIn('id', $request->arq_assinatura)->get() as $arquivo) {
            $assinatura = $arquivo->assinaturas->first(fn ($a) => $a->codpes && (int) $a->codpes === (int) $user->codpes)
                ?? $arquivo->assinaturas->first(fn ($a) => !$a->codpes && strcasecmp($a->email, $user->email) === 0);
            if (!$assinatura) {
                $erros[] = $arquivo->original_name . ': você não é assinante deste documento.';
                continue;
            }

            $codigo = $request->input('codigo_validacao' . $arquivo->id);
            if (!$codigo && $request->filled('codigo_validacao1' . $arquivo->id)) {
                $codigo = implode('-', array_map(fn ($i) => $request->input("codigo_validacao{$i}{$arquivo->id}"), [1, 2, 3, 4]));
            }

            try {
                $mensagens[] = AssinaturaService::assinar($assinatura, $codigo);
            } catch (AssinaturaException $e) {
                $erros[] = $arquivo->original_name . ': ' . $e->getMessage();
            }
        }

        $redirect = redirect()->route('assinatura.arquivo.ass.email')->with('assinatura_sucesso', $mensagens);

        return $erros ? $redirect->withErrors($erros) : $redirect;
    }

    /**
     * Lista de documentos assinados. Cada pessoa vê os que ela assinou;
     * o gate admin vê todos (filtro opcional ?email=).
     */
    public function listaArquivosAssinados(Request $request)
    {
        $user = auth()->user();
        $admin = ArquivoController::admin();

        $query = Arquivo::with('assinaturas')
            ->whereHas('assinaturas', function ($q) use ($admin, $user, $request) {
                $q->whereNotNull('data_assinatura');
                if (!$admin) {
                    $q->where(fn ($q) => $q->where('email', $user->email)
                        ->when($user->codpes, fn ($q) => $q->orWhere('codpes', $user->codpes)));
                } elseif ($request->filled('email')) {
                    $q->where('email', $request->email);
                }
            })
            ->latest();

        return view('assinatura::assinados', [
            'arquivos' => $query->paginate(30)->withQueryString(),
            'admin' => $admin,
            'email' => $request->email,
        ]);
    }

    /** Administração: todos os documentos enviados para assinatura (gate admin) */
    public function documentos(Request $request)
    {
        abort_unless(ArquivoController::admin(), 403);

        $arquivos = Arquivo::with('assinaturas')
            ->when($request->filled('busca'), fn ($q) => $q->where(fn ($q) => $q
                ->where('original_name', 'like', '%' . $request->busca . '%')
                ->orWhere('codigo_validacao', strtoupper(trim($request->busca)))
                ->orWhereHas('assinaturas', fn ($q) => $q->where('email', $request->busca)
                    ->orWhere('nome', 'like', '%' . $request->busca . '%'))))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('assinatura::documentos', [
            'arquivos' => $arquivos,
            'busca' => $request->busca,
            'validadoc' => ValidaDoc::habilitado(),
        ]);
    }

    /**
     * Administração: status de um documento (gate admin). Cada assinante fica em uma situação:
     * assinado; vez (pode assinar agora); aguardando (há assinante anterior pendente).
     */
    public function documento(Arquivo $arquivo)
    {
        abort_unless(ArquivoController::admin(), 403);
        $arquivo->load('assinaturas');

        $situacoes = $arquivo->assinaturas->mapWithKeys(fn ($assinatura) => [$assinatura->id => match (true) {
            (bool) $assinatura->data_assinatura => 'assinado',
            $arquivo->assinaturas->where('ordem_assinatura', '<', $assinatura->ordem_assinatura)
                ->whereNull('data_assinatura')->isEmpty() => 'vez',
            default => 'aguardando',
        }]);
        $total = $situacoes->count();
        $assinados = $situacoes->filter(fn ($s) => $s === 'assinado')->count();

        return view('assinatura::documento', [
            'arquivo' => $arquivo,
            'situacoes' => $situacoes,
            'total' => $total,
            'assinados' => $assinados,
            'percentual' => $total ? (int) round(100 * $assinados / $total) : 0,
        ]);
    }

    /** Download do documento depois que todos assinaram */
    public function obterArquivoAssinado(Request $request, int $idArquivo)
    {
        $arquivo = Arquivo::with('assinaturas')->findOrFail($idArquivo);
        ArquivoController::autorizar($request, $arquivo);
        abort_unless($arquivo->assinado, 404, 'O documento ainda não foi assinado por todos os assinantes.');

        return AssinaturaService::disco()->download($arquivo->path_ultima_versao, $arquivo->original_name);
    }

    /** JSON com o link temporário (60 min) do documento e a situação dele */
    public function obterUrlArquivoAssinado(Request $request, int $idArquivo)
    {
        $arquivo = Arquivo::with('assinaturas')->findOrFail($idArquivo);
        ArquivoController::autorizar($request, $arquivo);

        return response()->json([
            'arquivo_id' => $arquivo->id,
            'nome' => $arquivo->original_name,
            'assinado' => $arquivo->assinado,
            'url' => $arquivo->urlDownload(),
            'url_assinado' => $arquivo->assinado
                ? \URL::temporarySignedRoute('assinatura.arquivo.assinado', now()->addHour(), ['idArquivo' => $arquivo->id])
                : null,
            'codigo_validacao' => $arquivo->codigo_validacao,
            'codigo_validacao_usp' => $arquivo->codigo_validacao_usp,
        ]);
    }

    /**
     * Pendências pelo e-mail. Logado: vai para /pendentes. Sem login: reenvia
     * para o e-mail os links dos documentos pendentes (sem revelar se há algum).
     */
    public function formCheckAssinatura(?string $email = null)
    {
        if (auth()->check()) {
            return redirect()->route('assinatura.pendentes');
        }

        $email ??= request('email');
        if ($email) {
            AssinaturaService::enviarLinksPendentes($email);
        }

        return view('assinatura::pendente_email', ['email' => $email]);
    }

    /** Reenvia o e-mail de assinatura (só vai para o e-mail cadastrado do assinante) */
    public function reenvioEmail(int $arquivo, string $email)
    {
        AssinaturaService::reenvioEmail($arquivo, $email);

        return response('Se o e-mail for de um assinante com assinatura pendente neste documento, o link foi reenviado. Verifique a caixa de entrada e o SPAM.');
    }

    /** Consulta pública pelo código de verificação impresso no documento */
    public function consulta(Request $request)
    {
        $arquivo = $request->filled('codigo')
            ? Arquivo::with('assinaturas')->where('codigo_validacao', strtoupper(trim($request->codigo)))->first()
            : null;

        return view('assinatura::consulta', [
            'codigo' => $request->codigo,
            'arquivo' => $arquivo,
        ]);
    }

    public function formArquivo()
    {
        return view('assinatura::validar', ['resultado' => null]);
    }

    /** Confere um PDF: procura-o entre os PDFs assinados e no ValidaDoc */
    public function validaDocumento(Request $request)
    {
        $request->validate(['arquivo' => 'required|file|mimes:pdf|max:20480']);

        $conteudo = $request->file('arquivo')->get();
        $hash = hash('sha256', $conteudo);

        $assinatura = Assinatura::with('arquivo.assinaturas')->where('hash', $hash)->first();
        $validadoc = null;
        $erroValidadoc = null;
        if (ValidaDoc::habilitado()) {
            try {
                // O PDF final tem o link do ValidaDoc, acrescentado depois do registro:
                // o que foi registrado no ValidaDoc é path_arquivo_validado.
                $arquivo = $assinatura?->arquivo;
                if ($arquivo && $arquivo->path_arquivo_validado && \Uspdev\Assinatura\Service\Assinatura::disco()->exists($arquivo->path_arquivo_validado)) {
                    $conteudo = \Uspdev\Assinatura\Service\Assinatura::disco()->get($arquivo->path_arquivo_validado);
                }
                $validadoc = ValidaDoc::verificar($conteudo, $request->file('arquivo')->getClientOriginalName());
            } catch (AssinaturaException $e) {
                $erroValidadoc = $e->getMessage();
            }
        }

        return view('assinatura::validar', [
            'resultado' => true,
            'hash' => $hash,
            'assinatura' => $assinatura,
            'validadoc' => $validadoc,
            'erroValidadoc' => $erroValidadoc,
        ]);
    }
}
