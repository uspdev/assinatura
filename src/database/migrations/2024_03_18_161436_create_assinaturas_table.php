<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // instalações da versão 1 já têm a tabela "assinaturas": a migration de atualização a renomeia
        if (Schema::hasTable('assinatura_assinaturas') || Schema::hasTable('assinaturas') && Schema::hasColumn('assinaturas', 'path_arquivo_assinado')) {
            return;
        }

        Schema::create('assinatura_assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('arquivo_id')->constrained('assinatura_arquivos')->cascadeOnDelete();
            $table->string('nome', 100);
            $table->string('email', 100);
            $table->bigInteger('codpes')->nullable();
            $table->integer('ordem_assinatura')->default(0);
            $table->string('codigo_validacao', 20)->nullable();
            $table->dateTime('data_assinatura')->nullable();
            $table->string('hash', 64)->nullable();
            $table->string('path_arquivo_assinado')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assinatura_assinaturas');
    }
};
