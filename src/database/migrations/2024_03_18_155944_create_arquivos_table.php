<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // instalações da versão 1 já têm a tabela "arquivos": a migration de atualização a renomeia
        if (Schema::hasTable('assinatura_arquivos') || $this->tabelaLegada()) {
            return;
        }

        Schema::create('assinatura_arquivos', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->string('path_arquivo');
            $table->string('original_name');
            $table->string('checksum', 64);
            $table->string('codigo_validacao', 20)->nullable()->unique();
            $table->string('checksum_doc_valido', 64)->nullable();
            $table->date('data_validacao')->nullable();
            $table->bigInteger('codpes_validador')->nullable();
            $table->string('codigo_validacao_usp', 50)->nullable();
            $table->string('path_arquivo_validado')->nullable();
        });
    }

    private function tabelaLegada(): bool
    {
        return Schema::hasTable('arquivos') && Schema::hasColumn('arquivos', 'codigo_validacao_usp');
    }

    public function down(): void
    {
        Schema::dropIfExists('assinatura_arquivos');
    }
};
