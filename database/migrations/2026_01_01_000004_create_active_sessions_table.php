<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('active_sessions')) {
            Schema::create('active_sessions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                // bank_code tetap disertakan walau satu VM hanya melayani satu
                // bank (Arsitektur MASTER, Global Constraints) — konsisten
                // dengan pola menu_permissions (Task 12) yang juga menyertakan
                // bank_code di posisi yang sama.
                $table->string('bank_code');
                $table->string('token');
                $table->timestamps();
                $table->unique(['user_id', 'bank_code']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('active_sessions');
    }
};
