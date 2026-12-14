<?php

namespace Uspdev\Assinatura\Service;

use Uspdev\Assinatura\Models\Assinatura as AssinaturaModel;
use Uspdev\Assinatura\Models\Arquivo;
use Uspdev\Replicado\Pessoa;

use Barryvdh\DomPDF\Facade\Pdf;
use Webklex\PDFMerger\Facades\PDFMergerFacade as PDFMerger;

use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;

use Uspdev\Assinatura\Mail\NotificacaoAssinatura;

class Assinatura {

    public static function create(string $arquivo, array $assinaturas){

        $file = new File($arquivo);

        // salvando arquivo
        $path = Storage::putFile(config('assinatura.localArquivo'),$file);


        // gravando na tabela arquivos
        $arquivo = new Arquivo();
        $arquivo->path_arquivo = $path;
        $arquivo->original_name = basename($file);
        $arquivo->save();

        // Salvando as assinaturas

        foreach($assinaturas as $assinatura){
            $assinatura_model = new AssinaturaModel;
            $assinatura_model->arquivo_id = $arquivo->id;
            $assinatura_model->nome = $assinatura['nome'];
            $assinatura_model->email = $assinatura['email'];

            if (array_key_exists('codpes', $assinatura)) {
                $assinatura_model->codpes = $assinatura['codpes'];
            }

            if (array_key_exists('ordem_assinatura', $assinatura)) {
                $assinatura_model->ordem_assinatura = $assinatura['ordem_assinatura'];
            }

            $assinatura_model->save();
        }
        return $arquivo->id;
    }

    public static function arquivoInfo(Int $idArquivo) {
        return Arquivo::find($idArquivo);
    }

    /**
     * Reenvia e-mail com código da assinatura
     * @param int $idArquivo Id do arquivo a ser assinado
     * @param String $emailAssinante E-mail do assinante do arquivo
     */
    public static function reenvioEmail($idArquivo, $emailAssinante)
    {
        $assinatura = AssinaturaModel::where('arquivo_id',$idArquivo)
                                ->where('email',$emailAssinante)
                                ->get();

        if ($assinatura->isEmpty())
        {
            return "Assinante não encontrado para este arquivo.";
        } elseif (!is_null($assinatura->first()->data_assinatura))
        {
            return "Documento já assinado em ".date_create($assinatura->first()->data_assinatura)->format('d/m/Y H:i:s');
        }

        $mensagem = "Código de validação da assinatura: *".$assinatura->first()->codigo_validacao."*
        ";
        $mensagem.= "Sua assinatura precisa ser confirmada através do link [Confirmação de assinatura](".env('APP_URL')."/assinatura/pendente/".$assinatura->first()->email.")";

        Mail::to($assinatura->first()->email, $assinatura->first()->nome)
            ->queue(new NotificacaoAssinatura($assinatura->first(), $mensagem));

        return "E-mail enviado, verifique sua caixa de entrada ou SPAM";

    }

    /**
     * Verifica se a assinatura é verdadeira
     */

    /**
     * Retona a URL da última versão do arquivo assinado
     * @param BigInteger idArquivo Id do arquivo a ser baixado
     *
     * @return \Illuminate\Http\Response
     */
    public static function obterUrlArquivoAssinado($idArquivo)
    {
        $arquivo = Arquivo::find($idArquivo);
        if (Assinatura::verificaAssinaturas($idArquivo))
        {
            if (empty($arquivo->id))
            {
                return null;
            } else
            {
                return Storage::url($arquivo->path_arquivo_validado);
            }
        } else
        {
            return Storage::url($arquivo->path_arquivo);
        }
    }

    /**
     * Retona o arquivo assinado, após assinatura do assinante de maior prioridade (doc validado)
     * @param BigInteger idArquivo Id do arquivo a ser baixado
     *
     * @return \Illuminate\Http\Response
     */
    public static function obterArquivoAssinado($idArquivo)
    {
        if (Assinatura::verificaAssinaturas($idArquivo))
        {
            $arquivo = Arquivo::find($idArquivo);
            if (empty($arquivo->id))
            {
                return null;
            } else
            {
                return Storage::download($arquivo->path_arquivo_validado, $arquivo->original_name);
            }
        } else
        {
            return null;
        }
    }

