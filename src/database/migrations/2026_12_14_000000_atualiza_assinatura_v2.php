<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Atualiza instalações da versão 1: renomeia as tabelas "arquivos" e
 * "assinaturas" (nomes que colidiam com tabelas das aplicações) e ajusta colunas.
 * Em instalações novas não faz nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('assinatura_arquivos') || !Schema::hasTable('arquivos')) {
            return;
        }

        Schema::rename('arquivos', 'assinatura_arquivos');
        Schema::rename('assinaturas', 'assinatura_assinaturas');

        Schema::table('assinatura_arquivos', function (Blueprint $table) {
            $table->string('codigo_validacao', 20)->nullable()->unique();
        });
        Schema::table('assinatura_assinaturas', function (Blueprint $table) {
            $table->dateTime('data_assinatura')->nullable()->change();
            $table->string('path_arquivo_assinado')->nullable()->change();
        });

        // na v1 o código de validação era compartilhado entre os assinantes do arquivo
        foreach (DB::table('assinatura_arquivos')->pluck('id') as $id) {
            $codigo = DB::table('assinatura_assinaturas')->where('arquivo_id', $id)->whereNotNull('codigo_validacao')->value('codigo_validacao');
            DB::table('assinatura_arquivos')->where('id', $id)->update(['codigo_validacao' => $codigo]);
        }
    }

    public function down(): void
    {
        //
    }
};
