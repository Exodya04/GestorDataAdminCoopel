<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Para escanear hay que iniciar sesión: cada escaneo guarda quién lo hizo. Como ahora también hay cuentas
     * que solo escanean, `is_admin` dice quién ve además el panel con los escaneos de todos.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('password');
        });

        // Las cuentas que ya existían se crearon para ver el panel.
        DB::table('users')->update(['is_admin' => true]);

        Schema::table('document_scans', function (Blueprint $table) {
            // Vacío en los escaneos de cuando el escáner era público. Un usuario con escaneos no se puede borrar:
            // se perdería quién los hizo.
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('document_scans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
};