    /**
     * Retorna verdadeiro se todos os assinantes já tiverem assinado o arquivo.
     * @param BigInteger idArquivo Id do arquivo
     * @return boolean
     */
    public static function verificaAssinaturas($idArquivo)
    {
        $assinaturas = AssinaturaModel::where('arquivo_id',$idArquivo)->orderBy('updated_at','desc')->get();
        $totalAssinantes = $assinaturas->count();
        $totalAssinaturas = $assinaturas->whereNotNull('data_assinatura')->count();

        return ($totalAssinantes == $totalAssinaturas);

    }

    /**
     *  Gera assinaturas em ordem de prioridade, sendo o último assinante o mais importante.
     * @param int $idArquivo O ID do arquivo a ser assinado
     * @param String $email O email do assinante
     * @param String $codigo_validacao o código de validação recebido por e-mail - somente necessário para assinantes sem vínculo USP
     */
    public static function geraAssinatura(int $idArquivo, String $email, String $codigo_validacao)
    {
        $arquivo = Arquivo::with('assinaturas')->where('id',$idArquivo)->get();
        if ($arquivo->isEmpty()) {
            return 'Arquivo informado não encontrado';
        }
        $arquivo = $arquivo->first();

        $assinatura = $arquivo->assinaturas->where('email',$email);
        if ($assinatura->isEmpty()) {
            return 'E-mail '.$email.' não encontrado como assinante deste arquivo';
        }

        $assinatura = $assinatura->first();
        if (!empty($assinatura->data_assinatura)) {
            return 'Documento já assinado em '.date_create($assinatura->data_assinatura)->format('d/m/Y').', por '.$assinatura->nome;
        }

        if ($assinatura->ordem_assinatura > 1) {

            $assOrdem = AssinaturaModel::where('arquivo_id',$idArquivo)
                                        ->where('ordem_assinatura','<>', $assinatura->first()->ordem_assinatura)
                                        ->whereNull('data_assinatura')
                                        ->orderBy('ordem_assinatura')
                                        ->get();

            if ($assOrdem->isNotEmpty() && $assOrdem->first()->ordem_assinatura < $assinatura->first()->ordem_assinatura) {
                return 'Documento não pode ser assinado antes de '.$assOrdem->first()->nome.' assinar';
            }
        }

        if (!empty($assinatura->codpes) && auth()->check()) {
            return 'Para assinar é preciso estar logado no sistema';
        } elseif (!empty($assinatura->codpes) && auth()->user()->codpes <> $assinatura->codpes) {
            return 'O usuário precisa estar logado com o mesmo número USP do assinante registrado';
        } elseif ($email != $assinatura->email) {
            return 'O e-mail informado deve ser o mesmo do assinante registrado';
            if (!empty($codigo_validacao) && $codigo_validacao != $assinatura->arquivo->codigo_validacao) {
                return "Código de validação inválido, clique no link e tente novamente";
            }
        }

        $dataAssinatura = new \DateTime('now');
        $txtAssinatura  = null;
        $nomeArquivoAss = "html".$email."-".date_timestamp_get($dataAssinatura).".pdf";
        $nomeArquivo    = "doc".$email."-".date_timestamp_get($dataAssinatura).".pdf";
        $data           = array();

        $assinatura->data_assinatura = $dataAssinatura;
        $assinatura->update();

        //Validar o arquivo com a ferramenta USP caso todos já tenham assinado
        if (Assinatura::verificaAssinaturas($idArquivo) && auth()->check() && !empty(auth()->user()->codpes))
        {
            $txtAssinatura = Assinatura::geraTxtAssinatura($idArquivo);
            $data = ['codigo_validacao' => $assinatura->codigo_validacao
                    ,'nomeUsuario'      => $assinatura->nome
                    ,'nusp'             => $assinatura->codpes
                    ,'email'            => $assinatura->email
                    ,'dataAss'          => $dataAssinatura->format('d/m/Y H:i:s')
                    ];

            $txt = view('assinatura::pdf.assinatura', $data);

            $urlArquivoAssinado = Assinatura::geraArquivoAssinatura($txt.$txtAssinatura,$nomeArquivoAss,$nomeArquivo,$idArquivo,$idArquivo);

            if ($urlArquivoAssinado === false) return 'Erro na validação do arquivo';

            $validacaoDoc = Assinatura::geraValidacaoDocumento($urlArquivoAssinado,$idArquivo);
            if ($validacaoDoc === false || !empty(json_decode($validacaoDoc)->erro))
            {
                Storage::delete([Storage::path(config('assinatura.localArquivo')."/"."html/".$nmArquivo),
                                 Storage::path($urlArquivoAssinado)
                                ]);

                $assinatura->data_assinatura = null;
                $assinatura->update();

                if (!empty(json_decode($validacaoDoc)->erro)) return abort(500,json_decode($validacaoDoc)->erro);
                return false;
            } else
            {
                $validacaoDoc = json_decode($validacaoDoc);

                $arquivo = Arquivo::find($idArquivo);
                $arquivo->checksum_doc_valido   = $validacaoDoc->checksumDocumento;
                $arquivo->data_validacao        = date_create_from_format('d/m/Y',$validacaoDoc->dataValidacao);
                $arquivo->codpes_validador      = $validacaoDoc->codigoPessoaCadastro;
                $arquivo->codigo_validacao_usp  = $validacaoDoc->codigoValidacao;
                $arquivo->path_arquivo_validado = $urlArquivoAssinado;
                $arquivo->update();
            }

        }
        //Storage::download(Storage::path($urlArquivoAssinado));

        return "Documento(s) assinado(s) por ".$assinatura->nome;
    }

