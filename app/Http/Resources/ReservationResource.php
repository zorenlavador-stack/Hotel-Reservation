<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'check_in'     => $this->check_in->toDateString(),
            'check_out'    => $this->check_out->toDateString(),
            'status'       => $this->status,
            'total_amount' => (float) $this->total_amount,
            'amount_paid'  => $this->amount_paid,
            'balance'      => $this->balance,
            'can_cancel'   => $this->canBeCancelled(),

            'room'     => new RoomResource($this->whenLoaded('room')),
            'user'     => new UserResource($this->whenLoaded('user')),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),

            // Many to Many: each service with its pivot columns
            'services' => $this->whenLoaded('services', fn () => $this->services->map(fn ($s) => [
                'id'       => $s->id,
                'name'     => $s->name,
                'quantity' => (int) $s->pivot->quantity,
                'price'    => (float) $s->pivot->price,
            ])),
        ];
    }
}