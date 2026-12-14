<?php

namespace Uspdev\Assinatura\Observers;

use Illuminate\Support\Facades\Mail;

use Uspdev\Assinatura\Models\Assinatura;
use Uspdev\Assinatura\Mail\NotificacaoAssinatura;

class AssinaturaObserver
{
    /**
     * Gera o código do arquivo (único) e envia e-mail de assinatura
     *
     * @param  Assinatura  $assinatura
     * @return void
     */
    public function created(Assinatura $assinatura)
    {
        if (empty($assinatura->codpes))
        {
            $mensagem = null;
            $assinaturas = Assinatura::where('arquivo_id',$assinatura->arquivo_id)
                                    ->where('id','<>',$assinatura->id)
                                    ->get();

            if ($assinaturas->count() == 0) {
                $assinatura->codigo_validacao = $this->geraCodigo();
            } else {
                $assinatura->codigo_validacao = $assinaturas->first()->codigo_validacao;
            }

            $mensagem.= "Arquivo a ser assinado: ".$assinatura->arquivo->original_name."
            ";
            $mensagem = "Entre no sistema para validar a assinatura. Código de validação do arquivo: *".$assinatura->codigo_validacao."*
            ";
            $mensagem.= "Sua assinatura precisa ser confirmada através do link [Confirmação de assinatura](".env('APP_URL')."/assinatura/pendente/".$assinatura->email.")";

            Mail::to($assinatura->email, $assinatura->nome)
                ->queue(new NotificacaoAssinatura($assinatura, $mensagem));

            $assinatura->save();
        }

    }

    /**
     * Gera o hash que identifica o assinante
     *
     * @param Assinatura  $assinatura
     * @return void
     */
    public function updating(Assinatura $assinatura)
    {
        if (empty($assinatura->hash))
            $assinatura->hash = password_hash($assinatura->email,PASSWORD_ARGON2ID);

    }

    /**
     * Handle the Assinatura "deleted" event.
     *
     * @param  Uspdev\Assinatura\Models\Assinatura  $assinatura
     * @return void
     */
    public function deleted(Assinatura $assinatura)
    {
        //
    }

    /**
     * Handle the Assinatura "restored" event.
     *
     * @param  \App\Models\Assinatura  $assinatura
     * @return void
     */
    public function restored(Assinatura $assinatura)
    {
        //
    }

    /**
     * Handle the Assinatura "force deleted" event.
     *
     * @param  \App\Models\Assinatura  $assinatura
     * @return void
     */
    public function forceDeleted(Assinatura $assinatura)
    {
        //
    }

    /**
    * Gera código aleatório para validação da assinatura.
    * @return String
    */
    protected function geraCodigo() {
        $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $randomString = '';
        for ($i = 0; $i < 16; $i++) {
            $index = rand(0, strlen($characters) - 1);
            if($i%4 == 0 && $i > 0) $randomString .= "-";
            $randomString .= $characters[$index];
        }
        return $randomString;
    }

    /**
     * Valida o documento pela USP como um documento digital válido
     * @param int idArquivo Id do arquivo a ser validado
     */
    public static function geraValidacaoDocumento($idArquivo)
    {
        //return Storage::download(new File($path), 'teste.pdf');
        //return Storage::putFile('public', new File($path));

        if (!AssinaturaController::verificaAssinaturas($idArquivo))
        {
            return 'O documento ainda não foi assinado por todos os interessados';
        }

        //funciona somente com o uspdev\senhaunica-socialite -> alterado o arquivo SERVER da senha única
        $token = session('oauth_wsuserid');
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => 'https://uspdigital.usp.br/wsusp/validadoc',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Content-Type: multipart/form-data',
                'X-USERNAME: '.env('ASSINATURA_USERNAME'),
                'X-PASSWORD: '.env('ASSINATURA_PASSWORD')
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'documentopdf' => new \CURLFILE($path),
                'nomesistemaorigem' => 'Sistema de Estágios FCF',
                'WSUSERID: '.$token
            ]),

            CURLOPT_RETURNTRANSFER => true,
            //CURLOPT_PROTOCOLS => CURLPROTO_HTTPS
        ]);

        $resultado = curl_exec($ch);
        curl_close($ch);
        return $resultado;

    }
}