    /**
     * Método para gerar texto com grupo de assinaturas
     * @param int $idArquivo Id do arquivo
     * @return String
     */
    private static function geraTxtAssinatura($idArquivo) {
        $txtAssinatura = null;

        $documento = AssinaturaModel::where('arquivo_id',$idArquivo)
                                    ->whereNotNull('data_assinatura')
                                    ->orderBy('ordem_assinatura', 'desc')
                                    ->orderBy('updated_at','desc')
                                    ->get();

        foreach ($documento as $doc) {
                $txtAssinatura.= view('assinatura::pdf._partials.linha-assinatura',
                                        ['codigo_validacao' => $doc->codigoValidacao
                                        ,'nomeUsuario'      => $doc->nome
                                        ,'nusp'             => $doc->codpes
                                        ,'email'            => $doc->email
                                        ,'dataAss'          => date_create($doc->updated_at)->format('d/m/Y H:i:s')
                                        ]);
        }

        return $txtAssinatura;
    }

    /**
     * Gera o arquivo assinado
     * @param String $htmlAssinatura contém HTML da linha da assinatura
     * @param String $nmArquivo nome do arquivo intermediário
     * @param String $nomeDocAssinado nome do arquivo do documento assinado
     * @param int $idArquivo Id do arquivo
     *
     * @return String path do arquivo assinado.
     */
    private function geraArquivoAssinatura($htmlAssinatura,$nmArquivo,$nomeDocAssinado,$idArquivo) {

        $pdf = Pdf::loadHTML($htmlAssinatura);
        $pdf->save(Storage::path(config('assinatura.localArquivo')."/"."html/".$nmArquivo));
        $arquivo = Arquivo::find($idArquivo);

        $oMerger = PDFMerger::init();

        $oMerger->addPDF(Storage::path($arquivo->path_arquivo),'all');
        $oMerger->addPDF(Storage::path(config('assinatura.localArquivo')."/"."html/".$nmArquivo, 'all'));

        $path_arquivo_valido = Storage::path(config('assinatura.localArquivo')."/".$nomeDocAssinado);

        $oMerger->merge();
        $oMerger->save($path_arquivo_valido);

        Storage::delete(Storage::path(config('assinatura.localArquivo')."/"."html/".$nmArquivo));
        //return env("APP_URL")."/upload/assinaturas/docAssinado/".$nomeDocAssinado;
        return config('assinatura.localArquivo')."/".$nomeDocAssinado;
    }

