<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class PermintaanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'nama_alat' => $this->nama_alat,
            'keperluan' => $this->keperluan,
            'tanggal_pinjam' => $this->tanggal_pinjam->format('Y-m-d'),
        ];
    }
}
