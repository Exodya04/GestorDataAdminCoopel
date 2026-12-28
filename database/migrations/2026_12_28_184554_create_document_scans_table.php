<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Escaneos del OCR. El JSON completo va cifrado en `result` (trae CURP, nombres, CLABE...);
     * las demás columnas son un resumen sin datos personales para listar y filtrar sin descifrar.
     */
    public function up(): void
    {
        Schema::create('document_scans', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->index();
            $table->string('document_type', 30)->nullable()->index();
            $table->unsignedSmallInteger('documents_count')->default(1);
            $table->unsignedSmallInteger('issues_count')->default(0);
            $table->text('message');
            $table->longText('result');
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_scans');
    }
};
