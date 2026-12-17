<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tenant_feature_flags')) {
            Schema::create('tenant_feature_flags', function (Blueprint $table) {
                $table->id();
                $table->string('module_key')->unique();
                $table->boolean('active')->default(false);
                $table->timestamp('activated_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_feature_flags');
    }
};
