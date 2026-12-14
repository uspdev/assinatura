<?php

namespace Uspdev\Assinatura\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

use Barryvdh\DomPDF\Facade\Pdf;
use Webklex\PDFMerger\Facades\PDFMergerFacade as PDFMerger;

use Uspdev\Assinatura\Models\Assinatura;
use Uspdev\Assinatura\Models\Arquivo;

use Uspdev\Assinatura\Mail\NotificacaoAssinatura;

class AssinaturaController extends Controller
{
    protected $email;
    protected $documento;

    /**
     * Gera formulário para mostrar assinaturas pendentes
     * @param String email E-mail da pessoa que vai assinar o documento
     */
    public function formCheckAssinatura($email = null) {
        if (empty($email))
        {
            if (auth()->check())
            {
                $email = auth()->user()->email;
            } else
            {
                return view('assinatura::form_check_assinatura',['assinaturas' => null, 'email' => null]);
            }
        }
        $assinatura = Assinatura::with('arquivo')->where('email',$email)->whereNull('data_assinatura')->get();
        if (auth()->check()) {
            if (auth()->user()->email != $email)
            {
                return "<script>alert('Para assinar o documento é preciso estar logado com usuário do e-mail $email'); window.location.assign('".env('APP_URL')."'); </script>";
            }
        } elseif (!empty($assinatura->codpes)) {
            return "<script>alert('Para assinar o documento é preciso estar logado com usuário do e-mail $email'); window.location.assign('".env('APP_URL')."'); </script>";
        }
        $this->email = $email;
        if ($assinatura->isNotEmpty()) $this->documento = Storage::path(config('assinatura.localArquivo')."/".$assinatura->first()->arquivo->path_arquivo);
        return view('assinatura::form_check_assinatura',['assinaturas' => $assinatura, 'email' => $email]);
    }

