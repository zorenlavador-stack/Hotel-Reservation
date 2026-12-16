<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'room_number'     => $this->room_number,
            'room_type'       => $this->room_type,
            'price_per_night' => (float) $this->price_per_night,
            'status'          => $this->status,
            'description'     => $this->description,
            'image_url'       => $this->image_url,
        ];
    }
}