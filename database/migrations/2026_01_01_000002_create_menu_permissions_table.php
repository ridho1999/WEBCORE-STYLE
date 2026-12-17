<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menu_permissions')) {
            Schema::create('menu_permissions', function (Blueprint $table) {
                $table->id();
                $table->string('bank_code');
                $table->string('role');
                $table->string('module_key');
                $table->boolean('allowed')->default(false);
                $table->timestamps();

                $table->unique(['bank_code', 'role', 'module_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_permissions');
    }
};
