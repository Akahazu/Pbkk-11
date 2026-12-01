<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_scans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->string('storage_path');
            $table->string('status')->default('queued'); // queued | scanning | completed | failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('current_stage')->default('Menunggu antrean worker...');
            $table->json('scan_logs')->nullable();
            $table->text('summary')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_scans');
    }
};
