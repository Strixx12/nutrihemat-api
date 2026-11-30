<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Permintaan extends Model
{
    protected $table = 'permintaan';
    protected $fillable = ['nama_alat', 'keperluan', 'tanggal_pinjam'];
    protected function casts(): array { return ['tanggal_pinjam' => 'date']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