    public function create(string $arquivo, array $assinaturas)
    {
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

    /**
     * Retona a URL da última versão do arquivo assinado
     * @param BigInteger idArquivo Id do arquivo a ser baixado
     *
     * @return \Illuminate\Http\Response
     */
    public function obterUrlArquivoAssinado($idArquivo)
    {
        if ($this->verificaAssinaturas($idArquivo))
        {
            $arquivo = Arquivo::find($idArquivo);
            if (empty($arquivo->id))
            {
                return null;
            } else
            {
                return Storage::url($arquivo->path_arquivo_validado, $arquivo->original_name);
            }
        } else
        {
            return Storage::url($arquivo->path_arquivo, $arquivo->original_name);
        }
    }

    /**
     * Retona a última versão do arquivo assinado
     * @param BigInteger idArquivo Id do arquivo a ser baixado
     *
     * @return \Illuminate\Http\Response
     */
    public function obterArquivoAssinado($idArquivo)
    {
        if ($this->verificaAssinaturas($idArquivo))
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
     * Método que carrega formulário com lista de arquivos assinados
     *
     * @return \Illuminate\Http\Response
     */
    public function listaArquivosAssinados() {
        $assinaturas = Assinatura::with('arquivo')
                                ->whereNotNull('data_assinatura')
                                ->orderBy('ordem_assinatura','desc')
                                ->take(1)
                                ->get();

        return view('assinatura::lista_assinatura',['assinaturas' => $assinaturas]);
    }

    /**
     * Reenvia e-mail com código da assinatura
     * @param int $idArquivo Id do arquivo a ser assinado
     * @param String $emailAssinante E-mail do assinante do arquivo
     */
    public function reenvioEmail($idArquivo, $emailAssinante)
    {
        $assinatura = Assinatura::where('arquivo_id',$idArquivo)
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
     * Gera cada uma das assinaturas
     * @param Int $id_arquivo Id do arquivo a ser assinado
     * @param String $email E-mail do assinante
     *
     * @return \Illuminate\Http\Response
     */
    public function geraAssinatura(Request $request) {

        $regra = [
            'arq_assinatura' => 'required|array',
            'email' =>'required|email'
        ];

        $msg = [
            'required' => 'O campo :attribute deve ser informado',
            'max' => 'O campo :attribute deve conter até :max caracteres'
        ];

        $request->validate($regra,$msg);
        $msg_retorno = null;

        foreach($request->arq_assinatura as $idArquivo)
        {
            $arquivo = Arquivo::with('assinaturas')->where('id',$idArquivo)->get();
            if ($arquivo->isEmpty()) {
                $msg_retorno.='Arquivo id '.$idArquivo.'informado não encontrado /n';
                continue;
            }
            $arquivo = $arquivo->first();
            $this->documento= Storage::path($arquivo->path_arquivo);
            $this->email    = $request->email;

            $assinatura = Assinatura::where('arquivo_id',$idArquivo)->where('email',$request->email)->get();
            if ($assinatura->isEmpty()) {
                $msg_retorno.= 'E-mail '.$request->email.' não encontrado como assinante do arquivo '.$arquivo->path_arquivo;
                continue;
            }

            if (!empty($assinatura->first()->data_assinatura)) {
                $msg_retorno.= 'Documento '.$arquivo->path_arquivo.' já assinado por '.$assinatura->first()->nome.' /n';
                continue;
            }

            if ($request->email != $assinatura->first()->email)
            {
                $msg_retorno.= 'Para assinar o documento '.$arquivo->path_arquivo.' o e-mail informado deve ser o mesmo do assinante registrado /n';
                continue;
            }

            if (Auth::check() && empty(auth()->user()->codpes))
            {
                $codigo_validacao = $request->input('codigo_validacao1'.$idArquivo)."-".$request->input('codigo_validacao2'.$idArquivo)."-".$request->input('codigo_validacao3'.$idArquivo)."-".$request->input('codigo_validacao4'.$idArquivo);
                if ($codigo_validacao != $assinatura->first()->codigo_validacao) {
                    $msg_retorno.= "Reveja o código de validação $codigo_validacao do arquivo ".$arquivo->path_arquivo.", clique no link e tente novamente /n";
                    continue;
                }
            } elseif (!Auth::check() && !empty($assinatura->first()->codpes))
            {
                $msg_retorno.= 'Para assinar o documento '.$arquivo->path_arquivo.' é preciso estar logado no sistema /n';
                continue;
            } elseif (!empty($assinatura->first()->codpes) && auth()->user()->codpes <> $assinatura->first()->codpes)
            {
                $msg_retorno.= 'Para assinar o documento '.$arquivo->path_arquivo.' o usuário precisa estar logado com o mesmo número USP do assinante registrado /n';
                continue;
            }


            if ($assinatura->first()->ordem_assinatura > 1) {

                $assOrdem = Assinatura::where('arquivo_id',$idArquivo)
                                        ->where('ordem_assinatura','<>', $assinatura->first()->ordem_assinatura)
                                        ->whereNull('data_assinatura')
                                        ->orderBy('ordem_assinatura')
                                        ->get();

                if ($assOrdem->isNotEmpty() && $assOrdem->first()->ordem_assinatura < $assinatura->first()->ordem_assinatura) {
                    $msg_retorno.= 'Documento não pode ser assinado antes de '.$assOrdem->first()->nome.' assinar /n';
                    continue;
                }
            }

            $dataAssinatura = date_create('now');
            $txtAssinatura  = null;
            $nomeArquivoAss = "html".$this->email."-".date_timestamp_get($dataAssinatura).".pdf";
            $nomeArquivo    = "doc".$this->email."-".date_timestamp_get($dataAssinatura).".pdf";
            $data           = array();

            $assinatura->first()->data_assinatura = $dataAssinatura;
            $assinatura->first()->update();

            //Gera documento assinado e valida com a ferramenta VALIDADOC da USP
            if ($this->verificaAssinaturas($idArquivo) && auth()->check() && !empty(auth()->user()->codpes))
            {
                $txtAssinatura = $this->geraTxtAssinatura($idArquivo);
                $data = ['codigo_validacao' => $assinatura->first()->codigo_validacao
                        ,'nomeUsuario'      => $assinatura->first()->nome
                        ,'nusp'             => $assinatura->first()->codpes
                        ,'email'            => $assinatura->first()->email
                        ,'dataAss'          => $dataAssinatura->format('d/m/Y H:i:s')
                        ];

                $txt = view('assinatura::pdf.assinatura', $data);
                $urlArquivoAssinado = $this->geraArquivoAssinatura($txt.$txtAssinatura,$nomeArquivoAss,$nomeArquivo,$idArquivo);

                if ($urlArquivoAssinado === false) return view('assinatura::lista_assinatura',['assinaturas'=>$assinaturas, 'msg'=>'Erro na validação do arquivo']);

                $validacaoDoc = $this->geraValidacaoDocumento(Storage::path($urlArquivoAssinado),$idArquivo);
                if ($validacaoDoc === false || !empty(json_decode($validacaoDoc)->erro))
                {
                    if (file_exists(Storage::path($urlArquivoAssinado)))
                    {
                        Storage::delete(Storage::path($urlArquivoAssinado));
                    } else
                    {
                        $msg_retorno.= "Arquivo não existe -> ".Storage::path($urlArquivoAssinado);
                    }

                    $assinatura->first()->data_assinatura = null;
                    $assinatura->first()->update();

                    if (!empty(json_decode($validacaoDoc)->erro)) $msg_retorno.= json_decode($validacaoDoc)->erro;
                    $msg_retorno.= 'Erro ao Assinar Documento';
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

                    $msg_retorno.="Documento $arquivo->path_arquivo assinado por ".$assinatura->first()->nome;
                }
            } else
            {
                $msg_retorno.="Documento $arquivo->path_arquivo assinado por ".$assinatura->first()->nome;
            }
        }

        $assinaturas = Assinatura::with('arquivo')
                                ->where('email',$request->email)
                                ->whereNotNull('data_assinatura')
                                ->get();

        return view('assinatura::lista_assinatura',['assinaturas'=>$assinaturas, 'msg'=>$msg_retorno]);
    }

    /**
     * Método para gerar texto com grupo de assinaturas
     * @param String idGrupo - código do grupo de assinaturas
     * @return String
     */
    private function geraTxtAssinatura($idArquivo) {
        $txtAssinatura = null;

        $documento = Assinatura::where('arquivo_id',$idArquivo)
                                ->whereNotNull('data_assinatura')
                                ->orderBy('ordem_assinatura')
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
     * @param String path do arquivo
     * @param String htmlAssinatura contém HTML da linha da assinatura
     * @param String nmArquivo nome do arquivo intermediário
     * @param String nomeDocAssinado nome do arquivo do documento assinado
     * @param String emailAssinante e-mail do assinante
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
     * Retorna verdadeiro se todos os assinantes já tiverem assinado o arquivo.
     * @param int idArquivo Id do arquivo
     * @return boolean
     */
    public static function verificaAssinaturas($idArquivo)
    {
        $assinaturas = Assinatura::where('arquivo_id',$idArquivo)->orderBy('updated_at','desc')->get();
        $totalAssinantes = $assinaturas->count();
        $totalAssinaturas = $assinaturas->whereNotNull('data_assinatura')->count();

        return ($totalAssinantes == $totalAssinaturas);
    }

    /**
     * Gera validação do documento pela USP
     * @param String $path_arquivo
     * @param int idArquivo Id do arquivo a ser validado
     */
    public function geraValidacaoDocumento($path_arquivo, $idArquivo)
    {
        if (!file_exists($path_arquivo)) return json_encode(['erro'=>'Arquivo não existe no local informado -> '.$path_arquivo]);

        if (!$this->verificaAssinaturas($idArquivo))
        {
            return json_encode(['erro'=>'O documento ainda não foi assinado por todos os interessados']);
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
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if($httpCode == 200)
            return $resultado;
        else
            return json_encode(['erro'=>$httpCode]);
    }

    /**
     * Formulário para envio de documento para validação
     *
     */
    public function formArquivo()
    {
        return view ('assinatura::form_validacao_arquivo');
    }

    /**
     * Valida o documento pela USP como um documento digital válido
     * @param Request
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