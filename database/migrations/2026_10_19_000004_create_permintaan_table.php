<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('permintaan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nama_alat', 100);
            $table->text('keperluan');
            $table->date('tanggal_pinjam');
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('permintaan'); }
};
