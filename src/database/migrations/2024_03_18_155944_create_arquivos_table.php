<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateArquivosTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('arquivos', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->tinyText('path_arquivo');
            $table->tinyText('original_name');
            $table->tinyText('checksum');
            $table->tinyText('checksum_doc_valido')->nullable();
            $table->date('data_validacao')->nullable();
            $table->bigInteger('codpes_validador')->nullable();
            $table->string('codigo_validacao_usp',50)->nullable();
            $table->tinyText('path_arquivo_validado')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('arquivos');
        Schema::enableForeignKeyConstraints();
    }
}