    /**
     * Gera validação do documento pela USP
     * @param String $path_arquivo
     * @param int $idArquivo Id do arquivo a ser validado
     */
    public static function geraValidacaoDocumento($path_arquivo, $idArquivo)
    {
        if (!file_exists($path_arquivo)) return false;

        if (!Assinatura::verificaAssinaturas($idArquivo))
        {
            return false;
            //return 'O documento ainda não foi assinado por todos os interessados';
        }

        //funciona somente com o uspdev\senhaunica-socialite -> alterado o arquivo SERVER da senha única
        $token = session('oauth_wsuserid');
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://uspdigital.usp.br/wsusp/validadoc/',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_HTTPHEADER => [
                'X-USERNAME: '.env('ASSINATURA_USERNAME'),
                'X-PASSWORD: '.env('ASSINATURA_PASSWORD'),
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_POSTFIELDS => [
                'documentopdf'      => new \CURLFILE($path_arquivo),
                'nomesistemaorigem' => 'Sistema de Estágios FCF'
            ],
            //CURLOPT_PROTOCOLS => CURLPROTO_HTTPS
        ]);

        $resultado = curl_exec($ch);
        curl_close($ch);

        return $resultado;
    }

    /**
     * Valida o documento pela USP como um documento digital válido
     * @param Request $request
     * @return json
     */
    public function validaDocumento(Request $request)
    {
        $request->validate([
            'arquivo' => 'required|file',
        ]);
        $ch = curl_init();

        $request->file('arquivo')->move(storage_path('app/public/'),$request->file('arquivo')->getClientOriginalName()."_forvalidate");
        $path = storage_path('app/public/')."/".$request->file('arquivo')->getClientOriginalName()."_forvalidate";

        if (!file_exists($path)) {
            return json_encode(['erro'=>"Erro: Arquivo PDF não encontrado no caminho especificado: " . $path ]);
        }

        $postFields = [
            'documentopdf' => new \CURLFile($path, 'application/pdf', basename($path))
        ];

        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://uspdigital.usp.br/wsusp/validadoc/verificar/',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: multipart/form-data',
                'X-USERNAME: '.env('ASSINATURA_USERNAME'),
                'X-PASSWORD: '.env('ASSINATURA_PASSWORD')
            ],
            CURLOPT_POSTFIELDS => $postFields,

            CURLOPT_RETURNTRANSFER => true,
            //CURLOPT_PROTOCOLS => CURLPROTO_HTTPS
        ]);

        $resultado = curl_exec($ch);
        curl_close($ch);

        $res = json_decode($resultado);

        $arquivo = Arquivo::where('codigo_validacao_usp',$res->codigoValidacao)
                        ->where('checksum_doc_valido',$res->checksumDocumento)
                        ->first();

        File::delete([$path]);

        return view('assinatura::return_validacao_assinatura',['resultado'=>json_decode($resultado),'path'=>Storage::url($arquivo->path_arquivo_validado)]);

        //return json_decode($resultado);
    }

    /**
     * Valida o documento pela USP como um documento digital válido
     * @param String $path_arquivo Path do arquivo a ser validado
     * @return json
     */
    public function validaDocumentoCodigo($path_arquivo, Arquivo $arquivo)
    {
        //$file = new File($path_arquivo);
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://uspdigital.usp.br/wsusp/validadoc/verificar/'.$arquivo->codigo_validacao_usp,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_POST => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: multipart/form-data',
                'X-USERNAME: '.env('ASSINATURA_USERNAME'),
                'X-PASSWORD: '.env('ASSINATURA_PASSWORD')
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'documentopdf' => new \CURLFILE($path_arquivo)
            ]),

            CURLOPT_RETURNTRANSFER => true,
            //CURLOPT_PROTOCOLS => CURLPROTO_HTTPS
        ]);

        $resultado = curl_exec($ch);
        curl_close($ch);
        return $resultado;

    }

}